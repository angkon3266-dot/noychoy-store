<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Free delivery from the girl (owner, 27 Dec 2026): to a shopper who comes
 * back from the checkout, and to one whose screen has stood still, whom she
 * first leads to the premium necklaces. A promise on the session that the
 * cart honours wherever it decides delivery; given as often as she is asked
 * until an order has used it, then not again for the owner's number of days.
 * Her size is the owner's to set.
 */
class MascotDeliveryTest extends TestCase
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

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'delivery@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    public function test_she_has_it_to_give_and_knows_where_the_premium_necklaces_are(): void
    {
        Category::create(['name' => 'Necklace', 'slug' => 'necklace', 'is_active' => true]);
        Category::create(['name' => 'Premium Statement Necklace', 'slug' => 'premium-statement-necklace', 'is_active' => true]);
        Cache::forget('mascot_tour_slug');

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.offer.url', route('mascot.delivery'))
            ->where('chrome.mascot.delivery.held', false)
            ->where('chrome.mascot.delivery.tour.url', route('category.show', 'premium-statement-necklace'))
            ->where('chrome.mascot.delivery.tour.after', 20)
            ->where('chrome.mascot.size', 100));
    }

    public function test_with_no_necklace_page_she_leads_nowhere_but_can_still_give_it(): void
    {
        Cache::forget('mascot_tour_slug');

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.tour', null)
            ->where('chrome.mascot.delivery.offer.url', route('mascot.delivery')));
    }

    public function test_claiming_makes_delivery_free_in_the_cart(): void
    {
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $before = app(CartService::class);
        $this->assertGreaterThan(0, $before->shipping());
        $this->assertFalse($before->hasFreeShipping());

        $this->postJson('/gift/delivery')->assertOk()->assertJson(['ok' => true]);

        $cart = new CartService;
        $this->assertTrue($cart->hasMascotFreeDelivery());
        $this->assertTrue($cart->hasFreeShipping());
        $this->assertSame(0.0, $cart->shipping());
        $this->assertSame(0.0, $cart->shipping(true));
        $this->assertSame(0.0, $cart->deliveryCharge());

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.offer', null)
            ->where('chrome.mascot.delivery.held', true));
    }

    public function test_it_sits_beside_her_gift_rather_than_replacing_it(): void
    {
        $this->postJson('/gift/claim')->assertJson(['ok' => true]);
        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $this->post('/cart/add/'.$this->product(1600)->slug, ['qty' => 1]);

        $cart = new CartService;
        $this->assertSame(50.0, $cart->couponDiscount());
        $this->assertSame(0.0, $cart->shipping());
    }

    public function test_the_order_spends_it(): void
    {
        $this->post('/cart/add/'.$this->product(900)->slug, ['qty' => 1]);
        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);

        // What placing an order does to the bag.
        (new CartService)->clear();

        $this->assertFalse((new CartService)->hasMascotFreeDelivery());
    }

    public function test_being_given_it_locks_nothing(): void
    {
        // The first version set a 30-day cookie the moment she gave it, so a
        // shopper given it by the still-screen tour had nothing left to be
        // given on coming back from the checkout (owner: "this doesn't work").
        $given = $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $this->assertNull(collect($given->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'nc_fd')));

        // Asked again while it is held: still yes, and the page says it is held.
        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.held', true)
            ->where('chrome.mascot.delivery.offer', null));

        // The bag emptied without an order: she can give it again.
        (new CartService)->clear();
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.held', false)
            ->where('chrome.mascot.delivery.offer.url', route('mascot.delivery')));
        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);

        // The first version's cookie, still on a phone that was given it then, counts for nothing.
        $this->flushSession();
        $this->withCredentials()->withCookie('nc_fd', '1')->postJson('/gift/delivery')->assertJson(['ok' => true]);
    }

    public function test_an_order_that_used_it_starts_the_wait(): void
    {
        $delivery = app(\App\Support\MascotDelivery::class);

        // An order placed without her promise starts nothing.
        $delivery->spent();
        $this->assertFalse(\Illuminate\Support\Facades\Cookie::hasQueued('nc_fdo'));

        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $delivery->spent();
        $this->assertTrue(\Illuminate\Support\Facades\Cookie::hasQueued('nc_fdo'));
        $this->assertSame(30 * 24 * 60 * 60, \Illuminate\Support\Facades\Cookie::queued('nc_fdo')->getMaxAge());
        $this->assertFalse($delivery->held());

        // That browser, inside the wait: nothing to give.
        $this->flushSession();
        $this->withCredentials()->withCookie('nc_fdo', '1')->postJson('/gift/delivery')->assertOk()->assertJson(['ok' => false]);
        $this->assertFalse((new CartService)->hasMascotFreeDelivery());
        $this->withCookie('nc_fdo', '1')->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.offer', null)
            ->where('chrome.mascot.delivery.held', false));
    }

    public function test_the_owner_can_give_it_on_every_order(): void
    {
        $this->theme(['mascot_delivery_days' => 0]);
        $delivery = app(\App\Support\MascotDelivery::class);

        $this->postJson('/gift/delivery')->assertJson(['ok' => true]);
        $delivery->spent();

        $this->assertFalse(\Illuminate\Support\Facades\Cookie::hasQueued('nc_fdo'));
    }

    public function test_the_owner_can_switch_it_off(): void
    {
        $this->theme(['mascot_delivery' => false]);

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.offer', null)
            ->where('chrome.mascot.delivery.tour', null));
        $this->postJson('/gift/delivery')->assertOk()->assertJson(['ok' => false]);
        $this->assertFalse((new CartService)->hasMascotFreeDelivery());
    }

    public function test_the_owner_sets_her_size_the_wait_and_the_page(): void
    {
        $this->actingAs($this->admin())->get(route('admin.appearance'))
            ->assertOk()
            ->assertSee('name="mascot_size"', false)
            ->assertSee('name="mascot_delivery"', false)
            ->assertSee('name="mascot_delivery_days"', false)
            ->assertSee('name="mascot_tour"', false)
            ->assertSee('name="mascot_tour_seconds"', false)
            ->assertSee('name="mascot_tour_url"', false);

        $this->actingAs($this->admin())
            ->post(route('admin.appearance.update'), [
                'homepage_template' => 'storefront', 'mascot_girl' => '1', 'mascot_delivery' => '1', 'mascot_tour' => '1',
                'mascot_size' => '130', 'mascot_tour_seconds' => '35', 'mascot_tour_url' => '/shop?sort=new', 'mascot_delivery_days' => '7',
            ])
            ->assertSessionHasNoErrors();
        Setting::flushMemo();
        $this->assertSame(7, app(\App\Support\MascotDelivery::class)->againAfterDays());

        auth()->logout();
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.size', 130)
            ->where('chrome.mascot.delivery.tour.after', 35)
            ->where('chrome.mascot.delivery.tour.url', url('/shop?sort=new')));

        // An address on another site is not one she will open.
        $this->actingAs($this->admin())
            ->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'mascot_tour_url' => 'https://example.com/x'])
            ->assertSessionHasErrors('mascot_tour_url');
    }

    // ── The store's free-delivery amount, announced by her (owner, 27 Dec 2026) ──

    public function test_she_announces_the_stores_free_delivery_amount(): void
    {
        Setting::put('free_shipping_threshold', 3000);

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.delivery.big.from', 3000)
            ->where('chrome.mascot.delivery.big.on', false));

        $this->postJson('/cart/add/'.$this->product(2900)->slug, ['qty' => 1])->assertJson(['big_bag' => false]);
        $small = new CartService;
        $this->assertFalse($small->mascotBigBag());
        $this->assertGreaterThan(0, $small->shipping());

        $this->postJson('/cart/add/'.$this->product(100)->slug, ['qty' => 1])->assertJson(['big_bag' => true]);
        $big = new CartService;
        $this->assertTrue($big->mascotBigBag());
        $this->assertSame(0.0, $big->shipping());

        $this->getJson('/cart/mini')->assertOk()->assertJson(['big_bag' => true, 'her_gift' => null]);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.delivery.big.on', true));
    }

    public function test_she_follows_that_amount_and_has_no_rule_of_her_own(): void
    {
        Setting::put('free_shipping_threshold', 5000);
        $this->post('/cart/add/'.$this->product(3200)->slug, ['qty' => 1]);
        $this->assertFalse((new CartService)->mascotBigBag());
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.delivery.big.from', 5000));

        // With the store's promise off no bag is free because of her, however big.
        config(['store.shipping.free_threshold' => null]);
        Setting::put('free_shipping_threshold', null);
        $cart = new CartService;
        $this->assertFalse($cart->mascotBigBag());
        $this->assertGreaterThan(0, $cart->shipping());
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.delivery.big', null));

        // Nor does she announce it when she is switched off.
        Setting::put('free_shipping_threshold', 3000);
        $this->theme(['mascot_girl' => false]);
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.mascot.delivery.big', null));
        $this->assertSame(0.0, (new CartService)->shipping());
    }

    public function test_a_stored_two_minute_wait_becomes_one(): void
    {
        $migration = require database_path('migrations/2026_12_28_000200_mascot_gift_after_one_idle_minute.php');

        $this->theme(['mascot_gift_minutes' => 2, 'mascot_gift_amount' => 50]);
        $migration->up();
        Setting::flushMemo();
        $this->assertEquals(1, Setting::get('theme')['mascot_gift_minutes']);
        $this->assertEquals(50, Setting::get('theme')['mascot_gift_amount']);

        // A wait the owner chose is theirs.
        $this->theme(['mascot_gift_minutes' => 5]);
        $migration->up();
        Setting::flushMemo();
        $this->assertEquals(5, Setting::get('theme')['mascot_gift_minutes']);
    }
}
