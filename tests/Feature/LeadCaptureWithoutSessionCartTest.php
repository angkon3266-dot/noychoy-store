<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A phone typed at checkout must leave a lead even when the save lands in a
 * session that holds no cart (16 Dec 2026): in Facebook's in-app browser the
 * checkout showed a piece while the lead save found an empty cart and stored
 * nothing — 8 of 56 recorded checkouts with a number typed.
 *
 * The checkout now sends the lines it is showing. The server uses them only
 * when its own cart is empty, and takes names and prices from the catalogue.
 */
class LeadCaptureWithoutSessionCartTest extends TestCase
{
    use RefreshDatabase;

    protected function product(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'name' => 'Pearl Drops', 'slug' => 'pearl-drops-'.uniqid(), 'status' => 'published',
            'price' => 1150, 'manage_stock' => false,
        ]);
    }

    public function test_an_empty_session_cart_still_leaves_a_lead_from_the_checkout_lines(): void
    {
        $product = $this->product();

        $res = $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'name' => 'Liza',
            'lines' => [['key' => $product->id.':0', 'qty' => 2]],
        ])->assertOk()->assertJson(['ok' => true]);

        $lead = AbandonedCart::where('phone', '01755000059')->sole();
        $this->assertFalse($lead->recovered, 'it has to be on the Abandoned list');
        $this->assertSame(2, $lead->item_count);
        $this->assertEquals(2300, (float) $lead->subtotal);
        $this->assertSame($product->id, $lead->items[0]['product_id']);
        $this->assertSame('Pearl Drops', $lead->items[0]['name']);

        // Totals of a session without the cart are all zero; the page must not
        // be handed them to display.
        $this->assertNull($res->json('summary'));
    }

    public function test_the_browser_names_the_piece_but_the_catalogue_sets_its_price(): void
    {
        $product = $this->product(['price' => 1150]);

        $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'lines' => [['key' => $product->id.':0', 'qty' => 1, 'price' => 1]],
        ])->assertOk();

        $this->assertEquals(1150, (float) AbandonedCart::sole()->items[0]['price']);
    }

    public function test_pieces_not_on_sale_are_left_out_and_nothing_left_means_no_lead(): void
    {
        $draft = $this->product(['status' => 'draft']);

        $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'lines' => [['key' => $draft->id.':0', 'qty' => 1], ['key' => '999999:0', 'qty' => 1]],
        ])->assertOk()->assertJson(['ok' => false]);

        $this->assertSame(0, AbandonedCart::count());
    }

    public function test_the_session_cart_wins_over_the_lines_when_it_has_one(): void
    {
        $inCart = $this->product(['name' => 'In the cart', 'price' => 900]);
        $other = $this->product(['name' => 'Only in the request', 'price' => 5000]);

        $this->post(route('cart.add', $inCart), ['quantity' => 1]);

        $res = $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'lines' => [['key' => $other->id.':0', 'qty' => 3]],
        ])->assertOk();

        $lead = AbandonedCart::sole();
        $this->assertSame('In the cart', $lead->items[0]['name']);
        $this->assertSame(1, $lead->item_count);
        $this->assertNotNull($res->json('summary'));
    }

    public function test_a_save_landing_after_her_order_does_not_put_a_buyer_on_the_desk(): void
    {
        $product = $this->product();
        // Her order, moments ago; it emptied the cart this save now sees.
        \Illuminate\Support\Facades\DB::table('orders')->insert([
            'order_number' => 'NC-T1', 'customer_name' => 'Liza', 'customer_phone' => '01755000059',
            'shipping_address' => 'Dhaka', 'subtotal' => 1150, 'total' => 1150, 'status' => 'pending',
            'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute(),
        ]);

        $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'lines' => [['key' => $product->id.':0', 'qty' => 1]],
        ])->assertOk()->assertJson(['ok' => false]);

        $this->assertSame(0, AbandonedCart::count());
    }

    public function test_malformed_lines_are_refused(): void
    {
        $this->postJson(route('checkout.lead'), [
            'phone' => '01755000059',
            'lines' => [['key' => 'drop table', 'qty' => 1]],
        ])->assertStatus(422);
    }
}
