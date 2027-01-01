<?php

namespace App\Jobs\Meta;

use App\Models\Order;
use App\Services\Meta\MetaTrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * Tells Meta an order reached its buyer (MetaTrackingService::delivered()).
 *
 * Queued, because a status move can come from the courier's webhook, which
 * must not wait on Graph.
 */
class SendOrderDelivered implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 300;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Order $order, public int $deliveredAt) {}

    public function handle(MetaTrackingService $meta): void
    {
        if (! $meta->enabled() || ! $meta->eventEnabled(MetaTrackingService::DELIVERED)) {
            return;
        }

        // Marked by mistake and corrected before this ran: nothing to say.
        if ($this->order->status !== 'delivered') {
            return;
        }

        // Once per order. A status corrected to and fro would send it again,
        // and Meta does not pair two server events with each other.
        $key = 'meta.delivered.'.$this->order->order_number;
        if (! Cache::add($key, true, now()->addDays(90))) {
            return;
        }

        if (! ($meta->delivered($this->order, $this->deliveredAt)['ok'] ?? false)) {
            Cache::forget($key);
            // The reason is already in the Meta log; try again in a while.
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff);
            }
        }
    }
}
