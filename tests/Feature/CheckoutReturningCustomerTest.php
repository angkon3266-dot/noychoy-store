<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\ReturningCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Returning-customer autofill (owner, 10 Dec 2026). A typed phone number is
 * not proof of anything, so a stranger's browser only ever sees a masked
 * preview, and "Deliver here" writes the order from the server's copy.
 */
class CheckoutReturningCustomerTest extends TestCase
{
    use RefreshDatabase;

    protected const PHONE = '01712345678';

    protected const ADDRESS = 'House 12, Road 5, Block C, Mirpur 10';

    protected function seedCart(): void
    {
        $p = Product::firstOrCreate(['slug' => 'pearl-studs-returning'], [
            'name' => 'Pearl Studs', 'status' => 'published',
            'price' => 1200, 'stock_quantity' => 10, 'manage_stock' => true,
        ]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();
    }

    protected function pastOrder(array $overrides = []): Order
    {
        static $n = 900;
        $n++;

        return Order::create(array_merge([
            'order_number' => 'NC-'.$n, 'customer_name' => 'Rahima Khatun', 'customer_phone' => self::PHONE,
            'shipping_address' => self::ADDRESS, 'area' => '', 'is_inside_dhaka' => true,
            'subtotal' => 1000, 'shipping_cost' => 70, 'discount' => 0, 'total' => 1070,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'delivered',
        ], $overrides));
    }

    protected function lead(string $phone = self::PHONE)
    {
        // withCredentials: a JSON test request carries cookies only when asked.
        return $this->withCredentials()->postJson(route('checkout.lead'), ['phone' => $phone]);
    }

    public function test_a_new_number_gets_nothing(): void
    {
        $this->seedCart();

        $this->lead()->assertOk()->assertJsonPath('returning', null);
    }

    public function test_a_stranger_sees_only_a_masked_preview(): void
    {
        $this->pastOrder();
        $this->seedCart();

        $res = $this->lead('+880 1712-345678')->assertOk();

        $res->assertJsonPath('returning.mode', 'saved')
            ->assertJsonPath('returning.phone', self::PHONE)
            ->assertJsonPath('returning.inside', true)
            ->assertJsonPath('returning.nameMasked', 'R••••• K•••••')
            ->assertJsonPath('returning.addressMasked', 'H•••• 1•, R••• 5, B•••• C, Mirpur 10');
        $this->assertStringNotContainsString('Rahima', $res->getContent());
        $this->assertStringNotContainsString('House 12', $res->getContent());
    }

    public function test_deliver_here_writes_the_order_from_the_servers_copy(): void
    {
        $this->pastOrder();
        $this->seedCart();
        $this->lead()->assertJsonPath('returning.mode', 'saved');

        $res = $this->post('/checkout', [
            'phone' => self::PHONE, 'use_saved' => '1', 'is_inside_dhaka' => '1',
        ]);

        $order = Order::latest('id')->first();
        $res->assertRedirect(route('order.confirmation', $order->order_number));
        $this->assertSame('Rahima Khatun', $order->customer_name);
        $this->assertSame(self::ADDRESS, $order->shipping_address);

        // The thank-you page would otherwise print the name the page never had.
        $this->get(route('order.confirmation', $order->order_number))
            ->assertInertia(fn (Assert $page) => $page->where('order.name', null));

        // And ordering that way earns this browser nothing.
        $res->assertCookieMissing(ReturningCustomer::KNOWN_COOKIE);
    }

    public function test_deliver_here_on_a_number_the_session_never_looked_up_fails_as_blank_fields(): void
    {
        $this->pastOrder();
        $this->seedCart();
        $this->lead()->assertJsonPath('returning.mode', 'saved');

        $this->from(route('checkout'))->post('/checkout', [
            'phone' => '01812345678', 'use_saved' => '1', 'is_inside_dhaka' => '1',
        ])->assertSessionHasErrors(['name', 'address']);

        $this->assertSame(1, Order::count());
    }

    public function test_a_browser_that_ordered_by_hand_gets_the_details_in_full(): void
    {
        $this->seedCart();
        $res = $this->post('/checkout', [
            'name' => 'Rahima Khatun', 'phone' => self::PHONE, 'address' => self::ADDRESS, 'is_inside_dhaka' => '0',
        ]);
        $res->assertCookie(ReturningCustomer::KNOWN_COOKIE);
        $known = $res->getCookie(ReturningCustomer::KNOWN_COOKIE)->getValue();

        // A later visit from the same browser: a new session, the cookie kept.
        $this->flushSession();
        $this->seedCart();
        $this->withCookie(ReturningCustomer::KNOWN_COOKIE, $known);

        $this->lead()->assertOk()
            ->assertJsonPath('returning.mode', 'full')
            ->assertJsonPath('returning.name', 'Rahima Khatun')
            ->assertJsonPath('returning.address', self::ADDRESS)
            ->assertJsonPath('returning.inside', false);
    }

    public function test_the_signed_in_owner_of_the_number_gets_it_in_full_and_prefilled(): void
    {
        $this->pastOrder();
        $customer = Customer::create(['name' => 'Rahima', 'phone' => self::PHONE, 'password' => 'secret-pass']);
        $this->actingAs($customer, 'customer');
        $this->seedCart();

        // No address book entry: the page opens on her last order's address.
        $this->get(route('checkout'))->assertInertia(
            fn (Assert $page) => $page->where('prefill.address', self::ADDRESS)
        );

        $this->lead()->assertJsonPath('returning.mode', 'full')
            ->assertJsonPath('returning.address', self::ADDRESS);
    }

    public function test_a_cancelled_order_is_passed_over_for_the_last_real_one(): void
    {
        $this->pastOrder();
        $this->pastOrder(['shipping_address' => 'Somewhere fake, Gulshan', 'status' => 'cancelled']);
        $this->seedCart();

        $this->lead()->assertJsonPath('returning.addressMasked', 'H•••• 1•, R••• 5, B•••• C, Mirpur 10');
    }

    public function test_one_session_can_only_look_up_a_few_numbers(): void
    {
        foreach (['01711111111', '01722222222', '01733333333', '01744444444'] as $phone) {
            $this->pastOrder(['customer_phone' => $phone]);
        }
        $this->seedCart();

        $this->lead('01711111111')->assertJsonPath('returning.mode', 'saved');
        $this->lead('01722222222')->assertJsonPath('returning.mode', 'saved');
        $this->lead('01733333333')->assertJsonPath('returning.mode', 'saved');
        $this->lead('01744444444')->assertJsonPath('returning', null);
        // A number already looked up still answers.
        $this->lead('01711111111')->assertJsonPath('returning.mode', 'saved');
    }

    public function test_masking_keeps_first_letters_and_a_short_last_part(): void
    {
        $this->assertSame('R••••• K•••••', ReturningCustomer::mask('Rahima Khatun'));
        $this->assertSame('H•••• 1• R••• 5', ReturningCustomer::maskAddress('House 12 Road 5'));
        $this->assertSame('H•••• 1• R••• 5, Uttara', ReturningCustomer::maskAddress('House 12 Road 5', 'Uttara'));
    }
}
