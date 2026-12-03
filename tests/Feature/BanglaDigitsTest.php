<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Bangla keyboard types "০১৭১২৩৪৫৬৭৮" for a phone number. Until 4 Dec 2026
 * checkout refused it as invalid and the lead capture never saved it.
 */
class BanglaDigitsTest extends TestCase
{
    use RefreshDatabase;

    protected function product(): Product
    {
        return Product::create([
            'name' => 'Pearl Studs', 'slug' => 'pearl-studs-'.uniqid(), 'status' => 'published',
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
    }

    public function test_checkout_takes_a_number_typed_in_bangla_digits(): void
    {
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertRedirect();

        $this->post('/checkout', [
            'name' => 'Farhana', 'phone' => '০১৭১২৩৪৫৬৭৮', 'address' => 'Mirpur, Dhaka', 'is_inside_dhaka' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('01712345678', Order::sole()->customer_phone);
    }

    public function test_the_lead_is_saved_from_bangla_digits_too(): void
    {
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1]);

        $this->postJson('/checkout/lead', ['phone' => '+৮৮০ ১৭১২-৩৪৫৬৭৮', 'name' => 'Farhana'])
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('01712345678', AbandonedCart::sole()->phone);
    }

    public function test_helpers_read_bangla_and_arabic_digits(): void
    {
        $this->assertSame('01712345678', bd_phone('০১৭১২৩৪৫৬৭৮'));
        $this->assertSame('01712345678', bd_phone('+৮৮০১৭১২৩৪৫৬৭৮'));
        $this->assertSame('01712345678', bd_phone('٠١٧١٢٣٤٥٦٧٨'));
        $this->assertSame('বাড়ি 12', ascii_digits('বাড়ি ১২'));
    }

    public function test_addresses_and_names_are_left_as_typed(): void
    {
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1]);

        $this->post('/checkout', [
            'name' => 'ফারহানা', 'phone' => '01712345678', 'address' => 'বাড়ি ১২, মিরপুর', 'is_inside_dhaka' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('বাড়ি ১২, মিরপুর', Order::sole()->shipping_address);
    }
}
