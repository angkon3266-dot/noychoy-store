<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One WhatsApp order update (order_shipped, …), queued so a status change in
 * the admin never waits on a Graph call. The service itself refuses to send
 * the same kind twice for one order.
 */
class SendWhatsAppOrderUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Order $order, public string $key) {}

    public function handle(WhatsAppService $whatsapp): void
    {
        if ($whatsapp->wants($this->key)) {
            $whatsapp->sendOrderTemplate($this->key, $this->order->fresh() ?? $this->order);
        }
    }
}
