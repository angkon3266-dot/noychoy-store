<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CartService;
use App\Support\MascotGift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The girl's gift (owner, 27 Dec 2026): a shopper who looks round with an
 * empty bag is handed ৳50. It waits at the cart and comes off the first piece
 * added. Once per visitor, once per phone number, never over another code.
 */
class MascotGiftTest extends TestCase
{
    use RefreshDatabase;

    protected function product(int $price = 900): Product
    {
        return Product::create([
            'name' => 'Ring', 'slug' => 'ring-'.uniqid(), 'status' => 'published', 'price' => $price,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ]);
    }

    protected function theme(array $values): void
    {
        Setting::put('theme', $values);
        Setting::flushMemo();
    }

    public function test_she_has_fifty_taka_to_give_after_one_idle_minute_by_default(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.offer.amount', 50)
            ->where('chrome.mascot.offer.after', 60)
            ->where('chrome.mascot.offer.url', route('mascot.gift'))
            ->where('chrome.mascot.held', null));
    }

    public function test_claiming_puts_it_on_the_empty_cart_and_it_comes_off_the_first_piece(): void
    {
        $this->postJson('/gift/claim')->assertOk()->assertJson(['ok' => true, 'held' => ['amount' => 50]]);

        $coupon = Coupon::sole();
        $this->assertSame(MascotGift::SOURCE, $coupon->source);
        $this->assertStringStartsWith('GIFT', $coupon->code);
        $this->assertSame(50.0, (float) $coupon->value);
        $this->assertSame(1, (int) $coupon->usage_limit);
        $this->assertTrue($coupon->expires_at->between(now()->addHours(23), now()->addHours(25)));

        // Waiting at the cart, no longer on offer.
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.offer', null)
            ->where('chrome.mascot.held.amount', 50));
        $this->assertSame(0.0, app(CartService::class)->couponDiscount());

        // She adds something: it is deducted by itself.
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $cart = app(CartService::class);
        $this->assertSame($coupon->code, $cart->coupon()?->code);
        $this->assertSame(50.0, $cart->couponDiscount());
    }

    public function test_it_is_given_once(): void
    {
        $this->postJson('/gift/claim')->assertJson(['ok' => true]);
        $this->postJson('/gift/claim')->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(1, Coupon::count());
    }

    public function test_it_never_replaces_a_code_already_on_the_cart(): void
    {
        $typed = Coupon::create(['code' => 'EID10', 'type' => 'percent', 'value' => 10, 'applies_to' => 'all', 'is_active' => true]);
        app(CartService::class)->applyCoupon($typed);

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.offer', null));
        $this->postJson('/gift/claim')->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(1, Coupon::count());
        $this->assertSame('EID10', app(CartService::class)->storedCouponCode());
    }

    public function test_a_number_that_has_spent_one_cannot_spend_another(): void
    {
        $spent = Coupon::create(['code' => 'GIFTOLD234', 'source' => MascotGift::SOURCE, 'type' => 'fixed', 'value' => 50, 'applies_to' => 'all', 'usage_limit' => 1, 'used_count' => 1, 'is_active' => true]);
        Order::create([
            'order_number' => '30009', 'customer_name' => 'Farida Bari', 'customer_phone' => '01712345678',
            'shipping_address' => 'Lalmatia', 'subtotal' => 900, 'shipping_cost' => 80, 'discount' => 50,
            'total' => 930, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'confirmed', 'coupon_code' => $spent->code,
        ]);

        $this->assertTrue(MascotGift::phoneHasUsedOne('01712345678'));
        $this->assertFalse(MascotGift::phoneHasUsedOne('01812345678'));

        $this->postJson('/gift/claim')->assertJson(['ok' => true]);
        $fresh = Coupon::where('code', '!=', $spent->code)->sole();
        $this->assertTrue($fresh->customerLimitReached('01712345678'));
        $this->assertFalse($fresh->customerLimitReached('01812345678'));
    }

    public function test_the_owner_sets_the_amount_and_the_wait_or_switches_it_off(): void
    {
        $admin = User::firstOrCreate(['email' => 'gift@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.appearance'))
            ->assertOk()
            ->assertSee('name="mascot_gift"', false)
            ->assertSee('name="mascot_gift_amount"', false)
            ->assertSee('name="mascot_gift_minutes"', false);

        $this->actingAs($admin)->post(route('admin.appearance.update'), [
            'homepage_template' => 'storefront', 'mascot_girl' => '1', 'mascot_gift' => '1',
            'mascot_gift_amount' => '100', 'mascot_gift_minutes' => '5', 'mascot_gift_hours' => '48',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        Setting::flushMemo();

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.offer.amount', 100)
            ->where('chrome.mascot.offer.after', 300));

        // Without the girl there is nobody to give it.
        $this->theme(['mascot_girl' => false, 'mascot_gift' => true]);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.offer', null));
        $this->postJson('/gift/claim')->assertOk()->assertJson(['ok' => false]);

        $this->theme(['mascot_girl' => true, 'mascot_gift' => false]);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.offer', null));
        $this->assertSame(0, Coupon::count());
    }
}
