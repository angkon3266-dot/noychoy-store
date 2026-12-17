<?php

namespace App\Console\Commands;

use App\Services\Meta\MetaAdExpenses;
use App\Services\Meta\MetaAdSpendSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Hourly: what each Meta ad spent over the last few days (the first run on an
 * empty table reaches back MetaAdSpendSync::BACKFILL_DAYS). Meta revises the
 * last couple of days' figures after the fact, so they are re-read each run.
 */
class SyncMetaAdSpend extends Command
{
    protected $signature = 'meta:sync-ad-spend {--days= : Days to read, today included (default 3, or a backfill on an empty table)}';

    protected $description = 'Read each Meta ad\'s daily spend into ad_spend_days for the dashboard\'s return-on-ad-spend panel.';

    public function handle(MetaAdSpendSync $sync, MetaAdExpenses $expenses): int
    {
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;

        try {
            $rows = $sync->sync($days);
        } catch (\Throwable $e) {
            if ((MetaAdSpendSync::lastState()['ok'] ?? null) !== false) {
                $sync->state(['ok' => false, 'error' => $e->getMessage()]);
            }
            // Production keeps errors only (LOG_LEVEL=error); once in six hours
            // is enough for a failure that repeats every hour.
            if (Cache::add('meta.ad_spend.error_logged', true, now()->addHours(6))) {
                Log::error('Meta ad spend sync failed: '.$e->getMessage());
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Ad spend rows written: {$rows}");
        $state = MetaAdSpendSync::lastState() ?? [];
        foreach ((array) ($state['accounts'] ?? []) as $account => $n) {
            $this->line("  {$account}: {$n} rows");
        }
        foreach ((array) ($state['skipped'] ?? []) as $account) {
            $this->line("  {$account}: skipped — none of its ads brought an order here");
        }
        foreach ((array) ($state['errors'] ?? []) as $account => $error) {
            $this->line("  {$account}: could not read — {$error}");
        }

        // The day's spend, VAT on top, into Expenses (owner, 2026-12-17). A
        // failure here must not fail the spend sync that already succeeded.
        try {
            $written = $expenses->sync(3)['written'];
            $this->line("  Expenses: {$written} day(s) of Meta spend written");
        } catch (\Throwable $e) {
            if (Cache::add('meta.ad_expenses.error_logged', true, now()->addHours(6))) {
                Log::error('Meta ad expenses sync failed: '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
