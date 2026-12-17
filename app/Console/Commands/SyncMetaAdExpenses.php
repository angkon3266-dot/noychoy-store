<?php

namespace App\Console\Commands;

use App\Services\Meta\MetaAdExpenses;
use Illuminate\Console\Command;

/**
 * Writes each day's Meta ad spend (plus VAT) into Expenses. Runs after every
 * successful `meta:sync-ad-spend`; by hand, `--days=16` backfills.
 */
class SyncMetaAdExpenses extends Command
{
    protected $signature = 'expenses:sync-meta-ads {--days=3 : Days to write, today included}';

    protected $description = 'Log each day\'s Meta ad spend, VAT included, as a "Facebook / Instagram ads" expense.';

    public function handle(MetaAdExpenses $expenses): int
    {
        $r = $expenses->sync(max(1, (int) $this->option('days')));

        $this->info("Days written: {$r['written']}");
        if ($r['manual'] !== []) {
            $this->line('  Already logged by hand, left alone: '.implode(', ', $r['manual']));
        }
        if ($r['removed']) {
            $this->line("  Automatic rows removed: {$r['removed']}");
        }

        return self::SUCCESS;
    }
}
