<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin → Products can be narrowed to pre-orders. A product is a pre-order by
 * its own tick or because its category is one; the filter has to agree with
 * what the shop shows, not only with the tick.
 */
class AdminProductPreorderFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $preorders = Category::create(['name' => 'Coming soon', 'is_active' => true, 'is_preorder' => true]);
        $rings = Category::create(['name' => 'Rings', 'is_active' => true]);

        $this->product('Ticked Ring', ['category_id' => $rings->id, 'is_preorder' => true]);
        $this->product('Category Bangle', ['category_id' => $preorders->id]);
        $this->product('Plain Ring', ['category_id' => $rings->id]);
        $this->product('Loose Chain');

        $this->actingAs(User::create([
            'name' => 'Owner', 'email' => 'owner@preorder.test', 'password' => bcrypt('secret'), 'role' => 'admin',
        ]));
    }

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'status' => 'published', 'price' => 500]);
    }

    private function listed(array $query): array
    {
        return $this->get(route('admin.products.index', $query))->assertOk()
            ->viewData('products')->pluck('name')->sort()->values()->all();
    }

    public function test_it_lists_the_same_products_the_shop_sells_as_pre_orders(): void
    {
        $this->assertSame(['Category Bangle', 'Ticked Ring'], $this->listed(['preorder' => 'yes']));
        $this->assertSame(
            Product::all()->filter->isPreorder()->pluck('name')->sort()->values()->all(),
            $this->listed(['preorder' => 'yes']),
        );
    }

    public function test_the_rest_and_the_whole_list(): void
    {
        $this->assertSame(['Loose Chain', 'Plain Ring'], $this->listed(['preorder' => 'no']));
        $this->assertCount(4, $this->listed([]));
    }

    public function test_it_narrows_together_with_the_other_filters(): void
    {
        $this->assertSame(['Ticked Ring'], $this->listed(['preorder' => 'yes', 'q' => 'ring']));
        $this->assertSame([], $this->listed(['preorder' => 'yes', 'status' => 'draft']));
    }

    public function test_the_export_follows_the_filter(): void
    {
        $csv = $this->get(route('admin.products.export', ['preorder' => 'yes']))->assertOk()->streamedContent();

        $this->assertStringContainsString('Category Bangle', $csv);
        $this->assertStringNotContainsString('Plain Ring', $csv);
    }
}
