<?php

namespace Tests\Feature;

use App\Jobs\Meta\SendDeferredBrowserEvent;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Only browsers count (2026-11-30). Scrapers and scanners under an ordinary
 * Chrome user agent keep no cookies and run no script, so each of their
 * requests used to be a new "Direct" visitor — and a server ViewContent to
 * Meta. A pageview now waits for the page's script to report in
 * (partials/visit-seen → /visit/seen) before it counts.
 */
class VisitSeenTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public function test_a_client_that_never_reports_in_is_never_counted(): void
    {
        // A scraper: a browser's name, no cookies kept (the test client keeps
        // none between requests either), no script run.
        foreach (['/', '/shop', '/about', '/'] as $path) {
            $this->withHeader('User-Agent', self::CHROME)->get($path)->assertOk();
        }

        $this->assertSame(0, Visit::count());
    }

    public function test_a_browser_that_reports_in_has_its_landing_page_counted_where_it_came_from(): void
    {
        $landing = $this->withHeader('User-Agent', self::CHROME)
            ->get('/?utm_source=facebook&utm_medium=cpc&utm_campaign=eid-bridal');
        $token = $landing->getCookie('visitor_token')?->getValue();

        $this->assertSame(0, Visit::count(), 'held until the browser reports in');

        $seen = $this->withCookie('visitor_token', $token)->post('/visit/seen')->assertNoContent();
        $this->assertSame($token, $seen->getCookie(Visit::SEEN_COOKIE)?->getValue());
        $this->assertFalse($seen->getCookie(Visit::SEEN_COOKIE)->isHttpOnly(), 'the page reads it to stop reporting');

        // Later pages count at once, and the ad stays the first touch.
        $this->withCookie('visitor_token', $token)->withCookie(Visit::SEEN_COOKIE, $token)
            ->withHeader('User-Agent', self::CHROME)->get('/shop')->assertOk();

        $this->assertSame(['', 'shop'], Visit::orderBy('id')->pluck('path')->map(fn ($p) => $p === '/' ? '' : $p)->all());
        $attribution = Visit::attributionFor($token);
        $this->assertSame('facebook_ads', $attribution['first_touch_channel']);
        $this->assertSame('eid-bridal', $attribution['source_campaign']);
    }

    public function test_a_page_viewed_before_the_report_arrives_still_comes_first(): void
    {
        $token = $this->get('/?utm_source=fb&utm_campaign=eid')->getCookie('visitor_token')?->getValue();

        // The second page beats the report; an add to cart (a real browser's
        // own request) writes the held landing first.
        $this->withCookie('visitor_token', $token)->get('/shop');
        Visit::record('cart_add', ['visitor_token' => $token]);

        $this->assertSame('facebook', Visit::orderBy('id')->first()->source);
        $this->assertSame('facebook', Visit::attributionFor($token)['first_touch_channel']);
    }

    public function test_a_seen_cookie_for_another_visitor_proves_nothing(): void
    {
        $this->withCookie('visitor_token', 'browser-a')->withCookie(Visit::SEEN_COOKIE, 'browser-b')
            ->get('/shop')->assertOk();

        $this->assertSame(0, Visit::count());
    }

    public function test_the_platforms_own_crawlers_are_not_visitors_even_as_a_browser(): void
    {
        $this->asSeenBrowser()->withServerVariables(['REMOTE_ADDR' => '2a03:2880:f80e:2c::1'])
            ->withHeader('User-Agent', self::CHROME)->get('/shop')->assertOk();
        $this->asSeenBrowser()->withServerVariables(['REMOTE_ADDR' => '66.249.73.1'])
            ->withHeader('User-Agent', self::CHROME)->get('/shop')->assertOk();

        $this->assertSame(0, Visit::count());

        $this->asSeenBrowser()->withServerVariables(['REMOTE_ADDR' => '103.181.163.108'])
            ->withHeader('User-Agent', self::CHROME)->get('/shop')->assertOk();
        $this->assertSame(1, Visit::count(), 'a shopper in Dhaka is counted');
    }

    public function test_storefront_pages_carry_the_report(): void
    {
        // Js::from() writes the path with escaped slashes.
        $this->get('/')->assertOk()->assertSee('\/visit\/seen', false);
        $this->get('/shop')->assertOk()->assertSee('\/visit\/seen', false);
    }

    public function test_a_report_without_a_visitor_cookie_does_nothing(): void
    {
        $response = $this->post('/visit/seen')->assertNoContent();

        $this->assertNull($response->getCookie(Visit::SEEN_COOKIE));
    }

    // ── Meta ─────────────────────────────────────────────────────────────────

    public function test_a_client_that_never_reports_in_sends_meta_nothing(): void
    {
        $product = $this->meta();

        $this->withHeader('User-Agent', self::CHROME)->get('/product/'.$product->slug)->assertOk();

        Http::assertNothingSent();
    }

    public function test_a_proven_browser_sends_its_view_content(): void
    {
        $product = $this->meta();

        $this->asSeenBrowser()->withHeader('User-Agent', self::CHROME)->get('/product/'.$product->slug)->assertOk();

        $names = Http::recorded()->map(fn ($pair) => $pair[0]->data()['data'][0]['event_name'] ?? null)->all();
        $this->assertContains('ViewContent', $names);
    }

    public function test_a_held_event_goes_once_the_browser_reports_in(): void
    {
        $product = $this->meta();
        $context = ['ip' => '103.181.163.108', 'ua' => self::CHROME, 'time' => time(), 'seen' => false, 'seen_key' => Visit::seenKey('tok-late')];

        Visit::confirm('tok-late');
        (new SendDeferredBrowserEvent('ViewContent', 'vc-1', [], $context, $product->id))->handle(app(\App\Services\Meta\MetaTrackingService::class));

        Http::assertSentCount(1);
    }

    public function test_a_held_event_with_no_report_waits_once_more_then_is_dropped(): void
    {
        $product = $this->meta();
        $context = ['ip' => '103.181.163.108', 'ua' => self::CHROME, 'time' => time(), 'seen' => false, 'seen_key' => Visit::seenKey('tok-never')];
        $tracking = app(\App\Services\Meta\MetaTrackingService::class);

        Queue::fake();
        (new SendDeferredBrowserEvent('ViewContent', 'vc-2', [], $context, $product->id))->handle($tracking);
        Queue::assertPushed(SendDeferredBrowserEvent::class, fn ($job) => $job->recheck && $job->eventId === 'vc-2');

        (new SendDeferredBrowserEvent('ViewContent', 'vc-2', [], $context, $product->id, recheck: true))->handle($tracking);
        Queue::assertPushed(SendDeferredBrowserEvent::class, 1);
        Http::assertNothingSent();
    }

    public function test_an_event_queued_before_this_change_still_goes(): void
    {
        $this->assertTrue(SendDeferredBrowserEvent::browserSeen(['ip' => '1.2.3.4', 'ua' => self::CHROME]));
    }

    private function meta(): Product
    {
        Setting::put('meta_integration', [
            'enabled' => true, 'pixel_id' => '1234567890', 'pixel_enabled' => true,
            'capi_enabled' => true, 'capi_token_encrypted' => Crypt::encryptString('test-token'),
        ]);
        app()->forgetInstance(\App\Services\Meta\MetaSettings::class);
        Http::fake(['*' => Http::response(['events_received' => 1], 200)]);

        return Product::create([
            'name' => 'Gold Ring', 'slug' => 'gold-ring', 'status' => 'published', 'price' => 550,
            'category_id' => Category::create(['name' => 'Rings', 'slug' => 'rings'])->id,
        ]);
    }
}
