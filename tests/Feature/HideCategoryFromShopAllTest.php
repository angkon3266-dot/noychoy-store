<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\MascotPicks;
use App\Support\Storefront\SidePop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Hide from Shop All" on a category (owner, 29 Dec 2026: "Whatever is in
 * [Stock Clearance Sale], I don't want it to show in shop all").
 */
class HideCategoryFromShopAllTest extends TestCase
{
    use RefreshDatabase;

    protected Category $sale;

    protected Category $rings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sale = Category::create(['name' => 'Stock Clearance Sale', 'is_active' => true, 'hide_from_shop' => true]);
        $this->rings = Category::create(['name' => 'Rings', 'is_active' => true]);
    }

    protected function piece(string $name, ?Category $category): Product
    {
        return Product::create([
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'category_id' => $category?->id,
            'price' => 1000, 'manage_stock' => false, 'in_stock' => true,
        ]);
    }

    /** @return array<string, mixed> */
    protected function props(string $url): array
    {
        $props = [];
        $this->get($url)->assertOk()->assertInertia(function ($p) use (&$props) {
            $props = $p->toArray()['props'];
        });

        return $props;
    }

    /** @return array<int, string> */
    protected function names(string $url): array
    {
        return collect($this->props($url)['products']['data'])->pluck('name')->sort()->values()->all();
    }

    public function test_shop_all_leaves_the_category_out_and_its_own_page_keeps_it(): void
    {
        $this->piece('Plain Ring', $this->rings);
        $this->piece('Loose Piece', null);
        $this->piece('Sale Ring', $this->sale);
        // Filed under Rings, with the sale as an extra category.
        $this->piece('Both Ring', $this->rings)->categories()->attach($this->sale);
        $under = Category::create(['name' => 'Sale Earrings', 'is_active' => true, 'parent_id' => $this->sale->id]);
        $this->piece('Sale Hoops', $under);

        $this->assertSame(['Loose Piece', 'Plain Ring'], $this->names('/shop'));
        $this->assertSame(['Loose Piece', 'Plain Ring'], $this->names('/shop?sort=price_asc&price_max=5000'));
        $this->assertSame([], $this->names('/shop?category[]=stock-clearance-sale'));
        $this->assertSame(['Both Ring', 'Sale Hoops', 'Sale Ring'], $this->names('/category/stock-clearance-sale'));
        $this->assertSame(['Both Ring', 'Plain Ring'], $this->names('/category/rings'));
    }

    public function test_best_sellers_leaves_the_category_out(): void
    {
        $this->piece('Plain Ring', $this->rings)->update(['is_bestseller' => true]);
        $this->piece('Sale Ring', $this->sale)->update(['is_bestseller' => true]);

        $this->assertSame(['Plain Ring'], $this->names('/best-sellers'));
    }

    /** Two ordinary rings and three sale pieces, flagged, pictured and newest, so every automatic list would take them. */
    protected function stockedHome(array $home = []): void
    {
        Setting::put('theme', ['homepage_template' => 'couture']);
        Setting::put('home_content', $home + ['show_recently_viewed' => true, 'show_picked_for_you' => true]);
        foreach ([['Plain Ring', $this->rings, 2000], ['Plain Band', $this->rings, 2000], ['Sale Ring', $this->sale, 150], ['Sale Band', $this->sale, 150], ['Both Ring', $this->rings, 150]] as $i => [$name, $category, $price]) {
            $p = $this->piece($name, $category);
            $p->update(['is_bestseller' => true, 'is_featured' => true, 'price' => $price, 'tags' => 'gift']);
            $p->images()->create(['path' => 'products/'.Str::slug($name).'.webp', 'is_primary' => true, 'position' => 0]);
            $p->forceFill(['created_at' => now()->addMinutes($i)])->save();
            $p->reviews()->create(['author_name' => 'Buyer of '.$name, 'rating' => 5, 'body' => 'Loved the '.$name, 'is_approved' => true]);
        }
        Product::firstWhere('name', 'Both Ring')->categories()->attach($this->sale);
        Cache::flush();
    }

    public function test_the_homepage_shows_none_of_its_pieces(): void
    {
        $this->stockedHome(['sections' => [
            ['type' => 'product_carousel', 'title' => 'Fresh', 'source' => 'new', 'limit' => 10],
            ['type' => 'product_carousel', 'title' => 'Top', 'source' => 'best', 'limit' => 10],
            ['type' => 'product_carousel', 'title' => 'Rings', 'source' => 'category', 'category_id' => $this->rings->id, 'limit' => 10],
        ]]);

        $props = $this->withSession(['recently_viewed' => Product::pluck('id')->all()])->props('/');
        $json = json_encode($props);

        $this->assertStringContainsString('Plain Ring', $json);
        $this->assertCount(2, $props['recentlyViewed']['cards']);
        $this->assertCount(3, $props['blocks']);
        $this->assertSame(money(2000), $props['hero']['fromText']);
        foreach (['Sale Ring', 'Sale Band', 'Both Ring', 'sale-ring', 'sale-band', 'both-ring'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $json);
        }
    }

    public function test_a_homepage_section_pointed_at_the_category_or_its_pieces_still_shows_them(): void
    {
        $this->stockedHome();
        Setting::put('home_content', [
            'new_source' => 'category', 'new_category_id' => $this->sale->id,
            'featured_source' => 'products', 'featured_product_ids' => [Product::firstWhere('name', 'Sale Ring')->id],
        ]);
        Cache::flush();

        $props = $this->props('/');
        $this->assertSame(['Both Ring', 'Sale Band', 'Sale Ring'], collect($props['newArrivals']['cards'])->pluck('name')->sort()->values()->all());
        $this->assertSame('Sale Ring', $props['featured']['lead']['card']['name']);
    }

    public function test_what_pops_up_over_the_homepage_leaves_them_out(): void
    {
        $this->stockedHome();

        foreach (['new', 'best'] as $source) {
            Setting::put(SidePop::KEY, ['source' => $source, 'limit' => 8]);
            $this->assertSame(['Plain Band', 'Plain Ring'], SidePop::products()->pluck('name')->sort()->values()->all());
        }
        $this->assertSame(['Plain Band', 'Plain Ring'], Product::whereIn('id', MascotPicks::bestIds())->pluck('name')->sort()->values()->all());
    }

    public function test_a_search_still_finds_its_pieces(): void
    {
        $this->piece('Sale Ring', $this->sale);

        $this->assertSame(['Sale Ring'], $this->names('/shop?q=sale+ring'));
    }

    public function test_the_shop_all_sidebar_does_not_offer_the_hidden_category(): void
    {
        $this->piece('Plain Ring', $this->rings);

        $options = collect($this->props('/shop')['filters'])->firstWhere('param', 'category[]')['options'];
        $this->assertSame(['rings'], array_column($options, 'value'));
    }

    public function test_the_switch_saves_from_the_edit_page_and_takes_effect_at_once(): void
    {
        $this->piece('Sale Ring', $this->sale);
        $admin = User::create(['name' => 'Admin', 'email' => 'hide@b.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $this->assertSame([], $this->names('/shop'));

        $this->actingAs($admin)->get(route('admin.categories.edit', $this->sale))->assertOk()->assertSee('Hide from Shop All, the homepage and Best Sellers');
        $this->actingAs($admin)->put(route('admin.categories.update', $this->sale), ['name' => 'Stock Clearance Sale', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->sale->fresh()->hide_from_shop);
        $this->assertSame(['Sale Ring'], $this->names('/shop'));

        $this->actingAs($admin)->put(route('admin.categories.update', $this->sale), ['name' => 'Stock Clearance Sale', 'is_active' => '1', 'hide_from_shop' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->sale->fresh()->hide_from_shop);
        $this->assertSame([], $this->names('/shop'));
    }
}
