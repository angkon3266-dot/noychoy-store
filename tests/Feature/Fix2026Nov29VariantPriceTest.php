<?php

namespace Tests\Feature;

use Tests\Feature\Mcp\McpTestCase;

/**
 * set_product_variants rebuilt the variants but left the product's own price,
 * which cards, sorting and the "from" price read. The admin editor sets it to
 * the cheapest variant's; the MCP path now does the same.
 */
class Fix2026Nov29VariantPriceTest extends McpTestCase
{
    public function test_product_price_follows_the_cheapest_variant(): void
    {
        $p = $this->product('Pearl Ring', ['price' => 990, 'compare_at_price' => 1200]);

        $this->ok('set_product_variants', ['product' => $p->id, 'variants' => [
            ['attributes' => ['Size' => '7'], 'stock' => 2, 'price' => 1600, 'compare_at_price' => 2000],
            ['attributes' => ['Size' => '6'], 'stock' => 1, 'price' => 1450],
        ]]);

        $p->refresh();
        $this->assertEquals(1450, $p->price);
        $this->assertNull($p->compare_at_price, 'the cheapest variant has no compare-at, so the stale 1200 goes');
    }

    public function test_compare_at_comes_from_the_cheapest_variant_when_it_is_a_real_discount(): void
    {
        $p = $this->product('Pearl Ring', ['price' => 990]);

        $this->ok('set_product_variants', ['product' => $p->id, 'variants' => [
            ['attributes' => ['Size' => '6'], 'stock' => 1, 'price' => 1450, 'compare_at_price' => 1800],
            ['attributes' => ['Size' => '7'], 'stock' => 1, 'price' => 1450, 'compare_at_price' => 1450],
        ]]);

        $p->refresh();
        $this->assertEquals(1450, $p->price);
        $this->assertEquals(1800, $p->compare_at_price);
    }

    public function test_a_variant_without_a_price_keeps_the_product_price(): void
    {
        $p = $this->product('Pearl Ring', ['price' => 990]);

        $this->ok('set_product_variants', ['product' => $p->id, 'variants' => [
            ['attributes' => ['Size' => '6'], 'stock' => 1],
            ['attributes' => ['Size' => '7'], 'stock' => 1, 'price' => 1450],
        ]]);

        $this->assertEquals(990, $p->fresh()->price, 'Size 6 sells at the product price, so it must not move');
    }
}
