<?php

namespace App\Support;

use App\Models\SessionRecording;
use App\Models\Setting;
use App\Models\Visit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Takes the rrweb chunks a shopper's tab uploads and files them under her
 * recording, keeping the row's summary (pages, clicks, how far she got)
 * current as they arrive. The admin's replay screen reads them back.
 *
 * Settings (Admin → Orders → Session recordings): `session_recording_enabled`,
 * `session_recording_sample` (% of new tabs recorded), `session_recording_days`
 * (kept this long, then `recordings:prune` deletes them) and a storage cap.
 */
class SessionRecorder
{
    /** One upload, compressed. The recorder flushes every few seconds, so a real one is a few KB. */
    public const MAX_BODY = 1_000_000;

    /** One upload, uncompressed — a full snapshot with the stylesheet inlined is the big one. */
    public const MAX_DECODED = 8_000_000;

    /** A tab that is still uploading after this is not a shopper shopping. */
    public const MAX_SECONDS = 2 * 3600;

    public const MAX_CHUNKS = 1500;

    /** Paths kept per recording for the list's "pages visited". */
    public const MAX_PATHS = 120;

    /** Unstarred recordings go after a week (owner, 2026-12-23). */
    public const DEFAULT_DAYS = 7;

    /** Starred ones are kept past that, but not for ever. */
    public const STARRED_KEEP_DAYS = 90;

    /** Shorter than this is a bounce, not a visit worth watching (owner, 2026-12-01). */
    public const MIN_SECONDS = 5;

    /** A watched recording is deleted this long after it was opened, unless starred (owner, 2026-12-01). */
    public const WATCHED_KEEP_HOURS = 48;

    public const DEFAULT_CAP_MB = 2000;

    // Outcomes the endpoint reports, so the browser knows whether to keep going.
    public const STORED = 204;

    public const NOT_YET = 409;    // the browser has not reported in yet: hold the events, retry

    public const STOP = 410;       // off, full, over the limits, or not hers: stop recording this tab

    public const BAD = 422;

    public static function enabled(): bool
    {
        return (bool) Setting::get('session_recording_enabled', true);
    }

    public static function sample(): int
    {
        return max(0, min(100, (int) Setting::get('session_recording_sample', 100)));
    }

    public static function days(): int
    {
        return max(1, min(90, (int) Setting::get('session_recording_days', self::DEFAULT_DAYS)));
    }

    public static function capBytes(): int
    {
        return max(50, (int) Setting::get('session_recording_cap_mb', self::DEFAULT_CAP_MB)) * 1024 * 1024;
    }

    /** Bytes on disk, from the rows — cheap, and cached so the endpoint never sums per upload. */
    public static function storedBytes(bool $fresh = false): int
    {
        if ($fresh) {
            Cache::forget('session_recordings.bytes');
        }

        return (int) Cache::remember('session_recordings.bytes', 600, fn () => (int) SessionRecording::sum('bytes'));
    }

    /**
     * File one upload under its recording. Returns one of the constants above.
     *
     * @param  array{path?:?string, w?:?int, h?:?int}  $meta
     */
    public function ingest(string $token, string $uuid, int $seq, string $body, array $meta = []): int
    {
        if (! self::enabled() || self::storedBytes() >= self::capBytes()) {
            return self::STOP;
        }
        if ($seq < 0 || $seq >= self::MAX_CHUNKS || $body === '' || strlen($body) > self::MAX_BODY) {
            return $seq >= self::MAX_CHUNKS ? self::STOP : self::BAD;
        }

        $gzipped = str_starts_with($body, "\x1f\x8b");
        $json = $gzipped ? @gzdecode($body, self::MAX_DECODED) : $body;
        if ($json === false || strlen($json) > self::MAX_DECODED) {
            return self::BAD;
        }
        $events = json_decode($json, true);
        if (! is_array($events) || $events === [] || ! array_is_list($events)
            || ! isset($events[0]['type'], $events[0]['timestamp'])) {
            return self::BAD;
        }

        $lock = Cache::lock('session_recording.'.$uuid, 10);

        try {
            $lock->block(5);
        } catch (\Throwable) {
            return self::NOT_YET;
        }

        try {
            return $this->store($token, $uuid, $seq, $gzipped ? $body : gzencode($json, 6), $events, $meta);
        } finally {
            $lock->release();
        }
    }

    protected function store(string $token, string $uuid, int $seq, string $gz, array $events, array $meta): int
    {
        $recording = SessionRecording::firstWhere('uuid', $uuid);

        if ($recording && ! hash_equals((string) $recording->visitor_token, substr($token, 0, 40))) {
            return self::STOP;
        }

        $stats = $this->read($events);

        if (! $recording) {
            $recording = new SessionRecording([
                'uuid' => $uuid,
                'visitor_token' => substr($token, 0, 40),
                // Her clock says how long ago the first event was; the server's
                // says when "now" is. Neither alone is trustworthy for both.
                'started_at' => now()->subMilliseconds(max(0, min(self::MAX_SECONDS * 1000, $stats['last'] - $stats['first']))),
                // As a string: this host's MySQL driver binds a PHP int as 32
                // bits, so 1796138709775 was stored as 842380047 and every
                // recording then read as two hours long and was stopped after
                // its second upload (found 2026-12-01). A string goes through whole.
                'first_event_ms' => (string) $stats['first'],
                'source' => Visit::attributionFor($token)['source_channel'] ?? null,
                'paths' => [],
            ] + DeviceDetector::parse(request()->userAgent()));
        }

        if ($recording->duration_seconds >= self::MAX_SECONDS) {
            return self::STOP;
        }

        $disk = Storage::disk(SessionRecording::DISK);
        $file = $recording->chunkPath($seq);
        if ($recording->exists && $disk->exists($file)) {
            return self::STORED;    // a retry of an upload that did land
        }
        $disk->put($file, $gz);

        $first = (int) ($recording->first_event_ms ?: $stats['first']);
        if ($stats['first'] < $first) {
            $first = $stats['first'];
            $recording->first_event_ms = (string) $first;
        }

        $paths = $recording->paths ?? [];
        foreach ($stats['paths'] as [$path, $at]) {
            $this->visit($recording, $paths, $path, max(0, intdiv($at - $first, 1000)));
        }
        if (filled($meta['path'] ?? null)) {
            $this->visit($recording, $paths, (string) $meta['path'], max(0, intdiv($stats['last'] - $first, 1000)));
        }

        $recording->paths = array_slice($paths, 0, self::MAX_PATHS);
        $recording->pages = count($paths);
        $recording->chunks = $recording->chunks + 1;
        $recording->events = $recording->events + count($events);
        $recording->bytes = $recording->bytes + strlen($gz);
        $recording->clicks = $recording->clicks + $stats['clicks'];
        $recording->rage_clicks = min(65535, $recording->rage_clicks + $stats['rage']);
        $recording->duration_seconds = max($recording->duration_seconds, min(self::MAX_SECONDS, intdiv(max(0, $stats['last'] - $first), 1000)));
        $recording->last_event_at = now();
        $recording->viewport_w ??= $stats['w'] ?? (isset($meta['w']) ? min(65535, (int) $meta['w']) : null);
        $recording->viewport_h ??= $stats['h'] ?? (isset($meta['h']) ? min(65535, (int) $meta['h']) : null);
        $recording->save();

        return self::STORED;
    }

    /** Count a page on the recording and set how far into the funnel it got. */
    protected function visit(SessionRecording $recording, array &$paths, string $path, int $at): void
    {
        $path = '/'.ltrim(substr(parse_url($path, PHP_URL_PATH) ?: '/', 0, 250), '/');

        if ($paths === [] || end($paths)['p'] !== $path) {
            $paths[] = ['p' => $path, 't' => $at];
        }

        $recording->entry_path ??= $path;
        $recording->last_path = $path;

        if (str_starts_with($path, '/product/')) {
            $recording->reached_product = true;
        }
        if ($path === '/cart') {
            $recording->reached_cart = true;
        }
        if ($path === '/checkout') {
            $recording->reached_checkout = true;
        }
        if (preg_match('#^/order/([^/]+)/confirmation#', $path, $m)) {
            $recording->ordered = true;
            $recording->reached_checkout = true;
            $recording->order_number = substr(urldecode($m[1]), 0, 40);
        }
    }

    /**
     * What the summary needs out of one chunk of rrweb events.
     *
     * rrweb event types: 2 full snapshot, 3 incremental, 4 meta (href + size),
     * 5 custom. Incremental source 2 is a mouse/touch interaction, and its
     * type 2 a click (a tap fires one too).
     */
    protected function read(array $events): array
    {
        $first = PHP_INT_MAX;
        $last = 0;
        $paths = [];
        $clicks = [];
        $w = $h = null;

        foreach ($events as $e) {
            $ts = (int) ($e['timestamp'] ?? 0);
            if ($ts > 0) {
                $first = min($first, $ts);
                $last = max($last, $ts);
            }
            $type = $e['type'] ?? null;
            $data = $e['data'] ?? [];

            if ($type === 4 && is_string($data['href'] ?? null)) {
                $paths[] = [$data['href'], $ts];
                $w ??= isset($data['width']) ? min(65535, (int) $data['width']) : null;
                $h ??= isset($data['height']) ? min(65535, (int) $data['height']) : null;
            } elseif ($type === 5 && ($data['tag'] ?? null) === 'nav' && is_string($data['payload']['path'] ?? null)) {
                $paths[] = [$data['payload']['path'], $ts];
            } elseif ($type === 3 && ($data['source'] ?? null) === 2 && ($data['type'] ?? null) === 2) {
                $clicks[] = [$ts, (float) ($data['x'] ?? 0), (float) ($data['y'] ?? 0)];
            }
        }

        if ($first === PHP_INT_MAX) {
            $first = $last = (int) (microtime(true) * 1000);
        }
        usort($paths, fn ($a, $b) => $a[1] <=> $b[1]);

        return [
            'first' => $first, 'last' => $last, 'paths' => $paths,
            'clicks' => count($clicks), 'rage' => $this->rageClicks($clicks),
            'w' => $w, 'h' => $h,
        ];
    }

    /**
     * Bursts of three or more clicks inside a second on one spot — the
     * shopper tapping something that is not doing what she expects.
     */
    protected function rageClicks(array $clicks): int
    {
        usort($clicks, fn ($a, $b) => $a[0] <=> $b[0]);
        $bursts = 0;
        $i = 0;
        $n = count($clicks);

        while ($i < $n) {
            $j = $i + 1;
            while ($j < $n && $clicks[$j][0] - $clicks[$i][0] <= 1000
                && abs($clicks[$j][1] - $clicks[$i][1]) <= 40 && abs($clicks[$j][2] - $clicks[$i][2]) <= 40) {
                $j++;
            }
            if ($j - $i >= 3) {
                $bursts++;
                $i = $j;
            } else {
                $i++;
            }
        }

        return $bursts;
    }

    /**
     * The order was placed from this browser: mark its latest recording as
     * bought, even if the thank-you page's own upload never lands (the tab
     * closed first). Never allowed to get in the way of the order.
     */
    public static function markOrdered(?string $token, string $orderNumber): void
    {
        if (blank($token)) {
            return;
        }

        try {
            SessionRecording::where('visitor_token', substr($token, 0, 40))
                ->where('last_event_at', '>=', now()->subHours(3))
                ->latest('last_event_at')->first()
                ?->forceFill(['ordered' => true, 'reached_checkout' => true, 'order_number' => substr($orderNumber, 0, 40)])
                ->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Delete recordings past the retention window. Returns how many went. */
    public function prune(?int $days = null): int
    {
        $cutoff = now()->subDays($days ?? self::days());
        $gone = 0;

        // Under five seconds once the tab has gone quiet, and nothing bought:
        // a bounce, not a visit (owner, 2026-12-01: "do not record anything
        // that's less than 5 seconds"). The list never shows them meanwhile.
        // Watched and not starred: gone 48 hours after it was first opened.
        SessionRecording::where('starred', false)
            ->where(fn ($q) => $q
                ->where(fn ($s) => $s->where('duration_seconds', '<', self::MIN_SECONDS)->where('ordered', false)
                    ->where(fn ($t) => $t->where('last_event_at', '<', now()->subMinutes(30))->orWhereNull('last_event_at')))
                ->orWhere('watched_at', '<', now()->subHours(self::WATCHED_KEEP_HOURS)))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$gone) {
                foreach ($rows as $row) {
                    $row->deleteFiles();
                    $row->delete();
                    $gone++;
                }
            });

        SessionRecording::where('starred', false)
            ->where(fn ($q) => $q->where('started_at', '<', $cutoff)->orWhereNull('started_at'))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$gone) {
                foreach ($rows as $row) {
                    $row->deleteFiles();
                    $row->delete();
                    $gone++;
                }
            });

        // Starred ones are kept past the window, but not forever.
        SessionRecording::where('starred', true)->where('started_at', '<', now()->subDays(self::STARRED_KEEP_DAYS))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$gone) {
                foreach ($rows as $row) {
                    $row->deleteFiles();
                    $row->delete();
                    $gone++;
                }
            });

        self::storedBytes(true);

        return $gone;
    }
}
