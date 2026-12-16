<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 16 Dec 2026 review: every product save deleted and recreated its variants,
 * so a "Size 7" sitting in a shopper's bag was "no longer available" at Place
 * order after the owner fixed a typo. A saved combination keeps its id.
 */
class ProductVariantIdsKeptTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function save(Product $product, array $variants): void
    {
        $this->actingAs($this->admin())->put(route('admin.products.update', $product), [
            'name' => $product->name, 'slug' => $product->slug, 'price' => 1000, 'status' => 'published',
            'product_type' => 'variable',
            'variants' => $variants,
        ])->assertRedirect();
    }

    public function test_saving_keeps_the_ids_of_the_combinations_still_on_the_form(): void
    {
        $category = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings']);
        $product = Product::create([
            'name' => 'Size Ring', 'slug' => 'size-ring', 'status' => 'published', 'price' => 1000,
            'category_id' => $category->id, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
        $six = $product->variants()->create(['attributes' => ['Size' => '6'], 'stock_quantity' => 2, 'is_active' => true]);
        $seven = $product->variants()->create(['attributes' => ['Size' => '7'], 'stock_quantity' => 2, 'is_active' => true]);

        // Size 6 dropped, Size 7 repriced and restocked, Size 8 added.
        $this->save($product, [
            ['attrs' => ['Size' => '7'], 'price' => '1200', 'stock' => '9', 'sku' => 'R7'],
            ['attrs' => ['Size' => '8'], 'price' => '', 'stock' => '3', 'sku' => ''],
        ]);

        $this->assertNull(ProductVariant::find($six->id));
        $kept = ProductVariant::find($seven->id);
        $this->assertNotNull($kept, 'Size 7 kept its id');
        $this->assertSame(9, (int) $kept->stock_quantity);
        $this->assertEquals(1200, (float) $kept->price);
        $this->assertSame('R7', $kept->sku);
        $this->assertSame(2, $product->variants()->count());
        $this->assertTrue($product->variants()->get()->contains(fn ($v) => $v->getAttribute('attributes') === ['Size' => '8']));
    }
}
