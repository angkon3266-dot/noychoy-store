<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 16 Dec 2026 review: an order refused at Place order (a price changed, an
 * offer ended, stock ran out) sends her to the cart to look — and the form
 * she came back to was blank. Her details wait for her now, and a pasted
 * number in any spelling is taken as the page took it.
 */
class CheckoutDraftKeptTest extends TestCase
{
    use RefreshDatabase;

    protected function inCart(): void
    {
        $product = Product::create([
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => 2000,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ]);
        $this->post('/cart/add/'.$product->slug, ['qty' => 1]);
    }

    public function test_a_refused_order_leaves_her_details_on_the_form(): void
    {
        $this->inCart();

        // The page said less than the order now comes to: refused, to the cart.
        $this->post(route('checkout.store'), [
            'name' => 'Liza Akter', 'phone' => '01712 345678', 'address' => '12 Lake Road, Dhanmondi',
            'area' => 'Dhanmondi', 'is_inside_dhaka' => 1, 'shown_total' => 500,
        ])->assertRedirect(route('cart'));
        $this->assertSame(0, Order::count());

        $this->get(route('checkout'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('prefill.name', 'Liza Akter')
            ->where('prefill.phone', '01712345678')
            ->where('prefill.address', '12 Lake Road, Dhanmondi')
            ->where('prefill.area', 'Dhanmondi'));
    }

    public function test_a_pasted_number_places_the_order_in_its_plain_spelling(): void
    {
        $this->inCart();

        $this->post(route('checkout.store'), [
            'name' => 'Liza Akter', 'phone' => "\u{202A}(017) 1234-5678\u{202C}", 'address' => '12 Lake Road',
            'is_inside_dhaka' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('01712345678', Order::withoutGlobalScopes()->sole()->customer_phone);
    }
}
