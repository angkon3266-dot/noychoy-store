<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\CartController;
use App\Models\Product;
use App\Services\SteadfastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 2026-12-07: Meta counted two AddToCarts where the store had one. Buy now
 * fired the browser Pixel on the tap, so pressing it again with the piece
 * already in the bag — which adds nothing and sends no server event — still
 * reached Meta as an add. The Pixel's copy now comes back from the server
 * only when the piece really went in.
 */
class PixelAddToCartPairingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function product(): Product
    {
        return Product::create([
            'name' => 'Pearl Drops', 'slug' => 'pearl-drops', 'status' => 'published', 'price' => 1200,
            'manage_stock' => true, 'stock_quantity' => 10, 'in_stock' => true,
        ]);
    }

    public function test_buy_now_hands_the_pixel_its_add_under_the_servers_id(): void
    {
        $p = $this->product();

        $this->post('/cart/buy-now/'.$p->slug, ['qty' => 1, 'event_id' => 'AddToCart.first'])
            ->assertRedirect('/checkout')
            ->assertSessionHas(CartController::PIXEL_FLASH, fn ($events) => $events[0]['event'] === 'AddToCart'
                && $events[0]['id'] === 'AddToCart.first'
                && $events[0]['params']['content_ids'] === ['prod-'.$p->id]
                && (float) $events[0]['params']['value'] === 1200.0);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->where('metaEvents.0.id', 'AddToCart.first')
            ->where('metaEvents.0.event', 'AddToCart'));
    }

    public function test_pressing_buy_now_again_gives_the_pixel_nothing(): void
    {
        $p = $this->product();

        $this->post('/cart/buy-now/'.$p->slug, ['qty' => 1, 'event_id' => 'AddToCart.first']);
        $this->get('/checkout');

        // Back to the product, Buy now again: the piece is already in the bag.
        $this->post('/cart/buy-now/'.$p->slug, ['qty' => 1, 'event_id' => 'AddToCart.second'])
            ->assertRedirect('/checkout')
            ->assertSessionMissing(CartController::PIXEL_FLASH);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page->where('metaEvents', null));
    }

    public function test_the_order_list_tells_a_riders_report_from_steadfasts_verdict(): void
    {
        $this->assertSame(['Delivered · awaiting Steadfast approval', 3, 'amber'],
            SteadfastService::describeStatus('delivered_approval_pending', forStaff: true));
        $this->assertSame(['Partial · awaiting Steadfast approval', 3, 'amber'],
            SteadfastService::describeStatus('partial_delivered_approval_pending', forStaff: true));
        $this->assertSame('Delivered', SteadfastService::describeStatus('delivered', forStaff: true)[0]);

        // The customer's tracker is unchanged: for them it has arrived.
        $this->assertSame('Delivered', SteadfastService::describeStatus('delivered_approval_pending')[0]);
    }
}
