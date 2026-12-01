<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\SteadfastService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Brings every order with an open Steadfast consignment up to date with what
 * the courier says: delivered, partially delivered or cancelled orders move
 * there by themselves, and picked-up ones move to shipped.
 *
 * The webhook does this as callbacks arrive. This sweep exists because many of
 * them never do, and a missed "delivered" callback left the order sitting at
 * "shipped" until someone opened it (see
 * SteadfastService::syncCurrentConsignment()).
 */
class SyncSteadfastStatuses extends Command
{
    protected $signature = 'steadfast:sync {--days=45 : Only consignments booked within this many days}
        {--no-sms : Do not ask delivered customers for a review (for catching up a backlog)}';

    protected $description = 'Move orders to delivered / partially delivered / cancelled from their live Steadfast status.';

    /** Orders whose status the courier can no longer change by itself. */
    protected const DONE = ['delivered', 'partially_delivered', 'cancelled', 'returned'];

    public function handle(SteadfastService $steadfast): int
    {
        if (! $steadfast->isConfigured()) {
            $this->info('Steadfast is not configured.');

            return self::SUCCESS;
        }

        $orders = Order::query()
            ->whereNotIn('status', self::DONE)
            ->whereHas('shipment', fn ($s) => $s->whereNotNull('consignment_id')
                ->whereNull('superseded_at')
                ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days')))))
            ->get();

        $moved = 0;
        $failed = 0;

        foreach ($orders as $order) {
            if ($order->shipment?->isSettled()) {
                // Settled at the courier but the order did not follow — a
                // held-back cancellation, say. Nothing new to learn by asking.
                continue;
            }

            try {
                $from = $order->status;
                if ($steadfast->syncCurrentConsignment($order, 'Courier sync', ! $this->option('no-sms'))) {
                    $moved++;
                    $this->line($order->order_number.': '.$from.' → '.$order->fresh()->status);
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->warn($order->order_number.': '.$e->getMessage());
            }
        }

        [$refreshed, $closedChecked, $closedFailed] = $this->refreshClosedOrders($steadfast);
        $failed += $closedFailed;

        // Production logs at error level only, so a warning would vanish.
        if ($failed) {
            Log::error('steadfast:sync could not read some consignments', ['failed' => $failed, 'checked' => $orders->count() + $closedChecked]);
        }

        $this->info("Checked {$orders->count()}, moved {$moved}, failed {$failed}. Closed orders: checked {$closedChecked}, refreshed {$refreshed}.");

        return self::SUCCESS;
    }

    /**
     * Keep the consignment's own status current on orders already closed here.
     *
     * The sweep above skips closed orders, so a consignment last seen as
     * "delivered_approval_pending", or still "in_review" when the owner
     * cancelled the order, was frozen there for good — and the dashboard's
     * "cancel them at Steadfast" line counted parcels Steadfast had settled
     * months ago (2026-12-01: 6 of 14). Only the shipment row is written: the
     * order's status is the owner's once it is closed, and a parcel cancelled
     * here can still be "pending" at the courier on its way back. No age
     * limit, because this set only shrinks as consignments settle.
     *
     * @return array{0:int, 1:int, 2:int} refreshed, checked, failed
     */
    protected function refreshClosedOrders(SteadfastService $steadfast): array
    {
        $shipments = Shipment::query()
            ->whereNotNull('consignment_id')
            ->whereNull('superseded_at')
            ->whereHas('order', fn ($o) => $o->whereIn('status', self::DONE))
            ->get()
            ->reject(fn (Shipment $s) => $s->isSettled());

        $refreshed = 0;
        $failed = 0;

        foreach ($shipments as $shipment) {
            try {
                $raw = $steadfast->statusByConsignmentId((string) $shipment->consignment_id)['delivery_status'] ?? null;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn('Consignment '.$shipment->consignment_id.': '.$e->getMessage());

                continue;
            }

            if (is_string($raw) && $raw !== '' && $raw !== $shipment->status) {
                $this->line('Consignment '.$shipment->consignment_id.': '.($shipment->status ?? '—').' → '.$raw.' (order closed, left as it is)');
                $shipment->update(['status' => $raw]);
                Cache::forget("sf_status_{$shipment->consignment_id}");
                $refreshed++;
            }
        }

        return [$refreshed, $shipments->count(), $failed];
    }
}
