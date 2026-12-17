<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\AdSpendDay;
use App\Models\Expense;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GrowthInsights;
use App\Services\Meta\MetaAdExpenses;
use App\Support\AdVat;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Owner, 2026-12-17:
 *  - "add 15% vat with the ad spent to calculate the profit"
 *  - "Add the meta expense daily in the expense tracker with 15% vat … do this
 *    for last 14 days if not done yet"
 *  - "Add option so I can check courier history for abandoned carts"
 *  - "I need to be able to share the PO directly as an PDF attachment"
 *  - Meta said 7 purchases where the store said 4: the gap is orders that came
 *    in without an ad tag, plus ad orders deleted after Meta was told.
 */
class AdVatExpensesAndLeadCourierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-17 08:00:00', 'UTC'));   // 2 pm in Dhaka
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'owner@vat.test'], ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    protected function spend(string $date, float $amount, string $ad = '401'): void
    {
        AdSpendDay::create(['date' => $date, 'ad_id' => $ad, 'ad_name' => 'Ad '.$ad, 'spend' => $amount]);
    }

    // ── VAT on ad spend ────────────────────────────────────────────────────

    public function test_vat_defaults_to_fifteen_percent_and_can_be_changed(): void
    {
        $this->assertSame(15.0, AdVat::rate());
        $this->assertSame(1150.0, AdVat::gross(1000));

        Setting::put('ads_vat_rate', 7.5);
        Setting::flushMemo();
        $this->assertSame(1075.0, AdVat::gross(1000));
    }

    public function test_the_ad_report_explains_why_meta_counts_more(): void
    {
        $this->spend('2026-12-16', 1000);
        $base = ['customer_name' => 'B', 'shipping_address' => 'H', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0,
            'total' => 1000, 'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'processing', 'source' => 'web'];
        Order::create($base + ['order_number' => '9001', 'customer_phone' => '01710000001', 'source_content' => '401']);
        // Came back later with no tag: Meta still credits the ad.
        Order::create($base + ['order_number' => '9002', 'customer_phone' => '01710000002', 'source_channel' => 'direct']);
        // Typed in by staff: nothing Meta could claim.
        Order::create($base + ['order_number' => '9003', 'customer_phone' => '01710000003', 'source_channel' => 'admin']);
        // An ad order deleted here after Meta had its Purchase.
        Order::create($base + ['order_number' => '9004', 'customer_phone' => '01710000004', 'source_content' => '401'])->delete();

        $r = app(GrowthInsights::class)->adReport(DateRange::preset('7d'));

        $this->assertSame(1, $r['totals']['orders']);
        $this->assertSame(1150.0, $r['totals']['spend']);
        $this->assertSame(1000.0, $r['totals']['meta_spend']);
        $this->assertSame(1, $r['untagged_orders']);
        $this->assertSame(1, $r['deleted_ad_orders']);
    }

    // ── Meta spend into Expenses ───────────────────────────────────────────

    public function test_each_days_spend_is_logged_with_vat_once_and_kept_current(): void
    {
        $this->spend('2026-12-15', 2897.81);
        $this->spend('2026-12-16', 3000);
        $this->spend('2026-12-16', 515.94, '402');
        $this->spend('2026-12-17', 400);

        $out = app(MetaAdExpenses::class)->sync(3);
        $this->assertSame(3, $out['written']);

        $day = Expense::where('auto_key', 'meta_ads:2026-12-16')->sole();
        $this->assertSame('Facebook / Instagram ads', $day->category);
        $this->assertSame('2026-12-16', $day->spent_on->toDateString());
        $this->assertEquals(3515.94, (float) $day->amount);
        $this->assertEquals(15, (float) $day->vat_rate);
        $this->assertEquals(527.39, (float) $day->vat_amount);
        $this->assertSame('Meta', $day->paid_to);
        $this->assertTrue($day->isAuto());
        $this->assertStringContainsString('still running', Expense::where('auto_key', 'meta_ads:2026-12-17')->sole()->description);

        // Meta revises the day: the same row follows, no second one.
        AdSpendDay::where('ad_id', '401')->whereDate('date', '2026-12-16')->update(['spend' => 3100]);
        app(MetaAdExpenses::class)->sync(3);
        $this->assertSame(3, Expense::count());
        $this->assertEquals(3615.94, (float) Expense::where('auto_key', 'meta_ads:2026-12-16')->value('amount'));
    }

    public function test_a_day_already_logged_by_hand_is_left_alone(): void
    {
        $this->spend('2026-12-16', 3000);
        $this->spend('2026-12-17', 400);
        app(MetaAdExpenses::class)->sync(2);

        Expense::create(['spent_on' => '2026-12-16', 'category' => 'Facebook / Instagram ads', 'amount' => 3000, 'vat_rate' => 15, 'vat_amount' => 450]);

        $out = app(MetaAdExpenses::class)->sync(2);
        $this->assertSame(['2026-12-16'], $out['manual']);
        $this->assertSame(0, Expense::where('auto_key', 'meta_ads:2026-12-16')->count(), 'the day is not counted twice');
        $this->assertSame(2, Expense::count());
    }

    public function test_editing_an_automatic_row_makes_it_the_owners(): void
    {
        $this->spend('2026-12-16', 3000);
        app(MetaAdExpenses::class)->sync(2);
        $row = Expense::where('auto_key', 'meta_ads:2026-12-16')->sole();

        $this->actingAs($this->admin())->put(route('admin.expenses.update', $row), [
            'spent_on' => '2026-12-16', 'category' => 'Facebook / Instagram ads', 'amount' => 2950, 'vat_rate' => 15,
        ])->assertRedirect();

        $this->assertNull($row->refresh()->auto_key);
        app(MetaAdExpenses::class)->sync(2);
        $this->assertEquals(2950, (float) Expense::sole()->amount);
    }

    public function test_the_backfill_command_and_the_expenses_page(): void
    {
        foreach (range(0, 15) as $i) {
            $this->spend(now('Asia/Dhaka')->subDays($i)->toDateString(), 1000);
        }

        $this->artisan('expenses:sync-meta-ads', ['--days' => 14])->assertSuccessful();
        $this->assertSame(14, Expense::count());
        $this->assertEquals(14 * 1150, (float) Expense::query()->sum(\DB::raw(Expense::TOTAL_SQL)));

        $this->actingAs($this->admin())->get(route('admin.expenses.index'))->assertOk()->assertSee('auto · Meta');
    }

    // ── Courier history on abandoned carts ─────────────────────────────────

    protected function bdCourier(): void
    {
        Setting::put('integrations', ['bdcourier_enabled' => true, 'bdcourier_api_key' => 'k', 'bdcourier_base_url' => 'https://api.bdcourier.com']);
        Http::fake(['api.bdcourier.com/*' => Http::response(['status' => 'success', 'data' => [
            'summary' => ['total_parcel' => 140, 'success_parcel' => 126, 'cancelled_parcel' => 14, 'success_ratio' => 90],
        ], 'reports' => []])]);
    }

    protected function lead(string $phone = '01712345678'): AbandonedCart
    {
        return AbandonedCart::create([
            'session_id' => 'sess-'.uniqid(), 'phone' => $phone, 'name' => 'Rima',
            'items' => [['product_id' => null, 'variant_id' => null, 'name' => 'Ring', 'qty' => 1, 'price' => 1500]],
            'subtotal' => 1500, 'item_count' => 1, 'last_step' => 'checkout',
        ]);
    }

    public function test_a_lead_can_be_checked_and_shows_its_courier_history(): void
    {
        $this->bdCourier();
        $lead = $this->lead();

        $this->actingAs($this->admin())->get(route('admin.abandoned.show', $lead))
            ->assertOk()->assertSee('Courier history')->assertSee('Check courier history');
        Http::assertNothingSent();

        $this->actingAs($this->admin())->from(route('admin.abandoned.show', $lead))
            ->post(route('admin.abandoned.courier-check', $lead))
            ->assertRedirect(route('admin.abandoned.show', $lead))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Rima: 140 parcels'));
        Http::assertSent(fn (HttpRequest $r) => $r['phone'] === '01712345678');

        $this->actingAs($this->admin())->get(route('admin.abandoned.show', $lead))->assertOk()->assertSee('Refresh courier history');
        $this->actingAs($this->admin())->get(route('admin.abandoned.index'))->assertOk()->assertSee('140 parcels');
    }

    public function test_selected_leads_can_be_checked_in_bulk(): void
    {
        $this->bdCourier();
        $a = $this->lead('01712345678');
        $b = $this->lead('01812345678');

        $this->actingAs($this->admin())->from(route('admin.abandoned.index'))
            ->post(route('admin.abandoned.bulk'), ['bulk_action' => 'courier', 'ids' => [$a->id, $b->id]])
            ->assertRedirect(route('admin.abandoned.index'))
            ->assertSessionHas('success', 'Courier history: 2 number(s) checked.');

        $this->assertDatabaseCount('courier_checks', 2);
    }

    // ── Purchase order as a PDF to share ──────────────────────────────────

    public function test_the_purchase_order_page_offers_to_share_the_pdf(): void
    {
        $po = PurchaseOrder::create(['supplier_id' => Supplier::create(['name' => 'Yiwu'])->id, 'status' => 'ordered', 'currency' => 'USD']);

        $this->actingAs($this->admin())->get(route('admin.purchase-orders.show', $po))
            ->assertOk()
            ->assertSee('Share PDF')
            ->assertSee(route('admin.purchase-orders.pdf', $po), false)
            ->assertSee($po->po_number.'.pdf', false);
    }
}
