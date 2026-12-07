<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The supplier link (owner, 2026-12-07): "add the alibaba link on top of the
 * product in admin so I can click and just go to that link". Saved on the
 * product, shown above its name in the admin list, never on the storefront.
 */
class ProductSourceLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'owner@test.local'],
            ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin'],
        );
    }

    protected function product(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'name' => 'Radiance Pearl Drop Earrings',
            'slug' => 'radiance-pearl-drop-earrings',
            'status' => 'published',
            'price' => 1650,
            'manage_stock' => false,
            'in_stock' => true,
        ]);
    }

    public function test_the_product_form_saves_tidies_and_clears_the_link(): void
    {
        $product = $this->product();
        $base = ['name' => $product->name, 'slug' => $product->slug, 'price' => 1650, 'status' => 'published'];

        $this->actingAs($this->admin())->put(route('admin.products.update', $product), $base + [
            'source_url' => ' www.alibaba.com/product-detail/pearl_1600.html ',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('https://www.alibaba.com/product-detail/pearl_1600.html', $product->fresh()->source_url);

        $this->put(route('admin.products.update', $product), $base + ['source_url' => ''])->assertRedirect();
        $this->assertNull($product->fresh()->source_url);
    }

    public function test_the_list_shows_the_link_above_the_product(): void
    {
        $this->product(['source_url' => 'https://www.alibaba.com/product-detail/pearl_1600.html']);

        $this->actingAs($this->admin())->get(route('admin.products.index'))
            ->assertOk()
            ->assertSeeInOrder(['data-source-link', 'https://www.alibaba.com/product-detail/pearl_1600.html', 'Alibaba', 'Radiance Pearl Drop Earrings'], false);
    }

    public function test_without_its_own_link_the_list_uses_the_latest_purchase_order_line(): void
    {
        $this->product();
        $supplier = Supplier::create(['name' => 'Yiwu Jewels']);
        $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'status' => 'received']);
        $po->items()->create(['product_name' => 'Radiance Pearl Drop Earrings', 'qty' => 5, 'unit_cost' => 1, 'product_link' => 'https://detail.1688.com/offer/old.html']);
        $po->items()->create(['product_name' => 'radiance pearl drop earrings', 'qty' => 5, 'unit_cost' => 1, 'product_link' => 'https://detail.1688.com/offer/new.html']);

        $this->actingAs($this->admin())->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('https://detail.1688.com/offer/new.html', false)
            ->assertDontSee('https://detail.1688.com/offer/old.html', false)
            ->assertSee('From the latest purchase order', false);
    }

    public function test_the_link_stays_out_of_the_storefront(): void
    {
        $product = $this->product(['source_url' => 'https://www.alibaba.com/product-detail/secret_1600.html']);

        $this->assertArrayNotHasKey('source_url', $product->toArray());
        $this->get(route('product.show', $product->slug))->assertDontSee('secret_1600', false);
    }

    public function test_labels(): void
    {
        $this->assertSame('Alibaba', Product::sourceLabel('https://www.alibaba.com/x'));
        $this->assertSame('AliExpress', Product::sourceLabel('https://www.aliexpress.com/item/1.html'));
        $this->assertSame('1688', Product::sourceLabel('https://detail.1688.com/offer/1.html'));
        $this->assertSame('example.com', Product::sourceLabel('https://www.example.com/p'));
    }
}
