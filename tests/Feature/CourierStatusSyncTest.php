<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Jobs\SendReviewRequest;
use App\Services\SmsService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The courier is the source of truth for what physically happened, so a settled
 * Steadfast outcome moves the order by itself:
 *
 *   delivered          → Delivered, and LOCKED (goods gone, COD collected)
 *   cancelled          → Cancelled, still editable
 *   partial_delivered  → Partially delivered, still editable (someone must settle it)
 *   in-flight states   → no forced change
 */
class CourierStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;

        return Product::create(array_merge([
            'name' => 'Ring '.$n, 'slug' => 'ring-'.$n, 'status' => 'published',
            'price' => 1500, 'manage_stock' => true, 'stock_quantity' => 10, 'in_stock' => true,
        ], $attrs));
    }

    protected function orderWithShipment(string $courierStatus = 'in_review'): Order
    {
        $p = $this->product();
        $this->post('/cart/add/'.$p->slug, ['qty' => 1]);
        $this->post('/checkout', [
            'name' => 'B', 'phone' => '01712345678', 'address' => '1 Rd', 'is_inside_dhaka' => 1,
        ]);

        $order = Order::latest('id')->firstOrFail();
        Shipment::create([
            'order_id' => $order->id, 'courier' => 'steadfast',
            'consignment_id' => '999'.$order->id, 'tracking_code' => 'TRK'.$order->id,
            'cod_amount' => $order->total, 'status' => $courierStatus,
        ]);

        return $order->fresh();
    }

    protected function webhook(Order $order, string $status): void
    {
        Setting::put('integrations', ['steadfast_webhook_secret' => 'sec']);

        $this->postJson('/webhooks/steadfast?token=sec', [
            'consignment_id' => $order->shipment->consignment_id,
            'delivery_status' => $status,
        ])->assertOk();
    }

    /** Every SMS template sent from here on, by key. */
    protected function captureSms(): \ArrayObject
    {
        $sent = new \ArrayObject;
        $this->mock(SmsService::class, function ($mock) use ($sent) {
            $mock->shouldReceive('sendTemplate')->andReturnUsing(function ($key) use ($sent) {
                $sent[] = $key;

                return true;
            });
        });

        return $sent;
    }

    protected function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    // ── Mapping ─────────────────────────────────────────────────────────────

    #[DataProvider('courierStatuses')]
    public function test_courier_status_maps_to_the_right_order_status(?string $raw, ?string $expected): void
    {
        $this->assertSame($expected, Order::statusForCourierStatus($raw));
    }

    public static function courierStatuses(): array
    {
        return [
            'delivered' => ['delivered', 'delivered'],
            'cancelled' => ['cancelled', 'cancelled'],
            'a partial delivery is a cancellation' => ['partial_delivered', 'cancelled'],
            'in review' => ['in_review', null],
            'pending' => ['pending', null],
            'hold' => ['hold', null],
            'unknown' => ['unknown', null],
            'empty' => ['', null],
            'null' => [null, null],
            'not settled until the courier approves' => ['delivered_approval_pending', null],
            'partial not settled either' => ['partial_delivered_approval_pending', null],
        ];
    }

    // ── Delivered: auto + locked ────────────────────────────────────────────

    public function test_delivered_sets_the_order_delivered_and_locks_it(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'delivered');

        $order = $order->fresh()->load('shipment');
        $this->assertSame('delivered', $order->status);
        $this->assertTrue($order->isStatusLocked());
    }

    public function test_a_locked_order_rejects_a_status_change(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'delivered');

        $this->actingAs($this->admin())
            ->post('/admin/orders/'.$order->id.'/status', ['status' => 'processing']);

        // Server-side enforcement — a disabled <select> stops nobody.
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_the_orders_list_disables_the_dropdown_for_a_locked_order(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'delivered');

        // ?status=all because the list now opens on the packing queue
        // (Processing), and a delivered order is by definition not in it.
        $html = $this->actingAs($this->admin())->get('/admin/orders?status=all')->assertOk()->getContent();

        $this->assertStringContainsString('confirmed by courier', $html);
    }

    // ── What the customer hears at settlement (owner's rule, 4 Oct 2026) ────

    public function test_a_courier_confirmed_delivery_asks_for_a_review_at_once_and_sends_no_delivered_text(): void
    {
        Queue::fake();
        Setting::put('review_request_enabled', true);
        $order = $this->orderWithShipment();
        $sent = $this->captureSms();

        $this->webhook($order, 'delivered');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame([], $sent->getArrayCopy(), 'no "order delivered" SMS');
        Queue::assertPushed(SendReviewRequest::class, 1);
        $this->assertNotNull($order->fresh()->review_request_sent_at);
    }

    public function test_a_courier_confirmed_delivery_asks_nothing_while_review_requests_are_off(): void
    {
        Queue::fake();
        $order = $this->orderWithShipment();
        $sent = $this->captureSms();

        $this->webhook($order, 'delivered');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame([], $sent->getArrayCopy());
        Queue::assertNotPushed(SendReviewRequest::class);
        $this->assertNull($order->fresh()->review_request_sent_at);
    }

    public function test_a_courier_cancellation_texts_nobody(): void
    {
        $order = $this->orderWithShipment();
        $sent = $this->captureSms();

        $this->webhook($order, 'cancelled');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame([], $sent->getArrayCopy());
    }

    // ── Cancelled / partial: auto, but still editable ───────────────────────

    public function test_cancelled_sets_the_order_cancelled_but_leaves_it_editable(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'cancelled');

        $order = $order->fresh()->load('shipment');
        $this->assertSame('cancelled', $order->status);
        $this->assertFalse($order->isStatusLocked());

        // And it can still be moved by hand.
        $this->actingAs($this->admin())
            ->post('/admin/orders/'.$order->id.'/status', ['status' => 'processing']);
        $this->assertSame('processing', $order->fresh()->status);
    }

    public function test_a_partial_delivery_is_a_cancellation(): void
    {
        // Owner, 6 Oct 2026: "partial delivered means cancelled — return the
        // stock and don't add that money in the profit". In practice the
        // customer refuses the piece and pays the rider only the delivery
        // charge. The shipment keeps the courier's own word for it.
        $order = $this->orderWithShipment();
        $this->webhook($order, 'partial_delivered');

        $order = $order->fresh()->load('shipment');
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('partial_delivered', $order->shipment->status);
        $this->assertFalse($order->isStatusLocked());
        $this->assertTrue((bool) $order->stock_restored, 'a partial delivery puts the stock back');
    }

    public function test_a_courier_cancellation_still_returns_stock(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 3]);
        $this->post('/checkout', [
            'name' => 'B', 'phone' => '01712345678', 'address' => '1 Rd', 'is_inside_dhaka' => 1,
        ]);
        $order = Order::latest('id')->firstOrFail();
        Shipment::create([
            'order_id' => $order->id, 'courier' => 'steadfast',
            'consignment_id' => 'C1', 'tracking_code' => 'T1',
            'cod_amount' => $order->total, 'status' => 'in_review',
        ]);
        $this->assertSame(7, $p->fresh()->stock_quantity);

        $this->webhook($order->fresh(), 'cancelled');

        $this->assertSame(10, $p->fresh()->stock_quantity);
    }

    // ── In-flight states force nothing ──────────────────────────────────────

    public function test_an_in_flight_status_does_not_force_a_final_status(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'pending');

        $order = $order->fresh()->load('shipment');
        $this->assertNotSame('delivered', $order->status);
        $this->assertNotSame('cancelled', $order->status);
        $this->assertFalse($order->isStatusLocked());
    }

    public function test_repeating_a_delivered_webhook_is_a_no_op(): void
    {
        $order = $this->orderWithShipment();
        $this->webhook($order, 'delivered');
        $historyAfterFirst = $order->fresh()->history()->count();

        $this->webhook($order->fresh(), 'delivered');

        $this->assertSame($historyAfterFirst, $order->fresh()->history()->count());
        $this->assertSame('delivered', $order->fresh()->status);
    }

    // ── Callbacks without a status, and the scheduled sweep ─────────────────

    /** Steadfast answers status_by_cid with these, keyed by consignment id. */
    protected function fakeSteadfast(array $statuses): void
    {
        Setting::put('integrations', [
            'steadfast_webhook_secret' => 'sec',
            'steadfast_api_key' => 'k', 'steadfast_secret_key' => 's',
        ]);

        Http::fake(function ($request) use ($statuses) {
            $cid = basename(parse_url($request->url(), PHP_URL_PATH));

            return Http::response(['status' => 200, 'delivery_status' => $statuses[$cid] ?? 'pending']);
        });
    }

    public function test_a_tracking_update_callback_reads_the_live_status_and_delivers_the_order(): void
    {
        $order = $this->orderWithShipment('pending');
        $order->update(['status' => 'shipped']);
        $this->fakeSteadfast([$order->shipment->consignment_id => 'delivered']);

        $this->postJson('/webhooks/steadfast?token=sec', [
            'notification_type' => 'tracking_update',
            'consignment_id' => (int) $order->shipment->consignment_id,
            'invoice' => $order->order_number,
            'tracking_message' => 'Assigned to rider for delivery.',
        ])->assertOk();

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->shipment->status);
    }

    public function test_the_sync_command_moves_every_open_order_to_its_courier_outcome(): void
    {
        $delivered = $this->orderWithShipment('pending');
        $partial = $this->orderWithShipment('partial_delivered_approval_pending');
        $cancelled = $this->orderWithShipment('pending');
        $pickedUp = $this->orderWithShipment('in_review');
        foreach ([$delivered, $partial, $cancelled] as $o) {
            $o->update(['status' => 'shipped']);
        }
        $pickedUp->update(['status' => 'booked']);

        $this->fakeSteadfast([
            $delivered->shipment->consignment_id => 'delivered',
            $partial->shipment->consignment_id => 'partial_delivered',
            $cancelled->shipment->consignment_id => 'cancelled',
            $pickedUp->shipment->consignment_id => 'pending',
        ]);

        $this->artisan('steadfast:sync')->assertSuccessful();

        $this->assertSame('delivered', $delivered->fresh()->status);
        $this->assertSame('cancelled', $partial->fresh()->status, 'a partial delivery is a cancellation');
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('shipped', $pickedUp->fresh()->status);
    }

    public function test_the_sync_command_leaves_a_still_travelling_order_alone(): void
    {
        $order = $this->orderWithShipment('pending');
        $order->update(['status' => 'shipped']);
        $this->fakeSteadfast([$order->shipment->consignment_id => 'pending']);
        $history = $order->history()->count();

        $this->artisan('steadfast:sync')->assertSuccessful();

        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame($history, $order->fresh()->history()->count());
    }

    public function test_the_sync_command_refreshes_consignments_on_closed_orders_without_moving_the_order(): void
    {
        // Closed here while the rider's report waited for approval; Steadfast
        // has since settled it. Months old, past the 45-day sweep.
        $approved = $this->orderWithShipment('partial_delivered_approval_pending');
        $approved->update(['status' => 'cancelled']);
        Shipment::where('order_id', $approved->id)->update(['created_at' => now()->subDays(70)]);

        // Cancelled here, still in review at Steadfast: nothing changes.
        $open = $this->orderWithShipment('in_review');
        $open->update(['status' => 'cancelled']);

        $history = [$approved->history()->count(), $open->history()->count()];

        $this->fakeSteadfast([
            $approved->shipment->consignment_id => 'partial_delivered',
            $open->shipment->consignment_id => 'in_review',
        ]);

        $this->artisan('steadfast:sync')->assertSuccessful();

        $this->assertSame('partial_delivered', $approved->fresh()->shipment->status);
        $this->assertSame('cancelled', $approved->fresh()->status, 'a closed order is the owner\'s');
        $this->assertSame('in_review', $open->fresh()->shipment->status);
        $this->assertSame('cancelled', $open->fresh()->status);
        $this->assertSame($history, [$approved->fresh()->history()->count(), $open->fresh()->history()->count()]);
    }
}
