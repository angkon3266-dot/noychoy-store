<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the site up when the host's Redis is not.
 *
 * Cache and sessions live in the hosting account's Redis. Twice it has gone
 * down and taken every page with it: 2026-10-15, and 2026-11-27 19:00 UTC for
 * seven hours (first "MISCONF … not able to persist on disk", so reads worked
 * and every write failed, then the process died). The owner chose to keep
 * Redis with an automatic fallback (2026-11-28).
 *
 * Before anything touches the cache, apply() asks whether Redis is healthy: it
 * answers PING and its last snapshot save did not fail (a failed save makes
 * Redis refuse writes). The answer is kept in a small file for a few seconds,
 * so a normal page costs one file read, not a Redis round trip. While Redis is
 * unhealthy, cache, sessions and locks run on the database tables that already
 * exist (cache, cache_locks, sessions); the site is a little slower and anyone
 * logged in signs in again, but nothing 500s. Once Redis is healthy again the
 * site moves back by itself and empties the Redis cache, which may hold values
 * that changed meanwhile (deploys do the same).
 *
 * Laravel's own "failover" cache store was not enough: it does not cover
 * sessions or the scheduler's locks, and in the MISCONF state it would keep
 * serving Redis's stale reads while writing elsewhere.
 */
class RedisHealth
{
    /** How long one answer is trusted. Shorter while down, to come back quickly. */
    public const HEALTHY_SECONDS = 30;

    public const DOWN_SECONDS = 15;

    /** Test seam: fn (): ?string — null when healthy, else the reason. */
    public static ?Closure $probe = null;

    /** Whether this process is running on the database instead of Redis. */
    protected static bool $fallenBack = false;

    public static function file(): string
    {
        return storage_path('framework/redis-health.json');
    }

    /** Point cache and sessions away from Redis if it is not healthy. Call before either is used. */
    public static function apply(): void
    {
        static::$fallenBack = false;

        // config:cache / optimize boot the providers and then write config()
        // to bootstrap/cache/config.php. Swapping here during an outage would
        // bake 'database' into that file and keep the site off Redis long after
        // it recovered (2026-11-29).
        if (static::cachingConfig()) {
            return;
        }

        $cacheOnRedis = config('cache.default') === 'redis';
        $sessionsOnRedis = config('session.driver') === 'redis';
        if (! $cacheOnRedis && ! $sessionsOnRedis) {
            return;
        }

        if (static::check()['healthy']) {
            return;
        }

        static::$fallenBack = true;
        $changes = [];
        if ($cacheOnRedis) {
            $changes['cache.default'] = 'database';
        }
        if ($sessionsOnRedis) {
            $changes['session.driver'] = 'database';
            $changes['session.connection'] = null;
            $changes['session.store'] = null;
        }
        config($changes);
    }

    /** True while the config cache is being (re)built. Same test as SystemConfig\ConfigApplier. */
    public static function cachingConfig(): bool
    {
        // The admin's config restore rebuilds the cache from a queued job
        // (RebuildConfigCache), where argv says queue:work, not config:cache.
        if (static::$rebuildingConfig) {
            return true;
        }

        if (! app()->runningInConsole()) {
            return false;
        }

        return in_array($_SERVER['argv'][1] ?? '', ['config:cache', 'optimize', 'config:clear'], true);
    }

    /** Set while code in this process rebuilds the config cache (2026-11-29). */
    protected static bool $rebuildingConfig = false;

    /**
     * Run a config:cache from inside the app. Artisan builds the fresh config
     * in this same PHP process, so the flag reaches its RedisHealth::apply().
     */
    public static function whileCachingConfig(\Closure $fn): mixed
    {
        static::$rebuildingConfig = true;

        try {
            return $fn();
        } finally {
            static::$rebuildingConfig = false;
        }
    }

    public static function fallenBack(): bool
    {
        return static::$fallenBack;
    }

    /**
     * The current verdict, probing Redis if the stored one is stale.
     *
     * @return array{healthy: bool, checked: int, reason: ?string, down_since: ?int, last_outage: ?array{from: int, to: int, reason: ?string}}
     */
    public static function check(): array
    {
        $state = static::state();
        $ttl = $state['healthy'] ? self::HEALTHY_SECONDS : self::DOWN_SECONDS;
        if ($state['checked'] && now()->getTimestamp() - $state['checked'] < $ttl) {
            return $state;
        }

        $reason = static::probe();
        $now = now()->getTimestamp();
        $was = $state['healthy'];
        $state['healthy'] = $reason === null;
        $state['checked'] = $now;
        $state['reason'] = $reason;

        if ($was && ! $state['healthy']) {
            $state['down_since'] = $now;
            static::log('Redis is unavailable; cache and sessions now run on the database', ['reason' => $reason]);
        } elseif (! $was && $state['healthy']) {
            $state['last_outage'] = ['from' => $state['down_since'] ?? $now, 'to' => $now, 'reason' => $state['last_reason'] ?? null];
            $state['down_since'] = null;
            static::recovered();
        }
        if ($reason !== null) {
            $state['last_reason'] = $reason;
        }

        static::write($state);

        return $state;
    }

    /** What the file says, without probing. */
    public static function state(): array
    {
        $defaults = ['healthy' => true, 'checked' => 0, 'reason' => null, 'down_since' => null, 'last_outage' => null, 'last_reason' => null];
        $raw = @file_get_contents(static::file());
        $saved = $raw ? json_decode($raw, true) : null;

        return is_array($saved) ? array_merge($defaults, $saved) : $defaults;
    }

    /** null when Redis answers and can take writes; otherwise why not. */
    protected static function probe(): ?string
    {
        if (static::$probe) {
            return (static::$probe)();
        }

        if (! extension_loaded('redis')) {
            return 'the phpredis extension is not loaded';
        }

        $cfg = config('database.redis.default', []);
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $socket = str_starts_with($host, '/') || str_starts_with($host, 'unix:');

        try {
            $r = new \Redis;
            $socket
                ? $r->connect(preg_replace('#^unix://?#', '/', $host), 0, 0.5)
                : $r->connect($host, (int) ($cfg['port'] ?? 6379), 0.5);
            $r->setOption(\Redis::OPT_READ_TIMEOUT, 0.5);
            if (filled($cfg['password'] ?? null)) {
                filled($cfg['username'] ?? null)
                    ? $r->auth([$cfg['username'], $cfg['password']])
                    : $r->auth($cfg['password']);
            }
            $r->ping();
            $blocksWrites = static::quietSnapshots($r);
            $persistence = $r->info('persistence');
            $r->close();
        } catch (\Throwable $e) {
            return 'no answer: '.$e->getMessage();
        }

        if ($blocksWrites && ($persistence['rdb_last_bgsave_status'] ?? 'ok') === 'err') {
            return 'its last snapshot save failed, so it refuses writes (MISCONF)';
        }

        return null;
    }

    /**
     * Turn off Redis's snapshots to disk, and its habit of refusing every
     * write when one fails. This store only keeps a cache and sessions in
     * Redis, which need no copy on disk, and that refusal is what took the
     * site down on 2026-11-27. Hostnin's advice (2026-11-28) was `save ""`.
     * Runtime settings reset when Redis restarts, so every check reapplies
     * them; when they are already off it costs one CONFIG GET.
     *
     * @return bool whether a failed snapshot would still block writes
     */
    public static function quietSnapshots(\Redis $r): bool
    {
        try {
            $save = $r->config('GET', 'save');
            if (($save['save'] ?? '') !== '') {
                $r->config('SET', 'save', '');
            }
            $stop = $r->config('GET', 'stop-writes-on-bgsave-error');
            if (($stop['stop-writes-on-bgsave-error'] ?? 'yes') !== 'no') {
                $r->config('SET', 'stop-writes-on-bgsave-error', 'no');
            }

            return ($r->config('GET', 'stop-writes-on-bgsave-error')['stop-writes-on-bgsave-error'] ?? 'yes') !== 'no';
        } catch (\Throwable) {
            // CONFIG can be disabled by the host; then the old rule stands.
            return true;
        }
    }

    protected static function recovered(): void
    {
        static::log('Redis is back; cache and sessions run on Redis again', []);

        // Values changed during the outage went to the database, so the
        // Redis cache may hold older ones. Sessions are on another Redis
        // database and are not touched.
        try {
            app('cache')->store('redis')->flush();
        } catch (\Throwable $e) {
            static::log('Could not empty the Redis cache after it came back', ['error' => $e->getMessage()]);
        }
    }

    protected static function write(array $state): void
    {
        $file = static::file();
        $tmp = $file.'.'.getmypid().'.tmp';
        if (@file_put_contents($tmp, json_encode($state)) !== false) {
            @rename($tmp, $file);
        }
    }

    /** At error level: production logs nothing below it (LOG_LEVEL=error). */
    protected static function log(string $message, array $context): void
    {
        try {
            Log::error($message, $context);
        } catch (\Throwable) {
            // Logging must never be the thing that breaks the request.
        }
    }
}
