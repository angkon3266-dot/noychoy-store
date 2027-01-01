<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Meta\MetaSettings;
use App\Services\Meta\MetaTrackingService;
use App\Support\MetaIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Telling Meta which orders were really delivered, and who bought (owner,
 * 2027-01-01: "make Meta intelligent"). A third of cash-on-delivery orders are
 * cancelled, and Meta counted each one as a sale like any other.
 */
class MetaDeliveredEventTest extends TestCase
{
    use RefreshDatabase;

    private const FBC = 'fb.1.1700000000000.IwAR0testclick';

    private const FBP = 'fb.1.1700000000000.99';

    protected function setUp(): void
    {
        parent::setUp();

        $this->asSeenBrowser();
        $this->configureMeta();
    }

    private function configureMeta(array $extra = []): void
    {
        Setting::put('meta_integration', $extra + [
            'enabled' => true, 'pixel_id' => '1234567890', 'pixel_enabled' => true, 'capi_enabled' => true,
            'capi_token_encrypted' => Crypt::encryptString('test-token'), 'country' => 'bd',
        ]);
        app()->forgetInstance(MetaSettings::class);
    }

    private function fakeMeta(int $status = 200): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], $status)]);
    }

    private function order(array $with = []): Order
    {
        $order = Order::create($with + [
            'order_number' => 'D'.random_int(1000, 999999), 'customer_name' => 'Fatima Rahman',
            'customer_phone' => '01712345678', 'shipping_address' => 'House 4, GEC Circle, Chittagong',
            'subtotal' => 500, 'shipping_cost' => 60, 'discount' => 0, 'total' => 560,
            'status' => 'shipped', 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'meta_ids' => ['fbc' => self::FBC, 'fbp' => self::FBP, 'external_id' => ['abc']],
        ]);
        $order->items()->create(['product_id' => $this->product()->id, 'name' => 'Ring', 'price' => 500, 'quantity' => 1, 'subtotal' => 500]);

        return $order;
    }

    private function product(): Product
    {
        return Product::firstOrCreate(['slug' => 'ring'], [
            'name' => 'Ring', 'status' => 'published', 'price' => 500, 'manage_stock' => false,
        ]);
    }

    /** @return list<array> every event of that name sent to Meta */
    private function events(string $name): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->data()['data'][0] ?? [])
            ->filter(fn ($e) => ($e['event_name'] ?? null) === $name)->values()->all();
    }

    public function test_a_delivery_is_reported_once_and_tied_to_its_purchase(): void
    {
        $this->fakeMeta();
        $order = $this->order();
        $move = app(TransitionOrderStatus::class);

        $move->handle($order, 'delivered');
        // Corrected to and fro: still one delivery.
        $move->handle($order->fresh(), 'shipped');
        $move->handle($order->fresh(), 'delivered');

        $events = $this->events(MetaTrackingService::DELIVERED);
        $this->assertCount(1, $events);
        [$event] = $events;

        $this->assertSame('system_generated', $event['action_source']);
        $this->assertArrayNotHasKey('event_source_url', $event);
        $this->assertSame($order->order_number, $event['original_event_data']['event_id']);
        $this->assertSame('Purchase', $event['original_event_data']['event_name']);
        $this->assertSame(560, (int) $event['custom_data']['value']);
        $this->assertSame($order->order_number, $event['custom_data']['order_id']);

        $this->assertSame([hash('sha256', '8801712345678')], $event['user_data']['ph']);
        $this->assertSame([hash('sha256', 'chattogram'), hash('sha256', 'chittagong')], $event['user_data']['ct']);
        $this->assertSame(self::FBC, $event['user_data']['fbc']);
        $this->assertSame(self::FBP, $event['user_data']['fbp']);
        $this->assertSame(['abc'], $event['user_data']['external_id']);
        // The worker's own request must never stand in for the buyer.
        $this->assertArrayNotHasKey('client_ip_address', $event['user_data']);
        $this->assertArrayNotHasKey('client_user_agent', $event['user_data']);

        $this->assertSame([], $this->events('Purchase'), 'a delivery must not count the sale again');
    }

    public function test_a_cancelled_or_returned_order_reports_no_delivery(): void
    {
        $this->fakeMeta();
        app(TransitionOrderStatus::class)->handle($this->order(), 'cancelled');
        app(TransitionOrderStatus::class)->handle($this->order(), 'partially_delivered');

        $this->assertSame([], $this->events(MetaTrackingService::DELIVERED));
    }

    public function test_switching_purchase_off_switches_deliveries_off(): void
    {
        $this->fakeMeta();
        $this->configureMeta(['track_purchase' => false]);
        app(TransitionOrderStatus::class)->handle($this->order(), 'delivered');

        $this->assertSame([], $this->events(MetaTrackingService::DELIVERED));
    }

    public function test_meta_being_down_never_stops_an_order_being_delivered(): void
    {
        $this->fakeMeta(500);
        $order = $this->order();

        $this->assertTrue(app(TransitionOrderStatus::class)->handle($order, 'delivered'));
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertFalse(cache()->has('meta.delivered.'.$order->order_number), 'a failed send must be able to go again');
    }

    public function test_the_purchase_says_whether_the_buyer_is_new(): void
    {
        $this->fakeMeta();
        $meta = app(MetaTrackingService::class);

        // A cancelled order does not make her a customer.
        $this->order(['status' => 'cancelled']);
        $first = $this->order(['status' => 'delivered']);
        $second = $this->order();
        $meta->purchase($first, $first->order_number, MetaTrackingService::noBrowserContext());
        $meta->purchase($second, $second->order_number, MetaTrackingService::noBrowserContext());

        $sent = array_column($this->events('Purchase'), 'custom_data');
        $this->assertSame(['new_customer_to_business', 'existing_customer_to_business'], array_column($sent, 'customer_segmentation'));
        $this->assertSame([$first->order_number, $second->order_number], array_column($sent, 'order_id'));
        $this->assertSame('phone_call', $this->events('Purchase')[0]['action_source']);
    }

    public function test_a_returning_buyers_place_goes_with_her_next_visit(): void
    {
        $this->fakeMeta();
        $this->order();
        AbandonedCart::create([
            'session_id' => 's', 'visitor_token' => 'seen-browser-token-0000000000000000000000',
            'phone' => '01712345678', 'name' => 'Fatima', 'cart' => [], 'subtotal' => 0, 'recovered' => true,
        ]);

        $this->withUnencryptedCookie(MetaIdentity::IP6_COOKIE, '-')->get('/product/'.$this->product()->slug)->assertOk();

        $user = $this->events('ViewContent')[0]['user_data'];
        $this->assertContains(hash('sha256', 'chittagong'), $user['ct']);
        $this->assertContains(hash('sha256', 'chittagong'), $user['st']);
    }

    public function test_a_checkout_keeps_the_browsers_ids_and_hands_the_pixel_the_buyer(): void
    {
        $this->fakeMeta();
        $this->withUnencryptedCookie(MetaIdentity::FBP_COOKIE, self::FBP)
            ->withUnencryptedCookie(MetaIdentity::FBC_COOKIE, self::FBC)
            ->post('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertRedirect();
        $done = $this->withUnencryptedCookie(MetaIdentity::FBP_COOKIE, self::FBP)
            ->withUnencryptedCookie(MetaIdentity::FBC_COOKIE, self::FBC)
            ->post('/checkout', [
                'name' => 'Fatima Rahman', 'phone' => '01712345678',
                'address' => 'House 4, GEC Circle, Chittagong', 'is_inside_dhaka' => '0',
            ])->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(self::FBC, $order->meta_ids['fbc']);
        $this->assertSame(self::FBP, $order->meta_ids['fbp']);
        $this->assertNotEmpty($order->meta_ids['external_id']);

        $buyer = app(MetaTrackingService::class)->pixelBuyerData($order);
        $this->assertSame(hash('sha256', '8801712345678'), $buyer['ph']);
        $this->assertSame(hash('sha256', 'chittagong'), $buyer['ct']);
        foreach ($buyer as $field => $value) {
            $this->assertTrue(MetaIdentity::isHashed($value), "{$field} reached the page unhashed");
        }

        // Her confirmation page carries them to the Pixel.
        $this->get($done->headers->get('Location'))->assertOk()
            ->assertSee('window.metaBuyer', false)->assertSee($buyer['ph'], false);

        $this->configureMeta(['advanced_matching' => false]);
        $this->assertSame([], app(MetaTrackingService::class)->pixelBuyerData($order));
    }
}
