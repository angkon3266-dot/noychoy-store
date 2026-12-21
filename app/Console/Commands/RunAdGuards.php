<?php

namespace App\Console\Commands;

use App\Services\Meta\AdGuards;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * `ads:guards` — hourly. Pauses the ads the Ads page's guards say are losing
 * money (App\Services\Meta\AdGuards). Does nothing unless the owner has
 * switched a guard on.
 */
class RunAdGuards extends Command
{
    protected $signature = 'ads:guards {--dry : List what would be paused, change nothing}';

    protected $description = 'Pause ads that tripped a guard on Admin → Meta ads (stop-loss, too dear). Off until switched on there.';

    public function handle(AdGuards $guards): int
    {
        try {
            if ($this->option('dry')) {
                foreach ($guards->due() as $guard => $ads) {
                    foreach ($ads as $ad) {
                        $this->line($guard.': '.$ad['name'].' — '.$ad['note']);
                    }
                }

                return self::SUCCESS;
            }
            $done = $guards->run();
        } catch (\Throwable $e) {
            // Production keeps errors only; a failure repeating every hour
            // is logged once in six.
            if (Cache::add('ads.guards.error_logged', true, now()->addHours(6))) {
                Log::error('Ad guards failed: '.$e->getMessage());
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($done as $action) {
            $this->line(($action->ok ? 'Paused' : 'Meta refused').': '.$action->object_name.' — '.$action->note);
        }
        $this->info(count($done).' ad(s) handled.');

        return self::SUCCESS;
    }
}
