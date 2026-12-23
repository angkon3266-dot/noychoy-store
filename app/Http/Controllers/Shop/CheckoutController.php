<?php

namespace App\Http\Controllers\Shop;

use App\Actions\PlaceOrder;
use App\Exceptions\CheckoutException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Customer\AccountController;
use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Visit;
use App\Rules\BdPhone;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\MemberPricingService;
use App\Services\Meta\MetaTrackingService;
use App\Services\SteadfastService;
use App\Services\WalletService;
use App\Support\DeliveryEstimate;
use App\Support\DuplicateOrders;
use App\Support\Referral;
use App\Support\ReturningCustomer;
use App\Support\SpinWheel;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CheckoutController extends Controller
{
    public function __construct(protected CartService $cart) {}

    public function show(Request $request, MetaTrackingService $tracking)
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('cart')->with('error', 'Your cart is empty.');
        }

        // First, before any total is read: a prize won in an earlier session
        // is put back on the cart here, and the summary must include it.
        $spin = app(SpinWheel::class)->forCheckout($this->cart);

        // A partial reload is this page refreshing its own totals — after a
        // piece is removed from the order summary (owner, 2026-09-17). She is
        // still on the same checkout, so it is not a second checkout start:
        // recording one would double the funnel step, and a fresh
        // InitiateCheckout with a new event id would reach Meta with no browser
        // twin, because the mounted page does not fire its Pixel again.
        //
        // So is the page Place order is sent back to when the form fails
        // validation: a full render, but the same checkout. Until 16 Dec 2026
        // every failed attempt counted a fresh checkout start and sent Meta a
        // fresh InitiateCheckout, Pixel copy included.
        $refreshing = $request->hasHeader('X-Inertia-Partial-Data')
            || $request->session()->has('errors');

        $customer = auth('customer')->user();
        $address = $customer?->defaultAddress;
        $draft = array_filter((array) $request->session()->get('checkout_draft', []), fn ($v) => $v !== '' && $v !== null);
        // A member with no saved address still has the one her last order
        // went to: the number is hers, so it fills in full (ReturningCustomer).
        $recent = ($customer && ! $address && $customer->phone)
            ? app(ReturningCustomer::class)->find($customer->phone) : null;

        // Funnel step for the dashboard's conversion report, carrying what the
        // cart was worth at this moment — the same figure the Meta
        // InitiateCheckout below reports, so the two can be reconciled.
        if (! $refreshing) {
            Visit::record('checkout_start', [
                'value' => round((float) ($this->cart->subtotal() - $this->cart->discount()), 2),
            ]);
        }

        // InitiateCheckout — server-side (CAPI) + shared event id for the browser
        // Pixel. content_ids match the catalog retailer_id.
        $icEventId = MetaTrackingService::newEventId('InitiateCheckout');
        $icContentIds = $this->cart->items()->map(fn ($i) => $i['variant_id']
            ? "prod-{$i['product_id']}-var-{$i['variant_id']}"
            : "prod-{$i['product_id']}")->values()->all();
        $icValue = (float) ($this->cart->subtotal() - $this->cart->discount());
        $user = $tracking->customerMatchData($customer);
        // After the response, never before it — see CatalogController::show().
        // The cart is read NOW: the closure must not re-read it, because a
        // terminate-time read would be a different snapshot.
        $icCount = (int) $this->cart->count();
        $icContext = MetaTrackingService::captureClientContext();
        if (! $refreshing) {
            app()->terminating(fn () => $tracking->initiateCheckout($icContentIds, $icValue, $icCount, $icEventId, $user, $icContext));
        }

        $loyalty = app(LoyaltyService::class);
        $custPoints = (int) ($customer->points ?? 0);
        $appliedPoints = $this->cart->redeemablePoints();
        $regPct = (float) Setting::get('register_offer_percent', config('loyalty.register_discount_percent', 3));
        $discount = $this->cart->discount();

        // What signing up is actually worth on THIS cart, in taka. "Get an extra
        // 2% off" is an abstraction; "Save ৳130 on this order" is the same fact
        // in the unit the customer is deciding in. Mirrors CartService's
        // per-line loop so per-product and per-category member overrides apply
        // — the figure cannot be derived client-side from one percentage.
        $regSaving = 0.0;
        if (! $customer) {
            $pricing = app(MemberPricingService::class);
            if ($pricing->enabled()) {
                // The lines the cart prices (gift units out, every category in).
                foreach ($this->cart->discountableItems() as $line) {
                    $pct = $pricing->percentForLine((int) $line['product_id'], $line['category_ids'] ?? $line['category_id'] ?? null);
                    if ($pct > 0) {
                        $regSaving += $line['price'] * $line['qty'] * $pct / 100;
                    }
                }
            }
        }

        $compareAt = $this->cart->compareAtPrices();

        return Inertia::render('Checkout', [
            'pageTitle' => 'Checkout',
            'items' => $this->cart->items()->map(fn ($i) => [
                // The cart line key, so the summary can remove this line.
                'key' => $i['key'],
                'name' => $i['name'],
                // Thumbnail and variant line for the summary card: the 450px
                // card copy where one exists, the stored image otherwise.
                'image' => ($src = $i['image'] ?? null) ? (image_variant($src) ?: $src) : null,
                'attributes' => ! empty($i['attributes'])
                    ? collect($i['attributes'])->map(fn ($v) => "$v")->implode(' · ') : null,
                'qty' => $i['qty'],
                'lineText' => money($i['price'] * $i['qty']),
                // The line at its compare-at price, struck through beside it.
                'compareText' => isset($compareAt[$i['key']]) ? money($compareAt[$i['key']] * $i['qty']) : null,
                // The line's Admin → Offers saving, as on the cart page.
                'promo' => ($promo = $this->cart->linePromo($i['key'])) ? [
                    'label' => $promo['label'],
                    'saving_text' => money($promo['amount']),
                    'ends' => $promo['ends'],
                ] : null,
            ])->values(),
            'summary' => [
                'subtotalText' => money($this->cart->subtotal()),
                'discountLines' => collect($this->cart->discountLines())
                    ->map(fn ($l) => ['label' => $l['label'], 'amount_text' => money($l['amount'])])->values(),
                'discountText' => $discount > 0 ? money($discount) : null,
                'discountPct' => ($discount > 0 && $this->cart->subtotal() > 0)
                    ? round($discount / $this->cart->subtotal() * 100) : 0,
                'hints' => $this->cart->offerHints(),
                'coupon_notice' => $this->cart->couponNotice(),
                // Client-side shipping math inputs (same rules the server applies).
                'sub' => (float) ($this->cart->subtotal() - $discount),
                'rawSubtotal' => (float) $this->cart->subtotal(),
                // Markdowns off the compare-at prices: part of "You're saving".
                'compareSaving' => $this->cart->compareAtSaving(),
                // Zone picker off → both rates are the one flat charge, so
                // the client maths needs no special case.
                'shipInside' => \App\Support\DeliveryZone::rate(true),
                'shipOutside' => \App\Support\DeliveryZone::rate(false),
                'zonePicker' => \App\Support\DeliveryZone::enabled(),
                'freeThreshold' => free_shipping_threshold(),
            ],
            // What she typed before an order was refused and sent her to the
            // cart (store() keeps it): the form comes back filled, not blank.
            'prefill' => [
                'name' => old('name', $draft['name'] ?? $customer->name ?? ''),
                'phone' => old('phone', $draft['phone'] ?? $customer->phone ?? ''),
                'address' => old('address', $draft['address'] ?? $address->address ?? $recent['address'] ?? ''),
                'area' => old('area', $draft['area'] ?? $address->area ?? $recent['area'] ?? ''),
                // Inside Dhaka by default (owner, 2026-09-23): it is where most
                // orders go, and the picker now sits above Place order, so the
                // cheaper zone is the one already selected rather than a box
                // the customer has to find. A saved address still wins.
                'inside' => (bool) old('is_inside_dhaka', $draft['inside'] ?? $address?->is_inside_dhaka ?? $recent['inside'] ?? true),
            ],
            'loyalty' => ($customer && $loyalty->enabled() && ($custPoints > 0 || $appliedPoints > 0)) ? [
                'points' => $custPoints,
                'pointsValueText' => money($loyalty->pointsValue($custPoints)),
                'applied' => $appliedPoints,
                'appliedDiscountText' => money($this->cart->pointsDiscount()),
                'minRedeem' => $loyalty->minRedeem(),
                'step' => $loyalty->redeemStep(),
                'defaultRedeem' => (int) (floor($custPoints / max(1, $loyalty->redeemStep())) * $loyalty->redeemStep()),
                'pointsUrl' => route('cart.points'),
            ] : null,
            // Points this order will earn once delivered — the same sum
            // LoyaltyService::awardForOrder() pays (subtotal before discounts,
            // times the customer's tier). Signed-in customers only: a guest
            // order has no account to credit.
            'earnPoints' => ($customer && $loyalty->enabled())
                ? ((int) round($loyalty->pointsForSpend((float) $this->cart->subtotal()) * $loyalty->tierMultiplier($customer)) ?: null)
                : null,
            'registerPct' => (! $customer && $regPct > 0) ? [
                'pct' => rtrim(rtrim(number_format($regPct, 2), '0'), '.'),
                'saving' => round($regSaving, 2),
                'savingText' => money(round($regSaving, 2)),
            ] : null,
            'ic' => [
                // None on a refresh: the server sent no InitiateCheckout, so
                // the Pixel must not send a copy without a twin.
                'eventId' => $refreshing ? null : $icEventId,
                'contentIds' => $icContentIds,
                'value' => $icValue,
                'numItems' => $icCount,
            ],
            'spin' => $spin,
            // The last-chance offer shown when she goes to leave (Offers page),
            // and the reassurance under Place order.
            'exitOffer' => app(\App\Support\ExitOffer::class)->forCheckout($this->cart),
            'trust' => $this->trust(),
            // Credit on the number already in the form (a member's own, or one
            // typed earlier). A number typed now brings its own card back from
            // the lead capture, which fires when the phone field is left.
            'wallet' => app(WalletService::class)->checkoutCard(old('phone', $customer->phone ?? $this->cart->checkoutPhone())),
            // Wallet cashback rate (owner, 2026-12-13), so the summary can say
            // what this order earns. Null when it is turned off.
            'cashback' => ($rate = app(WalletService::class)->cashbackRate()) ? ['per' => $rate[0], 'amount' => $rate[1]] : null,
            'coupon' => ($c = $this->cart->coupon()) ? ['code' => $c->code] : null,
            // Free delivery already won: the zone picker is noise at that
            // point, so the page drops it (the zone still travels with the
            // order, inferred from the address).
            'freeShipping' => $this->cart->hasFreeShipping(),
            'gift' => theme('gift_enabled', true) ? [
                'title' => theme('gift_title'),
                'note' => theme('gift_note'),
                'messageLabel' => theme('gift_message_label'),
                'messagePlaceholder' => theme('gift_message_placeholder'),
                'messageHelp' => theme('gift_message_help'),
                'max' => max(20, min(240, (int) theme('gift_message_max', 100))),
            ] : null,
            'urls' => [
                'store' => route('checkout.store'),
                'lead' => route('checkout.lead'),
                'couponRemove' => route('cart.coupon.remove'),
                'spin' => route('checkout.spin'),
                'exitOffer' => route('checkout.exit-offer'),
            ],
        ])->withViewData(['pageTitle' => 'Checkout']);
    }

    public function store(Request $request, PlaceOrder $placeOrder)
    {
        if ($this->cart->isEmpty()) {
            // Place order pressed twice. The route runs one request per session
            // at a time, so the second press arrives after the first has placed
            // the order and emptied the cart. Show her that order: "Your cart
            // is empty" reads as though it failed, and invites a third try.
            if (DuplicateOrders::enabled() && ($placed = DuplicateOrders::justPlacedHere())) {
                return redirect()->route('order.confirmation', $placed->order_number);
            }

            return redirect()->route('cart')->with('error', 'Your cart is empty.');
        }

        // "Deliver here" on a returning customer's masked preview: the name
        // and address were never sent to the page, so they come from the copy
        // this session holds for that number (ReturningCustomer). A number
        // changed since then finds nothing here, and the fields it left blank
        // fail as blank fields do.
        $returning = app(ReturningCustomer::class);
        $saved = $request->boolean('use_saved')
            ? $returning->savedFor($request, (string) $request->input('phone'))
            : null;
        if ($saved) {
            $request->merge([
                'name' => $saved['name'],
                'address' => $saved['address'],
                'area' => $saved['area'] !== '' ? $saved['area'] : $request->input('area'),
            ]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', new BdPhone],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['required', 'string', 'max:500'],
            'area' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'is_inside_dhaka' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_gift' => ['nullable', 'boolean'],
            'card_message' => ['nullable', 'string', 'max:'.max(20, min(240, (int) theme('gift_message_max', 100)))],
            // Optional special dates, day + month only (see PlaceOrder).
            'birthday_day' => ['nullable', 'integer', 'between:1,31'],
            'birthday_month' => ['nullable', 'integer', 'between:1,12'],
            'anniversary_day' => ['nullable', 'integer', 'between:1,31'],
            'anniversary_month' => ['nullable', 'integer', 'between:1,12'],
            'use_wallet' => ['nullable', 'boolean'],
            // The total the summary showed (PlaceOrder refuses a higher one).
            'shown_total' => ['nullable', 'numeric', 'min:0'],
        ], [
            'phone.regex' => 'Please enter a valid Bangladeshi mobile number (e.g. 01XXXXXXXXX).',
        ]);

        // One spelling from here on. BdPhone now accepts the number as it was
        // pasted ("(017) 1234-5678"), and everything below — the block list,
        // the duplicate check, closing her lead — matches on 01XXXXXXXXX.
        $data['phone'] = bd_phone($data['phone']);

        // Said on the field she just typed: PlaceOrder refuses this too, but
        // that path bounces her to the cart, which reads as a basket problem.
        if (\App\Models\BlockedPhone::blocks($data['phone'])) {
            return back()->withInput()->withErrors([
                'phone' => 'We cannot take an order on this number. Please call us if you think this is a mistake.',
            ]);
        }

        $data['is_inside_dhaka'] = $request->boolean('is_inside_dhaka');
        $data['is_gift'] = $request->boolean('is_gift');
        $data['use_wallet'] = $request->boolean('use_wallet');

        // The same pieces on the same number a few minutes ago: someone unsure
        // the first order went through, not someone who wants two parcels.
        if (DuplicateOrders::enabled() && ($twin = DuplicateOrders::twin($this->cart, $data['phone']))) {
            return $this->alreadyPlaced($twin, $data['phone']);
        }

        try {
            $order = $placeOrder->handle($data);
        } catch (CheckoutException $e) {
            // Stock ran out / a price changed / a product went away — the cart
            // has been corrected; send the customer back to review it.
            // Her details wait in the session for the way back (show()): the
            // cart page in between would use up a flashed old() copy, so
            // "a price changed" used to mean typing it all again (16 Dec 2026).
            // Never the details "Deliver here" filled in from the server's own
            // copy: this browser was only ever shown them masked.
            $request->session()->put('checkout_draft', [
                'name' => $saved ? '' : (string) $request->input('name', ''),
                'phone' => $data['phone'],
                'address' => $saved ? '' : (string) $request->input('address', ''),
                'area' => $saved ? '' : (string) $request->input('area', ''),
                'inside' => $request->input('is_inside_dhaka') === null ? null : $request->boolean('is_inside_dhaka'),
            ]);

            return redirect()->route('cart')->with('error', $e->getMessage());
        }

        $request->session()->forget('checkout_draft');

        // Authorize this browser to view the confirmation page (kept to the
        // last few orders so the session doesn't grow unbounded).
        $placed = array_slice(array_unique(array_merge(
            (array) session('placed_orders', []),
            [$order->order_number],
        )), -5);
        session()->put('placed_orders', $placed);

        // Typed by hand on this browser: next time the number fills the form
        // here in full. An order from a masked preview proves nothing about
        // the number, so its thank-you page does not print the name either.
        if ($saved) {
            session()->put(ReturningCustomer::MASKED_ORDERS_KEY, array_slice(array_merge(
                (array) session(ReturningCustomer::MASKED_ORDERS_KEY, []),
                [$order->order_number],
            ), -5));
        } else {
            $returning->rememberDevice($request, $data['phone']);
        }
        session()->forget(ReturningCustomer::SESSION_KEY);

        // Her session recording counts as "bought" from this moment, whether
        // or not the thank-you page's own upload makes it.
        \App\Support\SessionRecorder::markOrdered($request->cookie('visitor_token'), $order->order_number);

        return redirect()->route('order.confirmation', $order->order_number)
            ->with('prompt_push', 'order');   // ask about notifications now they have bought
    }

    /**
     * The thank-you page's wallet card (owner, 2026-12-13: "For each 1000 taka
     * customer spend, they will get 50 Taka in their wallet. communicate this
     * in the thank you page with their current wallet value"). Null when
     * cashback is off and the number holds nothing.
     *
     * After an order from a masked preview the number is not proven to be
     * hers, so the balance stays hidden, the same as her name.
     */
    protected function confirmationWallet(Order $order, bool $masked): ?array
    {
        $wallets = app(\App\Services\WalletService::class);
        $rate = $wallets->cashbackRate();
        $balance = $wallets->balanceFor($order->customer_phone);

        if (! $rate && $balance < 0.01) {
            return null;
        }

        $earn = $wallets->cashbackFor($order);
        $added = $earn > 0 && $wallets->cashbackHeld($order) > 0;

        return [
            'earnText' => $earn > 0 ? money($earn) : null,
            // Already in the wallet (page revisited after delivery), or still to come.
            'added' => $added,
            'cancelled' => in_array($order->status, Order::NOT_SALES, true),
            'balanceText' => $masked ? null : money($balance),
            'rateText' => $rate ? money($rate[1]).' for every '.money($rate[0]) : null,
        ];
    }

    public function confirmation(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)
            ->with(['items.product.primaryImage', 'items.variant.image'])->firstOrFail();

        // Order numbers are sequential and guessable — only the buyer may view
        // this page: the session that just placed it, the logged-in owner, or a
        // signed link. Everyone else goes to the phone-verified tracking page.
        $allowed = $this->isTheirs($order) || $request->hasValidSignature();

        if (! $allowed) {
            return redirect()->route('track')
                ->with('error', 'Please verify with your order number and phone to view this order.');
        }

        $masked = in_array($order->order_number, (array) session(ReturningCustomer::MASKED_ORDERS_KEY, []), true);

        return Inertia::render('Confirmation', [
            'pageTitle' => 'Order Confirmed',
            'wallet' => $this->confirmationWallet($order, $masked),
            'order' => [
                'number' => $order->order_number,
                // Null after a masked preview: the page says "Thank you!".
                'name' => $masked ? null : $order->customer_name,
                'items' => $order->items->map(fn ($i) => [
                    'name' => $i->name,
                    'qty' => $i->quantity,
                    'subtotalText' => money($i->subtotal),
                    // The size/colour she chose has its own photo when it has one.
                    'image' => ($src = $i->variant?->image?->url ?: $i->product?->thumbnail)
                        ? (image_variant($src) ?: $src) : null,   // the 450px card copy every product has
                ])->values(),
                'subtotalText' => money($order->subtotal),
                // Wallet credit is inside `discount`; it is shown on its own
                // line, since it was her money rather than a saving.
                'discountText' => ($d = (float) $order->discount - (float) $order->wallet_amount) >= 0.01 ? money($d) : null,
                'walletText' => (float) $order->wallet_amount > 0 ? money($order->wallet_amount) : null,
                // What the reward ladder unlocked on this order, in one line.
                'ladderText' => ($order->ladder_tier ?? 0) > 0
                    ? 'Reward ladder · rung '.$order->ladder_tier.': '.collect($order->ladder_rewards ?? [])->pluck('label')->implode(' · ')
                    : null,
                'shippingText' => money($order->shipping_cost),
                'totalText' => money($order->total),
                'isGift' => (bool) $order->is_gift,
                'cardMessage' => $order->card_message,
                'insideDhaka' => (bool) $order->is_inside_dhaka,
            ],
            // Purchase Pixel event — eventID is the order number, so Meta dedups
            // against the server CAPI Purchase and against page refreshes alike.
            //
            // Null while the order is held for approval, and for good if it is
            // rejected (owner, 2026-12-14: "don't let Meta count them as
            // order"). An approved one is reported by the server alone.
            //
            // held_at, not is_held: a page reopened after a late approval, or
            // after a rejected order was brought back, fired it from the
            // browser too, and Meta only pairs the two within 48 hours.
            'purchase' => $order->held_at ? null : [
                'value' => (float) $order->total,
                'contentIds' => $order->items->map(fn ($i) => $i->variant_id
                    ? "prod-{$i->product_id}-var-{$i->variant_id}"
                    : "prod-{$i->product_id}")->values(),
                'numItems' => (int) $order->items->sum('quantity'),
                'eventId' => $order->order_number,
                // Per-line detail for the Google purchase event. The ids are
                // the same strings the product feed sends as g:id, which is
                // what lets Google report revenue per product and re-target the
                // exact piece someone bought.
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->variant_id
                        ? "prod-{$i->product_id}-var-{$i->variant_id}"
                        : "prod-{$i->product_id}",
                    'name' => $i->name,
                    'price' => (float) $i->price,
                    'quantity' => (int) $i->quantity,
                ])->values(),
            ],
            'trackUrl' => route('track').'?order_number='.$order->order_number,
            // The window the courier will actually hit: Fridays skipped, and
            // inside Dhaka quoted faster than outside.
            // Dropped once the window has passed: this page can be revisited
            // days later, and "the courier delivers Sun 23" on the 30th reads
            // as broken rather than reassuring. The tracking link is the
            // honest answer at that point.
            'estimate' => ($est = DeliveryEstimate::for((bool) $order->is_inside_dhaka, $order->created_at))
                && ($est->to ?? $est->from)->endOfDay()->isFuture() ? [
                    'label' => $est->label(),
                    'zoneText' => $order->is_inside_dhaka ? 'inside Dhaka' : 'outside Dhaka',
                ] : null,
            // A human rings before the parcel moves — say so, and on what number.
            // Stored as 8801…; she knows it as 01…, and a tap should ring it.
            'storePhone' => ($sp = bd_phone(Setting::get('store_phone', config('store.phone')))) !== '' ? [
                'text' => strlen($sp) === 11 ? substr($sp, 0, 5).'-'.substr($sp, 5) : $sp,
                'tel' => strlen($sp) === 11 ? '+88'.$sp : $sp,
            ] : null,
            // No "create an account" offer here (owner, 2026-12-01: "remove
            // create account link from thank you page"). The claim route stays
            // for links already sent out.
        ])->withViewData(['pageTitle' => 'Order Confirmed']);
    }

    /** This browser placed the order, or it belongs to the signed-in customer. */
    protected function isTheirs(Order $order): bool
    {
        return in_array($order->order_number, (array) session('placed_orders', []), true)
            || (auth('customer')->check() && (int) $order->customer_id === (int) auth('customer')->id());
    }

    /**
     * The answer to an order that is already placed (DuplicateOrders::twin):
     * no second order, the basket that would have made it emptied, and the
     * follow-up desk told she bought — PlaceOrder marks her lead recovered,
     * and this checkout made a fresh one when she typed her number again.
     *
     * Her own order is shown. Anyone else who typed the same number and the
     * same pieces only learns it exists: the confirmation page carries the
     * name and the delivery details.
     */
    protected function alreadyPlaced(Order $order, string $phone)
    {
        $this->cart->clear();

        AbandonedCart::where('recovered', false)
            ->where(fn ($q) => $q->where('phone', bd_phone($phone))->orWhere('session_id', session()->getId()))
            ->update(['recovered' => true]);

        $message = 'You placed this order a few minutes ago, so we have not taken it twice. We will call you to confirm it.';

        return $this->isTheirs($order)
            ? redirect()->route('order.confirmation', $order->order_number)->with('success', $message)
            : redirect()->route('cart')->with('success', $message);
    }

    /**
     * Turn the guest customer row PlaceOrder created into a real member.
     *
     * Registration proper rejects a phone that already exists — and after a
     * guest checkout it always does, because PlaceOrder matches or creates the
     * customer by phone. Rather than relaxing that unique rule, which would let
     * anyone claim any guest account from a phone number alone, this is gated
     * by proof that the order is yours: the session that placed it, or a signed
     * link. Same test the confirmation page itself uses.
     */
    public function claimAccount(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)->with('customer')->firstOrFail();

        $allowed = in_array($orderNumber, (array) session('placed_orders', []), true)
            || $request->hasValidSignature();

        abort_unless($allowed, 403);

        $customer = $order->customer;

        if (! $customer || filled($customer->password)) {
            return redirect()->route('customer.login')
                ->with('error', 'That account already has a password — please sign in.');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $customer->update(['password' => $data['password']]);

        // A guest who arrived on an invite link and now becomes a member.
        Referral::attach($customer, $request);

        $loyalty = app(LoyaltyService::class);
        if ($loyalty->enabled() && $loyalty->signupPoints() > 0) {
            $loyalty->award($customer, $loyalty->signupPoints(), 'signup', 'Welcome bonus');
        }

        auth('customer')->login($customer, remember: true);
        $request->session()->regenerate();

        return redirect()->route('account')
            ->with('success', 'Your account is ready — welcome to '.store_name().'.');
    }

    public function track(Request $request, SteadfastService $steadfast)
    {
        $order = null;
        $tracking = null;
        if ($request->filled('order_number') && $request->filled('phone')) {
            // Orders store phones canonically (bd_phone in PlaceOrder) — match
            // exactly so a partial input can't unlock someone else's order.
            $order = Order::where('order_number', $request->string('order_number'))
                ->where('customer_phone', bd_phone($request->string('phone')))
                ->with(['items', 'shipment', 'history'])
                ->first();

            if ($order) {
                $tracking = AccountController::trackingFor($order, $steadfast);
            }
        }

        return Inertia::render('Track', [
            'pageTitle' => 'Track Order',
            'query' => [
                'order_number' => (string) $request->query('order_number', ''),
                'phone' => (string) $request->query('phone', ''),
            ],
            'notFound' => $request->filled('order_number') && ! $order,
            'order' => $order ? [
                'number' => $order->order_number,
                'status' => $order->status,
                // Deliberately no `note`: history notes are written by staff
                // for staff ("customer unreachable, retry Sunday") and this
                // page is reachable with an order number and a phone number.
                'history' => $order->customerTimeline()->map(fn ($h) => [
                    'status' => $h->status,
                    'date' => store_time($h->created_at)->format('d M Y, g:i a'),
                ])->values(),
            ] : null,
            'tracking' => $tracking ? [
                'label' => $tracking['label'],
                'tone_class' => $tracking['tone_class'],
                'step' => $tracking['step'],
                'tracking_code' => $tracking['tracking_code'],
            ] : null,
        ])->withViewData(['pageTitle' => 'Track Order']);
    }

    /**
     * What sits under Place order to settle the last doubts (owner,
     * 2026-11-29): pay on delivery, when it arrives, the return promise, what
     * other buyers rated us, and a person to ask.
     *
     * The return line is editable (Offers → Last-chance offer) and defaults to
     * what the refund policy page promises.
     */
    protected function trust(): array
    {
        $reviews = \Illuminate\Support\Facades\Cache::remember('checkout.trust.reviews', 3600, fn () => [
            'count' => \App\Models\Review::approved()->count(),
            'avg' => round((float) \App\Models\Review::approved()->avg('rating'), 1),
        ]);
        $span = fn ($a, $b) => (int) $a === (int) $b ? (string) (int) $a : ((int) $a).'–'.((int) $b);
        $wa = preg_replace('/\D/', '', (string) theme('whatsapp_number'));

        return [
            // Dates when the store shows estimates, else the day ranges.
            'arrives' => [
                'inside' => DeliveryEstimate::for(true)?->label()
                    ?? $span(theme('delivery_days_inside_min', 1), theme('delivery_days_inside_max', 2)).' days',
                'outside' => DeliveryEstimate::for(false)?->label()
                    ?? $span(theme('delivery_days_min', 2), theme('delivery_days_max', 4)).' days',
            ],
            'returnText' => (string) (Setting::get('checkout_return_text') ?: \App\Support\BuyPromise::returnDays().'-day easy return or exchange'),
            'returnUrl' => route('page.refund'),
            // Only once it says something: a handful of reviews, rated well.
            'rating' => $reviews['count'] >= 5 && $reviews['avg'] >= 4
                ? ['avg' => number_format($reviews['avg'], 1), 'count' => $reviews['count']] : null,
            'whatsapp' => $wa !== '' ? 'https://wa.me/'.$wa.'?text='.rawurlencode('Hi! I have a question before placing my order.') : null,
        ];
    }
}
