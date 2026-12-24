<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\IndexNow;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Once a day, tell Bing which pages changed since the last time it was told. */
class SendIndexNow extends Command
{
    protected $signature = 'seo:indexnow
        {--all : Send every page in the sitemap, not only the changed ones}
        {--dry-run : List what would be sent without sending it}';

    protected $description = 'Tell Bing and other IndexNow search engines which pages are new or changed';

    public function handle(IndexNow $indexNow): int
    {
        if (config('seo.robots') === 'noindex' || ! config('seo.sitemap_enabled', true)) {
            $this->info('The shop is hidden from search engines; nothing sent.');

            return self::SUCCESS;
        }

        // Taken before the list is read, so a page saved meanwhile goes out next time.
        $now = now();
        Cache::forget('sitemap.xml.v4');
        $last = Setting::get(IndexNow::SENT_AT);
        $urls = $indexNow->urls($last && ! $this->option('all') ? Carbon::parse($last) : null);

        if ($this->option('dry-run') || $urls === []) {
            $this->line(implode("\n", $urls));
            $this->info(count($urls).' page(s) to send.');

            return self::SUCCESS;
        }

        // A copy on somebody's computer must not announce itself.
        if (! app()->isProduction()) {
            $this->info('Sent only from the live site.');

            return self::SUCCESS;
        }

        try {
            $response = $indexNow->send($urls);
            $error = in_array($response->status(), [200, 202], true) ? null : 'HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        if ($error) {
            Log::error('IndexNow: the search engines did not take the page list', ['error' => $error, 'pages' => count($urls)]);
            $this->error($error);

            return self::FAILURE;
        }

        Setting::put(IndexNow::SENT_AT, $now->toAtomString());
        $this->info(count($urls).' page(s) sent.');

        return self::SUCCESS;
    }
}
