<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CartService;
use App\Support\ExitOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The checkout's last-chance offer and the reassurance under Place order
 * (owner, 2026-11-29).
 */
class ExitOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function inCart(int $price = 2000): void
    {
        $p = Product::create([
            'name' => 'Ring', 'slug' => 'ring-'.uniqid(), 'status' => 'published', 'price' => $price,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1]);
    }

    protected function live(array $settings = []): void
    {
        Setting::put('exit_offer_enabled', true);
        foreach ($settings as $k => $v) {
            Setting::put('exit_offer_'.$k, $v);
        }
    }

    protected function checkoutData(array $extra = []): array
    {
        return array_merge([
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ], $extra);
    }

    public function test_it_is_off_until_the_owner_switches_it_on(): void
    {
        $this->inCart();

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page->where('exitOffer', null));
        $this->postJson('/checkout/exit-offer')->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(0, Coupon::count());
    }

    public function test_claiming_free_delivery_puts_a_code_on_the_order(): void
    {
        $this->live();
        $this->inCart(500);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exitOffer.cta', 'Claim free delivery')
            ->where('freeShipping', false));

        $res = $this->postJson('/checkout/exit-offer')->assertOk()->assertJson(['ok' => true]);

        $coupon = Coupon::sole();
        $this->assertSame(ExitOffer::SOURCE, $coupon->source);
        $this->assertStringStartsWith('STAY', $coupon->code);
        $this->assertSame($coupon->code, $res->json('code'));
        $this->assertTrue((bool) $coupon->free_shipping);
        $this->assertTrue($coupon->expires_at->isFuture());

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon.code', $coupon->code)
            ->where('freeShipping', true)
            // Shown once: claimed, it is gone.
            ->where('exitOffer', null));
    }

    public function test_a_taka_offer_comes_off_the_order(): void
    {
        $this->live(['type' => 'flat', 'value' => 150]);
        $this->inCart(2000);

        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => true]);

        $this->app->forgetInstance(CartService::class);
        $this->assertSame(150.0, app(CartService::class)->couponDiscount());
    }

    public function test_it_is_claimed_only_once(): void
    {
        $this->live();
        $this->inCart();

        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => true]);
        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => false]);
        $this->assertSame(1, Coupon::count());
    }

    public function test_it_never_replaces_a_code_already_on_the_order(): void
    {
        $this->live();
        $this->inCart();
        Coupon::create(['code' => 'HELLO10', 'type' => 'percent', 'value' => 10, 'applies_to' => 'all', 'is_active' => true]);
        $this->post('/cart/coupon', ['code' => 'HELLO10']);

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coupon.code', 'HELLO10')
            ->where('exitOffer', null));
        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => false]);
        $this->assertSame(0, Coupon::where('source', ExitOffer::SOURCE)->count());
    }

    public function test_one_per_phone_number(): void
    {
        $this->live(['type' => 'flat', 'value' => 100]);
        $this->inCart();
        $this->postJson('/checkout/exit-offer');
        $this->post('/checkout', $this->checkoutData())->assertRedirect();
        $this->assertSame(1, Order::count());

        // A new visit (no session, no cookie) gets a fresh code — but the
        // number that already used one cannot use another.
        $this->flushSession();
        $this->inCart();
        $this->postJson('/checkout/exit-offer')->assertJson(['ok' => true]);
        $second = Coupon::where('source', ExitOffer::SOURCE)->latest('id')->first();

        $this->assertTrue($second->customerLimitReached('01712345678'));
        $this->assertFalse($second->customerLimitReached('01812345678'));
    }

    public function test_the_checkout_carries_the_reassurance_strip(): void
    {
        $this->inCart();

        $this->get('/checkout')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('trust.returnText', "Don't love it? Easy return within 3 days")
            ->has('trust.arrives.inside')
            ->has('trust.arrives.outside')
            ->where('trust.customers', null)   // too few buyers to say anything
            ->missing('trust.rating'));
    }

    public function test_the_owner_sets_it_up_on_the_offers_page(): void
    {
        $admin = User::create(['name' => 'Owner', 'email' => 'o@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.offers.exit-offer'), [
            'enabled' => '1', 'type' => 'flat', 'value' => 120, 'minutes' => 45,
            'return_text' => 'Return within 7 days',
        ])->assertRedirect()->assertSessionHas('success');

        $offer = app(ExitOffer::class);
        $this->assertTrue($offer->enabled());
        $this->assertSame('flat', $offer->type());
        $this->assertSame(120.0, $offer->value());
        $this->assertSame(45, $offer->validMinutes());
        $this->assertSame('Return within 7 days', Setting::get('checkout_return_text'));

        $this->actingAs($admin)->get(route('admin.offers.index'))->assertOk()->assertSee('Last-chance offer at checkout');
    }
}
