<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\WhatsAppService;

/**
 * /t/{ref} — the "Track order" button on the WhatsApp order messages.
 *
 * The ref is the order number plus a signature (WhatsAppService::trackRef),
 * so the link opens that one order and nobody can step through the numbers.
 * It lands on the ordinary tracking page with the order already looked up,
 * the same as if the customer had typed her order number and phone there.
 * Anything else goes to the empty tracking form.
 */
class TrackLinkController extends Controller
{
    public function __invoke(string $ref)
    {
        $number = WhatsAppService::orderNumberFromRef($ref);
        $order = $number !== null ? Order::where('order_number', $number)->first(['order_number', 'customer_phone']) : null;

        if (! $order || blank($order->customer_phone)) {
            return redirect()->route('track');
        }

        return redirect()->route('track', [
            'order_number' => $order->order_number,
            'phone' => $order->customer_phone,
        ]);
    }
}
