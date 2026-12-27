<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\SavedCart;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The bag outlives the session.
 *
 * Review of 27 Dec 2026: the bag lived only in the session, and a session
 * ends after two idle hours, so a shopper who added a piece in the morning
 * came back in the evening to an empty bag. CartService now keeps a copy
 * under the visitor cookie and puts it back when a new session starts.
 *
 * A "new session" here is flushSession(): same browser (same cookies), no
 * session data left.
 */
class SavedCartTest extends TestCase
{
    use RefreshDatabase;

    protected const TOKEN = 'returning-visitor-token-00000000000000000';

    protected function product(array $attrs = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Pearl Drop Earrings',
            'slug' => 'pearl-drop-'.uniqid(),
            'status' => 'published',
            'price' => 1200,
            'manage_stock' => true,
            'stock_quantity' => 10,
            'in_stock' => true,
        ], $attrs));
    }

    public function test_the_bag_comes_back_after_the_session_ends(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);

        $this->post('/cart/add/'.$p->slug, ['qty' => 2])->assertRedirect();
        $this->assertDatabaseHas('saved_carts', ['visitor_token' => self::TOKEN]);

        $this->flushSession();

        $this->get('/cart')->assertOk();
        $this->assertSame(2, app(CartService::class)->count());
        $this->assertSame($p->id, app(CartService::class)->items()->first()['product_id']);
    }

    public function test_a_piece_added_as_the_first_thing_in_a_new_session_joins_the_saved_bag(): void
    {
        $first = $this->product();
        $second = $this->product(['name' => 'Ruby Ring']);
        $this->asSeenBrowser(self::TOKEN);

        $this->post('/cart/add/'.$first->slug, ['qty' => 1])->assertRedirect();
        $this->flushSession();

        // The tab was left open past the session: the add is the first request.
        $this->post('/cart/add/'.$second->slug, ['qty' => 1])->assertRedirect();

        $ids = app(CartService::class)->items()->pluck('product_id')->sort()->values()->all();
        $this->assertSame([$first->id, $second->id], $ids);
    }

    public function test_the_price_is_todays_when_the_bag_comes_back(): void
    {
        $p = $this->product(['price' => 1200]);
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();

        $p->update(['price' => 900]);
        $this->flushSession();
        $this->get('/cart')->assertOk();

        $this->assertEquals(900, app(CartService::class)->items()->first()['price']);
    }

    public function test_a_piece_no_longer_on_sale_is_left_out(): void
    {
        $kept = $this->product();
        $gone = $this->product(['name' => 'Withdrawn Ring']);
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$kept->slug, ['qty' => 1])->assertRedirect();
        $this->post('/cart/add/'.$gone->slug, ['qty' => 1])->assertRedirect();

        $gone->update(['status' => 'draft']);
        $this->flushSession();
        $this->get('/cart')->assertOk();

        $this->assertSame([$kept->id], app(CartService::class)->items()->pluck('product_id')->all());
    }

    public function test_an_order_empties_the_saved_bag_for_good(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();

        $this->post('/checkout', [
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ])->assertRedirect();

        $this->assertDatabaseMissing('saved_carts', ['visitor_token' => self::TOKEN]);

        $this->flushSession();
        $this->get('/cart')->assertOk();
        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_removing_the_last_piece_forgets_the_bag(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();

        $key = app(CartService::class)->items()->keys()->first();
        $this->delete('/cart/remove', ['key' => $key])->assertRedirect();

        $this->assertDatabaseMissing('saved_carts', ['visitor_token' => self::TOKEN]);
    }

    public function test_the_coupon_comes_back_with_the_bag(): void
    {
        $p = $this->product(['price' => 2000]);
        Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();
        $this->post('/cart/coupon', ['code' => 'WELCOME10'])->assertRedirect();
        $this->assertSame('WELCOME10', SavedCart::first()->coupon_code);

        $this->flushSession();
        $this->get('/cart')->assertOk();

        $this->assertSame('WELCOME10', app(CartService::class)->coupon()?->code);
    }

    public function test_someone_elses_browser_does_not_get_the_bag(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();

        $this->flushSession();
        $this->asSeenBrowser('another-visitor-token-0000000000000000000');
        $this->get('/cart')->assertOk();

        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_a_bag_older_than_the_limit_stays_gone(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();
        SavedCart::query()->update(['updated_at' => now()->subDays(SavedCart::KEEP_DAYS + 1)]);

        $this->flushSession();
        $this->get('/cart')->assertOk();

        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_the_assistants_own_cart_is_never_kept(): void
    {
        $p = $this->product();
        $this->asSeenBrowser(self::TOKEN);
        $this->get('/cart')->assertOk();

        CartService::scoped('chat')->add($p, null, 1);

        $this->assertDatabaseCount('saved_carts', 0);
    }
}
