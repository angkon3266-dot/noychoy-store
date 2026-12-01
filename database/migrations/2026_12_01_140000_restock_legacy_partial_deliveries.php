<?php

use App\Actions\TransitionOrderStatus;
use App\Models\Order;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-01: "restock the partially delivered product and also keep
 * them out of the profit and revenue."
 *
 * Eleven orders (14 Sep – 4 Oct 2026, 15 pieces) were moved to
 * `partially_delivered` by the courier before a partial delivery counted as a
 * cancellation for this shop, so their pieces were never put back on the
 * shelf. Orders that go partial now are restocked by TransitionOrderStatus.
 *
 * Each order's pieces go back exactly as a cancellation puts them back, the
 * `stock_restored` flag is set (so nothing can restock them twice), and the
 * order's history says why. They were already outside profit and revenue:
 * `partially_delivered` is in Order::NOT_SALES.
 */
return new class extends Migration
{
    public function up(): void
    {
        $stock = app(TransitionOrderStatus::class);

        Order::where('status', 'partially_delivered')
            ->where('stock_restored', false)
            ->orderBy('id')
            ->each(function (Order $order) use ($stock) {
                DB::transaction(function () use ($order, $stock) {
                    $stock->adjustStock($order, +1);
                    $order->update(['stock_restored' => true]);
                    $order->history()->create([
                        'status' => $order->status,
                        'note' => 'Stock returned to inventory (partial delivery counts as cancelled; restocked at the owner\'s request, 1 Dec 2026).',
                        'created_by' => 'System',
                    ]);
                });
            });
    }

    public function down(): void
    {
        // Not reversed: the pieces are physically back on the shelf.
    }
};
