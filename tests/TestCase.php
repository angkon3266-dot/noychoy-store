<?php

namespace Tests;

use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Settings are memoised in a STATIC property (Setting::$memo) so one request
     * reads them once instead of ~90 times. A static outlives the container, so
     * without this a test that only *reads* settings sees whatever the previous
     * test wrote — the database is refreshed between tests, the memo is not.
     *
     * `Setting::put()` already clears it, which is why this only ever bit tests
     * that read without writing first, and why it stayed hidden for so long.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushMemo();
        // Same trap: a number blocked in one test stayed "blocked" in the next.
        \App\Models\BlockedPhone::forgetMemo();
    }

    /**
     * Make the requests that follow come from a browser that has already run
     * a page and reported in (partials/visit-seen → VisitSeenController), as
     * every real shopper's does. Without it a request is a client that never
     * proved itself: its pageviews are held and Meta's landing events wait
     * (TrackVisit::confirmed()).
     */
    protected function asSeenBrowser(string $token = 'seen-browser-token-0000000000000000000000'): static
    {
        return $this->withCookie('visitor_token', $token)
            ->withCookie(\App\Models\Visit::SEEN_COOKIE, $token);
    }
}
