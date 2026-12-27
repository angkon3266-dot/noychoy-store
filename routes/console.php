<?php

use App\Jobs\Meta\RefreshMetaToken;
use App\Jobs\Meta\RetryFailedMetaSyncs;
use App\Jobs\Meta\VerifyCatalogSync;
use App\Services\NotificationService;
use App\Support\QueueFallback;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every minute, and first: prove the cron is firing. Without this heartbeat,
// web requests drain the queue and run the due tasks below themselves
// (App\Support\QueueFallback), which never beats it. It runs before the queue
// drain so a slow drain can never make a healthy cron look dead.
Schedule::call(fn () => QueueFallback::beat())->everyMinute()->name('scheduler-heartbeat');

// ── Meta catalog maintenance ────────────────────────────────────────────────
// Every minute: drain the Meta sync queue. This shared host has no long-running
// queue daemon, so without this the batch jobs dispatched by "Sync all" / "Full
// refresh" would sit in the `jobs` table forever. `--stop-when-empty` exits the
// moment the queue is clear (so it costs nothing when idle) and `--max-time` caps
// each run so it never overruns the next scheduler tick. The jobs' own tries()/
// backoff() still govern retries. An instant best-effort worker is also kicked on
// dispatch (MetaQueueRunner) — this is the guaranteed fallback.
Schedule::command('queue:work '.env('QUEUE_CONNECTION', 'database')
        .' --queue='.config('meta.sync.queue', 'default')
        .' --stop-when-empty --max-time=50 --sleep=1 --no-interaction')
    ->everyMinute()
    ->name('meta-queue-drain')
    // Minutes. With no figure the lock lasts a DAY: a worker killed outright by
    // the host never releases it, the heartbeat keeps beating, and every order
    // alert, text and Meta event waits behind it. The longest honest run is
    // 50 s plus one 300 s job.
    ->withoutOverlapping(10);

// Hourly: re-queue any product stuck in a failed sync state.
Schedule::job(new RetryFailedMetaSyncs)->hourly()->name('meta-retry-failed')->withoutOverlapping(120);

// Hourly: mirror collections into the catalogue as product sets for ads. A
// smart collection's products move without the collection being saved.
Schedule::command('meta:sync-collections')->hourlyAt(40)->name('meta-collection-sets')->withoutOverlapping(120);

// Hourly: each Meta ad's spend for the last 3 days (Meta revises recent days),
// for the dashboard's "Ad spend & real return" panel. Read-only on Meta.
Schedule::command('meta:sync-ad-spend')->hourlyAt(50)->name('meta-ad-spend')->withoutOverlapping(120);
// Today only, every quarter hour, for the dashboard's "ad spend today".
Schedule::command('meta:sync-ad-spend --days=1')->everyFifteenMinutes()->name('meta-ad-spend-today')->withoutOverlapping(120);

// Hourly, after the spend sync: pause ads that tripped a guard on Admin → Meta
// ads (stop-loss, too dear). Does nothing until the owner switches one on.
Schedule::command('ads:guards')->hourlyAt(55)->name('ads-guards')->withoutOverlapping(120);

// Daily: verify the whole catalog is in sync and re-queue anything stale.
Schedule::job(new VerifyCatalogSync)->dailyAt('03:30')->name('meta-verify-catalog')->withoutOverlapping(120);

// Daily: renew the OAuth connection token in the last 14 days before it
// expires, so a merchant on "Connect with Facebook" never has to manually
// reconnect within a normal ~60-day window. No-op outside that window and
// for Development Mode / System User connections (see MetaTokenRefresher).
Schedule::job(new RefreshMetaToken)->dailyAt('02:45')->name('meta-token-refresh')->withoutOverlapping(120);

// Assistant transcripts are kept to answer "what are people asking this month",
// not forever. Six months, pruned nightly.
Schedule::call(function () {
    try {
        app(\App\Services\Ai\ConversationLog::class)->prune(180);
    } catch (Throwable $e) {
        report($e);
    }
})->dailyAt('04:10')->name('assistant-transcript-prune');

// ── Member notifications ────────────────────────────────────────────────────
// Batched "new arrivals" announcement — sends one notification for the day's new
// products (a no-op when there are none). Adjust the time as you like.
Schedule::command('notifications:new-arrivals')->dailyAt('10:00')->name('notify-new-arrivals')->withoutOverlapping(120);

// Deliver any admin notifications that were scheduled for a future time.
// Wrapped: a closure task runs inside schedule:run itself, so an exception here
// aborts the whole tick — taking the queue drain (order SMS, invoices, staff
// alerts) down with it. Report and carry on instead.
Schedule::call(function () {
    try {
        app(NotificationService::class)->deliverDue();
    } catch (Throwable $e) {
        report($e);
    }
})->everyFiveMinutes()->name('notify-deliver-scheduled');

// Win-back automation — re-engage lapsed members once a day (a no-op when the
// automation is off or nobody is due).
Schedule::command('crm:winback')->dailyAt('11:00')->name('crm-winback')->withoutOverlapping(120);

// Abandoned-cart web-push reminders — every 30 min, remind members who left
// items in their cart (once each; a no-op when off or nobody is due).
Schedule::command('push:abandoned-cart')->everyThirtyMinutes()->name('push-abandoned-cart')->withoutOverlapping(120);

// Abandoned-cart SMS — every 30 minutes, so the reminder lands while the
// shopper still remembers the pieces. A no-op when off or nobody is due.
Schedule::command('sms:abandoned-cart')->everyThirtyMinutes()->name('sms-abandoned-cart')->withoutOverlapping(120);

// Birthday / anniversary reminders and same-day wishes — one daily pass at
// 09:30, ahead of the other paid-SMS automations at 11:00 / 11:30.
Schedule::command('crm:occasions')->dailyAt('09:30')->name('crm-occasions')->withoutOverlapping(120);

// Post-delivery review requests — one daily pass. A no-op when the automation
// is off or nothing is past its delay window. 11:30 sits after crm:winback at
// 11:00 so the two paid-SMS automations do not contend.
Schedule::command('reviews:request')->dailyAt('11:30')->name('reviews-request')->withoutOverlapping(120);

// Nightly: age out diagnostic logs (visits, SMS receipts, Meta sync attempts).
// Runs at a quiet hour because the first pass over a long-neglected table is
// the expensive one. Retention windows live in config/retention.php.
Schedule::command('logs:prune')->dailyAt('04:10')->name('logs-prune')->withoutOverlapping(120);

// Session recordings: past their retention window, watched more than 48 hours
// ago and not starred, or under five seconds (Admin → Session recordings).
Schedule::command('recordings:prune')->hourlyAt(25)->name('recordings-prune')->withoutOverlapping(120);

// Small copies of any picture that has none yet (a collection picture, a
// photo added through a path that skipped it). Only missing ones are made,
// so most nights this reads the list and does nothing.
Schedule::command('images:variants')->dailyAt('04:40')->name('images-variants')->withoutOverlapping(120);

// Daily: forget failed jobs older than 30 days. Nothing else empties
// `failed_jobs`, so it only ever grew; a month is long enough to read why one
// failed (`queue:why`) before it goes.
Schedule::command('queue:prune-failed --hours=720')->dailyAt('04:25')->name('queue-prune-failed')->withoutOverlapping(120);

// Hourly: follow every open Steadfast consignment to its live status, so a
// delivered, partially delivered or cancelled parcel moves its order even when
// the courier's webhook for it never arrived (most never do).
Schedule::command('steadfast:sync')->hourly()->name('steadfast-sync')->withoutOverlapping(120);

// Daily: tell Bing which pages are new or changed (IndexNow; Google reads the
// sitemap instead). A no-op while the shop is hidden from search engines.
Schedule::command('seo:indexnow')->dailyAt('05:20')->name('seo-indexnow')->withoutOverlapping(120);
