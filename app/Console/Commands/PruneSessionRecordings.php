<?php

namespace App\Console\Commands;

use App\Support\SessionRecorder;
use Illuminate\Console\Command;

/**
 * Delete session recordings older than the window set in Admin → Session
 * recordings (14 days by default), files and rows together. Starred ones are
 * kept for 90 days.
 */
class PruneSessionRecordings extends Command
{
    protected $signature = 'recordings:prune {--days= : Override the retention window}';

    protected $description = 'Delete session recordings past their retention window';

    public function handle(SessionRecorder $recorder): int
    {
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;
        $gone = $recorder->prune($days);
        $this->info("Deleted {$gone} recording(s).");

        return self::SUCCESS;
    }
}
