<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\HomeController;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Support\Storefront\RecentPurchases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Owner, 2026-12-04: the "Farhana in Dhaka purchased …" pop-up, the picture
 * mega-menu and the homepage's Earring Edit.
 */
class StorefrontChromeFeedsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('theme', ['homepage_template' => 'couture']);
        Cache::flush();
    }

    protected function product(string $name, array $attrs = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'earrings'], ['name' => 'Earrings', 'is_active' => true]);
        $p = Product::create(array_merge([
            'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(), 'sku' => uniqid(),
            'price' => 1200, 'category_id' => $category->id, 'status' => 'published', 'stock_quantity' => 5,
        ], $attrs));
        ProductImage::create(['product_id' => $p->id, 'path' => 'products/'.$p->slug.'.webp', 'position' => 1, 'is_primary' => true]);

        return $p;
    }

    protected function order(Product $p, array $attrs = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => (string) random_int(10000, 99999), 'customer_name' => 'Farhana Akter',
            'customer_phone' => '01712345678', 'shipping_address' => 'House 4, Road 2, Mirpur',
            'is_inside_dhaka' => true, 'subtotal' => 1200, 'shipping_cost' => 70, 'discount' => 0,
            'total' => 1270, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'processing', 'source' => 'web',
        ], $attrs));
        $order->items()->create(['product_id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'quantity' => 1, 'subtotal' => $p->price]);

        return $order;
    }

    // ── Recent purchases ────────────────────────────────────────────────────

    public function test_real_recent_orders_show_a_first_name_and_area_only(): void
    {
        $p = $this->product('Pearl Drop Earrings');
        $this->order($p);
        $this->order($p, ['customer_name' => 'MD. ABDUR RAHMAN', 'is_inside_dhaka' => false]);

        $res = $this->getJson('/recent-purchases')->assertOk();

        $this->assertCount(2, $res->json('items'));
        $names = collect($res->json('items'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Abdur', 'Farhana'], $names);
        $this->assertSame('Pearl Drop Earrings', $res->json('items.0.product'));
        $this->assertStringContainsString('/product/'.$p->slug, $res->json('items.0.url'));

        // Never the surname, the phone or the address.
        $body = $res->getContent();
        foreach (['Akter', 'RAHMAN', '01712345678', 'Mirpur'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
    }

    public function test_cancelled_old_and_test_orders_never_show(): void
    {
        $p = $this->product('Gold Hoops');
        $this->order($p, ['status' => 'cancelled']);
        $this->order($p, ['status' => 'partially_delivered']);
        $this->order($p, ['customer_name' => 'test order']);
        $this->order($p)->forceFill(['created_at' => now()->subDays(RecentPurchases::DAYS + 1)])->save();

        $this->getJson('/recent-purchases')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_an_unpublished_piece_is_not_advertised(): void
    {
        $this->order($this->product('Retired Studs', ['status' => 'draft']));

        $this->getJson('/recent-purchases')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_the_owner_can_switch_it_off(): void
    {
        $this->order($this->product('Pearl Studs'));
        Setting::put('theme', ['homepage_template' => 'couture', 'show_purchase_pop' => false]);

        $this->getJson('/recent-purchases')->assertOk()->assertJsonCount(0, 'items');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('chrome.purchasePop', null));
    }

    public function test_first_names_are_tidied(): void
    {
        $this->assertSame('Nazma', RecentPurchases::firstName('NAZMA BEGUM'));
        $this->assertSame('Sumaiya', RecentPurchases::firstName('  mst.   sumaiya  khatun '));
        $this->assertNull(RecentPurchases::firstName('01712345678'));
        $this->assertFalse(RecentPurchases::firstName('Demo customer'));
    }

    // ── Mega-menu pictures ──────────────────────────────────────────────────

    public function test_menu_visuals_picture_each_sub_collection_and_feature_a_piece(): void
    {
        $pearl = $this->product('Pearl Studs');
        $party = $this->product('Ruby Party Drops');
        $pearls = Collection::create(['name' => 'Pearl Edit', 'slug' => 'pearl-edit', 'type' => 'manual', 'is_active' => true]);
        $pearls->products()->attach($pearl->id, ['position' => 1]);
        $parties = Collection::create(['name' => 'Party Drops', 'slug' => 'party-drops', 'type' => 'manual', 'is_active' => true]);
        $parties->products()->attach($party->id, ['position' => 1]);
        $this->order($party);   // the best seller

        Setting::put('menu', [[
            'label' => 'Earrings', 'type' => 'dropdown', 'url' => url('/category/earrings'),
            'children' => [
                ['label' => 'All Earrings', 'url' => url('/category/earrings')],
                ['label' => 'Pearl Edit', 'url' => url('/collection/pearl-edit')],
                ['label' => 'Party Drops', 'url' => url('/collection/party-drops')],
            ],
        ], ['label' => 'Shop All', 'type' => 'link', 'url' => url('/shop')]]);

        $res = $this->getJson('/menu/visuals')->assertOk();

        $this->assertSame(1, $res->json('tiles')[url('/collection/pearl-edit')]['count']);
        $this->assertStringContainsString($pearl->slug, $res->json('tiles')[url('/collection/pearl-edit')]['image']);
        // "All Earrings" is the panel's own "Shop all" line, not a tile.
        $this->assertArrayNotHasKey(url('/category/earrings'), $res->json('tiles'));
        // The featured piece is a real product card with a price.
        $this->assertNotNull($res->json('featured.0.price_text'));
        $this->assertArrayNotHasKey('1', $res->json('featured') ?? []);
    }

    /** Owner's screenshot, 27 Dec 2026: the Pearl Edit tile in the Earrings menu was an empty box. */
    public function test_a_menu_link_to_a_merged_collection_is_pictured_as_the_one_it_opens(): void
    {
        $pearl = $this->product('Pearl Drops');
        Collection::create(['name' => 'Pearl Edit', 'slug' => 'pearl-edit', 'type' => 'manual', 'is_active' => false]);
        $into = Collection::create(['name' => 'The Pearl Edit', 'slug' => 'the-pearl-edit', 'type' => 'manual', 'is_active' => true]);
        $into->products()->attach($pearl->id, ['position' => 1]);

        Setting::put('menu', [[
            'label' => 'Earrings', 'type' => 'dropdown', 'url' => url('/category/earrings'),
            'children' => [['label' => 'Pearl Edit', 'url' => url('/collection/pearl-edit')]],
        ]]);

        $tile = $this->getJson('/menu/visuals')->assertOk()->json('tiles')[url('/collection/pearl-edit')] ?? null;
        $this->assertNotNull($tile);
        $this->assertSame(1, $tile['count']);
        $this->assertStringContainsString($pearl->slug, $tile['image']);
    }

    // ── The Earring Edit ────────────────────────────────────────────────────

    public function test_the_homepage_shows_the_earring_collections_by_default(): void
    {
        foreach (['pearl-edit' => 'Pearl Edit', 'bridal-festive' => 'Bridal & Festive', 'everyday-earrings' => 'Everyday Earrings', 'party-drops' => 'Party Drops'] as $slug => $name) {
            $c = Collection::create(['name' => $name, 'slug' => $slug, 'type' => 'manual', 'is_active' => true, 'description' => "<p>{$name} for you.</p>"]);
            $c->products()->attach($this->product($name.' Piece')->id, ['position' => 1]);
        }
        Cache::forget(HomeController::CACHE_KEY);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('collectionEdit.show', true)
            ->where('collectionEdit.title', 'The Earring Edit')
            ->has('collectionEdit.tiles', 4)
            ->where('collectionEdit.tiles.0.name', 'Pearl Edit')
            ->where('collectionEdit.tiles.0.text', 'Pearl Edit for you.')
            ->where('collectionEdit.tiles.0.count', 1)
            ->where('collectionEdit.tiles.3.name', 'Party Drops')
            ->where('order', fn ($order) => array_search('collection_edit', collect($order)->all(), true) === array_search('categories', collect($order)->all(), true) + 1));
    }

    public function test_the_edit_hides_with_fewer_than_two_collections(): void
    {
        $c = Collection::create(['name' => 'Pearl Edit', 'slug' => 'pearl-edit', 'type' => 'manual', 'is_active' => true]);
        $c->products()->attach($this->product('Lonely Pearl')->id, ['position' => 1]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('collectionEdit.show', false));
    }
}
