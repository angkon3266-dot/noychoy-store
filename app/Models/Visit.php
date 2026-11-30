<?php

namespace App\Models;

use App\Support\MetaIdentity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Visit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'visitor_token', 'event', 'path', 'product_id', 'value', 'referrer_host',
        'source', 'campaign', 'medium', 'content', 'ad_id', 'device', 'os', 'browser',
    ];

    protected $casts = ['value' => 'decimal:2'];

    /** Columns added after the table shipped, keyed by the flag that gates them. */
    public const AD_COLUMNS = ['medium', 'content', 'ad_id'];

    /**
     * The cookie a browser gets once its page script has reported in, holding
     * its own visitor token (encrypted, so it cannot be made up). Readable by
     * script — only so the page knows whether it still has to report; the
     * value means nothing without the app key.
     */
    public const SEEN_COOKIE = 'visitor_seen';

    /** How long a held pageview waits for its browser to report in. */
    public const HOLD_SECONDS = 1800;

    /** Held rows kept per visitor; a client past this is not reading pages. */
    public const HOLD_LIMIT = 30;

    /** How long the queue can see that a visitor reported in (Meta's deferred events). */
    public const SEEN_SECONDS = 3600;

    /** Record one traffic event; never throws into the request. */
    public static function record(string $event, array $attrs = []): void
    {
        try {
            $row = static::buildRow($event, $attrs);
            if (! $row) {
                return;
            }

            // Anything this browser viewed before it reported in goes first,
            // so its landing page stays its first touch.
            if (! \App\Http\Middleware\TrackVisit::confirmed(request(), $row['visitor_token'])) {
                static::flushHeld($row['visitor_token']);
            }

            static::create($row);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Keep a pageview from a browser that has not proved itself yet, until it
     * does ({@see confirm()}). One that never does — a scraper, a scanner, a
     * crawler under a browser's name — is never counted. Never throws.
     */
    public static function hold(string $event, array $attrs = []): void
    {
        try {
            $row = static::buildRow($event, $attrs);
            if (! $row) {
                return;
            }

            $row['created_at'] = now()->toDateTimeString();
            $key = static::holdKey($row['visitor_token']);
            $held = Cache::get($key, []);
            if (! is_array($held) || count($held) >= self::HOLD_LIMIT) {
                return;
            }

            $held[] = $row;
            Cache::put($key, $held, self::HOLD_SECONDS);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The browser behind this token ran the page's script: count what it has
     * viewed so far, and let the queue know (Meta's deferred landing events
     * wait for this).
     */
    public static function confirm(string $token): void
    {
        try {
            Cache::put(static::seenKey($token), true, self::SEEN_SECONDS);
            static::flushHeld($token);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Whether the queue has heard from this visitor's browser lately. */
    public static function seenRecently(?string $key): bool
    {
        return filled($key) && Cache::has($key);
    }

    public static function seenKey(string $token): string
    {
        return 'visit.seen.'.MetaIdentity::pseudonym('visitor:'.$token);
    }

    protected static function holdKey(string $token): string
    {
        return 'visit.held.'.MetaIdentity::pseudonym('visitor:'.$token);
    }

    /** Write a visitor's held pageviews, in the order and at the time they happened. */
    protected static function flushHeld(string $token): void
    {
        $held = Cache::pull(static::holdKey($token));
        if (is_array($held) && $held !== []) {
            static::query()->insert($held);
        }
    }

    /**
     * The row one traffic event would be, read off the current request; null
     * when there is no visitor token to hang it on.
     *
     * @return array<string,mixed>|null
     */
    protected static function buildRow(string $event, array $attrs): ?array
    {
        // The middleware passes the token explicitly on a visitor's first
        // request, before the cookie exists on the request object.
        $token = $attrs['visitor_token'] ?? request()->cookie('visitor_token');
        if (blank($token)) {
            return null;
        }
        unset($attrs['visitor_token']);

        $src = \App\Support\TrafficSource::fromRequest(request());

        $row = [
            'visitor_token' => substr((string) $token, 0, 40),
            'event' => $event,
            'path' => substr((string) request()->path(), 0, 255),
            'referrer_host' => $src['referrer'],
            'source' => $src['channel'],
            'campaign' => $src['campaign'],
            'medium' => $src['medium'],
            'content' => $src['content'],
            'ad_id' => $src['ad_id'],
        ];

        // The ad columns arrived in a later migration. On a server that
        // hasn't run it yet, drop them rather than lose the whole visit —
        // a coarser row beats no traffic data at all.
        if (! static::adColumnsReady()) {
            $row = array_diff_key($row, array_flip(self::AD_COLUMNS));
        }

        $row = array_merge($row, $attrs);

        // Same treatment for the money column, which arrived later still.
        if (! static::valueColumnReady()) {
            unset($row['value']);
        }

        // …and for what it was browsed on (6 Oct 2026).
        if (static::deviceColumnsReady('visits')) {
            $row += \App\Support\DeviceDetector::parse(request()->userAgent());
        }

        return $row;
    }

    /**
     * What we know about where a visitor came from, for stamping onto an order.
     *
     * First touch is their very first pageview; last touch is the most recent
     * visit that actually came from somewhere (a direct hit mid-session
     * shouldn't wipe out the Facebook click that started it).
     *
     * @return array{source_channel:string, source_campaign:?string, source_referrer:?string, first_touch_channel:?string, landing_path:?string}
     */
    public static function attributionFor(?string $token): array
    {
        $blank = [
            'source_channel' => 'direct', 'source_campaign' => null, 'source_referrer' => null,
            'first_touch_channel' => null, 'landing_path' => null,
        ];

        // Attribution is a nice-to-have; an order is not. If the attribution
        // columns aren't on `orders` yet — a migration that hasn't run, or ran
        // half-way — return nothing rather than handing the caller keys that
        // would make the INSERT fail and cost a sale.
        if (! static::attributionColumnsReady()) {
            return [];
        }

        if (blank($token)) {
            return $blank;
        }

        try {
            $first = static::where('visitor_token', $token)->oldest('id')->first();
            $last = static::where('visitor_token', $token)
                ->where('source', '!=', 'direct')->latest('id')->first() ?: $first;

            if (! $first) {
                return $blank;
            }

            $out = [
                'source_channel' => $last->source ?: 'direct',
                'source_campaign' => $last->campaign,
                'source_referrer' => $last->referrer_host,
                'first_touch_channel' => $first->source ?: 'direct',
                'landing_path' => $first->path,
            ];

            // Which *ad* closed the sale, when both sides of the schema are ready.
            if (static::orderAdColumnReady() && static::adColumnsReady()) {
                $out['source_content'] = $last->content;
            }

            return $out;
        } catch (\Throwable $e) {
            report($e);

            return $blank;
        }
    }

    /**
     * Does `orders` actually have the attribution columns? Cached for the
     * request — a schema lookup per order would be wasteful, and this can only
     * change on deploy.
     */
    public const READY_KEY = 'visits.attribution_ready';

    public const AD_READY_KEY = 'visits.ad_columns_ready';

    public const ORDER_AD_READY_KEY = 'orders.source_content_ready';

    public const VALUE_READY_KEY = 'visits.value_ready';

    protected static function attributionColumnsReady(): bool
    {
        return static::schemaFlag(self::READY_KEY, 'orders', 'source_channel');
    }

    protected static function adColumnsReady(): bool
    {
        return static::schemaFlag(self::AD_READY_KEY, 'visits', 'medium');
    }

    protected static function orderAdColumnReady(): bool
    {
        return static::schemaFlag(self::ORDER_AD_READY_KEY, 'orders', 'source_content');
    }

    protected static function valueColumnReady(): bool
    {
        return static::schemaFlag(self::VALUE_READY_KEY, 'visits', 'value');
    }

    /** Has the device migration reached this table ('visits' or 'orders')? */
    public static function deviceColumnsReady(string $table): bool
    {
        return static::schemaFlag($table.'.device_ready', $table, 'device');
    }

    /**
     * What an order is being placed on, for stamping onto it — read off the
     * checkout request itself, the one device that certainly placed it.
     *
     * @return array{device?:?string, browser?:?string}
     */
    public static function deviceForOrder(?string $userAgent): array
    {
        if (! static::deviceColumnsReady('orders')) {
            return [];
        }

        $parsed = \App\Support\DeviceDetector::parse($userAgent);

        return ['device' => $parsed['device'], 'browser' => $parsed['browser']];
    }

    /**
     * Cached on the container rather than a static, so it lasts exactly one
     * request (this can only change on deploy) and tests can set it.
     */
    protected static function schemaFlag(string $key, string $table, string $column): bool
    {
        if (! app()->bound($key)) {
            try {
                $ready = Schema::hasColumn($table, $column);
            } catch (\Throwable $e) {
                $ready = false;
            }
            app()->instance($key, $ready);
        }

        return (bool) app($key);
    }
}
