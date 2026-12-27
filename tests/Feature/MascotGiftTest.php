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

    // ── Her purse: shaken, swung, pulled (owner, 27 Dec 2026) ──────────────

    public function test_a_swing_earns_a_ten_taka_tip_once(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.tip.amount', 10)
            ->where('chrome.mascot.tip.url', route('mascot.tip'))
            ->where('chrome.mascot.fine.amount', 2)
            ->where('chrome.mascot.stack.min', 1500));

        $this->postJson('/gift/tip')->assertOk()->assertJson(['ok' => true, 'held' => ['amount' => 10]]);
        $this->postJson('/gift/tip')->assertOk()->assertJson(['ok' => false]);

        $coupon = Coupon::sole();
        $this->assertSame(MascotGift::SOURCE, $coupon->source);
        $this->assertSame(10.0, (float) $coupon->value);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.tip', null)
            ->where('chrome.mascot.held.amount', 10)
            // Her gift is still hers to give, into the same code.
            ->where('chrome.mascot.offer.amount', 50));
    }

    public function test_the_gift_and_the_tip_are_one_code(): void
    {
        $this->postJson('/gift/tip')->assertJson(['ok' => true]);
        $this->postJson('/gift/claim')->assertJson(['ok' => true, 'held' => ['amount' => 60]]);

        $this->assertSame(60.0, (float) Coupon::sole()->value);
        $this->postJson('/gift/claim')->assertJson(['ok' => false]);
        $this->postJson('/gift/tip')->assertJson(['ok' => false]);
    }

    public function test_a_pull_is_fined_out_of_what_she_gave_and_never_onto_the_price(): void
    {
        $this->postJson('/gift/claim')->assertJson(['ok' => true]);
        $this->postJson('/gift/fine')->assertOk()->assertJson(['ok' => true, 'fine' => ['amount' => 2], 'held' => ['amount' => 48], 'owed' => false]);
        $this->assertSame(48.0, (float) Coupon::sole()->value);

        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $cart = new CartService;
        $this->assertSame(48.0, $cart->couponDiscount());
        $this->assertSame(900.0 - 48.0, round($cart->subtotal() - $cart->discount(), 2));
    }

    public function test_a_fine_before_any_gift_is_owed_and_comes_off_the_next_one(): void
    {
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $this->postJson('/gift/fine')->assertJson(['ok' => true, 'held' => null, 'owed' => true]);

        // Nothing was minted and the bag costs what it did.
        $this->assertSame(0, Coupon::count());
        $this->assertSame(0.0, (new CartService)->discount());

        $this->postJson('/gift/claim')->assertJson(['ok' => true, 'held' => ['amount' => 48]]);
    }

    public function test_she_stops_fining_after_five_pulls(): void
    {
        $this->postJson('/gift/claim');
        foreach (range(1, MascotGift::MAX_FINES) as $n) {
            $this->postJson('/gift/fine')->assertJson(['ok' => true]);
        }
        $this->postJson('/gift/fine')->assertOk()->assertJson(['ok' => false]);

        $this->assertSame(40.0, (float) Coupon::sole()->value);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.fine', null));
    }

    public function test_under_fifteen_hundred_only_her_biggest_gift_counts(): void
    {
        $this->postJson('/gift/claim')->assertJson(['ok' => true]);
        $this->postJson('/gift/tip')->assertJson(['ok' => true]);
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);

        // Gift and tip, no free delivery: the gift is the bigger of the two.
        $cart = new CartService;
        $this->assertSame(50.0, $cart->couponDiscount());
        $this->assertGreaterThan(0, $cart->shipping());

        // Free delivery is worth more than either: it is the one that counts.
        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $cart = new CartService;
        $this->assertSame(0.0, $cart->couponDiscount());
        $this->assertSame(0.0, $cart->shipping());
        $this->assertStringContainsString('all her gifts count together', (string) $cart->couponNotice());
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.held.amount', 60)
            ->where('chrome.mascot.held.waiting', true)
            ->where('chrome.mascot.held.counted', 0));
    }

    public function test_from_fifteen_hundred_they_all_count_together(): void
    {
        $this->postJson('/gift/claim');
        $this->postJson('/gift/tip');
        $this->postJson('/gift/delivery');
        $this->post('/cart/add/'.$this->product(1500)->slug, ['qty' => 1]);

        $cart = new CartService;
        $this->assertSame(60.0, $cart->couponDiscount());
        $this->assertSame(0.0, $cart->shipping());
        $this->assertNull($cart->couponNotice());
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.held.waiting', false));
    }

    public function test_the_owner_sets_the_tip_the_fine_and_where_they_stack(): void
    {
        $admin = User::firstOrCreate(['email' => 'purse@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.appearance'))
            ->assertOk()
            ->assertSee('name="mascot_tip_amount"', false)
            ->assertSee('name="mascot_fine_amount"', false)
            ->assertSee('name="mascot_stack_min"', false)
            ->assertSee('name="mascot_lines"', false);

        $this->actingAs($admin)->post(route('admin.appearance.update'), [
            'homepage_template' => 'storefront', 'mascot_girl' => '1', 'mascot_gift' => '1',
            'mascot_delivery' => '1', 'mascot_tip_amount' => '20', 'mascot_fine_amount' => '0', 'mascot_stack_min' => '0',
            'mascot_lines' => "moissanite: Egulo GRA certificate shoho ashe!\nnot a line\nRing , angti : Size niye chinta nai.\n*: Dekhe pochondo kore tobei taka diben.",
        ])->assertSessionHasNoErrors();
        auth()->logout();
        Setting::flushMemo();

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.tip.amount', 20)
            ->where('chrome.mascot.fine', null)
            ->where('chrome.mascot.stack', null)
            ->where('chrome.mascot.lines', [
                ['keys' => ['moissanite'], 'say' => 'Egulo GRA certificate shoho ashe!'],
                ['keys' => ['ring', 'angti'], 'say' => 'Size niye chinta nai.'],
                ['keys' => ['*'], 'say' => 'Dekhe pochondo kore tobei taka diben.'],
            ]));
        $this->postJson('/gift/fine')->assertOk()->assertJson(['ok' => false]);

        // With no stacking amount everything counts on a small bag too.
        $this->postJson('/gift/claim');
        $this->postJson('/gift/delivery');
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $cart = new CartService;
        $this->assertSame(50.0, $cart->couponDiscount());
        $this->assertSame(0.0, $cart->shipping());
    }

    // ── The pieces she holds up (owner, 27 Dec 2026) ──────────────────────

    public function test_she_holds_up_the_pieces_the_owner_picked(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.picks', null));
        $this->getJson('/gift/picks')->assertOk()->assertJson(['items' => []]);

        $first = $this->product(900);
        $second = $this->product(1200);
        $soldOut = $this->product(700);
        $soldOut->update(['in_stock' => false, 'stock_quantity' => 0]);
        foreach ([$first, $second, $soldOut] as $p) {
            \App\Models\ProductImage::create(['product_id' => $p->id, 'path' => 'products/p'.$p->id.'.webp', 'position' => 1, 'is_primary' => true]);
        }
        $admin = User::firstOrCreate(['email' => 'picks@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.appearance'))
            ->assertOk()->assertSee('mascot_picks_present', false)->assertSee('name="mascot_pick_seconds"', false);
        $this->actingAs($admin)->post(route('admin.appearance.update'), [
            'homepage_template' => 'storefront', 'mascot_girl' => '1', 'mascot_picks_present' => '1',
            'mascot_picks' => [$second->id, $soldOut->id, $first->id], 'mascot_pick_seconds' => '60',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        Setting::flushMemo();

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.picks.url', route('mascot.picks'))
            ->where('chrome.mascot.picks.every', 60));

        // In the owner's order, without the sold-out one.
        $items = $this->getJson('/gift/picks')->assertOk()->json('items');
        $this->assertSame([$second->id, $first->id], array_column($items, 'id'));
        $this->assertNotEmpty($items[0]['url']);
        $this->assertNotEmpty($items[0]['price_text']);
    }
}
