<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\AdSpendDay;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Modules\Meta\Services\MetaTokenManager;
use App\Services\GrowthInsights;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use App\Support\BdPlaces;
use App\Support\DashboardBlocks;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The growth layer of the dashboard (owner, 2026-12-17: "think of some more
 * analytics that I'm missing … build everything"). One small hand-built store
 * per panel, so each definition is pinned. Time is frozen at 10:00 UTC on
 * 17 Dec 2026 (4 pm in Dhaka).
 */
class GrowthInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));
        Setting::flushMemo();
        // Nothing may leave the box; tests that need a reply fake one.
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function growth(): GrowthInsights
    {
        return app(GrowthInsights::class);
    }

    protected function range(string $key = '30d'): DateRange
    {
        return DateRange::preset($key);
    }

    protected function at(Model $model, Carbon $when): void
    {
        DB::table($model->getTable())->where('id', $model->id)->update(['created_at' => $when]);
    }

    protected function order(array $attrs = [], array $items = [], ?Carbon $at = null): Order
    {
        $n = 70000 + (++$this->seq);

        $order = Order::create(array_merge([
            'order_number' => (string) $n, 'customer_name' => 'Buyer '.$n, 'customer_phone' => '0171'.str_pad((string) $n, 7, '0', STR_PAD_LEFT),
            'shipping_address' => 'House 4, Road 2', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'processing', 'source' => 'web',
        ], $attrs));

        foreach ($items as $item) {
            $order->items()->create(array_merge(['name' => 'Ring', 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000], $item));
        }

        $this->at($order, $at ?? now()->subDays(2));

        return $order->fresh();
    }

    protected function product(array $attrs = []): Product
    {
        $n = ++$this->seq;

        return Product::create(array_merge([
            'name' => 'Piece '.$n, 'slug' => 'piece-'.$n, 'price' => 1000,
            'manage_stock' => true, 'stock_quantity' => 5, 'status' => 'published',
        ], $attrs));
    }

    protected function ship(Order $order): void
    {
        Shipment::create(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => 'C'.(++$this->seq), 'cod_amount' => $order->total, 'status' => 'pending']);
    }

    protected function visit(string $event, string $visitor, ?int $productId = null, ?Carbon $at = null): void
    {
        DB::table('visits')->insert([
            'visitor_token' => $visitor, 'event' => $event, 'path' => '/', 'product_id' => $productId,
            'created_at' => $at ?? now()->subDays(1),
        ]);
    }

    // ── Ad spend & real return ──────────────────────────────────────────────

    public function test_ad_returns_sets_spend_against_placed_delivered_and_refused_orders(): void
    {
        AdSpendDay::create(['date' => '2026-12-14', 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel', 'campaign_name' => 'Sales', 'spend' => 600, 'impressions' => 10000, 'link_clicks' => 200, 'meta_purchases' => 5, 'meta_value' => 6000]);
        AdSpendDay::create(['date' => '2026-12-15', 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel', 'campaign_name' => 'Sales', 'spend' => 400, 'impressions' => 8000, 'link_clicks' => 100, 'meta_purchases' => 2, 'meta_value' => 2500]);
        AdSpendDay::create(['date' => '2026-12-15', 'ad_id' => '120200000000000002', 'ad_name' => 'Ring carousel', 'campaign_name' => 'Sales', 'spend' => 700]);
        // Outside the window: not counted.
        AdSpendDay::create(['date' => '2026-10-01', 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel', 'spend' => 9999]);

        $ad = '120200000000000001';
        $this->order(['source_content' => $ad, 'status' => 'delivered', 'total' => 1500], [['subtotal' => 1500, 'cost_price' => 500]]);
        $this->order(['source_content' => $ad, 'status' => 'delivered', 'total' => 1500], [['subtotal' => 1500, 'cost_price' => 500]]);
        $this->order(['source_content' => $ad, 'status' => 'returned', 'total' => 1200]);
        $this->order(['source_content' => $ad, 'status' => 'processing', 'total' => 1000]);
        // Matched by the ad's name rather than its id.
        $this->order(['source_content' => 'ring carousel', 'status' => 'delivered', 'total' => 2000]);
        // A tag that names no ad.
        $this->order(['source_content' => 'eid-sale', 'status' => 'delivered']);

        $out = $this->growth()->adReturns($this->range());
        $rows = collect($out['rows'])->keyBy('ad_id');

        $pearl = $rows[$ad];
        $this->assertSame('Pearl reel', $pearl['name']);
        // Spend carries the 15% VAT Meta bills on top (owner, 2026-12-17).
        $this->assertSame(1150.0, $pearl['spend']);
        $this->assertSame(1000.0, $pearl['meta_spend']);
        $this->assertSame(4, $pearl['orders']);
        $this->assertSame(2, $pearl['delivered']);
        $this->assertSame(1, $pearl['refused']);
        $this->assertSame(1, $pearl['open']);
        $this->assertSame(7, $pearl['meta_purchases']);
        $this->assertEquals(2.61, $pearl['roas_delivered']);   // 3,000 delivered ÷ 1,150
        $this->assertEquals(288, $pearl['cost_per_order']);
        $this->assertEquals(575, $pearl['cost_per_delivered']);
        // 2 × (1,500 − 500) gross profit, less 1,150 of ads with VAT.
        $this->assertEquals(850.0, $pearl['profit_after_ads']);

        // Meta's count is the number of orders the ad brought (owner,
        // 2026-12-22) — 7, not the 4 that carry its tag — worth ৳8,500.
        $this->assertSame(7, $pearl['purchases']);
        $this->assertSame(8500.0, $pearl['value']);
        $this->assertEquals(164, $pearl['cost_per_purchase']);      // 1,150 ÷ 7
        $this->assertEquals(7.39, $pearl['meta_roas']);             // 8,500 ÷ 1,150
        // After cancellations: of the shop's 6 orders 4 are delivered, 1 came
        // back and 1 is on its way at the 80% delivery rate → 80% kept. The
        // ad has only 4 orders of its own, so it borrows the shop's share.
        $this->assertSame('borrowed', $pearl['kept_basis']);
        $this->assertEquals(80.0, $pearl['kept_pct']);
        $this->assertEquals(5.6, $pearl['net_purchases']);
        $this->assertEquals(205, $pearl['net_cpp']);                // 1,150 ÷ 5.6
        // By value: (6,000 delivered + 1,000 × 80%) ÷ 8,200 ordered = 82.9%.
        $this->assertEquals(6.13, $pearl['net_roas']);

        $this->assertSame(1, $rows['120200000000000002']['orders']);
        $this->assertSame(0, $rows['120200000000000002']['purchases']);
        $this->assertNull($rows['120200000000000002']['meta_roas']);
        $this->assertSame(7, $out['totals']['purchases']);
        $this->assertEquals(279, $out['totals']['cost_per_purchase']);
        $this->assertEquals(4.35, $out['totals']['meta_roas']);
        $this->assertEquals(5.6, $out['totals']['net_purchases']);
        $this->assertEquals(349, $out['totals']['net_cpp']);
        $this->assertEquals(3.61, $out['totals']['net_roas']);
        $this->assertEquals(80.0, $out['kept']['kept_pct']);
        $this->assertSame(6, $out['kept']['orders']);
        $this->assertSame(1, $out['unmatched_orders']);
        $this->assertSame(1955.0, $out['totals']['spend']);
        $this->assertSame(1700.0, $out['totals']['meta_spend']);
        $this->assertTrue($out['has_spend']);
    }

    public function test_an_ad_with_enough_orders_of_its_own_is_netted_by_its_own_cancellations(): void
    {
        $ad = '120200000000000009';
        AdSpendDay::create(['date' => now()->subDays(2)->toDateString(), 'ad_id' => $ad, 'ad_name' => 'Refused a lot', 'spend' => 1000, 'meta_purchases' => 10, 'meta_value' => 12000]);
        foreach (['delivered', 'delivered', 'cancelled', 'returned', 'partially_delivered'] as $status) {
            $this->order(['source_content' => $ad, 'status' => $status, 'total' => 1200]);
        }
        // The rest of the shop keeps everything.
        foreach (range(1, 5) as $i) {
            $this->order(['status' => 'delivered', 'total' => 1200]);
        }

        $out = $this->growth()->adReturns($this->range());
        $row = $out['rows'][0];

        // 2 of its own 5 orders were kept: Meta's 10 purchases become 4.
        $this->assertSame('own', $row['kept_basis']);
        $this->assertEquals(40.0, $row['kept_pct']);
        $this->assertEquals(4.0, $row['net_purchases']);
        $this->assertEquals(115, $row['cost_per_purchase']);
        $this->assertEquals(288, $row['net_cpp']);                    // 1,150 ÷ 4
        $this->assertEquals(10.43, $row['meta_roas']);
        $this->assertEquals(4.17, $row['net_roas']);                  // 4,800 ÷ 1,150
        // The account as a whole keeps 7 of 10.
        $this->assertEquals(70.0, $out['kept']['kept_pct']);
        $this->assertEquals(7.0, $out['totals']['net_purchases']);
    }

    public function test_ad_returns_says_when_no_spend_has_been_synced(): void
    {
        $out = $this->growth()->adReturns($this->range());

        $this->assertFalse($out['has_spend']);
        $this->assertSame([], $out['rows']);
    }

    public function test_the_spend_sync_reads_meta_insights_into_daily_rows(): void
    {
        app(MetaSettings::class)->setToken('test-token');
        app(MetaSettings::class)->update(['ad_spend_accounts' => '2028816364558792']);

        Http::fake([
            '*/act_2028816364558792/insights*' => Http::response(['data' => [
                [
                    'date_start' => '2026-12-16', 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel',
                    'adset_id' => '5', 'adset_name' => 'BD women', 'campaign_id' => '120251654720940682', 'campaign_name' => 'Sales_21-oct-26',
                    'spend' => '812.47', 'impressions' => '15320', 'inline_link_clicks' => '211', 'account_currency' => 'BDT',
                    'actions' => [['action_type' => 'link_click', 'value' => '211'], ['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '4']],
                    'action_values' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '5960.00'], ['action_type' => 'omni_add_to_cart', 'value' => '99999']],
                ],
            ], 'paging' => ['cursors' => ['after' => 'x']]]),
        ]);

        $this->artisan('meta:sync-ad-spend', ['--days' => 3])->assertSuccessful();

        $row = AdSpendDay::firstOrFail();
        $this->assertSame('120200000000000001', $row->ad_id);
        $this->assertSame('120251654720940682', $row->campaign_id);
        $this->assertSame('812.47', (string) $row->spend);
        $this->assertSame(4, $row->meta_purchases);
        // What those purchases were worth, for the dashboard's return.
        $this->assertSame('5960.00', (string) $row->meta_value);
        $this->assertSame(211, $row->link_clicks);
        $this->assertTrue(MetaAdSpendSync::lastState()['ok']);

        // Read-only: only GETs went to Meta.
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'time_increment=1'));
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_days_synced_before_the_purchase_value_was_kept_are_read_again_once(): void
    {
        app(MetaSettings::class)->setToken('test-token');
        app(MetaSettings::class)->update(['ad_spend_accounts' => '2028816364558792']);
        $tz = DateRange::timezone();
        $old = Carbon::now($tz)->subDays(40)->toDateString();
        $today = Carbon::now($tz)->toDateString();
        // Written as the database keeps it (a plain date), as on production.
        DB::table('ad_spend_days')->insert(['date' => $old, 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel', 'spend' => 500, 'meta_purchases' => 3, 'created_at' => now(), 'updated_at' => now()]);

        Http::fake(['*/act_2028816364558792/insights*' => Http::response(['data' => [[
            'date_start' => $old, 'ad_id' => '120200000000000001', 'ad_name' => 'Pearl reel', 'spend' => '500', 'impressions' => '9000',
            'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '3']],
            'action_values' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '4200']],
        ]]])]);

        // Even the quarter-hourly today-only run reaches back to the oldest
        // day that has no value yet…
        $this->artisan('meta:sync-ad-spend', ['--days' => 1])->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), '"since":"'.$old.'"'));
        $this->assertSame('4200.00', (string) AdSpendDay::firstOrFail()->meta_value);
        $this->assertEquals(4200.0, $this->growth()->adReturns(DateRange::preset('all'))['totals']['value']);

        // …and only once: the next run reads today alone.
        Http::fake(['*/act_2028816364558792/insights*' => Http::response(['data' => []])]);
        $this->artisan('meta:sync-ad-spend', ['--days' => 1])->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), '"since":"'.$today.'"'));
    }

    public function test_the_spend_sync_reads_every_ad_account_not_just_the_first_one_login_stored(): void
    {
        // 2026-12-17 on production: login stored act_2104… first, but the ads
        // ran on act_2028…, so reading only the first account found nothing.
        app(MetaSettings::class)->setToken('test-token');
        $tokens = app(MetaTokenManager::class);
        $tokens->putAsset('ad_account', 'act_2104210767015144', 'Old account');
        $tokens->putAsset('ad_account', 'act_2028816364558792', 'NoyChoy ads');
        $this->order(['source_content' => '120251715826060682']);

        Http::fake([
            '*/me/adaccounts*' => Http::response(['data' => [['id' => 'act_2104210767015144', 'account_status' => 1], ['id' => 'act_2028816364558792', 'account_status' => 1]]]),
            '*/act_2104210767015144/insights*' => Http::response(['data' => []]),
            '*/act_2028816364558792/insights*' => Http::response(['data' => [
                ['date_start' => '2026-12-17', 'ad_id' => '120251715826060682', 'ad_name' => 'Turquoise reel', 'spend' => '450.10', 'impressions' => '9000', 'inline_link_clicks' => '120'],
            ]]),
        ]);

        $this->artisan('meta:sync-ad-spend', ['--days' => 1])
            ->expectsOutputToContain('act_2028816364558792: 1 rows')
            ->assertSuccessful();

        $this->assertSame(['120251715826060682'], AdSpendDay::pluck('ad_id')->all());
        // An empty table backfills even when a short run was asked for.
        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), '"since":"2026-08-20"'));
    }

    public function test_the_account_the_first_version_saved_by_itself_is_ignored(): void
    {
        app(MetaSettings::class)->setToken('test-token');
        app(MetaSettings::class)->update(['ad_account_id' => 'act_2104210767015144']);
        $this->order(['source_content' => '7']);

        Http::fake([
            '*/me/adaccounts*' => Http::response(['data' => [['id' => 'act_2104210767015144'], ['id' => 'act_2028816364558792']]]),
            '*/act_2104210767015144/insights*' => Http::response(['data' => []]),
            '*/act_2028816364558792/insights*' => Http::response(['data' => [['date_start' => '2026-12-17', 'ad_id' => '7', 'spend' => '5']]]),
        ]);

        $this->artisan('meta:sync-ad-spend')->assertSuccessful();

        $this->assertSame(['act_2104210767015144', 'act_2028816364558792'], app(MetaAdSpendSync::class)->adAccountIds());
        $this->assertSame(1, AdSpendDay::count());
    }

    public function test_another_business_ad_account_is_not_counted_as_this_stores_spend(): void
    {
        // The token also sees the owner's other shops (Meridian Eclat, Navira).
        app(MetaSettings::class)->setToken('test-token');
        $this->order(['source_content' => '120251715826060682']);

        $day = 1;
        Http::fake(function ($request) use (&$day) {
            $url = $request->url();
            if (str_contains($url, 'me/adaccounts')) {
                return Http::response(['data' => [['id' => 'act_2028816364558792'], ['id' => 'act_1796645194695131']]]);
            }
            if (str_contains($url, 'act_1796645194695131/insights')) {
                return Http::response(['data' => [['date_start' => '2026-12-17', 'ad_id' => '555', 'ad_name' => 'US sale', 'spend' => '80', 'account_currency' => 'USD']]]);
            }

            // Day 2: a new ad that has brought no order yet.
            return Http::response(['data' => [$day === 1
                ? ['date_start' => '2026-12-17', 'ad_id' => '120251715826060682', 'ad_name' => 'Turquoise reel', 'spend' => '450']
                : ['date_start' => '2026-12-17', 'ad_id' => '999', 'ad_name' => 'New ad', 'spend' => '20']]]);
        });

        $this->artisan('meta:sync-ad-spend')
            ->expectsOutputToContain('act_1796645194695131: skipped')
            ->assertSuccessful();
        $this->assertSame(['120251715826060682'], AdSpendDay::pluck('ad_id')->all());

        // Once proven, an account stays this store's on a day without orders.
        $day = 2;
        $this->artisan('meta:sync-ad-spend', ['--days' => 1])->assertSuccessful();
        $this->assertEqualsCanonicalizing(['120251715826060682', '999'], AdSpendDay::pluck('ad_id')->all());
    }

    public function test_the_owners_own_account_list_is_trusted_without_an_order(): void
    {
        app(MetaSettings::class)->setToken('test-token');
        app(MetaSettings::class)->update(['ad_spend_accounts' => '2028816364558792']);

        Http::fake(['*/act_2028816364558792/insights*' => Http::response(['data' => [['date_start' => '2026-12-17', 'ad_id' => '1', 'spend' => '5']]])]);

        $this->artisan('meta:sync-ad-spend')->assertSuccessful();
        $this->assertSame(1, AdSpendDay::count());
    }

    public function test_one_unreadable_account_does_not_fail_the_sync(): void
    {
        app(MetaSettings::class)->setToken('test-token');
        $tokens = app(MetaTokenManager::class);
        $tokens->putAsset('ad_account', 'act_1', 'Client account');
        $tokens->putAsset('ad_account', 'act_2', 'Ours');
        $this->order(['source_content' => '9']);

        Http::fake([
            '*/me/adaccounts*' => Http::response(['data' => []]),
            '*/act_1/insights*' => Http::response(['error' => ['message' => 'Permissions error', 'code' => 200]], 403),
            '*/act_2/insights*' => Http::response(['data' => [['date_start' => '2026-12-17', 'ad_id' => '9', 'spend' => '10']]]),
        ]);

        $this->artisan('meta:sync-ad-spend')->assertSuccessful();

        $this->assertSame(1, AdSpendDay::count());
        $state = MetaAdSpendSync::lastState();
        $this->assertTrue($state['ok']);
        $this->assertArrayHasKey('act_1', $state['errors']);
    }

    public function test_the_spend_sync_fails_quietly_without_a_token(): void
    {
        $this->artisan('meta:sync-ad-spend')->assertSuccessful();

        $this->assertSame(0, AdSpendDay::count());
        $this->assertFalse(MetaAdSpendSync::lastState()['ok']);
    }

    // ── What gets refused ───────────────────────────────────────────────────

    public function test_refusals_split_cancelled_from_came_back_and_rank_pieces(): void
    {
        $bad = $this->product(['name' => 'Big necklace']);
        $good = $this->product(['name' => 'Small studs']);

        foreach (range(1, 3) as $i) {
            $this->order(['status' => 'delivered', 'total' => 900], [['product_id' => $good->id]]);
        }
        $this->order(['status' => 'delivered', 'total' => 3200], [['product_id' => $good->id]]);
        $this->order(['status' => 'delivered', 'total' => 3200], [['product_id' => $bad->id]]);
        $this->order(['status' => 'delivered', 'total' => 3200], [['product_id' => $bad->id]]);
        $back = $this->order(['status' => 'returned', 'total' => 3500], [['product_id' => $bad->id]]);
        $this->ship($back);
        $back2 = $this->order(['status' => 'cancelled', 'total' => 3500], [['product_id' => $bad->id]]);
        $this->ship($back2);
        Shipment::where('order_id', $back2->id)->update(['status' => 'partial_delivered']);
        // Booked and called off: the courier never reported it back.
        $this->ship($this->order(['status' => 'cancelled', 'total' => 3100], [['product_id' => $bad->id]]));
        $this->order(['status' => 'processing'], [['product_id' => $bad->id]]);                  // not settled

        $out = $this->growth()->refusals($this->range());

        $this->assertSame(9, $out['shop']['resolved']);
        $this->assertSame(2, $out['shop']['came_back']);
        $this->assertSame(1, $out['shop']['cancelled']);
        // The Returns list counts the same way.
        $list = $this->growth()->productReturns($this->range())['shop'];
        $this->assertSame([2, 1, 6], [$list['came_back'], $list['cancelled'], $list['delivered']]);

        $first = $out['products'][0];
        $this->assertSame('Big necklace', $first['name']);
        $this->assertEquals(60.0, $first['refused_pct']);   // 3 of 5

        $bands = collect($out['bands'])->keyBy('label');
        $this->assertSame(3, $bands['Under ৳1,000']['resolved']);
        $this->assertEquals(50.0, $bands['৳3,000 and up']['refused_pct']);   // 3 of 6
    }

    // ── Product page conversion ─────────────────────────────────────────────

    public function test_product_conversion_flags_pages_with_traffic_but_few_orders(): void
    {
        $seen = $this->product(['name' => 'Looked at a lot']);
        $sells = $this->product(['name' => 'Sells well']);

        foreach (range(1, 40) as $i) {
            $this->visit('product', 'v'.$i, $seen->id);
        }
        $this->visit('cart_add', 'v1', $seen->id);
        foreach (range(1, 20) as $i) {
            $this->visit('product', 'w'.$i, $sells->id);
        }
        foreach (range(1, 6) as $i) {
            $this->visit('cart_add', 'w'.$i, $sells->id);
            $this->order(['status' => 'confirmed'], [['product_id' => $sells->id]]);
        }

        $out = $this->growth()->productConversion($this->range());
        $rows = collect($out['rows'])->keyBy('name');

        $this->assertSame(40, $rows['Looked at a lot']['viewers']);
        $this->assertSame(0, $rows['Looked at a lot']['orders']);
        $this->assertTrue($rows['Looked at a lot']['leak']);
        $this->assertEquals(30.0, $rows['Sells well']['view_to_order']);
        $this->assertFalse($rows['Sells well']['leak']);
    }

    // ── Bought together ─────────────────────────────────────────────────────

    public function test_bought_together_counts_pairs_in_real_orders(): void
    {
        $a = $this->product(['name' => 'Pearl drops']);
        $b = $this->product(['name' => 'Pearl necklace']);
        $c = $this->product(['name' => 'Ring']);

        $this->order(['status' => 'delivered'], [['product_id' => $a->id], ['product_id' => $b->id]]);
        $this->order(['status' => 'confirmed'], [['product_id' => $a->id], ['product_id' => $b->id], ['product_id' => $c->id]]);
        $this->order(['status' => 'cancelled'], [['product_id' => $a->id], ['product_id' => $c->id]]);   // not a sale
        $this->order(['status' => 'delivered'], [['product_id' => $a->id]]);

        $out = $this->growth()->boughtTogether();

        $this->assertCount(1, $out['pairs']);
        $pair = $out['pairs'][0];
        $this->assertSame(['Pearl drops', 'Pearl necklace'], [$pair['a']['name'], $pair['b']['name']]);
        $this->assertSame(2, $pair['orders']);
        $this->assertEquals(100.0, $pair['attach_pct']);   // every necklace order had the drops
        $this->assertSame(3, $out['orders']);
    }

    // ── Do customers come back? ─────────────────────────────────────────────

    public function test_cohorts_measure_repeat_buying_by_month_and_first_source(): void
    {
        $first = Carbon::parse('2026-08-10 08:00', 'UTC');
        foreach (range(1, 6) as $i) {
            $phone = '0191000000'.$i;
            $this->order(['customer_phone' => $phone, 'status' => 'delivered', 'source_channel' => $i <= 3 ? 'facebook_ads' : 'instagram'], [], $first);
            if ($i <= 2) {
                $this->order(['customer_phone' => $phone, 'status' => 'delivered'], [], $first->copy()->addDays(20));
            }
            if ($i === 3) {
                // Came back, but cancelled: not a second purchase.
                $this->order(['customer_phone' => $phone, 'status' => 'cancelled'], [], $first->copy()->addDays(10));
            }
        }

        $out = $this->growth()->cohorts();

        $aug = collect($out['months'])->firstWhere('month', 'Aug 2026');
        $this->assertSame(6, $aug['buyers']);
        $this->assertEquals(33.3, $aug['back_30']);   // 2 of 6
        $this->assertEquals(33.3, $aug['back_90']);

        // Channel groups of 3 are under the 5 needed to print a rate.
        $fb = collect($out['channels'])->firstWhere('channel', 'facebook_ads');
        $this->assertSame(3, $fb['buyers']);
        $this->assertNull($fb['back_90']);
    }

    // ── Where checkout loses people ─────────────────────────────────────────

    public function test_checkout_dropoff_walks_cart_to_delivered(): void
    {
        foreach (range(1, 20) as $i) {
            $this->visit('cart_add', 'c'.$i);
        }
        foreach (range(1, 12) as $i) {
            $this->visit('checkout_start', 'c'.$i);
        }
        // Six leads typed a phone, four of them an address; two orders came
        // straight through without a lead, one more after a lead.
        foreach (range(1, 6) as $i) {
            $lead = AbandonedCart::create(['phone' => '0181000000'.$i, 'subtotal' => 1000, 'item_count' => 1, 'last_step' => 'checkout',
                'items' => [], 'address' => $i <= 4 ? 'Mirpur 10' : null]);
            $this->at($lead, now()->subDay());
        }
        $this->order(['status' => 'delivered']);
        $this->order(['status' => 'processing']);
        // The same shopper again: a second lead on another visit, then the
        // order. Still one person at each step.
        $again = AbandonedCart::create(['phone' => '+8801810000001', 'subtotal' => 1000, 'item_count' => 1, 'last_step' => 'checkout', 'items' => [], 'address' => 'Mirpur 10']);
        $this->at($again, now()->subDay());
        $this->order(['status' => 'processing', 'customer_phone' => '01810000001', 'abandoned_cart_id' => AbandonedCart::first()->id]);
        // And a second order from that number: still one person who ordered.
        $this->order(['status' => 'processing', 'customer_phone' => '+8801810000001']);
        // Typed in by staff, or taken by the chat assistant: not a website checkout.
        $this->order(['status' => 'delivered', 'source_channel' => 'admin']);
        $this->order(['status' => 'delivered', 'source' => 'chat']);

        $out = $this->growth()->checkoutDropoff($this->range());
        $steps = collect($out['steps'])->keyBy('key');

        $this->assertSame(20, $steps['carted']['n']);
        $this->assertSame(12, $steps['checkout']['n']);
        $this->assertSame(8, $steps['phone']['n']);
        $this->assertSame(6, $steps['address']['n']);
        $this->assertSame(3, $steps['placed']['n']);
        $this->assertSame(1, $steps['delivered']['n']);
        $this->assertEquals(60, $steps['checkout']['kept']);
        $this->assertSame('Typed an address → Placed the order', $out['biggest_drop']);
    }

    // ── Orders by area ──────────────────────────────────────────────────────

    public function test_places_are_read_from_the_address_text(): void
    {
        $this->assertSame('Mirpur', BdPlaces::locate('House 12, Road 3, Mirpur-10, Dhaka', true)['place']);
        $this->assertSame('Gazipur', BdPlaces::locate('Tongi, Station road', false)['place']);
        $this->assertSame('Chattogram', BdPlaces::locate('Agrabad, Chittagong', false)['place']);
        $this->assertSame('Sylhet', BdPlaces::locate('জিন্দাবাজার, সিলেট', false)['place']);
        $this->assertSame('Dhanmondi', BdPlaces::locate('ধানমন্ডি ২৭', null)['place']);
        $this->assertSame(BdPlaces::DHAKA_UNNAMED, BdPlaces::locate('House 4, Road 2', true)['place']);
        $this->assertSame(BdPlaces::OUTSIDE_UNNAMED, BdPlaces::locate('Village bazar', false)['place']);
        $this->assertSame(BdPlaces::UNKNOWN, BdPlaces::locate('', null)['place']);
        // "Mirpur" must not fire inside another word.
        $this->assertNotSame('Mirpur', BdPlaces::locate('Mirpurganj road', false)['place']);
    }

    public function test_areas_group_orders_and_refusals_by_place(): void
    {
        foreach (range(1, 4) as $i) {
            $this->order(['shipping_address' => 'Mirpur 2', 'is_inside_dhaka' => true, 'status' => 'delivered']);
        }
        $this->order(['shipping_address' => 'Mirpur 2', 'is_inside_dhaka' => true, 'status' => 'returned']);
        $this->order(['shipping_address' => 'Sylhet sadar', 'is_inside_dhaka' => false, 'status' => 'cancelled']);

        $out = $this->growth()->areas($this->range());
        $rows = collect($out['rows'])->keyBy('place');

        $this->assertSame(5, $rows['Mirpur']['orders']);
        $this->assertEquals(20.0, $rows['Mirpur']['refused_pct']);
        $this->assertSame(1, $rows['Sylhet']['orders']);
        $this->assertNull($rows['Sylhet']['refused_pct']);
        $this->assertSame(5, $out['regions']['dhaka']['orders']);
        $this->assertSame(1, $out['regions']['outside']['orders']);
        $this->assertEquals(100.0, $out['placed_pct']);
    }

    // ── On the dashboard ────────────────────────────────────────────────────

    public function test_every_growth_block_is_registered_and_renders_for_an_admin(): void
    {
        foreach (['ad_returns', 'refusals', 'product_conversion', 'bought_together', 'cohorts', 'checkout_dropoff', 'areas'] as $key) {
            $this->assertNotNull(DashboardBlocks::find($key), $key);
            $this->assertFileExists(resource_path("views/admin/dashboard/blocks/{$key}.blade.php"));
        }

        Http::fake();
        $p = $this->product();
        $this->order(['status' => 'delivered', 'shipping_address' => 'Uttara', 'is_inside_dhaka' => true, 'source_content' => '1'], [['product_id' => $p->id]]);
        AdSpendDay::create(['date' => now()->toDateString(), 'ad_id' => '1', 'ad_name' => 'Test ad', 'spend' => 300]);

        $admin = User::create(['name' => 'Admin', 'email' => 'growth@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);
        $html = $this->actingAs($admin)->get('/admin?period=30d')->assertOk()->getContent();

        foreach (['Ad spend &amp; real return', 'What gets refused', 'Product page conversion', 'Bought together', 'Do customers come back?', 'Where checkout loses people', 'Orders by area'] as $title) {
            $this->assertStringContainsString($title, $html, $title);
        }
        $this->assertStringContainsString('Test ad', $html);
        // Meta's count, with its after-cancellations twin beside it.
        $this->assertStringContainsString('Cost per purchase', $html);
        $this->assertStringContainsString('after cancellations', $html);
        $this->assertStringNotContainsString('Meta says', $html);
        $this->assertStringContainsString('Uttara', $html);
    }

    public function test_ad_spend_stays_with_those_who_may_see_expenses(): void
    {
        Http::fake();
        AdSpendDay::create(['date' => now()->toDateString(), 'ad_id' => '1', 'ad_name' => 'Secret ad', 'spend' => 300]);
        $staff = User::create(['name' => 'Staff', 'email' => 'staff-growth@b.test', 'password' => bcrypt('x'), 'role' => 'staff']);

        if ($staff->canAccess('expenses') || ! $staff->canAccess('dashboard')) {
            $this->markTestSkipped('No role here that sees the dashboard but not expenses.');
        }

        $html = $this->actingAs($staff)->get('/admin?period=30d')->assertOk()->getContent();
        $this->assertStringNotContainsString('Secret ad', $html);
    }
}
