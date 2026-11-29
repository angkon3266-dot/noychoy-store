<?php

namespace Tests\Feature;

use App\Support\RedisHealth;
use Tests\TestCase;

/**
 * config:cache / optimize boot the providers and then write config() to disk.
 * If RedisHealth swapped cache and sessions to the database during an outage
 * in that process, the fallback was baked into bootstrap/cache/config.php.
 */
class Fix2026Nov29RedisConfigCacheTest extends TestCase
{
    protected array $argv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->argv = $_SERVER['argv'] ?? [];
        @unlink(RedisHealth::file());
        RedisHealth::$probe = fn () => 'no answer: Connection refused';
        config(['cache.default' => 'redis', 'session.driver' => 'redis', 'session.connection' => 'session']);
    }

    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->argv;
        RedisHealth::$probe = null;
        @unlink(RedisHealth::file());
        parent::tearDown();
    }

    public function test_building_the_config_cache_never_bakes_in_the_fallback(): void
    {
        foreach (['config:cache', 'optimize'] as $command) {
            $_SERVER['argv'] = ['artisan', $command];

            RedisHealth::apply();

            $this->assertFalse(RedisHealth::fallenBack(), $command);
            $this->assertSame('redis', config('cache.default'), $command);
            $this->assertSame('redis', config('session.driver'), $command);
            $this->assertSame('session', config('session.connection'), $command);
        }
    }

    public function test_the_admin_config_rebuild_job_never_bakes_in_the_fallback(): void
    {
        // The queued RebuildConfigCache runs config:cache under queue:work.
        $_SERVER['argv'] = ['artisan', 'queue:work'];

        RedisHealth::whileCachingConfig(fn () => RedisHealth::apply());
        $this->assertFalse(RedisHealth::fallenBack());
        $this->assertSame('redis', config('cache.default'));

        // And the flag does not outlive the rebuild.
        RedisHealth::apply();
        $this->assertTrue(RedisHealth::fallenBack());
    }

    public function test_other_commands_still_fall_back(): void
    {
        $_SERVER['argv'] = ['artisan', 'queue:work'];

        RedisHealth::apply();

        $this->assertTrue(RedisHealth::fallenBack());
        $this->assertSame('database', config('cache.default'));
        $this->assertSame('database', config('session.driver'));
    }
}
