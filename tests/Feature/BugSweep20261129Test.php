<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CartService;
use App\Services\SteadfastService;
use App\Support\GiftLadder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The 2026-11-29 bug sweep: money and stock paths. */
class BugSweep20261129Test extends TestCase
{
    use RefreshDatabase;

    protected function product(array $extra = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => 2000,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ], $extra));
    }

    protected function order(string $status, Product $p, int $qty = 1): Order
    {
        $order = Order::create([
            'order_number' => (string) random_int(20000, 99999), 'customer_name' => 'X', 'customer_phone' => '01712345678',
            'shipping_address' => 'a', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
            'status' => $status, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
        ]);
        $order->items()->create(['product_id' => $p->id, 'name' => $p->name, 'price' => 1000, 'quantity' => $qty, 'subtotal' => 1000 * $qty]);

        return $order;
    }

    protected function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    public function test_the_wheel_gift_does_not_count_towards_a_ladder_rung(): void
    {
        Setting::put('gift_ladder_enabled', true);
        Setting::put('gift_ladder_tiers', [['threshold' => 2, 'type' => 'percent', 'value' => 10]]);
        Setting::put('spin_wheel_enabled', true);
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 500]);
        Setting::put('spin_wheel_segments', [
            ['label' => 'Free gift', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ]);
        $this->product(['price' => 1000]);
        $this->post('/cart/add/ring', ['qty' => 1]);
        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $this->app->forgetInstance(CartService::class);
        $this->app->forgetInstance(GiftLadder::class);
        $cart = app(CartService::class);

        // One paid ring: no "2 pieces" rung. The gift is free, the ring full price.
        $this->assertSame(0, $cart->ladderTier());
        $this->assertSame(1000.0, round($cart->subtotal() - $cart->discount(), 2));
    }

    public function test_claiming_the_exit_offer_never_overwrites_a_prize_waiting_on_its_minimum(): void
    {
        Setting::put('exit_offer_enabled', true);
        Setting::put('exit_offer_type', 'flat');
        Setting::put('exit_offer_value', 50);
        Coupon::create([
            'code' => 'SPINABCDEF', 'source' => 'spin_wheel', 'type' => 'fixed', 'value' => 300,
            'applies_to' => 'all', 'min_order' => 3000, 'usage_limit' => 1, 'is_active' => true,
            'expires_at' => now()->addMinutes(20),
        ]);
        $this->product(['price' => 2000]);
        $this->post('/cart/add/ring', ['qty' => 1]);
        $this->withSession(['cart_coupon' => 'SPINABCDEF']);

        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => false]);
        $this->assertSame('SPINABCDEF', session('cart_coupon'));
        $this->assertSame(0, Coupon::where('source', 'exit_offer')->count());
    }

    public function test_trashing_a_delivered_or_shipped_order_does_not_restock(): void
    {
        $p = $this->product(['stock_quantity' => 5]);
        $delivered = $this->order('delivered', $p, 2);
        $shipped = $this->order('shipped', $p, 1);
        $packing = $this->order('processing', $p, 1);

        $this->actingAs($this->admin());
        $this->delete(route('admin.orders.destroy', $delivered));
        $this->delete(route('admin.orders.destroy', $shipped));
        $this->assertSame(5, $p->fresh()->stock_quantity);

        // Still on the shelf: its reserved piece goes back.
        $this->delete(route('admin.orders.destroy', $packing));
        $this->assertSame(6, $p->fresh()->stock_quantity);
    }

    public function test_courier_progress_never_reopens_a_settled_order(): void
    {
        $p = $this->product(['stock_quantity' => 5]);
        $order = $this->order('booked', $p);
        Shipment::create(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => 'C1', 'invoice' => $order->order_number, 'status' => 'in_review']);
        app(TransitionOrderStatus::class)->handle($order, 'cancelled', 'customer called', 'Admin');
        $this->assertSame(6, $p->fresh()->stock_quantity);

        $steadfast = app(SteadfastService::class);
        $this->assertFalse($steadfast->applyCourierProgress($order->fresh(), 'pending', 'Steadfast'));
        $this->assertFalse($steadfast->applyCourierProgress($order->fresh(), 'hold', 'Steadfast'));

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(6, $p->fresh()->stock_quantity);

        // An order still travelling moves along as before.
        $live = $this->order('booked', $p);
        $this->assertTrue($steadfast->applyCourierProgress($live, 'pending', 'Steadfast'));
        $this->assertSame('shipped', $live->fresh()->status);
    }

    public function test_quick_pick_uses_the_cards_own_photo(): void
    {
        $p = $this->product();
        $p->images()->create(['path' => 'gallery-first.jpg', 'position' => 0, 'is_primary' => false]);
        $p->images()->create(['path' => 'hero.jpg', 'position' => 1, 'is_primary' => true]);

        $data = \App\Support\Storefront\QuickPickData::make($p->fresh()->load('images'));
        $this->assertStringContainsString('hero.jpg', (string) $data['image']);
    }
}
