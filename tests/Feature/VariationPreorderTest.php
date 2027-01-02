<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Services\Api\CatalogApi;
use App\Services\CartService;
use App\Support\Storefront\ProductCardData;
use App\Support\Storefront\QuickPickData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pre-orders for one variation (owner, 2 Jan 2027): black takes them, brown
 * stays an ordinary option.
 */
class VariationPreorderTest extends TestCase
{
    use RefreshDatabase;

    private Product $bag;

    private ProductVariant $brown;

    private ProductVariant $black;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bag = Product::create([
            'name' => 'Leather Box', 'status' => 'published', 'price' => 1000, 'has_variants' => true,
            'category_id' => Category::create(['name' => 'Boxes', 'is_active' => true])->id,
            'options' => [['name' => 'Colour', 'values' => ['Brown', 'Black']]],
            'manage_stock' => true, 'stock_quantity' => 3, 'in_stock' => true,
        ]);
        $this->brown = $this->variant('Brown', 3, false);
        $this->black = $this->variant('Black', 0, true);
    }

    private function variant(string $colour, int $stock, bool $preorder): ProductVariant
    {
        return $this->bag->variants()->create([
            'attributes' => ['Colour' => $colour], 'price' => 1000, 'stock_quantity' => $stock,
            'is_preorder' => $preorder, 'is_active' => true,
        ]);
    }

    private function asOwner(): void
    {
        $this->actingAs(User::create([
            'name' => 'Owner', 'email' => 'owner@variation.test', 'password' => bcrypt('secret'), 'role' => 'admin',
        ]));
    }

    private function buy(ProductVariant $variant, int $qty): ?Order
    {
        app(CartService::class)->clear();
        $this->post(route('cart.add', $this->bag), ['variant_id' => $variant->id, 'qty' => $qty]);
        $before = Order::max('id');
        $this->post(route('checkout.store'), [
            'name' => 'Rahima', 'phone' => '01711'.random_int(100000, 999999), 'address' => 'House 1, Road 2, Dhanmondi, Dhaka',
        ]);

        return Order::where('id', '>', (int) $before)->first();
    }

    public function test_the_product_page_offers_black_as_a_pre_order_and_brown_as_usual(): void
    {
        $this->get(route('product.show', $this->bag))->assertOk()->assertInertia(fn ($page) => $page
            ->where('pp.preorder', false)
            ->where('pp.variants.0.inStock', true)->where('pp.variants.0.preorder', false)
            ->where('pp.variants.1.inStock', true)->where('pp.variants.1.preorder', true)
            ->where('product.available', true)
            ->has('product.preorder.eta'));

        $pick = QuickPickData::make($this->bag->fresh());
        $this->assertSame([false, true], array_column($pick['variants'], 'preorder'));
        $this->assertFalse($pick['preorder'], 'brown is in stock, so the piece is not a pre-order');
    }

    public function test_black_sells_past_zero_and_the_order_says_it_is_a_pre_order(): void
    {
        $order = $this->buy($this->black, 5);

        $this->assertNotNull($order);
        $this->assertTrue($order->items->first()->is_preorder);
        $this->assertSame(-5, $this->black->fresh()->stock_quantity);

        // The five owed black ones took nothing off the three brown ones.
        $this->assertSame(3, $this->bag->fresh()->stock_quantity);
        $this->assertTrue($this->bag->fresh()->isAvailable());
    }

    public function test_brown_still_stops_at_its_stock(): void
    {
        $this->assertNull($this->buy($this->brown, 4));
        $this->assertSame(3, $this->brown->fresh()->stock_quantity);

        $order = $this->buy($this->brown, 2);
        $this->assertFalse($order->items->first()->is_preorder);
        $this->assertSame(1, $this->brown->fresh()->stock_quantity);
        $this->assertSame(1, $this->bag->fresh()->stock_quantity);
    }

    public function test_cancelling_a_pre_order_gives_back_what_was_owed_and_no_more(): void
    {
        $order = $this->buy($this->black, 5);
        app(TransitionOrderStatus::class)->adjustStock($order, 1);

        $this->assertSame(0, $this->black->fresh()->stock_quantity);
        $this->assertSame(3, $this->bag->fresh()->stock_quantity);

        // Stock landed meanwhile, and the tick came off: back to counting.
        $this->black->update(['stock_quantity' => 4, 'is_preorder' => false]);
        $this->bag->update(['stock_quantity' => 7]);
        app(TransitionOrderStatus::class)->adjustStock($order, -1, true);
        $this->assertSame(0, $this->black->fresh()->stock_quantity);
        $this->assertSame(3, $this->bag->fresh()->stock_quantity);
    }

    public function test_the_bag_and_the_checkout_name_the_pre_order(): void
    {
        $cart = app(CartService::class);
        $cart->add($this->bag, $this->brown, 1);
        $cart->add($this->bag, $this->black, 1);

        $this->assertSame(['Brown', 'Black, Pre-order'], array_values($cart->lineOptions()));
        // "+" stops at the stock for brown and nowhere for black.
        $this->assertSame([$cart->items()->firstWhere('variant_id', $this->brown->id)['key'] => 3], $cart->stockCeilings());

        $this->get(route('cart'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('items.1.attributes', 'Black, Pre-order'));
        $this->getJson(route('cart.mini'))->assertOk()->assertJsonPath('items.1.options', 'Black, Pre-order');
    }

    public function test_a_card_calls_it_a_pre_order_only_once_brown_is_gone(): void
    {
        $this->assertFalse(ProductCardData::make($this->bag->fresh())['preorder']);

        $this->brown->update(['stock_quantity' => 0]);
        $this->bag->update(['stock_quantity' => 0, 'in_stock' => false]);
        $this->assertTrue(ProductCardData::make($this->bag->fresh())['preorder']);

        $sold = fn () => collect(app(AdminAlerts::class)->all())->contains(fn ($a) => str_contains($a['title'] ?? '', 'sold out'));
        AdminAlerts::flush();
        $this->assertFalse($sold(), 'still selling, so nothing to ask the owner');

        $this->black->update(['is_preorder' => false]);
        AdminAlerts::flush();
        $this->assertTrue($sold());
        $this->assertFalse($this->bag->fresh()->isBuyable());
    }

    public function test_a_pre_order_only_offer_reaches_black_and_not_brown(): void
    {
        $this->bag->update(['quantity_offers' => [
            ['min_qty' => 1, 'type' => 'percent', 'value' => 10, 'preorder_only' => true],
        ]]);

        $this->assertSame([], CartService::lineFor($this->bag, $this->brown)['offers']);
        $this->assertSame(10.0, CartService::lineFor($this->bag, $this->black)['offers'][0]['percent']);
        $this->assertNotNull($this->buy($this->black, 1), 'checkout agrees with the offer the bag carries');
    }

    public function test_the_admin_form_saves_the_tick_per_variation(): void
    {
        $this->asOwner();
        $row = fn (string $colour, int $stock, array $more = []) => ['attrs' => ['Colour' => $colour], 'price' => 1000, 'stock' => $stock] + $more;
        $save = fn (array $variants) => $this->put(route('admin.products.update', $this->bag), [
            'name' => 'Leather Box', 'status' => 'published', 'product_type' => 'variable',
            'attributes' => [['name' => 'Colour', 'values' => 'Brown, Black']], 'variants' => $variants,
        ])->assertSessionHasNoErrors();

        // Two black ones are owed: the form posts that count back as it stands.
        $this->black->update(['stock_quantity' => -2]);
        $save([$row('Brown', 3, ['preorder' => '1']), $row('Black', -2)]);
        $this->assertTrue($this->brown->fresh()->is_preorder);
        $this->assertFalse($this->black->fresh()->is_preorder);
        $this->assertSame(3, $this->bag->fresh()->stock_quantity, 'the two owed are not taken off the three on the shelf');

        $this->get(route('admin.products.index', ['preorder' => 'yes']))->assertOk()->assertSee('Pre-order: Brown');
        $this->assertCount(0, $this->get(route('admin.products.index', ['preorder' => 'no']))->viewData('products'));
    }

    public function test_an_order_from_the_admin_takes_the_pre_order_too(): void
    {
        $this->asOwner();
        $order = $this->buy($this->black, 1);

        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Ordered as a pre-order');
        $this->get(route('admin.orders.index'))->assertOk()->assertSee('Leather Box (Black)');

        // A price fix on a variation that owes units posts its stock back as it is.
        $this->patchJson(route('admin.products.variant-quick', [$this->bag, $this->black]), ['price' => 1200, 'stock_quantity' => -1])
            ->assertOk()->assertJson(['stock_quantity' => -1, 'product_stock' => 3]);
    }

    public function test_an_api_rebuild_that_does_not_mention_pre_orders_keeps_them(): void
    {
        $api = app(CatalogApi::class);
        $rows = [['attributes' => ['Colour' => 'Brown'], 'stock' => 3], ['attributes' => ['Colour' => 'Black'], 'stock' => 0]];

        $kept = $api->setVariants($this->bag, [], $rows);
        $this->assertSame([false, true], $kept->variants->pluck('is_preorder')->all());

        $rows[1]['is_preorder'] = false;
        $off = $api->setVariants($this->bag->fresh(), [], $rows);
        $this->assertSame([false, false], $off->variants->pluck('is_preorder')->all());
    }

    /** The whole piece on pre-order with a colour at zero: its button stayed dead. */
    public function test_a_whole_piece_on_pre_order_sells_its_empty_variations(): void
    {
        $this->black->update(['is_preorder' => false]);
        $this->bag->update(['is_preorder' => true]);

        $this->get(route('product.show', $this->bag))->assertInertia(fn ($page) => $page
            ->where('pp.preorder', true)->where('pp.variants.1.inStock', true));
        $this->assertNotNull($this->buy($this->black, 1));
    }
}
