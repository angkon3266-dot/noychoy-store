<?php

namespace Tests\Feature;

use App\Models\BlockedPhone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductLove;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The checkout and the loved items as pop-ups over the page (owner, 27 Dec
 * 2026: "study the buy now button … and how it works with immediate pop up").
 * They speak JSON to the same controllers as the pages, so what is asserted
 * here is that both ways in end in the same order.
 */
class QuickCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function piece(string $name = 'Halo Drops', array $attrs = []): Product
    {
        return Product::create($attrs + [
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published',
            'price' => 1450, 'manage_stock' => false, 'in_stock' => true,
        ]);
    }

    protected function details(array $over = []): array
    {
        return $over + [
            'name' => 'Nadia Rahman', 'phone' => '01812345678',
            'address' => 'House 1, Road 2, Dhanmondi', 'is_inside_dhaka' => true,
        ];
    }

    public function test_buy_now_answers_the_popup_with_the_checkout_itself(): void
    {
        $piece = $this->piece();

        $this->postJson(route('cart.buynow', $piece), ['qty' => 2])
            ->assertOk()
            ->assertJsonPath('props.items.0.name', 'Halo Drops')
            ->assertJsonPath('props.items.0.qty', 2)
            ->assertJsonPath('count', 2);
    }

    /** Owner, 28 Dec 2026: − and + on the checkout itself. */
    public function test_a_quantity_changed_on_the_checkout_comes_back_in_its_totals(): void
    {
        $key = $this->postJson(route('cart.buynow', $this->piece()), ['qty' => 1])->json('props.items.0.key');

        $this->patchJson(route('cart.update'), ['key' => $key, 'qty' => 3])->assertOk();

        $this->getJson(route('checkout.quick', ['refresh' => 1]))->assertOk()
            ->assertJsonPath('props.items.0.qty', 3)
            ->assertJsonPath('props.summary.sub', 4350)
            ->assertJsonPath('props.ic.eventId', null)
            ->assertJsonPath('count', 3);

        $this->postJson(route('checkout.store'), $this->details())->assertOk();
        $this->assertSame(3, (int) Order::sole()->items()->sole()->quantity);
    }

    public function test_the_checkout_says_how_many_of_a_piece_can_be_bought(): void
    {
        $counted = $this->piece('Last Three', ['manage_stock' => true, 'stock_quantity' => 3]);

        $this->postJson(route('cart.buynow', $counted), ['qty' => 1])->assertJsonPath('props.items.0.maxQty', 3);
        $this->postJson(route('cart.buynow', $this->piece()), ['qty' => 1])->assertJsonPath('props.items.1.maxQty', null);
    }

    public function test_buy_now_without_the_popup_still_goes_to_the_checkout_page(): void
    {
        $this->post(route('cart.buynow', $this->piece()), ['qty' => 1])
            ->assertRedirect(route('checkout'));
    }

    public function test_the_popup_reads_the_bag_and_says_when_it_is_empty(): void
    {
        $this->getJson(route('checkout.quick'))->assertOk()->assertJsonPath('props', null)->assertJsonPath('count', 0);

        app(CartService::class)->add($this->piece(), null, 1);

        $this->getJson(route('checkout.quick'))->assertOk()
            ->assertJsonPath('props.items.0.name', 'Halo Drops')
            ->assertJsonPath('count', 1);
    }

    public function test_an_order_from_the_popup_is_told_where_its_thank_you_page_is(): void
    {
        app(CartService::class)->add($this->piece(), null, 1);

        $res = $this->postJson(route('checkout.store'), $this->details())->assertOk();

        $order = Order::sole();
        $this->assertSame('01812345678', $order->customer_phone);
        $res->assertExactJson(['redirect' => route('order.confirmation', $order->order_number)]);
    }

    public function test_the_checkout_page_still_places_orders_the_old_way(): void
    {
        app(CartService::class)->add($this->piece(), null, 1);

        $this->post(route('checkout.store'), $this->details())
            ->assertRedirect(route('order.confirmation', Order::sole()->order_number));
    }

    public function test_the_popup_is_told_which_field_to_fix(): void
    {
        app(CartService::class)->add($this->piece(), null, 1);

        $this->postJson(route('checkout.store'), $this->details(['phone' => '123', 'address' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['phone', 'address']);
        $this->assertSame(0, Order::count());
    }

    public function test_a_blocked_number_is_refused_on_the_field(): void
    {
        BlockedPhone::block('01812345678', 'Fake orders');
        app(CartService::class)->add($this->piece(), null, 1);

        $this->postJson(route('checkout.store'), $this->details())
            ->assertStatus(422)->assertJsonValidationErrors(['phone']);
        // Told once, in the answer: the next page must not repeat it.
        $this->assertFalse(session()->has('errors'));
        $this->assertSame(0, Order::count());
    }

    public function test_an_empty_bag_sends_the_popup_to_the_cart(): void
    {
        $this->postJson(route('checkout.store'), $this->details())
            ->assertOk()->assertExactJson(['redirect' => route('cart')]);
    }

    public function test_loved_items_reach_the_header_and_the_popup(): void
    {
        $a = $this->piece('Pearl Studs');
        $b = $this->piece('Moon Ring');
        $gone = $this->piece('Old Piece', ['status' => 'draft']);
        foreach ([$a, $b, $gone] as $p) {
            ProductLove::create(['product_id' => $p->id, 'visitor_token' => 'v-1']);
        }

        // Under its own name: the product page already has a `loved` of its own.
        $this->withCookie('visitor_token', 'v-1')->get(route('shop'))
            ->assertInertia(fn (Assert $page) => $page->where('lovedIds', fn ($ids) => collect($ids)->sort()->values()->all() === [$a->id, $b->id]));
        $this->withCookie('visitor_token', 'v-1')->get(route('product.show', $a))
            ->assertInertia(fn (Assert $page) => $page->has('lovedIds', 2));

        $names = collect($this->withCookie('visitor_token', 'v-1')->withCredentials()->getJson(route('wishlist.mini'))->assertOk()->json('items'))->pluck('name');
        $this->assertEqualsCanonicalizing(['Pearl Studs', 'Moon Ring'], $names->all());
    }

    public function test_remove_in_the_popup_never_adds(): void
    {
        $piece = $this->piece();
        ProductLove::create(['product_id' => $piece->id, 'visitor_token' => 'v-1']);

        foreach ([1, 2] as $press) {
            $this->withCookie('visitor_token', 'v-1')->withCredentials()->postJson(route('product.love', $piece).'?remove=1')
                ->assertOk()->assertJsonPath('loved', false);
        }
        $this->assertSame(0, ProductLove::count());
    }
}
