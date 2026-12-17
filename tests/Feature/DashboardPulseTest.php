<?php

namespace Tests\Feature;

use App\Models\AdSpendDay;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Meta\MetaAdSpendSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The dashboard's top (owner, 2026-12-17): Home in the middle of the tabs,
 * visitors on the site beside the title, and a summary row of cart →
 * checkout → orders, the courier's money and today's ad spend.
 */
class DashboardPulseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', 'UTC'));   // 2 pm in Dhaka
        Setting::flushMemo();
        Http::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.'@pulse.test', 'password' => bcrypt('x'), 'role' => $role]);
    }

    protected function visit(string $event, string $visitor): void
    {
        DB::table('visits')->insert(['visitor_token' => $visitor, 'event' => $event, 'path' => '/', 'created_at' => now()->subHour()]);
    }

    public function test_the_summary_row_shows_cart_checkout_orders_courier_and_ad_spend(): void
    {
        foreach (range(1, 12) as $i) {
            $this->visit('cart_add', 'v'.$i);
        }
        foreach (range(1, 6) as $i) {
            $this->visit('checkout_start', 'v'.$i);
        }
        foreach (range(1, 3) as $i) {
            Order::create(['order_number' => (string) (90000 + $i), 'customer_name' => 'B', 'customer_phone' => '0171000000'.$i,
                'shipping_address' => 'Mirpur', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
                'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'processing', 'source' => 'web']);
        }
        // Today in Dhaka, and yesterday (not counted).
        AdSpendDay::create(['date' => '2026-12-17', 'ad_id' => '1', 'ad_name' => 'A', 'spend' => 612.40]);
        AdSpendDay::create(['date' => '2026-12-17', 'ad_id' => '2', 'ad_name' => 'B', 'spend' => 100]);
        AdSpendDay::create(['date' => '2026-12-16', 'ad_id' => '1', 'ad_name' => 'A', 'spend' => 999]);
        app(MetaAdSpendSync::class)->state(['ok' => true, 'rows' => 3]);
        Cache::put('steadfast.balance', 15250.5, 300);

        $html = $this->actingAs($this->user('admin'))->get('/admin?period=today')->assertOk()->getContent();
        $row = $this->between($html, 'data-pulse', '{{-- The blocks');

        $this->assertMatchesRegularExpression('/Added to cart.*?>\s*12\s*</s', $row);
        $this->assertMatchesRegularExpression('/Checkout.*?>\s*6\s*<.*?50%/s', $row);
        $this->assertMatchesRegularExpression('/Orders.*?>\s*3\s*<.*?50%/s', $row);
        $this->assertStringContainsString('With courier', $row);
        $this->assertStringContainsString('15,251', $row);
        $this->assertStringContainsString('Ad spend today', $row);
        // 712.40 of Meta spend + 15% VAT (owner, 2026-12-17).
        $this->assertStringContainsString('819', $row);
        $this->assertStringContainsString('incl. VAT', $row);
        $this->assertStringNotContainsString('1,967', $row);
    }

    public function test_staff_see_the_counts_and_courier_but_not_ad_spend(): void
    {
        AdSpendDay::create(['date' => '2026-12-17', 'ad_id' => '1', 'ad_name' => 'A', 'spend' => 612]);
        app(MetaAdSpendSync::class)->state(['ok' => true]);

        $html = $this->actingAs($this->user('staff'))->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('data-pulse', $html);
        $this->assertStringContainsString('With courier', $html);
        $this->assertStringNotContainsString('Ad spend today', $html);
    }

    public function test_ad_spend_says_when_meta_has_not_synced(): void
    {
        $html = $this->actingAs($this->user('admin'))->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('Ad spend today', $html);
        $this->assertStringContainsString('not synced yet', $html);
    }

    public function test_home_sits_in_the_middle_of_the_tabs_and_the_live_count_beside_the_title(): void
    {
        $html = $this->actingAs($this->user('admin'))->get('/admin')->assertOk()->getContent();
        $nav = $this->between($html, '<nav class="app-tabs"', '</nav>');

        preg_match_all('/aria-label="([^"]+)"/', $nav, $m);
        array_shift($m[1]);   // the <nav>'s own "Sections"
        // Ads in the fifth place for an admin (2026-12-18); the bell is in the corner.
        $this->assertSame(['Orders', 'Products', 'Home', 'Customers', 'Ads'], $m[1]);
        $this->assertStringNotContainsString('Open menu', $nav);

        // The menu moved beside the title; the live count follows the title.
        $head = $this->between($html, 'class="app-bar-start"', '<nav class="app-tabs"');
        $this->assertStringContainsString('aria-label="Open menu"', $head);
        $this->assertMatchesRegularExpression('/id="admin-title".*app-live-pill/s', $head);
        $this->assertStringContainsString('dashboard/live?balance=1', stripslashes(html_entity_decode($head)));
    }

    public function test_a_manager_gets_abandoned_carts_in_the_fifth_place(): void
    {
        $html = $this->actingAs($this->user('manager'))->get('/admin')->assertOk()->getContent();
        preg_match_all('/aria-label="([^"]+)"/', $this->between($html, '<nav class="app-tabs"', '</nav>'), $m);
        array_shift($m[1]);

        $this->assertSame(['Orders', 'Products', 'Home', 'Customers', 'Abandoned carts'], $m[1]);
    }

    public function test_other_pages_have_no_live_count(): void
    {
        $html = $this->actingAs($this->user('admin'))->get('/admin/orders')->assertOk()->getContent();

        $this->assertStringNotContainsString('app-live-pill"', $html);
    }

    public function test_the_live_poll_brings_the_courier_balance_only_when_asked_and_allowed(): void
    {
        Cache::put('steadfast.balance', 4200.0, 300);
        Setting::put('integrations', [
            'steadfast_base_url' => 'https://portal.steadfast.com.bd/api/v1',
            'steadfast_api_key' => 'k', 'steadfast_secret_key' => 's',
        ]);

        $admin = $this->user('admin');
        $this->actingAs($admin)->getJson('/admin/dashboard/live')->assertOk()->assertJsonMissingPath('courier_balance');
        $this->actingAs($admin)->getJson('/admin/dashboard/live?balance=1')->assertOk()->assertJsonPath('courier_balance', 4200);
    }

    protected function between(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from);
        $this->assertNotFalse($a, "'{$from}' not on the page");
        $b = strpos($html, $to, $a);

        return substr($html, $a, $b === false ? null : $b - $a);
    }
}
