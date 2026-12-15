<?php

namespace App\Http\Controllers\Admin;

use App\Actions\TransitionOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Services\BdCourierService;
use App\Support\OrderScreening;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Orders → Waiting for approval.
 *
 * Owner, 2026-12-14: an order whose number fails the BDCourier check is not
 * recorded; it comes here, "and only I can convert them to order". So this
 * screen is the administrator's alone: managers and staff get a 403, and to
 * them a held order does not exist anywhere else either.
 *
 * Approve makes it an ordinary order (lists, customer totals, staff alert,
 * the customer's SMS, Meta's Purchase). Reject cancels it: stock back, wallet
 * and points returned, and it never appears among the orders.
 */
class HeldOrderController extends Controller
{
    public function __construct(protected OrderScreening $screening) {}

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $waiting = Order::awaitingApproval()
            ->with(['items.product.primaryImage'])
            ->oldest('held_at')->get();

        // What else is known about each number: earlier orders here (recorded
        // ones only), and how many held orders it has had rejected.
        $phones = $waiting->pluck('customer_phone')->filter()->unique();
        $history = Order::whereIn('customer_phone', $phones)
            ->selectRaw('customer_phone, count(*) as orders, sum(status = ?) as delivered, sum(status = ?) as cancelled', ['delivered', 'cancelled'])
            ->groupBy('customer_phone')->get()->keyBy('customer_phone');
        $rejected = Order::withHeld()->where('is_held', true)->where('hold_outcome', 'rejected')
            ->whereIn('customer_phone', $phones)
            ->selectRaw('customer_phone, count(*) as n')->groupBy('customer_phone')->pluck('n', 'customer_phone');

        // Owner, 2026-12-15: "I need to be able to see customer's courier
        // history here". The full BDCourier answer (per courier, fraud reports)
        // stored when the number was checked — never a fresh lookup, a page
        // view must not spend a credit — and the number's last few orders here.
        $bdCourier = app(BdCourierService::class);
        $courier = $bdCourier->storedMany($phones);
        $pastOrders = Order::whereIn('customer_phone', $phones)
            ->latest()->limit(200)
            ->get(['id', 'order_number', 'customer_phone', 'status', 'total', 'created_at'])
            ->groupBy('customer_phone')
            ->map(fn ($orders) => $orders->take(5));

        $decided = Order::withHeld()->whereNotNull('hold_outcome')
            ->latest('hold_resolved_at')->limit(25)
            ->get(['id', 'order_number', 'customer_name', 'customer_phone', 'total', 'hold_reason', 'hold_meta', 'hold_outcome', 'hold_resolved_at', 'hold_resolved_by', 'is_held']);

        return view('admin.orders.held', [
            'waiting' => $waiting,
            'history' => $history,
            'rejected' => $rejected,
            'decided' => $decided,
            'settings' => $this->screening->settings(),
            'screening' => $this->screening,
            'configured' => $bdCourier->isConfigured(),
            'bdCourier' => $bdCourier,
            'courier' => $courier,
            'pastOrders' => $pastOrders,
            // The same message the order page's WhatsApp button fills in.
            'waTemplate' => Setting::get('whatsapp_order_template')
                ?: 'Hello {name}, this is {store} regarding your order {order_number}.',
        ]);
    }

    public function approve(Request $request, int $held, TransitionOrderStatus $transition)
    {
        return $this->resolve($request, $held, true, $transition);
    }

    public function reject(Request $request, int $held, TransitionOrderStatus $transition)
    {
        return $this->resolve($request, $held, false, $transition);
    }

    protected function resolve(Request $request, int $held, bool $approve, TransitionOrderStatus $transition)
    {
        $this->authorizeAdmin($request);

        // Any order that was ever held: one already decided (a second click,
        // another tab) is answered below rather than with a 404.
        $order = Order::withHeld()->whereNotNull('held_at')->findOrFail($held);
        $done = $transition->resolveHold($order, $approve, $request->user()->name);
        Cache::forget('admin.alerts.v1');

        if (! $done) {
            return back()->with('error', 'Order '.$order->order_number.' was already decided.');
        }

        return $approve
            ? redirect()->route('admin.orders.held')->with('success', 'Order '.$order->order_number.' is now a recorded order. The customer is being told, and Meta gets the purchase.')
            : back()->with('success', 'Order '.$order->order_number.' was rejected. Its stock is back and it will not appear among the orders.');
    }

    public function settings(Request $request)
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'min_parcels' => ['required', 'integer', 'min:0', 'max:100000'],
            'min_success' => ['required', 'numeric', 'between:0,100'],
            'on_error' => ['required', 'in:hold,pass'],
        ]);

        Setting::put(OrderScreening::SETTING, [
            'enabled' => $request->boolean('enabled'),
            'min_parcels' => (int) $data['min_parcels'],
            'min_success' => (float) $data['min_success'],
            'on_error' => $data['on_error'],
            'trust_delivered' => $request->boolean('trust_delivered'),
        ]);

        return back()->with('success', 'Order check saved.');
    }

    protected function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Only an administrator can review held orders.');
    }
}
