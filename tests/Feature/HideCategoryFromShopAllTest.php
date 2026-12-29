<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->actingAs($admin)->get(route('admin.categories.edit', $this->sale))->assertOk()->assertSee('Hide from Shop All');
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
