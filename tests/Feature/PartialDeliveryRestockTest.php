<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\DashboardAnalytics;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-01: "restock the partially delivered product and also keep
 * them out of the profit and revenue."
 */
class PartialDeliveryRestockTest extends TestCase
{
    use RefreshDatabase;

    protected int $n = 90000;

    private function order(string $status, array $lines, bool $restored = false): Order
    {
        $order = Order::create([
            'order_number' => (string) ++$this->n, 'customer_name' => 'B', 'customer_phone' => '01712345678',
            'shipping_address' => 'Road 1', 'subtotal' => 1000, 'shipping_cost' => 70, 'discount' => 0, 'total' => 1070,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web',
        ]);
        $order->forceFill(['stock_restored' => $restored])->save();
        foreach ($lines as [$product, $variant, $qty]) {
            $order->items()->create([
                'product_id' => $product->id, 'variant_id' => $variant?->id, 'name' => $product->name,
                'price' => 1000, 'quantity' => $qty, 'subtotal' => 1000 * $qty, 'cost_price' => 400,
            ]);
        }

        return $order;
    }

    public function test_legacy_partial_deliveries_are_restocked_once_and_stay_out_of_profit(): void
    {
        $ring = Product::create(['name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => 1000, 'manage_stock' => true, 'stock_quantity' => 0, 'in_stock' => false]);
        $set = Product::create(['name' => 'Set', 'slug' => 'set', 'status' => 'published', 'price' => 1000, 'manage_stock' => true, 'stock_quantity' => 3, 'in_stock' => true, 'has_variants' => true]);
        $size = ProductVariant::create(['product_id' => $set->id, 'attributes' => ['Size' => '7'], 'price' => 1000, 'stock_quantity' => 3, 'is_active' => true]);

        $legacy = $this->order('partially_delivered', [[$ring, null, 1], [$set, $size, 2]]);
        $already = $this->order('partially_delivered', [[$ring, null, 5]], restored: true);
        $delivered = $this->order('delivered', [[$ring, null, 4]]);

        $migration = require database_path('migrations/2026_12_01_140000_restock_legacy_partial_deliveries.php');
        $migration->up();

        $this->assertSame(1, $ring->fresh()->stock_quantity);
        $this->assertTrue($ring->fresh()->in_stock, 'back on sale');
        $this->assertSame(5, $size->fresh()->stock_quantity);
        $this->assertSame(5, $set->fresh()->stock_quantity);
        $this->assertTrue($legacy->fresh()->stock_restored);
        $this->assertStringContainsString('Stock returned', $legacy->history()->latest('id')->value('note'));
        $this->assertSame('partially_delivered', $legacy->fresh()->status);

        // Never twice.
        $migration->up();
        $this->assertSame(1, $ring->fresh()->stock_quantity);
        $this->assertSame(5, $size->fresh()->stock_quantity);

        // Out of profit and revenue: only the delivered order counts.
        $profit = app(DashboardAnalytics::class)->profit(DateRange::preset('7d'));
        $this->assertEquals(4000, $profit['revenue']);
        $this->assertEquals(2400, $profit['profit']);
        $this->assertSame(1, $profit['orders']);
    }
}
