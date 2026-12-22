<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Give every timestamp saved before the host move its six hours back.
 *
 * The old server's MySQL ran on Dhaka time, and this app writes UTC wall-clock
 * strings. MySQL took "17:11 UTC" for "17:11 in Dhaka" and stored 11:11 UTC;
 * reading it back on the same server undid the mistake, so nothing showed. The
 * move of 5 Dec 2026 exported the stored instants to a server on UTC, and the
 * mistake became the data. Proof: parcel 252 is 2026-12-04 11:11:48 here and
 * 17:11:47Z in Steadfast's own reply to the booking.
 *
 * Only TIMESTAMP columns are converted by MySQL, so only they moved. The old
 * server's last row reads 4 Dec 16:18 and the new one's first is after 22:00,
 * so the cutoff between them belongs to neither. A date beyond the cutoff that
 * was typed on the old server (an offer's end) cannot be told apart from a new
 * one here and is left alone.
 *
 * A dry run unless --force. It runs once: a marker is written in the same
 * transaction, because a second pass would add another six hours.
 */
class RepairHostMoveTimestamps extends Command
{
    public const CUTOFF = '2026-12-04 20:00:00';

    public const HOURS = 6;

    public const MARKER = 'host_move_timestamps_repaired';

    protected $signature = 'timestamps:repair-host-move {--force : Write the changes (take a database backup first)}';

    protected $description = 'Add back the 6 hours that every timestamp saved before the 5 Dec 2026 host move lost';

    public function handle(): int
    {
        if (Setting::where('key', self::MARKER)->exists()) {
            $this->info('Already repaired. Nothing to do.');

            return self::SUCCESS;
        }

        $plan = $this->plan();
        $this->table(['Table', 'Columns', 'Rows'], array_map(
            fn ($p) => [$p['table'], implode(', ', $p['columns']), number_format($p['rows'])], $plan,
        ));
        $this->line(number_format(array_sum(array_column($plan, 'rows'))).' rows in '.count($plan).' tables.');

        if (! $this->option('force')) {
            $this->warn('Dry run. Nothing was changed. Back the database up, then run again with --force.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan as $p) {
                $this->shift($p['table'], $p['columns']);
            }
            Setting::put(self::MARKER, now()->toIso8601String());
        });
        Cache::forget('settings.all');

        $this->info('Done.');

        return self::SUCCESS;
    }

    /** @return array<int, array{table:string, columns:array<int,string>, rows:int}> */
    protected function plan(): array
    {
        // SQLite (the tests) has no TIMESTAMP type of its own.
        $type = DB::getDriverName() === 'sqlite' ? 'datetime' : 'timestamp';
        $plan = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $columns = collect(Schema::getColumns($table))
                ->where('type_name', $type)->pluck('name')->values()->all();
            if ($columns === []) {
                continue;
            }

            $rows = $this->affected($table, $columns)->count();
            if ($rows > 0) {
                $plan[] = compact('table', 'columns', 'rows');
            }
        }

        return $plan;
    }

    protected function affected(string $table, array $columns)
    {
        return DB::table($table)->where(function ($q) use ($columns) {
            foreach ($columns as $column) {
                $q->orWhere($column, '<', self::CUTOFF);
            }
        });
    }

    /** One UPDATE a table, naming every column, so none is touched by an ON UPDATE default. */
    protected function shift(string $table, array $columns): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        $grammar = DB::getQueryGrammar();
        $set = [];

        foreach ($columns as $column) {
            $c = $grammar->wrap($column);
            $later = $sqlite ? "datetime($c, '+".self::HOURS." hours')" : "$c + INTERVAL ".self::HOURS.' HOUR';
            $set[$column] = DB::raw("CASE WHEN $c < '".self::CUTOFF."' THEN $later ELSE $c END");
        }

        $this->affected($table, $columns)->update($set);
    }
}
