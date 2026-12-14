<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Owner, 2026-12-14: "When I press cart — I need to be able to add, delete,
 * adjust qty there too." The cart drawer changes quantities itself now, over
 * the same endpoints the cart page uses, and is told how many of each line
 * can be bought so its "+" stops where checkout would.
 */
class MiniCartQuantityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'Pearl Drops', 'slug' => 'pearl-drops', 'status' => 'published', 'price' => 1200,
            'manage_stock' => true, 'stock_quantity' => 3, 'in_stock' => true,
        ]);
    }

    public function test_the_drawer_changes_a_lines_quantity_and_gets_the_whole_cart_back(): void
    {
        $p = $this->product();
        $key = $this->postJson('/cart/add/'.$p->slug, ['qty' => 1])->assertOk()->json('items.0.key');

        $this->patchJson('/cart/update', ['key' => $key, 'qty' => 2])->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.qty', 2)
            ->assertJsonPath('items.0.max_qty', 3)
            ->assertJsonPath('subtotal', 2400);

        // Down to nothing takes the line out, as the cart page does.
        $this->patchJson('/cart/update', ['key' => $key, 'qty' => 0])->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonCount(0, 'items');
    }

    public function test_the_bin_takes_a_line_out(): void
    {
        $p = $this->product();
        $key = $this->postJson('/cart/add/'.$p->slug, ['qty' => 2])->json('items.0.key');

        $this->deleteJson('/cart/remove', ['key' => $key])->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonPath('removed', true);
    }

    public function test_a_piece_whose_stock_is_not_counted_has_no_ceiling(): void
    {
        $open = $this->product(['slug' => 'open-stock', 'manage_stock' => false, 'stock_quantity' => 0]);
        $pre = $this->product(['slug' => 'pre-order', 'is_preorder' => true, 'stock_quantity' => 0]);

        $this->postJson('/cart/add/'.$open->slug, ['qty' => 1])->assertOk();
        $items = collect($this->postJson('/cart/add/'.$pre->slug, ['qty' => 1])->assertOk()->json('items'));

        $this->assertNull($items[0]['max_qty']);
        // A pre-order sells past zero on purpose.
        $this->assertNull($items[1]['max_qty']);
    }

    public function test_a_line_that_sold_out_since_says_so(): void
    {
        $ring = $this->product(['slug' => 'last-one', 'stock_quantity' => 1]);
        $this->postJson('/cart/add/'.$ring->slug, ['qty' => 1])->assertOk()->assertJsonPath('items.0.max_qty', 1);

        // Someone else bought it while it sat in this bag.
        $ring->update(['stock_quantity' => 0]);

        // Not "Only 1 in stock": there are none.
        $this->getJson('/cart/mini')->assertOk()->assertJsonPath('items.0.max_qty', 0);
    }
}
