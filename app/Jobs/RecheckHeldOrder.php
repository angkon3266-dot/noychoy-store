<?php

namespace App\Jobs;

use App\Actions\TransitionOrderStatus;
use App\Models\Order;
use App\Services\BdCourierService;
use App\Support\OrderScreening;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Ask BDCourier again about an order that was held only because it could not
 * be asked at checkout (OrderScreening::UNCHECKED).
 *
 * Checkout gives the lookup twelve seconds, because a buyer is watching. Here
 * it gets the service's full minute. If the number passes, the order is
 * recorded there and then, exactly as if it had passed at checkout (staff
 * alert, customer SMS, Meta Purchase), with nobody having to approve it. If it
 * fails, or BDCourier still does not answer, it stays in the approval queue
 * with whatever was learned.
 *
 * Never retried: a retry would pay for the same answer twice.
 */
class RecheckHeldOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Order $order)
    {
        $this->afterCommit = true;
    }

    public function handle(BdCourierService $bdCourier, OrderScreening $screening, TransitionOrderStatus $transition): void
    {
        $order = Order::withHeld()->find($this->order->getKey());
        if (! $order || ! $order->isAwaitingApproval() || $order->hold_reason !== OrderScreening::UNCHECKED) {
            return;
        }

        $phone = bd_phone((string) $order->customer_phone);
        $result = $bdCourier->cached($phone) ?? $bdCourier->check($phone);
        if (! ($result['ok'] ?? false)) {
            return;
        }

        $verdict = $screening->judge((array) ($result['summary'] ?? []));

        if ($verdict['hold']) {
            $order->update([
                'hold_reason' => $verdict['reason'],
                'hold_meta' => ['summary' => $verdict['summary'], 'error' => null, 'rule' => $verdict['rule']] + (array) $order->hold_meta,
            ]);
            \Illuminate\Support\Facades\Cache::forget('admin.alerts.v1');

            return;
        }

        $order->update(['hold_meta' => ['summary' => $verdict['summary'], 'error' => null] + (array) $order->hold_meta]);
        $transition->resolveHold($order, true, 'BDCourier check', 'Passed the courier check on a second try');
    }
}
