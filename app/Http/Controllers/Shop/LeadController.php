<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use App\Services\CartService;
use Illuminate\Http\Request;

class LeadController extends Controller
{
    public function __construct(protected CartService $cart) {}

    /**
     * Capture a checkout lead (phone) as soon as it is entered, so the team can
     * follow up if the order is never completed. Upserted per session.
     */
    public function capture(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', new \App\Rules\BdPhone],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160'],
            // Everything else she has typed into the form by now. Recovering a
            // sale by phone used to mean asking for the address a second time,
            // because a half-filled checkout was discarded unless it completed.
            'address' => ['nullable', 'string', 'max:1000'],
            'area' => ['nullable', 'string', 'max:120'],
            'is_inside_dhaka' => ['nullable', 'boolean'],
            // The lines the checkout page is showing her: "productId:variantId"
            // and a quantity. Used only when this request's session has no
            // cart — see linesFromCheckout().
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*.key' => ['required', 'string', 'max:40', 'regex:/^\d{1,10}:\d{1,10}$/'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        // The session's cart is the truth when it has one. When it has none,
        // the checkout page she is looking at still does: in Facebook's in-app
        // browser the save reached a session without the cart while the
        // checkout itself showed one (16 Dec 2026, 8 of 56 recorded checkouts
        // with a phone typed, all left with no lead). Answering "empty cart"
        // there threw away a phone number the follow-up desk exists to chase.
        $fromSession = ! $this->cart->isEmpty();

        // An empty cart is also what a save sees when it lands after her order
        // emptied it — the save fired by the blur that tapping Place order
        // causes, or a retry. Rebuilding a lead then would put a customer who
        // has just bought on the follow-up desk. Held orders count: to her it
        // is an order like any other.
        if (! $fromSession && \App\Models\Order::withoutGlobalScopes()
            ->where('customer_phone', bd_phone($data['phone']))
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists()) {
            return response()->json(['ok' => false], 200);
        }

        $snapshot = $fromSession
            ? $this->cart->items()->values()->all()
            : $this->linesFromCheckout($data['lines'] ?? []);

        if ($snapshot === []) {
            return response()->json(['ok' => false], 200);
        }

        // A blocked number leaves no lead behind: the follow-up desk exists to
        // chase people the shop wants back, and the chaser should never be
        // handed someone the shop has refused.
        if (\App\Models\BlockedPhone::blocks($data['phone'])) {
            return response()->json(['ok' => false], 200);
        }

        // product_id / variant_id are what make the snapshot actionable: the
        // recovery SMS links to a route that rebuilds this cart, and a list of
        // names and prices cannot be turned back into a cart.
        $items = collect($snapshot)->map(fn ($i) => [
            'product_id' => $i['product_id'] ?? null,
            'variant_id' => $i['variant_id'] ?? null,
            'name' => $i['name'], 'qty' => $i['qty'], 'price' => $i['price'],
        ])->values()->all();

        $attributes = [
            // Canonical "01XXXXXXXXX" — the form PlaceOrder stores and
            // matches on. A raw "+8801…" lead never gets marked recovered.
            'phone' => bd_phone($data['phone']),
            'name' => $data['name'] ?? null,
            // Visits are keyed on this cookie and carts on the session id;
            // storing it here is what lets a lead say where she came from.
            'visitor_token' => $request->cookie('visitor_token'),
            'items' => $items,
            'subtotal' => collect($items)->sum(fn ($i) => $i['price'] * $i['qty']),
            'item_count' => (int) collect($items)->sum('qty'),
            'last_step' => 'checkout',
        ];

        // These four are captured on later blurs than the phone, so a blank
        // one means "not typed yet", never "cleared". Writing it would let the
        // name-blur capture wipe the address the previous capture had learned.
        $partial = [
            // The checkout form has no email field, so this is normally absent
            // for a guest; a signed-in member brings one with them.
            'email' => $data['email'] ?? auth('customer')->user()?->email,
            'address' => $data['address'] ?? null,
            'area' => $data['area'] ?? null,
            'is_inside_dhaka' => $data['is_inside_dhaka'] ?? null,
        ];

        foreach ($partial as $key => $value) {
            if (filled($value) || $value === false) {
                $attributes[$key] = $value;
            }
        }

        AbandonedCart::updateOrCreate(
            ['session_id' => $request->session()->getId(), 'recovered' => false],
            $attributes,
        );

        // Now we know who is checking out, so any coupon waiting for this
        // number can apply itself. This is the only moment a cash-on-delivery
        // shop learns the shopper's identity — she never logs in.
        $this->cart->rememberCheckoutPhone($data['phone']);

        return response()->json([
            'ok' => true,
            // The totals *after* the assigned coupon, so the checkout can show
            // the discount the moment she finishes typing rather than springing
            // it on her at the end. Not from a session without the cart: its
            // totals are all zero, and the page would show them.
            'summary' => $fromSession ? $this->summary() : null,
            // Credit on this number, offered on the checkout the moment the
            // number is known (WalletService). Null when it holds nothing.
            'wallet' => app(\App\Services\WalletService::class)->checkoutCard($data['phone']),
            // Her last delivery details, if the number has ordered before: in
            // full for a browser with a claim on the number, masked for any
            // other (ReturningCustomer). Null for a first-time number.
            'returning' => app(\App\Support\ReturningCustomer::class)->lookup($request, $data['phone']),
        ]);
    }

    /**
     * A cart snapshot rebuilt from the checkout page's own lines, for a save
     * whose session holds no cart.
     *
     * Only the ids and quantities come from the browser. Names and prices are
     * read from the catalogue, the way CartService builds a line, so a tampered
     * request can name a piece but never its price. Anything not on sale, or a
     * variable product without a live variant, is left out.
     */
    protected function linesFromCheckout(array $lines): array
    {
        $wanted = collect($lines)->map(function ($l) {
            [$productId, $variantId] = array_map('intval', explode(':', $l['key']));

            return ['product_id' => $productId, 'variant_id' => $variantId ?: null, 'qty' => (int) $l['qty']];
        })->unique(fn ($l) => $l['product_id'].':'.$l['variant_id']);

        $products = \App\Models\Product::with('variants')
            ->where('status', 'published')
            ->whereIn('id', $wanted->pluck('product_id')->unique()->all())
            ->get()->keyBy('id');

        return $wanted->map(function ($l) use ($products) {
            $product = $products->get($l['product_id']);
            if (! $product) {
                return null;
            }

            $variant = $l['variant_id'] ? $product->variants->firstWhere('id', $l['variant_id']) : null;
            if ($l['variant_id'] && ! $variant?->is_active) {
                return null;
            }
            if (! $variant && $product->has_variants) {
                return null;
            }

            return CartService::lineFor($product, $variant, $l['qty']);
        })->filter()->values()->all();
    }

    /** The subset of checkout totals a recalculation can change. */
    protected function summary(): array
    {
        $discount = $this->cart->discount();

        return [
            'discountLines' => collect($this->cart->discountLines())
                ->map(fn ($l) => ['label' => $l['label'], 'amount_text' => money($l['amount'])])->values(),
            'discountText' => $discount > 0 ? money($discount) : null,
            'discountPct' => ($discount > 0 && $this->cart->subtotal() > 0)
                ? round($discount / $this->cart->subtotal() * 100) : 0,
            'coupon_notice' => $this->cart->couponNotice(),
            'sub' => (float) ($this->cart->subtotal() - $discount),
            'freeShipping' => $this->cart->hasFreeShipping(),
        ];
    }
}
