<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CartService;
use App\Support\DeliveryZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 2026-12-16: delivery zone picker on/off, and no "add ৳X to unlock free delivery". */
class DeliveryZoneToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('shipping_inside', 70);
        Setting::put('shipping_outside', 130);
        Setting::put('free_shipping_threshold', null);
    }

    protected function product(): Product
    {
        return Product::create([
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published',
            'price' => 500, 'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
    }

    public function test_picker_is_on_by_default_and_charges_by_zone(): void
    {
        $this->assertTrue(DeliveryZone::enabled());
        $this->assertSame(70.0, DeliveryZone::rate(true));
        $this->assertSame(130.0, DeliveryZone::rate(false));
    }

    public function test_picker_off_charges_the_flat_rate_for_any_zone(): void
    {
        Setting::put(DeliveryZone::SETTING, false);
        Setting::put(DeliveryZone::FLAT_SETTING, 80);

        $this->assertSame(80.0, DeliveryZone::rate(true));
        $this->assertSame(80.0, DeliveryZone::rate(false));

        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertRedirect();
        $this->post('/checkout', [
            'name' => 'Test Buyer', 'phone' => '01712345678',
            'address' => '12 Road, Chattogram', 'is_inside_dhaka' => 0,
        ])->assertRedirect();

        $order = Order::first();
        $this->assertEquals(80, (float) $order->shipping_cost);
        $this->assertEquals(580, (float) $order->total);
    }

    public function test_blank_flat_rate_falls_back_to_inside_dhaka(): void
    {
        Setting::put(DeliveryZone::SETTING, false);

        $this->assertSame(70.0, DeliveryZone::rate(false));
    }

    public function test_checkout_page_hides_picker_when_off(): void
    {
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1]);
        $this->get('/checkout')->assertInertia(fn ($page) => $page->where('summary.zonePicker', true));

        Setting::put(DeliveryZone::SETTING, false);
        $this->get('/checkout')->assertInertia(fn ($page) => $page->where('summary.zonePicker', false));
    }

    public function test_admin_can_switch_the_picker_off(): void
    {
        $admin = \App\Models\User::create(['name' => 'Owner', 'email' => 'owner@zone.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            DeliveryZone::SETTING => '0',
            DeliveryZone::FLAT_SETTING => '90',
        ])->assertRedirect();

        Setting::flushMemo();
        $this->assertFalse(DeliveryZone::enabled());
        $this->assertSame(90.0, DeliveryZone::flat());
    }

    public function test_no_add_more_to_unlock_free_delivery_hint(): void
    {
        Offer::create([
            'title' => 'Free delivery', 'type' => 'free_shipping',
            'min_subtotal' => 1000, 'applies_to' => 'all', 'is_active' => true,
        ]);
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1]);

        foreach (app(CartService::class)->offerHints() as $hint) {
            $this->assertStringNotContainsString('free delivery', $hint);
        }
    }
}
