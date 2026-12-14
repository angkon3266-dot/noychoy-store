<?php

namespace App\Http\Middleware;

use App\Models\Order;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the storefront, an order held for approval is an order.
 *
 * Owner, 2026-12-14, on orders that fail the BDCourier check: "don't record
 * the order but send them for my approval … Customer won't know anything at
 * their end." So the back office does not see a held order anywhere (Order's
 * "recorded" scope), while the customer who placed it sees it on her
 * thank-you page, her tracking page and her account, reading "processing".
 *
 * This is the switch between the two views. It is on for a storefront page
 * and off again the moment the response is built, so nothing that runs after
 * it in the same process — a queued job the page visit stands in for, the
 * next test request — inherits a shopper's view of the orders table.
 */
class ShopperSeesHeldOrders
{
    /** Back-office doors that also come in through the web group. */
    private const BACK_OFFICE = ['admin', 'admin/*', 'webhooks/*', 'mcp', 'mcp/*', 'api/*', 'oauth/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $before = Order::$shopperView;
        Order::$shopperView = ! $request->is(...self::BACK_OFFICE);

        try {
            return $next($request);
        } finally {
            Order::$shopperView = $before;
        }
    }
}
