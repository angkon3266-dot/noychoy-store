<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SpinWheelSpin;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The spin & win report (owner, 2026-11-29): every spin is logged — "Try
 * again" included — with where the spinner came from, and the report adds up
 * prizes, the discount they cost and the orders they brought.
 */
class SpinWheelReportTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'owner@test.local'],
            ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin'],
        );
    }

    protected function wheel(array $segments): void
    {
        Setting::put('spin_wheel_enabled', true);
        Setting::put('spin_wheel_segments', $segments);
    }

    protected function inCart(int $price = 2000): void
    {
        $p = Product::create([
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => $price,
            'manage_stock' => true, 'stock_quantity' => 50, 'in_stock' => true,
        ]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1]);
    }

    public function test_a_try_again_spin_is_logged_too(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 1],
            ['label' => '10% OFF', 'type' => 'percent', 'value' => 10, 'weight' => 0],
        ]);
        $this->inCart();

        $this->postJson('/checkout/spin')->assertJson(['ok' => true]);

        $spin = SpinWheelSpin::sole();
        $this->assertSame('Try again', $spin->segment_label);
        $this->assertSame('none', $spin->segment_type);
        $this->assertNull($spin->coupon_code);
        $this->assertEquals(2000, $spin->cart_value);
    }

    public function test_a_prize_spin_records_its_code_and_the_visitors_source(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
            ['label' => '10% OFF', 'type' => 'percent', 'value' => 10, 'weight' => 1],
        ]);
        Visit::create(['visitor_token' => 'tok-1', 'event' => 'pageview', 'path' => 'product/ring', 'source' => 'facebook_ads', 'campaign' => '1202']);
        $this->withCookie('visitor_token', 'tok-1');
        $this->inCart();

        // postJson only sends cookies with credentials, as a browser's fetch does.
        $code = $this->withCredentials()->postJson('/checkout/spin')->json('result.code');

        $spin = SpinWheelSpin::sole();
        $this->assertSame($code, $spin->coupon_code);
        $this->assertSame('facebook_ads', $spin->source_channel);
        $this->assertSame('1202', $spin->source_campaign);
    }

    public function test_the_report_adds_up_spins_discount_and_sources(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
            ['label' => '10% OFF', 'type' => 'percent', 'value' => 10, 'weight' => 1],
        ]);
        $this->inCart(2000);
        $code = $this->postJson('/checkout/spin')->json('result.code');
        $this->post('/checkout', [
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ])->assertRedirect();
        $order = Order::sole();
        $this->assertSame($code, $order->coupon_code);
        SpinWheelSpin::create(['segment_label' => 'Try again', 'segment_type' => 'none', 'source_channel' => 'instagram']);

        $this->actingAs($this->admin())
            ->get(route('admin.offers.spin-report', ['days' => 'all']))
            ->assertOk()
            ->assertSee('Spin &amp; win report', false)
            ->assertSee($order->order_number)
            ->assertSee($code)
            ->assertSee(money(200))          // 10% of 2,000
            ->assertSee('1 won a prize · 1 “try again”', false);
    }

    public function test_a_cancelled_order_does_not_count_as_discount_given(): void
    {
        $this->wheel([
            ['label' => 'Try again', 'type' => 'none', 'weight' => 0],
            ['label' => '৳150 OFF', 'type' => 'flat', 'value' => 150, 'weight' => 1],
        ]);
        $this->inCart(2000);
        $this->postJson('/checkout/spin');
        $this->post('/checkout', [
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ]);
        Order::query()->update(['status' => 'cancelled']);

        $this->actingAs($this->admin())
            ->get(route('admin.offers.spin-report', ['days' => 'all']))
            ->assertOk()
            ->assertSee('1 cancelled/returned')
            ->assertSee('on 0 orders');
    }
}
