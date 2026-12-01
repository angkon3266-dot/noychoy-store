<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner, 2026-12-01: "the dashboard should show a profit card, also the cards
 * should be clickable; low stock alert; show a top performing product list
 * based on last 7 days sales trend".
 */
class DashboardTopSellersTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'owner@test.local'], ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    private function product(string $name, int $stock = 10): Product
    {
        return Product::create([
            'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'status' => 'published',
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => $stock, 'in_stock' => $stock > 0,
        ]);
    }

    private function sell(Product $p, int $qty, int $daysAgo, string $status = 'processing', float $cost = 400): void
    {
        $n = 70000 + (++$this->seq);
        $order = Order::create([
            'order_number' => (string) $n, 'customer_name' => 'B', 'customer_phone' => '01712345678',
            'shipping_address' => 'Road 1', 'subtotal' => 1000 * $qty, 'shipping_cost' => 0, 'discount' => 0,
            'total' => 1000 * $qty, 'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web',
        ]);
        $order->items()->create(['product_id' => $p->id, 'name' => $p->name, 'price' => 1000, 'quantity' => $qty, 'subtotal' => 1000 * $qty, 'cost_price' => $cost]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subDays($daysAgo)->subHour()]);
    }

    public function test_top_sellers_rank_the_last_seven_days_with_the_trend(): void
    {
        $ring = $this->product('Pearl Ring');
        $studs = $this->product('Rose Studs');
        $old = $this->product('Old Necklace');

        $this->sell($ring, 5, 1);
        $this->sell($ring, 1, 9);          // the week before: 1 → 5
        $this->sell($studs, 2, 3);         // nothing the week before: "new"
        $this->sell($old, 9, 10);          // only the week before: not listed
        $this->sell($studs, 4, 2, 'cancelled');   // not a sale

        $ts = app(DashboardInsights::class)->topSellers();

        $this->assertSame(['Pearl Ring', 'Rose Studs'], array_column($ts['rows'], 'name'));
        $this->assertSame(5, $ts['rows'][0]['units']);
        $this->assertSame(400, $ts['rows'][0]['change']);
        $this->assertNull($ts['rows'][1]['change']);
        $this->assertSame(7, $ts['total_units']);
        $this->assertSame([$ring->id => 5, $studs->id => 2], $ts['units7']);
    }

    public function test_the_dashboard_shows_profit_clickable_cards_top_sellers_and_low_stock_by_sales(): void
    {
        $fast = $this->product('Fast Seller', 2);
        $slow = $this->product('Slow Seller', 1);
        $this->sell($fast, 3, 0);

        $html = $this->actingAs($this->admin())->get(route('admin.dashboard', ['period' => '7d']))->assertOk()->getContent();

        // Profit: 3 × (1000 − 400).
        $this->assertStringContainsString('>Profit<', $html);
        $this->assertStringContainsString(money(1800), $html);
        // Cards are links: the orders behind "Orders" carry the window.
        $this->assertStringContainsString('href="#block-profit"', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*/admin/orders\?[^"]*period=7d#', $html);
        $this->assertStringContainsString('id="block-low_stock"', $html);
        // Top sellers block.
        $this->assertStringContainsString('Top sellers · last 7 days', $html);
        // Low stock: the one selling comes first, with what it sold.
        $low = substr($html, strpos($html, 'id="block-low_stock"'));
        $low = substr($low, 0, strpos($low, '</section>'));
        $this->assertLessThan(strpos($low, 'Slow Seller'), strpos($low, 'Fast Seller'));
        $this->assertStringContainsString('3 sold', $low);
    }

    public function test_the_profit_card_leaves_out_cancelled_orders_and_says_what_is_delivered(): void
    {
        // Owner, 2026-12-01: "the parcel that gets cancelled — can you check
        // the profits are calculated excluding those?"
        $p = $this->product('Ring');
        $this->sell($p, 1, 1, 'delivered');           // 600 profit, in hand
        $this->sell($p, 2, 1, 'shipped');             // 1,200 profit, on its way
        $this->sell($p, 3, 1, 'cancelled');           // never counts
        $this->sell($p, 1, 1, 'returned');            // never counts
        $this->sell($p, 1, 1, 'partially_delivered'); // a cancellation for this shop

        $html = $this->actingAs($this->admin())->get(route('admin.dashboard', ['period' => '7d']))->assertOk()->getContent();
        $kpi = substr($html, strpos($html, 'id="block-kpi_tiles"'));
        $kpi = substr($kpi, 0, strpos($kpi, '</section>'));

        $this->assertStringContainsString(money(1800), $kpi);
        $this->assertStringContainsString(money(600).' delivered', $kpi);
    }

    public function test_the_orders_list_takes_a_dashboard_window(): void
    {
        $p = $this->product('Ring');
        $this->sell($p, 1, 0, 'delivered');
        $this->sell($p, 1, 20, 'delivered');

        $this->actingAs($this->admin())->get(route('admin.orders.index', ['status' => 'all', 'period' => '7d']))->assertOk()
            ->assertSee('70001')->assertDontSee('70002')->assertSee('Show all dates');

        // Without a window nothing changes.
        $this->actingAs($this->admin())->get(route('admin.orders.index', ['status' => 'all']))->assertOk()
            ->assertSee('70001')->assertSee('70002')->assertDontSee('Show all dates');
    }
}
