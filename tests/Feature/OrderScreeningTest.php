<?php

namespace Tests\Feature;

use App\Jobs\RecheckHeldOrder;
use App\Jobs\SendOrderPlacedEffects;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Support\OrderScreening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Fake orders (owner, 2026-12-14): every checkout asks BDCourier about the
 * number first. More than 70 parcels and 80%+ accepted → an order at once.
 * Anything else → held: the customer sees her order as usual, the back office
 * sees nothing but an approval queue, and no message or Meta event goes out
 * until an administrator approves it.
 */
class OrderScreeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put('integrations', [
            'bdcourier_enabled' => true,
            'bdcourier_api_key' => 'test-key',
            'bdcourier_base_url' => 'https://api.bdcourier.com',
            'bdcourier_auto_check' => false,
        ]);
        Setting::put(OrderScreening::SETTING, ['enabled' => true, 'min_parcels' => 70, 'min_success' => 80]);
    }

    protected function fakeApi(int $parcels, float $ratio): void
    {
        $ok = (int) round($parcels * $ratio / 100);

        Http::fake(['api.bdcourier.com/*' => Http::response([
            'status' => 'success',
            'data' => [
                'pathao' => ['name' => 'Pathao', 'logo' => '', 'total_parcel' => $parcels,
                    'success_parcel' => $ok, 'cancelled_parcel' => $parcels - $ok, 'success_ratio' => $ratio],
                'summary' => ['total_parcel' => $parcels, 'success_parcel' => $ok,
                    'cancelled_parcel' => $parcels - $ok, 'success_ratio' => $ratio],
            ],
            'reports' => [],
        ])]);
    }

    protected function product(int $stock = 20): Product
    {
        static $n = 0;
        $n++;

        return Product::create([
            'name' => 'Ring '.$n, 'slug' => 'screen-ring-'.$n, 'status' => 'published',
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => $stock, 'in_stock' => true,
        ]);
    }

    /** A storefront checkout; returns the redirect so the test can follow it. */
    protected function checkout(string $phone = '01870620635', ?Product $product = null)
    {
        $this->post('/cart/add/'.($product ?? $this->product())->slug, ['qty' => 1])->assertRedirect();

        return $this->post('/checkout', [
            'name' => 'Kazi Rahat', 'phone' => $phone,
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ])->assertRedirect();
    }

    protected function admin(string $role = 'admin'): User
    {
        return User::firstOrCreate(
            ['email' => $role.'@b.c'],
            ['name' => ucfirst($role), 'password' => bcrypt('x'), 'role' => $role],
        );
    }

    // ── The rule ────────────────────────────────────────────────────────────

    public function test_a_number_with_many_accepted_parcels_is_an_order_at_once(): void
    {
        Queue::fake();
        $this->fakeApi(134, 91.0);

        $this->checkout();

        $order = Order::where('customer_phone', '01870620635')->firstOrFail();
        $this->assertSame('processing', $order->status);
        $this->assertFalse($order->is_held);
        $this->assertSame(1, (int) Customer::where('phone', '01870620635')->value('total_orders'));
        Queue::assertPushed(SendOrderPlacedEffects::class, 1);
    }

    public function test_the_rule_reads_each_number_the_way_the_owner_said_it(): void
    {
        $screening = app(OrderScreening::class);
        $judge = fn (int $parcels, float $ratio) => $screening->judge(['total_parcel' => $parcels, 'success_ratio' => $ratio])['reason'];

        $this->assertNull($judge(71, 80.0), 'more than 70 and 80% is an order');
        $this->assertSame(OrderScreening::FEW_PARCELS, $judge(70, 95.0), '"more than 70": seventy itself waits');
        $this->assertSame(OrderScreening::LOW_SUCCESS, $judge(200, 79.9));
        $this->assertSame(OrderScreening::NO_HISTORY, $judge(0, 0));
    }

    public function test_a_number_that_fails_is_held_and_nothing_is_sent(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $product = $this->product(5);

        $redirect = $this->checkout('01870620635', $product);

        // The back office does not have this order: not by number, not by phone.
        $this->assertSame(0, Order::count());
        $this->assertNull(Order::where('customer_phone', '01870620635')->first());

        $held = Order::awaitingApproval()->firstOrFail();
        $this->assertSame(Order::HELD, $held->status);
        $this->assertSame(OrderScreening::FEW_PARCELS, $held->hold_reason);
        $this->assertSame(12, $held->hold_meta['summary']['total_parcel']);
        $this->assertArrayHasKey('context', $held->hold_meta);

        // No staff alert, no SMS, no email, no Meta Purchase.
        Queue::assertNotPushed(SendOrderPlacedEffects::class);
        // Not a customer total either, but the piece is kept for her.
        $this->assertSame(0, (int) Customer::where('phone', '01870620635')->value('total_orders'));
        $this->assertSame(4, (int) $product->fresh()->stock_quantity);

        // The customer is on the usual thank-you page, with no Purchase event to fire.
        $this->get($redirect->headers->get('Location'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Confirmation')
                ->where('order.number', $held->order_number)
                ->where('purchase', null));
    }

    public function test_a_passed_order_still_sends_its_purchase_event_to_the_browser(): void
    {
        Queue::fake();
        $this->fakeApi(134, 91.0);

        $redirect = $this->checkout();

        $this->get($redirect->headers->get('Location'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Confirmation')
                ->where('purchase.eventId', Order::firstOrFail()->order_number));
    }

    public function test_the_customer_can_track_a_held_order_as_an_ordinary_one(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();

        $this->get('/track?order_number='.$held->order_number.'&phone=01870620635')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Track')
                ->where('notFound', false)
                ->where('order.status', 'processing')
                ->where('order.history', fn ($rows) => collect($rows)->pluck('status')->all() === ['processing']));
    }

    public function test_a_second_press_finds_the_held_order_instead_of_making_another(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $product = $this->product();

        $this->checkout('01870620635', $product);
        $this->checkout('01870620635', $product);

        $this->assertSame(1, Order::withHeld()->count());
    }

    public function test_a_number_checked_lately_is_not_paid_for_again(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);

        $this->checkout('01870620635');
        $this->checkout('01870620635');

        Http::assertSentCount(1);
    }

    // ── BDCourier cannot be asked ───────────────────────────────────────────

    public function test_an_unanswered_lookup_holds_the_order_and_asks_again_later(): void
    {
        Queue::fake();
        Http::fake(['api.bdcourier.com/*' => Http::response('', 500)]);

        $this->checkout();

        $held = Order::awaitingApproval()->firstOrFail();
        $this->assertSame(OrderScreening::UNCHECKED, $held->hold_reason);
        Queue::assertPushed(RecheckHeldOrder::class, 1);
    }

    public function test_a_slow_lookup_is_described_by_the_wait_checkout_really_gave_it(): void
    {
        $service = new class extends \App\Services\BdCourierService
        {
            public function say(float $elapsed, ?int $timeout): string
            {
                return $this->transportError($elapsed, $timeout);
            }
        };

        $this->assertStringContainsString('within 12 seconds', $service->say(11.5, OrderScreening::CHECKOUT_TIMEOUT_SECONDS));
        $this->assertStringContainsString('within 60 seconds', $service->say(59.0, null));
    }

    public function test_the_second_try_records_the_order_when_the_number_passes(): void
    {
        Http::fake(['api.bdcourier.com/*' => Http::response('', 500)]);
        Queue::fake([SendOrderPlacedEffects::class, RecheckHeldOrder::class]);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeApi(134, 91.0);
        (new RecheckHeldOrder($held))->handle(
            app(\App\Services\BdCourierService::class), app(OrderScreening::class), app(\App\Actions\TransitionOrderStatus::class),
        );

        $order = Order::firstOrFail();
        $this->assertSame('processing', $order->status);
        $this->assertFalse($order->is_held);
        $this->assertSame('approved', $order->hold_outcome);
        Queue::assertPushed(SendOrderPlacedEffects::class, 1);
    }

    public function test_the_owner_can_choose_to_let_unchecked_orders_through(): void
    {
        Queue::fake();
        Setting::put(OrderScreening::SETTING, ['enabled' => true, 'on_error' => 'pass']);
        Http::fake(['api.bdcourier.com/*' => Http::response('', 500)]);

        $this->checkout();

        $this->assertSame(1, Order::count());
    }

    public function test_nothing_is_held_when_the_check_is_off_or_bdcourier_is_not_connected(): void
    {
        Queue::fake();
        $this->fakeApi(0, 0);

        Setting::put(OrderScreening::SETTING, ['enabled' => false]);
        $this->checkout('01870620635');

        Setting::put(OrderScreening::SETTING, ['enabled' => true]);
        Setting::put('integrations', ['bdcourier_enabled' => false]);
        $this->checkout('01712345678');

        $this->assertSame(2, Order::count());
        Http::assertNothingSent();
    }

    // ── The approval screen ─────────────────────────────────────────────────

    public function test_approving_makes_it_an_order_and_sends_what_a_new_order_sends(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();

        $this->actingAs($this->admin())
            ->post(route('admin.orders.held.approve', $held->id))
            ->assertRedirect(route('admin.orders.held'));

        $order = Order::firstOrFail();
        $this->assertSame('processing', $order->status);
        $this->assertFalse($order->is_held);
        $this->assertSame('approved', $order->hold_outcome);
        $this->assertSame('Admin', $order->hold_resolved_by);
        $this->assertSame(1, (int) Customer::where('phone', '01870620635')->value('total_orders'));

        // The effects go out now, with the browser context kept from checkout.
        Queue::assertPushed(SendOrderPlacedEffects::class, fn ($job) => $job->order->is($order));

        // And the order page opens like any other.
        $this->actingAs($this->admin())->get(route('admin.orders.show', $order->id))->assertOk();
    }

    public function test_rejecting_cancels_it_restocks_it_and_keeps_it_out_of_the_orders(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $product = $this->product(5);
        $this->checkout('01870620635', $product);
        $held = Order::awaitingApproval()->firstOrFail();

        $this->actingAs($this->admin())
            ->post(route('admin.orders.held.reject', $held->id))
            ->assertRedirect();

        $this->assertSame(0, Order::count());
        $this->assertSame(0, Order::awaitingApproval()->count());
        $rejected = Order::withHeld()->firstOrFail();
        $this->assertSame('cancelled', $rejected->status);
        $this->assertSame('rejected', $rejected->hold_outcome);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);
        Queue::assertNotPushed(SendOrderPlacedEffects::class);

        // Deciding twice does nothing — and says so, rather than a 404.
        $this->actingAs($this->admin())
            ->post(route('admin.orders.held.approve', $held->id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('cancelled', Order::withHeld()->firstOrFail()->status);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);

        // An order that was never held is not this screen's to decide.
        $plain = Order::create([
            'order_number' => '29002', 'customer_name' => 'A', 'customer_phone' => '01711111111',
            'shipping_address' => 'X', 'subtotal' => 100, 'shipping_cost' => 0, 'discount' => 0,
            'total' => 100, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'processing', 'source' => 'web',
        ]);
        $this->actingAs($this->admin())
            ->post(route('admin.orders.held.reject', $plain->id))
            ->assertNotFound();
    }

    public function test_rejecting_gives_back_the_wallet_credit_the_order_spent(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $wallets = app(\App\Services\WalletService::class);
        $wallets->adjust('01870620635', 300, 'Gift');

        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertRedirect();
        $this->post('/checkout', [
            'name' => 'Kazi Rahat', 'phone' => '01870620635',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1, 'use_wallet' => 1,
        ])->assertRedirect();

        $held = Order::awaitingApproval()->firstOrFail();
        $this->assertSame(300.0, (float) $held->wallet_amount);
        $this->assertSame(0.0, $wallets->balanceFor('01870620635'));

        $this->actingAs($this->admin())->post(route('admin.orders.held.reject', $held->id))->assertRedirect();

        $this->assertSame(300.0, $wallets->balanceFor('01870620635'));
        $this->assertNotNull(Order::withHeld()->firstOrFail()->wallet_refunded_at);
    }

    public function test_approving_dates_the_customers_last_order(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();
        $this->assertNull(Customer::where('phone', '01870620635')->value('last_order_at'));

        $this->actingAs($this->admin())->post(route('admin.orders.held.approve', $held->id))->assertRedirect();

        $customer = Customer::where('phone', '01870620635')->firstOrFail();
        $this->assertSame(1, (int) $customer->total_orders);
        $this->assertTrue($customer->last_order_at->equalTo($held->created_at));
    }

    public function test_rejecting_takes_away_the_customer_row_the_checkout_made(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);

        // A number the shop has never seen: the row exists only for this order.
        $this->checkout('01870620635');
        $new = Order::awaitingApproval()->firstOrFail();
        $this->assertTrue(Customer::where('phone', '01870620635')->exists());
        $this->actingAs($this->admin())->post(route('admin.orders.held.reject', $new->id))->assertRedirect();
        $this->assertFalse(Customer::where('phone', '01870620635')->exists());
        $this->assertNull(Order::withHeld()->findOrFail($new->id)->customer_id);

        // A customer who was here before keeps her row, whatever is rejected.
        $known = Customer::create(['name' => 'Old Friend', 'phone' => '01712345678']);
        $this->checkout('01712345678');
        $again = Order::awaitingApproval()->firstOrFail();
        $this->actingAs($this->admin())->post(route('admin.orders.held.reject', $again->id))->assertRedirect();
        $this->assertTrue($known->fresh()->exists);
    }

    public function test_a_waiting_order_goes_on_naming_the_rule_it_was_held_under(): void
    {
        Queue::fake();
        $this->fakeApi(60, 95);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();
        $this->assertSame(['min_parcels' => 70, 'min_success' => 80], array_map('intval', $held->hold_meta['rule']));

        // The owner lowers the number afterwards; this order was held at 70.
        Setting::put(OrderScreening::SETTING, ['enabled' => true, 'min_parcels' => 50, 'min_success' => 80]);

        $this->actingAs($this->admin())->get(route('admin.orders.held'))
            ->assertOk()
            ->assertSee('60 parcels on record (needs more than 70)');
    }

    public function test_a_signed_in_shopper_sees_her_waiting_order_in_her_own_figures(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $customer = Customer::create(['name' => 'Kazi Rahat', 'phone' => '01870620635', 'password' => 'secret-pass']);

        $this->actingAs($customer, 'customer');
        $this->checkout('01870620635');
        $this->assertSame(0, (int) $customer->fresh()->total_orders);

        $this->get(route('account'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('customer.totalOrders', 1));
    }

    public function test_only_an_administrator_can_see_or_decide_held_orders(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();

        foreach (['manager', 'staff'] as $role) {
            $this->actingAs($this->admin($role))->get(route('admin.orders.held'))->assertForbidden();
            $this->actingAs($this->admin($role))->post(route('admin.orders.held.approve', $held->id))->assertForbidden();
            // Not on the order pages either: to them it does not exist.
            $this->actingAs($this->admin($role))->get(route('admin.orders.show', $held->id))->assertNotFound();
        }

        $this->assertTrue(Order::awaitingApproval()->exists());

        $this->actingAs($this->admin())->get(route('admin.orders.held'))
            ->assertOk()
            ->assertSee($held->order_number)
            ->assertSee('12 parcels on record (needs more than 70)');
    }

    public function test_the_approval_screen_shows_the_courier_breakdown_and_a_whatsapp_button(): void
    {
        // Owner, 2026-12-15: courier history and WhatsApp on the approval screen.
        Queue::fake();
        $this->fakeApi(204, 74.5);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.orders.held'))
            ->assertOk()
            ->assertSee('74.5% of 204 parcels accepted (needs 80%)')
            ->assertSee('Courier history')
            ->assertSee('Pathao')
            ->assertSee('https://wa.me/8801870620635?text=', false)
            ->assertSee('tel:+8801870620635', false)
            ->assertSee(route('admin.orders.held.approve', $held->id), false);
    }

    public function test_the_bell_tells_administrators_and_only_them(): void
    {
        Queue::fake();
        $this->fakeApi(12, 58.3);
        $this->checkout();
        $held = Order::awaitingApproval()->firstOrFail();
        Cache::forget('admin.alerts.v1');

        $alerts = app(AdminAlerts::class);
        $this->assertTrue($alerts->for($this->admin())->contains('key', 'order.held.'.$held->order_number));
        $this->assertFalse($alerts->for($this->admin('staff'))->contains('key', 'order.held.'.$held->order_number));
    }

    public function test_the_owner_can_change_the_numbers(): void
    {
        $this->actingAs($this->admin())->post(route('admin.orders.held.settings'), [
            'enabled' => 1, 'min_parcels' => 20, 'min_success' => 75, 'on_error' => 'pass', 'trust_delivered' => 1,
        ])->assertRedirect();

        $settings = app(OrderScreening::class)->settings();
        $this->assertSame(20, $settings['min_parcels']);
        $this->assertSame(75.0, $settings['min_success']);
        $this->assertSame('pass', $settings['on_error']);
        $this->assertTrue($settings['trust_delivered']);

        $this->actingAs($this->admin('manager'))->post(route('admin.orders.held.settings'), [
            'min_parcels' => 1, 'min_success' => 1, 'on_error' => 'pass',
        ])->assertForbidden();
    }

    public function test_a_number_with_a_delivered_order_can_skip_the_check(): void
    {
        Queue::fake();
        Setting::put(OrderScreening::SETTING, ['enabled' => true, 'trust_delivered' => true]);
        $this->fakeApi(0, 0);
        Order::create([
            'order_number' => '29001', 'customer_name' => 'Kazi Rahat', 'customer_phone' => '01870620635',
            'shipping_address' => 'X', 'subtotal' => 1570, 'shipping_cost' => 0, 'discount' => 0,
            'total' => 1570, 'payment_method' => 'cod', 'payment_status' => 'paid',
            'status' => 'delivered', 'source' => 'web',
        ]);

        $this->checkout('01870620635');

        $this->assertSame(2, Order::count());
        Http::assertNothingSent();
    }
}
