<?php

namespace Tests\Feature;

use App\Actions\CreateManualOrder;
use App\Actions\TransitionOrderStatus;
use App\Console\Commands\RepairHostMoveTimestamps;
use App\Jobs\SendOrderPlacedEffects;
use App\Jobs\SendWebPush;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerOffer;
use App\Models\Order;
use App\Models\Product;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Services\Meta\MetaSettings;
use App\Services\NotificationService;
use App\Services\WebPushService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Owner, 2026-12-22: "this order seems to be placed at around 2 pM but I got
 * notification just few minutes back … check for bugs". It was placed at
 * 8:01 pm; the admin printed UTC. The rest is what the search turned up.
 */
class DeepDive20261222Test extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    protected function order(string $number, array $attributes = []): Order
    {
        $order = Order::create($attributes + [
            'order_number' => $number, 'customer_name' => 'Rahima', 'customer_phone' => '01712345678',
            'shipping_address' => 'X', 'subtotal' => 1000, 'shipping_cost' => 60, 'discount' => 0,
            'total' => 1060, 'payment_method' => 'cod', 'status' => 'processing',
        ]);
        $order->items()->create([
            'name' => 'Ring '.$number, 'price' => $order->subtotal, 'quantity' => 1, 'subtotal' => $order->subtotal,
        ]);

        return $order;
    }

    protected function heldOrder(string $number): Order
    {
        return $this->order($number, [
            'status' => Order::HELD, 'is_held' => true, 'held_at' => now(), 'hold_reason' => 'few-parcels',
        ]);
    }

    // ── The clock ───────────────────────────────────────────────────────────

    public function test_the_order_pages_show_the_shops_time(): void
    {
        $order = $this->order('10474');
        $order->forceFill(['created_at' => '2026-12-22 14:01:53'])->save();
        $order->history()->create(['status' => 'processing'])->forceFill(['created_at' => '2026-12-22 14:07:36'])->save();
        $this->actingAs($this->admin());

        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('22 Dec 2026, 8:07 pm')->assertDontSee('2:07 pm');
        $this->get(route('admin.orders.index', ['status' => 'all']))->assertOk()->assertSee('22 Dec, 8:01 pm');
    }

    /** Every new page has to remember this, so the test remembers it for them. */
    public function test_no_page_prints_a_stored_time_raw(): void
    {
        // Whole days, not moments: moving them would change the day.
        $days = 'ordered_at|expected_at|arrived_at';
        $raw = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            foreach (file($file->getPathname()) as $i => $line) {
                if (preg_match('/(?<!store_time\()\$[\w>?\-]+->(?!'.$days.')\w+_at\??->(?:copy\(\)->)?(?:format|toFormattedDateString)\(/', $line)) {
                    $raw[] = $file->getRelativePathname().':'.($i + 1);
                }
            }
        }

        $this->assertSame([], $raw, 'Wrap these in store_time(): they print UTC.');
    }

    public function test_a_code_lasts_through_its_last_day_in_dhaka(): void
    {
        $this->actingAs($this->admin())->post(route('admin.coupons.store'), [
            'code' => 'EID', 'type' => 'fixed', 'value' => 100, 'applies_to' => 'all', 'is_active' => 1,
            'starts_at' => '2026-12-24', 'expires_at' => '2026-12-25',
        ])->assertSessionHasNoErrors();
        $coupon = Coupon::firstWhere('code', 'EID');

        $this->assertSame('2026-12-23 18:00:00', $coupon->starts_at->toDateTimeString());
        $this->assertSame('2026-12-25 17:59:59', $coupon->expires_at->toDateTimeString());

        // The form shows the day that was typed, so saving again changes nothing.
        $this->put(route('admin.coupons.update', $coupon), [
            'code' => 'EID', 'type' => 'fixed', 'value' => 100, 'applies_to' => 'all', 'is_active' => 1,
            'expires_at' => store_time($coupon->expires_at)->format('Y-m-d'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-25 17:59:59', $coupon->fresh()->expires_at->toDateTimeString());
    }

    public function test_a_personal_offer_lasts_through_its_last_day_and_free_shipping_needs_no_value(): void
    {
        $customer = Customer::create(['name' => 'N', 'phone' => '01712345678']);

        $this->actingAs($this->admin())->post(route('admin.customers.offers.store', $customer), [
            'title' => 'Free delivery', 'type' => 'free_shipping', 'value' => '', 'applies_to' => 'all',
            'expires_at' => '2026-12-25',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $offer = CustomerOffer::sole();
        $this->assertSame('2026-12-25 17:59:59', $offer->expires_at->toDateTimeString());
        $this->assertSame(0.0, (float) $offer->value);
    }

    public function test_daily_jobs_run_on_the_shops_clock_and_no_lock_lasts_a_day(): void
    {
        $events = collect(app(Schedule::class)->events());
        $winback = $events->firstWhere('description', 'crm-winback');

        $this->assertSame('Asia/Dhaka', (string) $winback->timezone);
        Carbon::setTestNow('2026-12-22 05:00:00');
        $this->assertTrue($winback->isDue(app()));

        $this->assertSame(10, $events->firstWhere('description', 'meta-queue-drain')->expiresAt);
        $this->assertSame([], $events->filter(fn ($e) => $e->withoutOverlapping && $e->expiresAt >= 1440)->pluck('description')->all());
    }

    // ── Being told about an order ───────────────────────────────────────────

    public function test_the_bell_lists_a_website_order(): void
    {
        $this->order('10001');
        $this->order('10002', ['source_channel' => 'admin']);
        $this->order('10003')->forceFill(['created_at' => now()->subDays(2)])->save();

        $keys = app(AdminAlerts::class)->all()->pluck('key');

        $this->assertContains('order.new.10001', $keys);
        $this->assertNotContains('order.new.10002', $keys);
        $this->assertNotContains('order.new.10003', $keys);
    }

    public function test_an_open_tab_hears_about_held_and_approved_orders(): void
    {
        $admin = $this->admin();
        Carbon::setTestNow('2026-12-22 14:01:53');
        $held = $this->heldOrder('10474');
        Carbon::setTestNow('2026-12-22 14:03:00');
        $this->order('10475');
        $alerts = app(AdminAlerts::class);

        $this->assertSame('New order 10475', $alerts->latestOrderEvent($admin)['title']);

        // Approved after a newer order came in: the highest id has not moved.
        Carbon::setTestNow('2026-12-22 14:07:36');
        app(TransitionOrderStatus::class)->resolveHold($held, true, 'Owner');
        $event = $alerts->latestOrderEvent($admin);

        $this->assertSame('Order 10474 approved', $event['title']);
        $this->assertStringContainsString('placed 8:01 pm', $event['body']);

        Carbon::setTestNow('2026-12-22 14:10:00');
        $this->heldOrder('10476');
        $this->assertSame('Order 10476 needs your approval', $alerts->latestOrderEvent($admin)['title']);
        // To everyone else it is not an order yet.
        $staff = User::factory()->create(['role' => 'staff']);
        $this->assertSame('Order 10474 approved', $alerts->latestOrderEvent($staff)['title']);

        $this->actingAs($admin)->getJson(route('admin.alerts.feed'))->assertOk()
            ->assertJsonPath('latestOrder.title', 'Order 10476 needs your approval');
    }

    protected function device(User $user): PushSubscription
    {
        Setting::put('webpush_enabled', true);
        Setting::put('webpush_public_key', str_repeat('a', 87));
        Setting::put('webpush_private_key', str_repeat('b', 43));
        $endpoint = 'https://push.example/'.uniqid();

        return PushSubscription::create([
            'audience' => 'admin', 'user_id' => $user->id, 'endpoint' => $endpoint,
            'endpoint_hash' => PushSubscription::hashFor($endpoint), 'p256dh' => 'k', 'auth' => 'a',
        ]);
    }

    public function test_an_approved_order_is_not_announced_as_a_new_one(): void
    {
        $this->device($this->admin());
        Queue::fake();
        $order = $this->order('10474', ['hold_resolved_at' => now()]);
        $order->forceFill(['created_at' => '2026-12-22 14:01:53'])->save();

        app(NotificationService::class)->alertAdminsNewOrder($order->fresh('items'));

        Queue::assertPushed(SendWebPush::class, fn ($job) => $job->urgent
            && str_contains($job->payload['title'], '10474 approved')
            && str_contains($job->payload['body'], 'Placed 22 Dec, 8:01 pm'));
    }

    public function test_an_order_alert_that_fails_is_tried_again_for_that_device_only(): void
    {
        $admin = $this->admin();
        $ok = $this->device($admin);
        $down = $this->device($admin);
        Queue::fake();
        $push = $this->mock(WebPushService::class);
        $push->shouldReceive('ready')->andReturn(true);
        $push->shouldReceive('shouldPrune')->andReturn(false);
        $push->shouldReceive('send')->andReturnUsing(fn ($sub) => $sub->id === $ok->id ? 201 : 503);
        $push->lastResult = [];

        $job = new SendWebPush([$ok->id, $down->id], ['title' => 'x']);
        $job->urgent = true;
        $job->handle($push);
        Queue::assertPushed(SendWebPush::class, fn ($j) => $j->subscriptionIds === [$down->id] && $j->round === 2);

        // The third try is the last, and marketing pushes never repeat.
        $job->round = 3;
        $job->handle($push);
        (new SendWebPush([$down->id], ['title' => 'x']))->handle($push);
        Queue::assertPushed(SendWebPush::class, 1);
    }

    public function test_a_held_order_nobody_could_be_told_about_says_so(): void
    {
        app(NotificationService::class)->alertAdminsOrderHeld($this->heldOrder('10001'));

        $this->assertSame('web push is off or has no VAPID keys', Setting::get('admin_order_alert_last')['skipped']);
    }

    // ── Orders and money ────────────────────────────────────────────────────

    public function test_a_failed_approval_leaves_the_order_waiting(): void
    {
        $order = $this->heldOrder('10001');
        \App\Models\OrderStatusHistory::creating(fn () => throw new \RuntimeException('database went away'));

        try {
            app(TransitionOrderStatus::class)->resolveHold($order, true, 'Owner');
            $this->fail('The failure should surface.');
        } catch (\RuntimeException) {
        } finally {
            \App\Models\OrderStatusHistory::flushEventListeners();
        }

        $this->assertTrue(Order::withHeld()->find($order->id)->isAwaitingApproval());
    }

    public function test_merging_keeps_every_discount(): void
    {
        $customer = Customer::create(['name' => 'N', 'phone' => '01712345678']);
        $a = $this->order('10001', ['customer_id' => $customer->id, 'total' => 1160,
            'adjustments' => [['label' => 'Gift box', 'amount' => 100]]]);
        $b = $this->order('10002', ['customer_id' => $customer->id, 'subtotal' => 1500, 'discount' => 500,
            'wallet_amount' => 200, 'coupon_code' => 'X', 'total' => 1060]);

        $this->actingAs($this->admin())->post(route('admin.orders.merge'), ['ids' => [$a->id, $b->id]])
            ->assertSessionHas('success');

        $a->refresh();
        $this->assertSame(2160.0, (float) $a->total);
        $this->assertSame(200.0, (float) $a->wallet_amount);
        $this->assertSame('X', $a->coupon_code);
        $gone = Order::withTrashed()->find($b->id);
        $this->assertSame([0.0, 0.0], [(float) $gone->total, (float) $gone->wallet_amount]);
    }

    public function test_a_booked_order_cannot_be_merged(): void
    {
        $a = $this->order('10001');
        $b = $this->order('10002', ['status' => 'booked']);

        $this->actingAs($this->admin())->post(route('admin.orders.merge'), ['ids' => [$a->id, $b->id]])
            ->assertSessionHas('error');
        $this->assertNotNull(Order::find($b->id));
    }

    public function test_amending_an_order_updates_the_customers_spend(): void
    {
        $customer = Customer::create(['name' => 'N', 'phone' => '01712345678']);
        $order = $this->order('10001', ['customer_id' => $customer->id]);

        $this->actingAs($this->admin())->post(route('admin.orders.amend', $order), [
            'items' => [['id' => $order->items()->first()->id, 'price' => 5000, 'quantity' => 1]],
            'shipping_cost' => 60, 'discount' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame(5060.0, (float) $customer->fresh()->total_spent);
    }

    protected function manual(Product $product, array $data = []): Order
    {
        return app(CreateManualOrder::class)->handle($data + [
            'name' => 'Karim', 'phone' => '01812345678', 'address' => 'Dhaka',
        ], [['product_id' => $product->id, 'qty' => 1]]);
    }

    protected function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'Pearl Ring', 'slug' => 'pearl-ring-'.uniqid(), 'price' => 1000, 'status' => 'published',
            'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
    }

    public function test_an_order_typed_in_cancelled_is_announced_to_nobody(): void
    {
        Queue::fake();
        $this->manual($this->product(), ['status' => 'cancelled']);
        Queue::assertNotPushed(SendOrderPlacedEffects::class);

        $this->manual($this->product());
        Queue::assertPushed(SendOrderPlacedEffects::class, 1);
    }

    public function test_an_order_typed_in_delivered_is_paid(): void
    {
        Queue::fake();
        $order = $this->manual($this->product(), ['status' => 'delivered'])->fresh();

        $this->assertSame(['delivered', 'paid'], [$order->status, $order->payment_status]);
    }

    public function test_a_preorder_can_be_taken_by_hand(): void
    {
        Queue::fake();
        $order = $this->manual($this->product(['stock_quantity' => 0, 'is_preorder' => true]));

        $this->assertTrue($order->exists);
    }

    public function test_a_category_coupon_covers_a_second_category_by_hand_too(): void
    {
        Queue::fake();
        [$first, $second] = [Category::create(['name' => 'Rings', 'slug' => 'rings']), Category::create(['name' => 'Gifts', 'slug' => 'gifts'])];
        $product = $this->product(['category_id' => $first->id]);
        $product->categories()->attach($second);
        Coupon::create(['code' => 'GIFT', 'type' => 'fixed', 'value' => 100, 'applies_to' => 'categories',
            'category_ids' => [$second->id], 'is_active' => true]);

        $this->assertSame(100.0, (float) $this->manual($product, ['coupon_code' => 'GIFT'])->discount);
    }

    // ── The rest ────────────────────────────────────────────────────────────

    public function test_a_meta_stamp_does_not_undo_a_setting_saved_meanwhile(): void
    {
        $shopper = new MetaSettings;
        $shopper->update(['pixel_id' => 'old']);
        $shopper->all();                              // read before Meta is called

        (new MetaSettings)->update(['pixel_id' => 'new']);   // the owner saves
        $shopper->update(['last_event_sent_at' => 'now']);   // Meta answers

        $this->assertSame('new', (new MetaSettings)->get('pixel_id'));
        $this->assertSame('now', (new MetaSettings)->get('last_event_sent_at'));
    }

    public function test_the_customer_export_is_the_list_on_screen(): void
    {
        Customer::create(['name' => '=Repeat', 'phone' => '01712345678', 'total_orders' => 3]);
        Customer::create(['name' => 'Once', 'phone' => '01812345678', 'total_orders' => 1]);

        $csv = $this->actingAs($this->admin())->get(route('admin.customers.export', ['repeat' => 1]))->streamedContent();

        $this->assertStringContainsString("'=Repeat", $csv);
        $this->assertStringNotContainsString('Once', $csv);
    }

    public function test_the_host_move_repair_adds_six_hours_once_and_only_to_old_times(): void
    {
        $old = $this->order('10001');
        $new = $this->order('10002');
        DB::table('orders')->where('id', $old->id)->update(['created_at' => '2026-12-04 11:11:48', 'updated_at' => '2026-12-07 06:00:15']);
        DB::table('orders')->where('id', $new->id)->update(['created_at' => '2026-12-05 06:54:06']);
        $at = fn ($id, $column = 'created_at') => DB::table('orders')->where('id', $id)->value($column);

        $this->artisan('timestamps:repair-host-move')->assertSuccessful();
        $this->assertSame('2026-12-04 11:11:48', $at($old->id));

        $this->artisan('timestamps:repair-host-move --force')->assertSuccessful();
        $this->artisan('timestamps:repair-host-move --force')->assertSuccessful();

        $this->assertSame('2026-12-04 17:11:48', $at($old->id));
        $this->assertSame('2026-12-07 06:00:15', $at($old->id, 'updated_at'));
        $this->assertSame('2026-12-05 06:54:06', $at($new->id));
        $this->assertNotNull(Setting::get(RepairHostMoveTimestamps::MARKER));
    }
}
