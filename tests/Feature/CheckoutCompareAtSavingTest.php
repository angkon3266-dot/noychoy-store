<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * "You're saving" counts from the original price (owner, 2026-12-09): a piece
 * listed at ৳5,000 and sold at ৳4,330 saves ৳670, on top of any discount and
 * free delivery. Display only — the order is still billed at ৳4,330.
 */
class CheckoutCompareAtSavingTest extends TestCase
{
    use RefreshDatabase;

    protected function product(string $slug, float $price, ?float $compare): Product
    {
        return Product::create([
            'name' => ucfirst($slug), 'slug' => $slug, 'status' => 'published',
            'price' => $price, 'compare_at_price' => $compare, 'manage_stock' => false,
        ]);
    }

    public function test_markdowns_count_towards_the_saving_but_not_the_bill(): void
    {
        $cart = app(CartService::class);
        $cart->add($this->product('studs', 4330, 5000), null, 2);
        $cart->add($this->product('plain', 1000, null), null, 1);
        $cart->add($this->product('odd', 1000, 900), null, 1);   // compare-at below price: no markdown

        $this->assertSame(1340.0, $cart->compareAtSaving());
        $this->assertSame(round(1340 + $cart->discount() + $cart->deliverySaving(), 2), $cart->totalSaved());
        $this->assertSame(10660.0, $cart->subtotal());

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Checkout')
            ->where('summary.compareSaving', 1340)
            ->where('items.0.compareText', money(10000))
            ->where('items.1.compareText', null)
            ->where('items.2.compareText', null));
    }

    public function test_a_markdown_ended_since_the_add_no_longer_counts(): void
    {
        $studs = $this->product('studs', 4330, 5000);
        $cart = app(CartService::class);
        $cart->add($studs, null, 1);

        $studs->update(['compare_at_price' => null]);

        $this->assertSame(0.0, app(CartService::class)->compareAtSaving());
    }
}
