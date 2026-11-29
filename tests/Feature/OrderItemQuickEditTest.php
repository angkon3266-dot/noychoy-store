<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * From an order's line items, the owner opens the product's editor or fixes
 * its stock and price in place (owner, 2026-11-29). A sized/coloured line edits
 * only that option, and the parent product is re-derived the way the full
 * editor's save does it.
 */
class OrderItemQuickEditTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'owner@test.local'],
            ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin'],
        );
    }

    /** The save URL reaches the page JSON-encoded, inside x-data. */
    protected function js(string $url): string
    {
        return str_replace('/', '\/', $url);
    }

    protected function product(array $attrs = []): Product
    {
        $cat = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings', 'is_active' => true]);

        return Product::create(array_merge([
            'name' => 'Blush Cascade Earrings',
            'slug' => 'blush-'.uniqid(),
            'price' => 1150,
            'status' => 'published',
            'category_id' => $cat->id,
            'manage_stock' => true,
            'stock_quantity' => 4,
            'in_stock' => true,
        ], $attrs));
    }

    protected function variable(): Product
    {
        $p = $this->product(['has_variants' => true, 'price' => 900, 'stock_quantity' => 5]);
        $p->variants()->create(['attributes' => ['Size' => '6'], 'price' => 900, 'stock_quantity' => 2, 'is_active' => true]);
        $p->variants()->create(['attributes' => ['Size' => '7'], 'price' => 1000, 'stock_quantity' => 3, 'is_active' => true]);

        return $p->fresh('variants');
    }

    protected function order(Product $p, array $item = []): Order
    {
        $order = Order::create([
            'order_number' => (string) (30001 + Order::count()), 'customer_name' => 'Linda', 'customer_phone' => '01712345678',
            'shipping_address' => 'Chattogram', 'subtotal' => 1150, 'shipping_cost' => 80, 'discount' => 0,
            'total' => 1230, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'processing', 'source' => 'web',
        ]);
        $order->items()->create($item + [
            'product_id' => $p->id, 'name' => $p->name, 'price' => 1150, 'quantity' => 1, 'subtotal' => 1150,
        ]);

        return $order;
    }

    public function test_a_simple_line_links_to_the_editor_and_quick_edits_the_product(): void
    {
        $p = $this->product();
        $order = $this->order($p);

        $this->actingAs($this->admin())->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee(route('admin.products.edit', $p), false)
            ->assertSee($this->js(route('admin.products.quick', $p)), false)
            ->assertSee('4 in stock');
    }

    public function test_a_sized_line_edits_only_that_size_and_rederives_the_parent(): void
    {
        $p = $this->variable();
        $size7 = $p->variants->firstWhere('stock_quantity', 3);
        $order = $this->order($p, ['variant_id' => $size7->id, 'attributes' => ['Size' => '7']]);

        $this->actingAs($this->admin())->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee($this->js(route('admin.products.variant-quick', [$p, $size7])), false)
            ->assertSee('3 in stock');

        $this->patchJson(route('admin.products.variant-quick', [$p, $size7]), [
            'price' => 850, 'compare_at_price' => 1200, 'stock_quantity' => 10,
        ])->assertOk()->assertJson(['ok' => true, 'stock_quantity' => 10, 'product_stock' => 12]);

        $size7->refresh();
        $this->assertSame(10, $size7->stock_quantity);
        $this->assertEquals(850, $size7->price);

        $p->refresh();
        $this->assertSame(12, $p->stock_quantity);      // 2 + 10
        $this->assertEquals(850, $p->price);            // cheapest option now
        $this->assertEquals(1200, $p->compare_at_price); // its compare-at, a real discount
        $this->assertTrue($p->in_stock);
    }

    public function test_an_older_order_finds_its_size_after_the_variants_were_rebuilt(): void
    {
        $p = $this->variable();
        $size6 = $p->variants->firstWhere('stock_quantity', 2);
        // A full-editor save rebuilt the rows; the FK nulled the old variant_id.
        $order = $this->order($p, ['variant_id' => null, 'attributes' => ['Size' => '6']]);

        $this->actingAs($this->admin())->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee($this->js(route('admin.products.variant-quick', [$p, $size6])), false);
    }

    public function test_a_variant_of_another_product_is_refused(): void
    {
        $p = $this->variable();
        $other = $this->product();

        $this->actingAs($this->admin())
            ->patchJson(route('admin.products.variant-quick', [$other, $p->variants->first()]), ['stock_quantity' => 50])
            ->assertNotFound();

        $this->assertNotSame(50, $p->variants->first()->fresh()->stock_quantity);
    }

    public function test_selling_out_a_size_marks_the_product_out_of_stock_when_none_are_left(): void
    {
        $p = $this->variable();
        foreach ($p->variants as $v) {
            $this->actingAs($this->admin())
                ->patchJson(route('admin.products.variant-quick', [$p, $v]), ['stock_quantity' => 0])
                ->assertOk();
        }

        $p->refresh();
        $this->assertSame(0, $p->stock_quantity);
        $this->assertFalse($p->in_stock);
    }

    // ── Orders list ──────────────────────────────────────────────────────────

    public function test_the_orders_list_shows_what_each_customer_ordered(): void
    {
        $p = $this->product();
        $p->images()->create(['path' => 'products/blush-hero.webp', 'position' => 0, 'is_primary' => true]);
        $this->order($p, ['quantity' => 2]);

        $this->actingAs($this->admin())->get('/admin/orders')
            ->assertOk()
            ->assertSee('Products')
            ->assertSee('products/blush-hero.webp', false)
            ->assertSee('×2');
    }

    public function test_the_prepare_panel_links_and_quick_edits_each_piece(): void
    {
        $simple = $this->product();
        $this->order($simple);
        $sized = $this->variable();
        $size7 = $sized->variants->firstWhere('stock_quantity', 3);
        $this->order($sized, ['variant_id' => $size7->id, 'attributes' => ['Size' => '7']]);

        $res = $this->actingAs($this->admin())->get('/admin/orders')->assertOk();

        $res->assertSee(route('admin.products.edit', $simple), false)
            ->assertSee($this->js(route('admin.products.quick', $simple)), false)
            ->assertSee(route('admin.products.edit', $sized), false);
        // A sized piece gets one form per size.
        foreach ($sized->variants as $v) {
            $res->assertSee($this->js(route('admin.products.variant-quick', [$sized, $v])), false);
        }
    }

    public function test_leftover_size_rows_on_a_simple_product_are_never_edited(): void
    {
        $p = $this->product(['price' => 1150]);
        $stale = $p->variants()->create(['attributes' => ['Size' => '6'], 'price' => 300, 'stock_quantity' => 1, 'is_active' => true]);
        $order = $this->order($p, ['variant_id' => $stale->id, 'attributes' => ['Size' => '6']]);

        $this->actingAs($this->admin())->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee($this->js(route('admin.products.quick', $p)), false)
            ->assertDontSee($this->js(route('admin.products.variant-quick', [$p, $stale])), false);

        $this->patchJson(route('admin.products.variant-quick', [$p, $stale]), ['stock_quantity' => 9])->assertNotFound();
        $this->assertEquals(1150, $p->fresh()->price);
    }
}
