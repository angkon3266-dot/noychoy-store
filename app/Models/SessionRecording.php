<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One shopper's browsing, recorded in her tab and replayable in the admin
 * (Admin → Orders → Session recordings). The row is the searchable summary;
 * the rrweb events live on the private disk as gzip chunks, one file per
 * upload, so a long visit is never one giant row or one giant file.
 *
 * Typed values are never in them: the recorder masks every input before an
 * event leaves the browser (resources/js/Shared/sessionRecorder.js).
 */
class SessionRecording extends Model
{
    protected $fillable = [
        'uuid', 'visitor_token', 'started_at', 'last_event_at', 'first_event_ms', 'duration_seconds',
        'chunks', 'events', 'bytes', 'pages', 'clicks', 'rage_clicks',
        'entry_path', 'last_path', 'paths',
        'reached_product', 'reached_cart', 'reached_checkout', 'ordered', 'order_number',
        'device', 'os', 'browser', 'source', 'viewport_w', 'viewport_h', 'starred', 'watched_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'last_event_at' => 'datetime',
        'watched_at' => 'datetime',
        'first_event_ms' => 'integer',
        'paths' => 'array',
        'reached_product' => 'boolean',
        'reached_cart' => 'boolean',
        'reached_checkout' => 'boolean',
        'ordered' => 'boolean',
        'starred' => 'boolean',
    ];

    /** The table's defaults, on a new model too — the counters are added to before the first save. */
    protected $attributes = [
        'duration_seconds' => 0, 'chunks' => 0, 'events' => 0, 'bytes' => 0, 'pages' => 0,
        'clicks' => 0, 'rage_clicks' => 0,
        'reached_product' => false, 'reached_cart' => false, 'reached_checkout' => false,
        'ordered' => false, 'starred' => false,
    ];

    public const DISK = 'local';

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function directory(): string
    {
        return 'recordings/'.$this->uuid;
    }

    public function chunkPath(int $seq): string
    {
        return $this->directory().'/'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT).'.json.gz';
    }

    /** Every event of the recording, in the order they happened. */
    public function allEvents(): array
    {
        $disk = Storage::disk(self::DISK);
        $files = collect($disk->files($this->directory()))->sort()->values();

        $events = [];
        foreach ($files as $file) {
            $raw = $disk->get($file);
            $json = $raw !== null ? @gzdecode($raw) : false;
            $chunk = $json !== false ? json_decode($json, true) : null;
            if (is_array($chunk)) {
                array_push($events, ...$chunk);
            }
        }

        // Chunks can land out of order (a keepalive send on the way out of a
        // page races the timer's), so the files' order is not enough.
        usort($events, fn ($a, $b) => ($a['timestamp'] ?? 0) <=> ($b['timestamp'] ?? 0));

        return $events;
    }

    public function deleteFiles(): void
    {
        Storage::disk(self::DISK)->deleteDirectory($this->directory());
    }

    /** Opened the checkout, never reached the thank-you page. */
    public function scopeCheckoutNoOrder(Builder $query): Builder
    {
        return $query->where('reached_checkout', true)->where('ordered', false);
    }

    /** What the list shows as the outcome of the visit. */
    public function outcome(): array
    {
        return match (true) {
            $this->ordered => ['Bought', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
            $this->reached_checkout => ['Left at checkout', 'bg-rose-50 text-rose-700 ring-rose-200'],
            $this->reached_cart => ['Left at cart', 'bg-amber-50 text-amber-800 ring-amber-200'],
            $this->reached_product => ['Browsed products', 'bg-slate-50 text-slate-700 ring-slate-200'],
            default => ['Bounced', 'bg-slate-50 text-slate-500 ring-slate-200'],
        };
    }

    public function durationLabel(): string
    {
        // In words (owner, 2026-12-01: "I don't understand these length
        // numbers") — "0:07" read like a clock time, "7 sec" does not.
        $s = (int) $this->duration_seconds;
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        $sec = $s % 60;

        return match (true) {
            $h > 0 => $h.' hr'.($m ? ' '.$m.' min' : ''),
            $m > 0 => $m.' min'.($sec ? ' '.$sec.' sec' : ''),
            default => $sec.' sec',
        };
    }
}
