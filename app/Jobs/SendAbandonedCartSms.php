<?php

namespace App\Jobs;

use App\Models\AbandonedCart;
use App\Models\Order;
use App\Services\SmsService;
use App\Support\ThrottledLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Text a shopper who typed their phone at checkout and left without ordering.
 *
 * The existing push reminder only ever reached registered members, which on a
 * cash-on-delivery store is almost nobody — the checkout page's own comment
 * says most buyers never register. Everyone who got as far as typing their
 * number was, until now, recoverable revenue that nobody chased.
 */
class SendAbandonedCartSms implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public AbandonedCart $cart) {}

    public function handle(SmsService $sms): void
    {
        $cart = $this->cart->fresh() ?? $this->cart;

        // Between being picked and being sent, they may have ordered anyway.
        if ($cart->recovered || Order::where('customer_phone', $cart->phone)
            ->where('created_at', '>=', $cart->updated_at)->exists()) {
            $cart->forceFill(['recovered' => true])->saveQuietly();

            return;
        }

        // Blocked after the lead was captured: the shop does not chase them.
        if (\App\Models\BlockedPhone::blocks($cart->phone)) {
            return;
        }

        // Signed, and it rebuilds the cart on the far side — a bare link to the
        // shop would land them on an empty cart and waste the message.
        $link = URL::signedRoute('cart.restore', ['cart' => $cart->id]);

        $ok = false;

        // The reward ladder's next rung, from the snapshot's unit count (a
        // queued job has no session cart). A template edited before the
        // placeholder existed gets it appended, so nobody has to re-type it.
        $ladder = \App\Support\LadderLine::forUnits((int) $cart->item_count);
        $template = $sms->template('abandoned_cart');
        if ($template && $ladder !== '' && ! str_contains($template, '{ladder}')) {
            $template = rtrim($template).'{ladder}';
        }

        try {
            $ok = (bool) $sms->sendTemplate('abandoned_cart', $this->pseudoOrder($cart), ['{link}' => $link, '{ladder}' => $ladder], $template);
        } catch (\Throwable $e) {
            report($e);
        }

        if (! $ok) {
            // Un-stamp so a gateway outage does not permanently exclude them —
            // without touching updated_at, so the retry still ends when the
            // cart ages out of the max-hours window instead of looping forever.
            $cart->stampQuietly(['sms_reminded_at' => null]);

            // An error, at most once an hour: reminders going nowhere is lost
            // sales, and a warning never reaches production's log.
            ThrottledLog::error('sms.abandoned_cart_not_accepted', 'Abandoned-cart SMS was not accepted; un-stamped for retry.', [
                'cart' => $cart->id,
            ]);
        }
    }

    /**
     * SmsService::sendTemplate speaks Order. An abandoned cart is not one, so
     * give it an unsaved stand-in carrying only the placeholders the template
     * uses — cheaper and far less risky than a parallel send path.
     */
    protected function pseudoOrder(AbandonedCart $cart): Order
    {
        $order = new Order([
            'customer_name' => $cart->name ?: 'there',
            'customer_phone' => $cart->phone,
        ]);

        $order->setRelation('items', collect());
        $order->order_number = '';
        $order->total = $cart->subtotal;

        return $order;
    }
}
