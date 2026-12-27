<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\AdminAlertRead;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\AdminAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The notification bell.
 *
 * Alerts are derived from live data rather than stored, so the properties worth
 * pinning are that they appear when the condition is true, stop appearing when
 * it is fixed, and that marking one read is per-admin.
 */
class AdminAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(string $email = 'a@b.test'): User
    {
        return User::firstOrCreate(
            ['email' => $email],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function alerts(): AdminAlerts
    {
        \Illuminate\Support\Facades\Cache::flush();

        return app(AdminAlerts::class);
    }

    protected function keys(?User $user = null): array
    {
        return $this->alerts()->for($user ?? $this->admin())->pluck('key')->all();
    }

    protected function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'Gold Ring',
            'slug' => 'gold-ring-'.\Illuminate\Support\Str::random(5),
            'status' => 'published',
            'price' => 550,
        ]);
    }

    // ── Sources ──────────────────────────────────────────────────────────────

    public function test_an_out_of_stock_product_raises_an_alert(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $this->assertContains("stock.out.{$p->id}", $this->keys());
    }

    public function test_the_alert_disappears_once_the_product_is_restocked(): void
    {
        // The point of deriving alerts rather than storing them: fixing the
        // problem is what clears it, with no backlog to tidy up afterwards.
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $this->assertContains("stock.out.{$p->id}", $this->keys());

        $p->update(['stock_quantity' => 25]);

        $this->assertNotContains("stock.out.{$p->id}", $this->keys());
    }

    public function test_a_draft_product_is_not_reported_as_out_of_stock(): void
    {
        // Nobody can buy it, so nobody is being disappointed.
        $p = $this->product(['status' => 'draft', 'manage_stock' => true, 'stock_quantity' => 0]);

        $this->assertNotContains("stock.out.{$p->id}", $this->keys());
    }

    public function test_a_product_priced_below_its_landed_cost_is_flagged(): void
    {
        $p = $this->product(['price' => 100, 'cost_price' => 90, 'transport_cost' => 30]);

        $this->assertContains("margin.{$p->id}", $this->keys());
    }

    public function test_a_healthy_margin_is_not_flagged(): void
    {
        $p = $this->product(['price' => 500, 'cost_price' => 90, 'transport_cost' => 30]);

        $this->assertNotContains("margin.{$p->id}", $this->keys());
    }

    public function test_a_new_order_and_a_stuck_one_are_both_reported(): void
    {
        $new = $this->order('10001', 'pending');

        $stuck = $this->order('10002', 'processing');
        $stuck->forceFill(['updated_at' => now()->subDays(5)])->save();

        $keys = $this->keys();

        $this->assertContains('order.new.10001', $keys);
        $this->assertContains('order.stuck.10002', $keys);
    }

    public function test_an_order_still_moving_is_not_called_stuck(): void
    {
        $this->order('10003', 'processing');

        $this->assertNotContains('order.stuck.10003', $this->keys());
    }

    public function test_an_uncontacted_abandoned_cart_is_reported(): void
    {
        $cart = AbandonedCart::create([
            'phone' => '01712345678', 'name' => 'Fatima',
            'subtotal' => 2400, 'item_count' => 2, 'last_step' => 'checkout',
        ]);

        $this->assertContains("cart.{$cart->id}", $this->keys());

        $cart->update(['contacted' => true]);

        $this->assertNotContains("cart.{$cart->id}", $this->keys());
    }

    // ── Read state ───────────────────────────────────────────────────────────

    public function test_marking_one_read_keeps_it_in_the_list(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $key = "stock.out.{$p->id}";

        $this->actingAs($this->admin())
            ->post(route('admin.alerts.read'), ['key' => $key])
            ->assertRedirect();

        $alert = $this->alerts()->for($this->admin())->firstWhere('key', $key);

        $this->assertNotNull($alert, 'a read alert should still be listed, not deleted');
        $this->assertTrue($alert['read']);
    }

    public function test_reading_is_per_admin(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $key = "stock.out.{$p->id}";

        $this->actingAs($this->admin('one@b.test'))->post(route('admin.alerts.read'), ['key' => $key]);

        // One admin clearing their bell must not hide the problem from another.
        $other = $this->alerts()->for($this->admin('two@b.test'))->firstWhere('key', $key);

        $this->assertFalse($other['read']);
        $this->assertSame(0, $this->alerts()->unreadCountFor($this->admin('one@b.test')));
        $this->assertSame(1, $this->alerts()->unreadCountFor($this->admin('two@b.test')));
    }

    public function test_reading_the_same_alert_twice_is_not_an_error(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $admin = $this->admin();

        foreach ([1, 2] as $_) {
            $this->actingAs($admin)
                ->post(route('admin.alerts.read'), ['key' => "stock.out.{$p->id}"])
                ->assertRedirect();
        }

        $this->assertSame(1, AdminAlertRead::where('alert_key', "stock.out.{$p->id}")->count());
    }

    public function test_mark_all_read_empties_the_badge(): void
    {
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $this->order('10004', 'pending');

        $admin = $this->admin();
        $this->assertGreaterThan(0, $this->alerts()->unreadCountFor($admin));

        $this->actingAs($admin)->post(route('admin.alerts.read-all'))->assertRedirect();

        $this->assertSame(0, $this->alerts()->unreadCountFor($admin));
    }

    /**
     * The bell as Facebook's (owner, 27 Dec 2026: "if I open it, things
     * should be marked, I don't need to mark separately"). Opening it posts
     * read-all; nothing else has to be pressed.
     */
    public function test_opening_the_bell_reads_everything_and_the_feed_says_so(): void
    {
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $this->order('10005', 'pending');
        $admin = $this->admin();
        \Illuminate\Support\Facades\Cache::flush();

        $before = $this->actingAs($admin)->getJson(route('admin.alerts.feed'))->assertOk()->json();
        $this->assertGreaterThan(0, $before['unread']);

        $this->actingAs($admin)->postJson(route('admin.alerts.read-all'))->assertOk()->assertJson(['ok' => true]);

        $after = $this->actingAs($admin)->getJson(route('admin.alerts.feed'))->assertOk()->json();
        $this->assertSame(0, $after['unread']);
        $this->assertSame(count($before['items']), count($after['items']), 'read ones stay on the list, under Earlier');
        $this->assertSame([true], array_values(array_unique(array_column($after['items'], 'read'))));
    }

    public function test_reading_does_not_throw_away_the_shared_list(): void
    {
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $admin = $this->admin();
        $this->alerts()->all();
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has('admin.alerts.v1'));

        $this->actingAs($admin)->postJson(route('admin.alerts.read-all'))->assertOk();

        $this->assertTrue(\Illuminate\Support\Facades\Cache::has('admin.alerts.v1'), 'every admin page would work the whole list out again');
    }

    public function test_a_notification_can_be_removed_from_one_admins_list_only(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $key = "stock.out.{$p->id}";
        $one = $this->admin('one@b.test');
        $two = $this->admin('two@b.test');

        $this->actingAs($one)->postJson(route('admin.alerts.hide'), ['key' => $key])->assertOk();

        $this->assertNotContains($key, $this->keys($one));
        $this->assertContains($key, $this->keys($two));
        $this->assertNotNull(AdminAlertRead::where('user_id', $one->id)->where('alert_key', $key)->value('hidden_at'));

        // Removing one that was already read keeps one row.
        $this->actingAs($two)->postJson(route('admin.alerts.read'), ['key' => $key])->assertOk();
        $this->actingAs($two)->postJson(route('admin.alerts.hide'), ['key' => $key])->assertOk();
        $this->assertSame(1, AdminAlertRead::where('user_id', $two->id)->where('alert_key', $key)->count());
        $this->assertNotContains($key, $this->keys($two));
    }

    public function test_the_bell_gets_each_alerts_kind_and_a_short_clock(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $p->forceFill(['updated_at' => now()->subHours(3)])->saveQuietly();
        $this->order('10006', 'pending');

        $items = collect(AdminAlerts::present($this->alerts()->for($this->admin())))->keyBy('key');

        $this->assertSame('stock', $items["stock.out.{$p->id}"]['kind']);
        $this->assertSame('3h', $items["stock.out.{$p->id}"]['at']);
        $this->assertSame('orders', $items['order.new.10006']['kind']);
        $this->assertSame('Just now', AdminAlerts::ago(now()));
        $this->assertSame('5m', AdminAlerts::ago(now()->subMinutes(5)));
        $this->assertSame('2d', AdminAlerts::ago(now()->subDays(2)));
        $this->assertSame('3w', AdminAlerts::ago(now()->subDays(22)));
    }

    public function test_an_offsite_redirect_is_refused(): void
    {
        // `url` comes from the browser; following it blindly would turn the
        // admin panel into an open redirect.
        $this->actingAs($this->admin())
            ->from('/admin')
            ->post(route('admin.alerts.read'), ['key' => 'x', 'url' => 'https://evil.example/steal'])
            ->assertRedirect('/admin');
    }

    public function test_a_broken_source_does_not_take_down_the_bell(): void
    {
        // Drop a table one source reads; the rest must still be listed.
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        \Illuminate\Support\Facades\Schema::drop('abandoned_carts');

        $this->assertContains("stock.out.{$p->id}", $this->keys());
    }

    public function test_nothing_object_shaped_is_written_to_the_cache(): void
    {
        // config/cache.php sets serializable_classes = false, so a cached
        // Collection or Carbon returns as __PHP_Incomplete_Class and 500s the
        // whole admin layout on the second page load — which is exactly what
        // happened the first time this was built.
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $this->alerts()->all();

        $payload = \Illuminate\Support\Facades\Cache::get('admin.alerts.v1');

        $this->assertIsArray($payload);
        foreach ($payload as $alert) {
            foreach ($alert as $field => $value) {
                $this->assertFalse(is_object($value), "alert field '{$field}' is an object");
            }
        }
    }

    public function test_the_second_read_of_a_cached_list_still_works(): void
    {
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $service = app(AdminAlerts::class);
        $service->all();                      // writes the cache
        $again = $service->all();             // reads it back

        $this->assertNotEmpty($again);
        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $again->first()['at']);
    }

    public function test_a_poisoned_cache_entry_is_discarded(): void
    {
        \Illuminate\Support\Facades\Cache::put('admin.alerts.v1', new \stdClass, 60);
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $keys = app(AdminAlerts::class)->all()->pluck('key')->all();

        $this->assertNotEmpty($keys);
    }

    public function test_unread_alerts_come_before_read_ones(): void
    {
        $admin = $this->admin();
        $first = $this->product(['name' => 'First Ring', 'manage_stock' => true, 'stock_quantity' => 0]);
        $second = $this->product(['name' => 'Second Ring', 'manage_stock' => true, 'stock_quantity' => 0]);
        AdminAlertRead::create(['user_id' => $admin->id, 'alert_key' => "stock.out.{$first->id}", 'created_at' => now()]);

        $list = $this->alerts()->for($admin)->values();

        $this->assertFalse($list->first()['read'], 'an unread alert was sorted below a read one');
        $this->assertSame("stock.out.{$second->id}", $list->first()['key']);
    }

    public function test_a_sold_out_product_asks_draft_or_pre_order_and_a_pre_order_is_not_sold_out(): void
    {
        $sold = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $preorder = $this->product(['manage_stock' => true, 'stock_quantity' => 0, 'is_preorder' => true]);

        $alerts = $this->alerts()->all()->keyBy('key');

        $actions = collect($alerts["stock.out.{$sold->id}"]['actions'])->pluck('label')->all();
        $this->assertSame(['Move to draft', 'Take pre-orders'], $actions);
        $this->assertFalse($alerts->has("stock.out.{$preorder->id}"));
    }

    public function test_answering_from_the_bell_drafts_or_opens_pre_orders(): void
    {
        $admin = $this->admin();
        $a = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);
        $b = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $this->actingAs($admin)->postJson(route('admin.products.sold-out', [$a, 'draft']))->assertOk()->assertJsonPath('ok', true);
        $this->actingAs($admin)->postJson(route('admin.products.sold-out', [$b, 'preorder']))->assertOk();

        $this->assertSame('draft', $a->fresh()->status);
        $this->assertTrue((bool) $b->fresh()->is_preorder);
        $this->assertSame('published', $b->fresh()->status);
        $this->assertSame([], array_values(array_filter($this->keys($admin), fn ($k) => str_starts_with($k, 'stock.out.'))));
    }

    public function test_the_product_page_asks_too_while_it_is_sold_out(): void
    {
        $p = $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $this->actingAs($this->admin())->get(route('admin.products.edit', $p))->assertOk()
            ->assertSee('This product is sold out.')
            ->assertSee(route('admin.products.sold-out', [$p, 'preorder']), false);

        $p->update(['stock_quantity' => 4]);
        $this->actingAs($this->admin())->get(route('admin.products.edit', $p))->assertOk()
            ->assertDontSee('This product is sold out.');
    }

    public function test_a_lasting_problem_rings_again_the_next_day(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-06 08:00:00', 'UTC'));
        $alerts = new class extends AdminAlerts
        {
            public function key(string $k): string
            {
                return $this->dailyKey($k);
            }
        };
        $today = $alerts->key('sms.low');

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-07 08:00:00', 'UTC'));

        $this->assertNotSame($today, $alerts->key('sms.low'));
    }

    public function test_the_bell_renders_in_the_admin_layout(): void
    {
        $this->product(['manage_stock' => true, 'stock_quantity' => 0]);

        $html = $this->actingAs($this->admin())->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Notifications"', $html);
        $this->assertStringContainsString('is sold out', $html);
        $this->assertStringContainsString('Take pre-orders', $html);
    }

    protected function order(string $number, string $status): Order
    {
        return Order::create([
            'order_number' => $number,
            'customer_name' => 'Buyer',
            'customer_phone' => '01712345678',
            'shipping_address' => 'x',
            'subtotal' => 500, 'total' => 500,
            'status' => $status,
        ]);
    }
}
