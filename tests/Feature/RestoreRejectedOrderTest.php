<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Exceptions\CheckoutException;
use App\Jobs\SendOrderPlacedEffects;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\AdminAlerts;
use App\Services\LoyaltyService;
use App\Services\WalletService;
use App\Support\OrderScreening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Owner, 2026-12-23: "orders that are rejected - I will be able to make them
 * live again.. build that option". An order held by the fake-order check and
 * rejected comes back as if it had been approved, with everything the
 * rejection let go taken again, once, or not at all.
 */
class RestoreRejectedOrderTest extends TestCase
{
    use RefreshDatabase;

    protected const PHONE = '01870620635';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow('2026-12-23 08:00:00');
    }

    protected function admin(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => $role.'@b.c'], ['name' => ucfirst($role), 'password' => bcrypt('x'), 'role' => $role]);
    }

    protected function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'Pearl Ring', 'slug' => 'pearl-ring-'.uniqid(), 'price' => 1000, 'status' => 'published',
            'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
    }

    /** A held order as the checkout leaves it: its piece already off the shelf. */
    protected function held(?Product $product = null, array $attributes = [], int $qty = 1): Order
    {
        $product ??= $this->product();
        $customer = Customer::firstOrCreate(['phone' => self::PHONE], ['name' => 'Kazi Rahat']);
        $order = Order::create($attributes + [
            'order_number' => Order::generateNumber(), 'customer_id' => $customer->id,
            'customer_name' => 'Kazi Rahat', 'customer_phone' => self::PHONE, 'shipping_address' => 'X',
            'subtotal' => 1000 * $qty, 'shipping_cost' => 60, 'discount' => 0, 'total' => 1000 * $qty + 60,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'source' => 'web',
            'status' => Order::HELD, 'is_held' => true, 'held_at' => now(), 'hold_reason' => OrderScreening::FEW_PARCELS,
            'hold_meta' => ['new_customer' => $customer->wasRecentlyCreated,
                'context' => ['ip' => '1.2.3.4', 'ua' => 'Mozilla/5.0', 'time' => now()->getTimestamp()]],
        ]);
        $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'price' => 1000,
            'quantity' => $qty, 'subtotal' => 1000 * $qty]);
        $product->decrement('stock_quantity', $qty);

        return $order;
    }

    protected function reject(Order $order): Order
    {
        $this->assertTrue(app(TransitionOrderStatus::class)->resolveHold($order, false, 'Owner'));

        return Order::withHeld()->findOrFail($order->id);
    }

    protected function restore(Order $order)
    {
        return $this->actingAs($this->admin())->post(route('admin.orders.held.restore', $order->id));
    }

    protected function assertStillRejected(Order $order): void
    {
        $this->assertTrue(Order::withHeld()->findOrFail($order->id)->isRejectedHold());
        $this->assertNull(Order::find($order->id));
        Queue::assertNotPushed(SendOrderPlacedEffects::class);
    }

    public function test_a_rejected_order_becomes_an_ordinary_order_again(): void
    {
        $product = $this->product();
        $order = $this->reject($this->held($product));
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);
        // The rejection took the customer row the checkout had made.
        $this->assertNull($order->customer_id);
        $this->assertSame(0, Customer::count());

        Carbon::setTestNow('2026-12-23 09:30:00');
        $this->restore($order)->assertRedirect(route('admin.orders.show', $order->id))->assertSessionHas('success');

        $live = Order::findOrFail($order->id);
        $this->assertSame(['processing', false, 'approved', 'Admin'],
            [$live->status, $live->is_held, $live->hold_outcome, $live->hold_resolved_by]);
        $this->assertFalse($live->stock_restored);
        $this->assertSame(4, (int) $product->fresh()->stock_quantity);

        $customer = Customer::sole();
        $this->assertSame([$customer->id, self::PHONE, 1, 1060.0],
            [$live->customer_id, $customer->phone, (int) $customer->total_orders, (float) $customer->total_spent]);
        $this->assertTrue($customer->last_order_at->equalTo($live->created_at));

        // Who brought it back, when, and who had rejected it.
        $entry = $live->history()->reorder('id', 'desc')->first();
        $this->assertSame(['processing', 'Admin', '2026-12-23 09:30:00'],
            [$entry->status, $entry->created_by, $entry->created_at->toDateTimeString()]);
        $this->assertSame('Made live again after being rejected by Owner on 23 Dec 2026, 2:00 pm', $entry->note);

        Queue::assertPushed(SendOrderPlacedEffects::class, 1);
        $this->assertSame('Order '.$live->order_number.' approved', app(AdminAlerts::class)->latestOrderEvent($this->admin())['title']);
        $this->get(route('admin.orders.show', $live->id))->assertOk()->assertSee('Made live again');
    }

    public function test_pressing_twice_does_nothing_the_second_time(): void
    {
        $product = $this->product();
        $order = $this->reject($this->held($product));
        $this->restore($order)->assertSessionHas('success');
        $rows = $order->history()->count();

        $this->restore($order)->assertRedirect()->assertSessionHas('error');

        $this->assertSame(4, (int) $product->fresh()->stock_quantity);
        $this->assertSame($rows, $order->history()->count());
        $this->assertSame(1, (int) Customer::sole()->total_orders);
        Queue::assertPushed(SendOrderPlacedEffects::class, 1);
    }

    public function test_only_a_rejected_order_can_be_brought_back(): void
    {
        $waiting = $this->held();
        $this->restore($waiting)->assertSessionHas('error');
        $this->assertTrue(Order::withHeld()->findOrFail($waiting->id)->isAwaitingApproval());

        // Approved, then cancelled in the ordinary way: the status box is for that.
        app(TransitionOrderStatus::class)->resolveHold($waiting, true, 'Owner');
        app(TransitionOrderStatus::class)->handle($waiting, 'cancelled');
        $this->restore($waiting)->assertSessionHas('error');
        $this->assertSame('cancelled', Order::findOrFail($waiting->id)->status);

        $plain = $this->held(null, ['is_held' => false, 'held_at' => null, 'status' => 'cancelled']);
        $this->restore($plain)->assertNotFound();
    }

    public function test_a_sold_out_piece_stops_it_and_nothing_changes(): void
    {
        $product = $this->product();
        $order = $this->reject($this->held($product, qty: 2));
        $product->update(['stock_quantity' => 1]);

        $this->restore($order)->assertSessionHas('error', fn ($m) => str_contains($m, 'only 1 of "Pearl Ring" left, and the order needs 2'));
        $this->assertStillRejected($order);
        $this->assertSame(1, (int) $product->fresh()->stock_quantity);
        $this->assertSame(0, Customer::count());

        $product->update(['stock_quantity' => 0, 'in_stock' => false]);
        $this->restore($order)->assertSessionHas('error', fn ($m) => str_contains($m, '"Pearl Ring" is sold out now'));
        $this->get(route('admin.orders.held', ['tab' => 'rejected']))->assertOk()->assertSee('is sold out now');

        // The owner finds the pieces and corrects the count.
        $product->update(['stock_quantity' => 2, 'in_stock' => true]);
        $this->restore($order)->assertSessionHas('success');
        $this->assertSame([0, false], [(int) $product->fresh()->stock_quantity, (bool) $product->fresh()->in_stock]);
    }

    public function test_a_variant_goes_by_its_own_count_and_a_preorder_by_none(): void
    {
        $product = $this->product(['stock_quantity' => 9]);
        $variant = $product->variants()->create(['attributes' => ['Colour' => 'Gold'], 'stock_quantity' => 3, 'is_active' => true]);
        $order = $this->held($product);
        $order->items()->update(['variant_id' => $variant->id]);
        $order = $this->reject($order);
        $variant->update(['stock_quantity' => 0]);
        $this->restore($order)->assertSessionHas('error');
        $this->assertStillRejected($order);

        $category = Category::create(['name' => 'Made to order', 'slug' => 'made', 'is_preorder' => true]);
        $preorder = $this->product(['stock_quantity' => 0, 'category_id' => $category->id]);
        $this->restore($this->reject($this->held($preorder)))->assertSessionHas('success');
        $this->assertSame(-1, (int) $preorder->fresh()->stock_quantity);
    }

    public function test_wallet_credit_is_spent_again_once_and_comes_back_if_the_order_is_cancelled(): void
    {
        $wallets = app(WalletService::class);
        $wallets->adjust(self::PHONE, 300, 'Gift');
        $order = $this->held(null, ['wallet_amount' => 300, 'discount' => 300, 'total' => 760]);
        [$wallet] = $wallets->reserve(self::PHONE, 1000);
        $wallets->spend($wallet, 300, $order);
        $order = $this->reject($order);
        $this->assertSame(300.0, $wallets->balanceFor(self::PHONE));

        // Spent on something else meanwhile: said plainly, and nothing moves.
        $wallets->adjust(self::PHONE, -100);
        $this->restore($order)->assertSessionHas('error', fn ($m) => str_contains($m, money(100).' short'));
        $this->assertStillRejected($order);
        $this->assertSame(200.0, $wallets->balanceFor(self::PHONE));

        $wallets->adjust(self::PHONE, 100);
        $this->restore($order)->assertSessionHas('success');
        $this->assertSame(0.0, $wallets->balanceFor(self::PHONE));
        $this->assertSame(2, WalletTransaction::where('type', 'spend')->count());

        app(TransitionOrderStatus::class)->handle(Order::findOrFail($order->id), 'cancelled');
        $this->assertSame(300.0, $wallets->balanceFor(self::PHONE));
    }

    public function test_points_are_spent_again_once_and_come_back_if_the_order_is_cancelled(): void
    {
        $customer = Customer::create(['name' => 'Kazi Rahat', 'phone' => self::PHONE, 'password' => 'secret-pass']);
        $customer->forceFill(['points' => 500, 'points_lifetime' => 500])->save();
        $order = $this->held(null, ['points_redeemed' => 200, 'points_discount' => 10, 'discount' => 10, 'total' => 1050]);
        app(LoyaltyService::class)->award($customer, -200, 'redeem', 'x', $order);
        $order = $this->reject($order);
        $this->assertSame([500, 700], [$customer->fresh()->points, $customer->fresh()->points_lifetime]);

        $customer->fresh()->update(['points' => 50]);
        $this->restore($order)->assertSessionHas('error', fn ($m) => str_contains($m, '150 points short'));
        $this->assertStillRejected($order);

        $customer->fresh()->update(['points' => 500]);
        $this->restore($order)->assertSessionHas('success');
        $this->assertSame([300, 500], [$customer->fresh()->points, $customer->fresh()->points_lifetime]);
        $this->assertSame(200, Order::findOrFail($order->id)->points_redeemed);

        app(TransitionOrderStatus::class)->handle(Order::findOrFail($order->id), 'cancelled');
        $this->assertSame(500, $customer->fresh()->points);
        $this->assertSame(0, (int) PointTransaction::where('reference_id', $order->id)->sum('points'));
    }

    /** One refusal undoes the steps before it: here the customer row made again. */
    public function test_a_refusal_undoes_what_was_already_taken(): void
    {
        $order = $this->held(null, ['wallet_amount' => 300]);
        $order = $this->reject($order);
        app(WalletService::class)->adjust(self::PHONE, -300);

        try {
            app(TransitionOrderStatus::class)->restoreRejected($order, 'Owner');
            $this->fail('An empty wallet should refuse.');
        } catch (CheckoutException) {
        }

        $this->assertStillRejected($order);
        $this->assertSame(0, Customer::count());
    }

    public function test_the_coupon_use_is_counted_once_throughout(): void
    {
        $coupon = Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 100, 'applies_to' => 'all',
            'is_active' => true, 'usage_limit' => 1]);
        $coupon->forceFill(['used_count' => 1])->save();

        $this->restore($this->reject($this->held(null, ['coupon_code' => 'ONCE'])))->assertSessionHas('success');

        $this->assertSame(1, (int) $coupon->fresh()->used_count);
    }

    public function test_meta_hears_of_it_once_at_a_time_it_accepts(): void
    {
        $order = $this->reject($this->held());
        $bare = $this->reject($this->held(null, ['hold_meta' => null]));
        Carbon::setTestNow(now()->addDays(20));

        foreach ([$order, $bare] as $old) {
            $this->restore($old)->assertSessionHas('success');
            Queue::assertPushed(SendOrderPlacedEffects::class, fn ($job) => $job->order->is($old)
                && $job->clientContext['time'] === now()->getTimestamp());
        }
        Queue::assertPushed(SendOrderPlacedEffects::class, fn ($job) => ($job->clientContext['ip'] ?? null) === '1.2.3.4');

        // Her thank-you page, opened again later, must not report it a second time.
        $this->withSession(['placed_orders' => [$order->order_number]])
            ->get(route('order.confirmation', ['orderNumber' => $order->order_number]))
            ->assertInertia(fn (Assert $page) => $page->component('Confirmation')->where('purchase', null));
    }

    public function test_a_recent_order_keeps_the_time_it_was_placed(): void
    {
        $order = $this->reject($this->held());
        $placed = now()->getTimestamp();
        Carbon::setTestNow(now()->addDays(2));

        $this->restore($order);

        Queue::assertPushed(SendOrderPlacedEffects::class, fn ($job) => $job->clientContext['time'] === $placed);
    }

    public function test_the_rejected_tab_lists_them_with_the_button(): void
    {
        $order = $this->reject($this->held());
        $waiting = $this->held();

        $this->actingAs($this->admin())->get(route('admin.orders.held'))->assertOk()
            ->assertSee(route('admin.orders.held', ['tab' => 'rejected']), false)
            ->assertDontSee(route('admin.orders.held.restore', $order->id), false);

        $page = $this->get(route('admin.orders.held', ['tab' => 'rejected']))->assertOk();
        $page->assertSee(route('admin.orders.held.restore', $order->id), false)
            ->assertSee('Make live again')->assertSee('rejected 23 Dec 2026, 2:00 pm by Owner')
            ->assertDontSee(route('admin.orders.held.restore', $waiting->id), false)
            ->assertDontSee('has ordered again since');

        // Found by number or phone; warned about when the buyer ordered again.
        $this->get(route('admin.orders.held', ['tab' => 'rejected', 'q' => '+880 1870-620635']))->assertSee('#'.$order->order_number);
        $this->get(route('admin.orders.held', ['tab' => 'rejected', 'q' => 'nobody']))->assertSee('No rejected order matches');
        Carbon::setTestNow(now()->addHour());
        app(TransitionOrderStatus::class)->resolveHold($this->held(), true, 'Owner');
        $this->get(route('admin.orders.held', ['tab' => 'rejected']))->assertSee('has ordered again since');
    }

    public function test_only_an_administrator_can_bring_one_back(): void
    {
        $order = $this->reject($this->held());

        foreach (['manager', 'staff'] as $role) {
            $this->actingAs($this->admin($role))->post(route('admin.orders.held.restore', $order->id))->assertForbidden();
            $this->get(route('admin.orders.held', ['tab' => 'rejected']))->assertForbidden();
        }

        $this->assertStillRejected($order);
    }
}
