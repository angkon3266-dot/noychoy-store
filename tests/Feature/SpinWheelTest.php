<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CartService;
use App\Support\SpinWheel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The checkout spin wheel (owner, 2026-10-31): the owner sets the slices, the
 * customer spins once, and the prize comes off that order by itself.
 */
class SpinWheelTest extends TestCase
{
    use RefreshDatabase;

    protected function product(array $extra = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => 2000,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ], $extra));
    }

    /** A live wheel whose every spin lands on the slice with all the weight. */
    protected function wheel(array $segments = null, array $settings = []): void
    {
        Setting::put('spin_wheel_enabled', true);
        Setting::put('spin_wheel_segments', $segments ?? [
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
            ['label' => '10% OFF', 'type' => 'percent', 'value' => 10, 'weight' => 1],
        ]);
        foreach ($settings as $k => $v) {
            Setting::put('spin_wheel_'.$k, $v);
        }
    }

    protected function inCart(int $price = 2000): void
    {
        $this->post('/cart/add/'.$this->product(['price' => $price])->slug, ['qty' => 1]);
    }

    protected function checkoutData(array $extra = []): array
    {
        return array_merge([
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ], $extra);
    }

    public function test_the_wheel_is_absent_until_the_owner_switches_it_on(): void
    {
        $this->inCart();

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page->where('spin', null));
        $this->postJson('/checkout/spin')->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(0, Coupon::count());
    }

    public function test_checkout_shows_the_slices_but_never_their_odds(): void
    {
        $this->wheel();
        $this->inCart();

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('spin.segments', 2)
            ->where('spin.segments.1.label', '10% OFF')
            ->missing('spin.segments.1.weight')
            ->where('spin.result', null)
            ->where('spin.blocked', null));
    }

    public function test_a_prize_is_minted_and_applied_to_the_order(): void
    {
        $this->wheel();
        $this->inCart(2000);

        $res = $this->postJson('/checkout/spin')->assertOk()
            ->assertJson(['ok' => true, 'index' => 1, 'result' => ['won' => true, 'applied' => true, 'live' => true, 'label' => '10% OFF']]);

        $coupon = Coupon::firstOrFail();
        $this->assertSame(SpinWheel::SOURCE, $coupon->source);
        $this->assertSame($coupon->code, $res->json('result.code'));
        $this->assertStringStartsWith('SPIN', $coupon->code);
        $this->assertSame(1, $coupon->usage_limit);
        $this->assertTrue($coupon->expires_at->isFuture());

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);
        $this->assertSame(200.0, $cart->couponDiscount());

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon.code', $coupon->code)
            ->where('spin.result.applied', true));
    }

    public function test_a_prize_lasts_twenty_minutes_and_says_when_it_ends(): void
    {
        // Owner, 2026-11-28: "After spinning, show times to user so they are
        // aware for how long the offer stands (make it 20 mins)".
        $this->wheel();
        $this->inCart(2000);

        $res = $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $coupon = Coupon::firstOrFail();
        $this->assertEqualsWithDelta(now()->addMinutes(20)->timestamp, $coupon->expires_at->timestamp, 2);
        $this->assertSame($coupon->expires_at->timestamp, $res->json('result.expiresAt'));

        // Twenty-one minutes on: the prize is gone, and the bag pays full price.
        $this->travel(21)->minutes();
        $this->app->forgetInstance(CartService::class);
        $this->assertSame(0.0, app(CartService::class)->couponDiscount());
        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('spin.result.live', false)
            ->where('spin.result.expiresAt', null)
            ->where('spin.result.note', 'This prize has expired.'));

        // …but the spin still holds the wheel for the owner's hours.
        $this->postJson('/checkout/spin')->assertJson(['ok' => false, 'message' => 'You have already spun the wheel.']);
    }

    public function test_one_spin_per_shopper(): void
    {
        $this->wheel();
        $this->inCart();

        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);
        $this->postJson('/checkout/spin')->assertJson(['ok' => false, 'result' => ['won' => true]]);

        $this->assertSame(1, Coupon::count());
    }

    public function test_a_no_prize_slice_gives_nothing(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 1],
            ['label' => '10% OFF', 'type' => 'percent', 'value' => 10, 'weight' => 0],
        ]);
        $this->inCart();

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'index' => 0, 'result' => ['won' => false, 'code' => null]]);
        $this->assertSame(0, Coupon::count());
    }

    public function test_a_free_delivery_slice_makes_delivery_free(): void
    {
        $this->wheel([
            ['label' => 'Free delivery', 'type' => 'free_delivery', 'weight' => 1],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ]);
        $this->inCart(500);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page->where('freeShipping', true));
    }

    public function test_the_prize_is_spent_by_the_order(): void
    {
        $this->wheel();
        $this->inCart(2000);
        $code = $this->postJson('/checkout/spin')->json('result.code');

        $this->post('/checkout', $this->checkoutData())->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame($code, $order->coupon_code);
        $this->assertSame(1, Coupon::where('code', $code)->value('used_count'));
    }

    public function test_one_prize_per_phone_number(): void
    {
        $this->wheel();
        $this->inCart(2000);
        $this->postJson('/checkout/spin');
        $this->post('/checkout', $this->checkoutData())->assertRedirect();

        // A fresh browser the next day (no session, no cookie, and past the
        // duplicate-order window): a second spin, and a second prize.
        $this->travel(1)->days();
        $this->flushSession();
        $this->app->forgetInstance(CartService::class);
        $this->post('/cart/add/ring', ['qty' => 1]);
        $second = $this->postJson('/checkout/spin')->assertJson(['ok' => true])->json('result.code');

        $this->post('/checkout', $this->checkoutData())
            ->assertRedirect(route('cart'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, $second));

        $this->assertSame(1, Order::count());
    }

    public function test_a_number_known_to_have_used_a_prize_is_told_before_spinning(): void
    {
        $this->wheel();
        $prize = Coupon::create(['code' => 'SPINOLD', 'source' => SpinWheel::SOURCE, 'type' => 'percent', 'value' => 5, 'applies_to' => 'all', 'is_active' => true]);
        Order::forceCreate([
            'order_number' => 'NC-1', 'customer_name' => 'A', 'customer_phone' => '01712345678',
            'shipping_address' => 'x', 'subtotal' => 100, 'total' => 100, 'coupon_code' => $prize->code,
        ]);
        $this->inCart();
        app(CartService::class)->rememberCheckoutPhone('01712345678');

        $this->postJson('/checkout/spin')->assertJson(['ok' => false, 'message' => 'This number has already used its wheel prize.']);
    }

    public function test_a_code_she_typed_keeps_the_wheel_away(): void
    {
        $this->wheel();
        Coupon::create(['code' => 'MINE', 'type' => 'percent', 'value' => 15, 'applies_to' => 'all', 'is_active' => true]);
        $this->inCart();
        $this->post('/cart/coupon', ['code' => 'MINE']);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page->where('spin', null));
        $this->postJson('/checkout/spin')->assertJson(['ok' => false]);
        $this->assertSame(1, Coupon::count());
    }

    public function test_a_prize_waits_for_the_minimum_order(): void
    {
        $this->wheel(null, ['min_cart' => 1500]);
        $this->inCart(1000);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => ['won' => true, 'applied' => false]]);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon', null)
            ->where('spin.result.note', 'Add ৳500 more — it comes off on orders of ৳1,500+.'));
    }

    // ── A prize's own minimum order (owner, 2026-11-05) ─────────────────────

    /** ৳100 off that needs a ৳1,000 order, and nothing else can come up. */
    protected function bigPrizeWheel(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0, 'min_order' => 999],
            ['label' => '৳100 OFF', 'type' => 'flat', 'value' => 100, 'weight' => 1, 'min_order' => 1000],
        ]);
    }

    public function test_the_wheel_prints_what_each_prize_needs(): void
    {
        $this->bigPrizeWheel();
        $this->inCart(450);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('spin.segments.1.min', '৳1,000+')
            // A "no prize" slice needs nothing, whatever was typed into it.
            ->where('spin.segments.0.min', null));
    }

    public function test_a_small_bag_wins_the_big_prize_but_does_not_get_it_yet(): void
    {
        $this->bigPrizeWheel();
        $this->inCart(450);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => [
            'won' => true, 'applied' => false, 'min' => '৳1,000',
            'note' => 'Add ৳550 more — it comes off on orders of ৳1,000+.',
        ]]);
        $this->assertEquals(1000, Coupon::firstOrFail()->min_order);

        $this->app->forgetInstance(CartService::class);
        $this->assertSame(0.0, app(CartService::class)->couponDiscount());

        // Another ৳600 piece takes the bag past ৳1,000, and the ৳100 comes off.
        $this->post('/cart/add/'.$this->product(['name' => 'Studs', 'slug' => 'studs', 'price' => 600])->slug, ['qty' => 1]);
        $this->app->forgetInstance(CartService::class);
        $this->assertSame(100.0, app(CartService::class)->couponDiscount());
    }

    public function test_an_empty_bag_is_told_what_the_prize_needs(): void
    {
        $this->bigPrizeWheel();

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => [
            'note' => 'Saved for you — it comes off on orders of ৳1,000 or more.',
        ]]);
    }

    public function test_the_wheel_wide_minimum_is_a_floor_under_each_prize(): void
    {
        $this->wheel([
            ['label' => '5% OFF', 'type' => 'percent', 'value' => 5, 'weight' => 1, 'min_order' => 300],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ], ['min_cart' => 800]);
        $this->inCart(450);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);
        $this->assertEquals(800, Coupon::firstOrFail()->min_order);
    }

    // ── While browsing ──────────────────────────────────────────────────────

    public function test_every_storefront_page_carries_the_wheel(): void
    {
        $this->wheel(null, ['popup_delay' => 30, 'popup_pages' => 3]);
        $this->product();

        $this->get('/shop')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('chrome.spin.segments', 2)
            ->where('chrome.spin.popup', ['delay' => 30, 'pages' => 3])
            ->where('chrome.spin.url', route('checkout.spin')));
    }

    public function test_the_popup_can_be_switched_off(): void
    {
        $this->wheel(null, ['popup' => false]);
        $this->product();

        $this->get('/shop')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('chrome.spin.popup', null)
            ->has('chrome.spin.segments'));
    }

    public function test_a_shopper_can_spin_before_adding_anything(): void
    {
        $this->wheel();

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => [
            'won' => true, 'applied' => false, 'note' => 'Saved for you — it comes off automatically at checkout.',
        ]]);

        // The prize was waiting in her session; it applies once there is a bag.
        $this->inCart(2000);
        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon.code', Coupon::firstOrFail()->code)
            ->where('spin.result.applied', true));
    }

    // ── Free gift ───────────────────────────────────────────────────────────

    protected function giftWheel(Product $gift): void
    {
        $this->wheel([
            ['label' => 'Free gift', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ]);
    }

    public function test_a_gift_goes_into_the_bag_and_comes_off_with_an_order(): void
    {
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 300]);
        $this->giftWheel($gift);
        $this->inCart(2000);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => [
            'won' => true, 'applied' => true, 'gift' => ['name' => 'Pouch'],
        ]]);

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);
        $this->assertTrue($cart->items()->contains(fn ($i) => $i['product_id'] === $gift->id && $i['qty'] === 1));
        $this->assertSame(300.0, $cart->couponDiscount());

        // The order carries the gift line, and the gift's stock comes off.
        $this->post('/checkout', $this->checkoutData())->assertRedirect();
        $this->assertSame(1, Order::firstOrFail()->items()->where('product_id', $gift->id)->count());
        $this->assertSame(49, $gift->fresh()->stock_quantity);
    }

    public function test_a_gift_on_its_own_is_not_free(): void
    {
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 300]);
        $this->giftWheel($gift);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon', null)
            ->where('spin.result.note', 'Add any piece you love — the gift comes free with it.'));
    }

    public function test_the_gift_can_be_the_piece_she_is_buying(): void
    {
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 300]);
        $this->giftWheel($gift);
        $this->post('/cart/add/pouch', ['qty' => 1]);

        // One paid, one won: the second pouch is the free one.
        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => ['applied' => true]]);

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);
        $this->assertSame(2, (int) $cart->items()->sum('qty'));
        $this->assertSame(300.0, $cart->couponDiscount());
    }

    public function test_a_gift_is_not_discounted_twice_under_a_percentage_offer(): void
    {
        // Review 2026-11-28: the 20% offer took ৳100 off the ৳500 gift, then
        // the gift coupon took the full ৳500 — the extra ৳100 came off the
        // ring. A ৳1,000 ring and a free ৳500 gift under 20% off is ৳800.
        \App\Models\Offer::create([
            'title' => '20% off everything', 'type' => 'order_percent', 'applies_to' => 'all',
            'percent' => 20, 'is_active' => true,
        ]);
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 500]);
        $this->giftWheel($gift);
        $this->inCart(1000);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => ['applied' => true]]);

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);
        $this->assertSame(1500.0, $cart->subtotal());
        $this->assertSame(200.0, $cart->promoDiscount());
        $this->assertSame(500.0, $cart->couponDiscount());
        $this->assertSame(800.0, round($cart->subtotal() - $cart->discount(), 2));

        $this->post('/checkout', $this->checkoutData())->assertRedirect();
        $this->assertSame(800.0, (float) Order::firstOrFail()->subtotal - (float) Order::firstOrFail()->discount);
    }

    public function test_a_gift_that_lost_to_another_coupon_sits_out_the_second_pass(): void
    {
        // Review 2026-11-29. With the gift held out, a 70% automatic coupon
        // beats the ৳500 gift, so the bag is priced again with the gift unit
        // back in. That second pass must never hand the win back to the gift
        // coupon (the offers have now taken their share of the gift unit too):
        // the gift coupon sits it out, and the gift is an ordinary paid piece.
        \App\Models\Offer::create([
            'title' => '20% off everything', 'type' => 'order_percent', 'applies_to' => 'all',
            'percent' => 20, 'is_active' => true,
        ]);
        Coupon::create([
            'code' => 'AUTO70', 'type' => 'percent', 'value' => 70, 'applies_to' => 'all',
            'is_active' => true, 'auto_apply' => true,
        ]);
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 500]);
        $this->giftWheel($gift);
        $this->inCart(1000);
        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);

        $this->assertSame('AUTO70', $cart->coupon()?->code);
        $this->assertSame(1500.0, $cart->subtotal());
        // 20% of ৳1,500, then 70% of the ৳1,200 left.
        $this->assertSame(300.0, $cart->promoDiscount());
        $this->assertSame(840.0, $cart->couponDiscount());
        $this->assertSame(360.0, round($cart->subtotal() - $cart->discount(), 2));
    }

    public function test_a_gift_waiting_for_its_minimum_still_gets_the_offer(): void
    {
        // The coupon does not apply yet (the bag is under the prize's ৳2,000
        // minimum), so the gift is not held out of the offer for nothing.
        \App\Models\Offer::create([
            'title' => '20% off everything', 'type' => 'order_percent', 'applies_to' => 'all',
            'percent' => 20, 'is_active' => true,
        ]);
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 500]);
        $this->wheel([
            ['label' => 'Free gift', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1, 'min_order' => 2000],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ]);
        $this->inCart(1000);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => ['applied' => false]]);

        $this->app->forgetInstance(CartService::class);
        $cart = app(CartService::class);
        $this->assertSame(0.0, $cart->couponDiscount());
        $this->assertSame(300.0, $cart->promoDiscount());
    }

    public function test_a_gift_never_counts_towards_its_own_minimum(): void
    {
        // Owner, 2026-11-30: a "৳2,000+" gift needs ৳2,000 she pays for. A
        // ৳1,600 ring plus the ৳500 gift reads ৳2,100, and used to win it.
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 500]);
        $this->wheel([
            ['label' => 'Free gift', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1, 'min_order' => 2000],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
        ]);
        $this->inCart(1600);

        $spin = $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'result' => ['applied' => false]]);
        // Told the real shortfall: ৳400 more of things she pays for.
        $this->assertStringContainsString('400', (string) $spin->json('result.note'));
        $this->app->forgetInstance(CartService::class);
        $this->assertSame(0.0, app(CartService::class)->couponDiscount());

        // ৳400 more of real goods, and the gift comes off.
        $this->post('/cart/add/'.$this->product(['name' => 'Studs', 'slug' => 'studs', 'price' => 400])->slug, ['qty' => 1]);
        $this->app->forgetInstance(CartService::class);
        $this->assertSame(500.0, app(CartService::class)->couponDiscount());
    }

    public function test_a_prize_that_ran_out_before_place_order_sends_her_back_instead_of_charging_more(): void
    {
        // Review 2026-11-28: the checkout showed ৳1,800 + delivery with the
        // 10% prize; it expired while she typed, and the order was written at
        // ৳2,000 + delivery without a word.
        $this->wheel();
        $this->inCart(2000);
        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);
        $this->app->forgetInstance(CartService::class);
        $delivery = app(CartService::class)->shipping(true);
        $shown = 1800 + $delivery;

        Coupon::query()->update(['expires_at' => now()->subMinute()]);

        $this->post('/checkout', $this->checkoutData(['shown_total' => $shown]))
            ->assertRedirect('/cart')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Your total is now '.money(2000 + $delivery)));
        $this->assertSame(0, Order::count());
    }

    public function test_a_total_lower_than_shown_still_goes_through(): void
    {
        // The page priced before it knew her number; anything that lowers the
        // total by the time she orders is hers to keep.
        $this->inCart(2000);

        $this->post('/checkout', $this->checkoutData(['shown_total' => 2500]))->assertRedirect();
        $this->assertSame(1, Order::count());
        $this->assertSame(2000.0 + app(CartService::class)->shipping(true), (float) Order::first()->total);
    }

    public function test_a_sold_out_gift_is_never_won(): void
    {
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 300, 'stock_quantity' => 0]);
        $this->wheel([
            ['label' => 'Free gift', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1000],
            ['label' => 'Try again', 'type' => 'none', 'weight' => 1],
        ]);
        $this->inCart(2000);

        $this->postJson('/checkout/spin')->assertJson(['ok' => true, 'index' => 1, 'result' => ['won' => false]]);
        $this->assertSame(0, Coupon::count());
    }

    public function test_the_odds_follow_the_weights(): void
    {
        $this->wheel([
            ['label' => 'A', 'type' => 'percent', 'value' => 5, 'weight' => 3],
            ['label' => 'B', 'type' => 'none', 'weight' => 1],
            ['label' => 'Never', 'type' => 'flat', 'value' => 999, 'weight' => 0],
        ]);

        $wheel = app(SpinWheel::class);
        $pick = (new \ReflectionMethod($wheel, 'pick'));
        $counts = [0, 0, 0];
        for ($i = 0; $i < 4000; $i++) {
            $counts[$pick->invoke($wheel, $wheel->segments())]++;
        }

        $this->assertSame(0, $counts[2]);
        $this->assertEqualsWithDelta(0.75, $counts[0] / 4000, 0.05);
    }

    // ── Admin ───────────────────────────────────────────────────────────────

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'wheel@admin.test'],
            ['name' => 'Owner', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    public function test_the_owner_sets_the_slices_in_offers(): void
    {
        $this->actingAs($this->admin())->get(route('admin.offers.index'))
            ->assertOk()->assertSee('Spin & win wheel');

        $this->actingAs($this->admin())->post(route('admin.offers.spin-wheel'), [
            'enabled' => 1, 'once_per_phone' => 1, 'title' => 'Ghurao, jeto!', 'valid_hours' => 48, 'valid_minutes' => 30, 'min_cart' => 0,
            'segments' => [
                ['label' => '', 'type' => 'percent', 'value' => 15, 'weight' => 5, 'color' => '#112233', 'min_order' => 1200],
                ['label' => 'Oops', 'type' => 'none', 'value' => '', 'weight' => 5, 'color' => '#abcdef'],
                ['label' => 'Broken', 'type' => 'flat', 'value' => '', 'weight' => 5],
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $wheel = app(SpinWheel::class);
        $this->assertTrue($wheel->enabled());
        $this->assertSame('Ghurao, jeto!', $wheel->title());
        $this->assertSame(48, $wheel->validHours());
        $this->assertSame(30, $wheel->validMinutes());
        // A ৳ slice with no amount is dropped; a blank label is written for her.
        $this->assertCount(2, $wheel->segments());
        $this->assertSame('15% OFF', $wheel->segments()[0]['label']);
        $this->assertSame(1200.0, $wheel->segments()[0]['min_order']);
        $this->assertNull($wheel->segments()[1]['min_order']);
        $this->assertSame('#ABCDEF', $wheel->segments()[1]['color']);
    }

    public function test_a_gift_slice_needs_its_piece(): void
    {
        $gift = $this->product(['name' => 'Pouch', 'slug' => 'pouch', 'price' => 300]);

        $this->actingAs($this->admin())->post(route('admin.offers.spin-wheel'), [
            'enabled' => 1, 'valid_hours' => 24, 'popup' => 1, 'popup_delay' => 15, 'popup_pages' => 2,
            'segments' => [
                ['label' => 'Gift', 'type' => 'free_gift', 'weight' => 1],
                ['label' => 'No', 'type' => 'none', 'weight' => 1],
            ],
        ])->assertSessionHasErrors('segments.0.product_id');

        $this->actingAs($this->admin())->post(route('admin.offers.spin-wheel'), [
            'enabled' => 1, 'valid_hours' => 24, 'popup' => 1, 'popup_delay' => 15, 'popup_pages' => 2,
            'segments' => [
                ['label' => '', 'type' => 'free_gift', 'product_id' => $gift->id, 'weight' => 1],
                ['label' => 'No', 'type' => 'none', 'weight' => 1],
            ],
        ])->assertSessionHas('success');

        $wheel = app(SpinWheel::class);
        $this->assertSame($gift->id, $wheel->segments()[0]['product_id']);
        $this->assertSame('Free gift', $wheel->segments()[0]['label']);
        $this->assertSame(['delay' => 15, 'pages' => 2], $wheel->popup());
    }

    public function test_a_wheel_with_no_prize_cannot_go_live(): void
    {
        $this->actingAs($this->admin())->post(route('admin.offers.spin-wheel'), [
            'enabled' => 1, 'valid_hours' => 24,
            'segments' => [
                ['label' => 'No', 'type' => 'none', 'weight' => 1],
                ['label' => 'Nope', 'type' => 'none', 'weight' => 1],
            ],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertFalse(app(SpinWheel::class)->enabled());
    }
}
