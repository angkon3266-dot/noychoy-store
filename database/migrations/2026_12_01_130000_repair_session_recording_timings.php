<?php

use App\Models\SessionRecording;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The production MySQL driver binds a PHP int as 32 bits, so every
 * recording's `first_event_ms` (a millisecond timestamp, ~1.8 trillion) was
 * stored wrapped — 1796138709775 became 842380047. Lengths then read as the
 * 2-hour cap ("2:00:00") and page times in the list were nonsense.
 *
 * This puts back the real start from each recording's own files and works
 * the length and the page times out again. Values travel as strings, for the
 * same reason. Recordings already right are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        SessionRecording::query()
            ->where(fn ($q) => $q->whereNull('first_event_ms')->orWhere('first_event_ms', '<', '1000000000000'))
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $stamps = array_values(array_filter(
                        array_map(fn ($e) => (int) ($e['timestamp'] ?? 0), $row->allEvents()),
                        fn ($t) => $t > 1_000_000_000_000,
                    ));
                    if ($stamps === []) {
                        continue;
                    }
                    $first = min($stamps);
                    $last = max($stamps);
                    $wrong = (int) $row->getRawOriginal('first_event_ms');
                    $shift = intdiv($wrong - $first, 1000);

                    $paths = collect($row->paths ?? [])->map(fn ($p) => [
                        'p' => $p['p'] ?? '/',
                        't' => $wrong > 0 ? max(0, min(7200, (int) ($p['t'] ?? 0) + $shift)) : 0,
                    ])->values()->all();

                    DB::table('session_recordings')->where('id', $row->id)->update([
                        'first_event_ms' => (string) $first,
                        'duration_seconds' => (string) min(7200, intdiv($last - $first, 1000)),
                        'paths' => json_encode($paths),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the old values were wrong.
    }
};
