<?php

namespace App\Actions;

use App\Exceptions\CheckoutException;
use App\Jobs\CheckOrderCourier;
use App\Jobs\SendOrderPlacedEffects;
use App\Models\AbandonedCart;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Visit;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\Meta\MetaTrackingService;
use App\Services\WalletService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlaceOrder
{
    public function __construct(
        protected CartService $cart,
    ) {}

    /**
     * @param  array{name:string,phone:string,email?:string,address:string,area?:string,district?:string,is_inside_dhaka?:bool,notes?:string,is_gift?:bool,card_message?:string,use_wallet?:bool}  $data
     */
    public function handle(array $data): Order
    {
        // Store the phone in one canonical form: "01XXXXXXXXX" (no spaces / +880),
        // so the order, the customer record and lookups all match.
        $data['phone'] = bd_phone($data['phone']);

        // Price this order as the person who is actually placing it. Assigned
        // coupons are matched on the phone, and the number submitted here beats
        // whatever the form captured earlier — she may have corrected it on the
        // last screen. Everything below reads the cart *after* this, so the
        // reservation check, the per-phone cap and the row lock all judge the
        // same coupon the customer was shown.
        // A blocked number may not order, whichever door it came through —
        // the web checkout, the assistant, or a restored cart link (owner,
        // 2026-09-18). Checked on the canonical form, so "+880 1712-345678"
        // and "01712345678" are the same person.
        if (\App\Models\BlockedPhone::blocks($data['phone'])) {
            throw new CheckoutException(
                'We cannot take an order on this number. Please call us on '
                .(\App\Models\Setting::get('store_phone', config('store.phone')) ?: 'our hotline').' if you think this is a mistake.'
            );
        }

        $this->cart->rememberCheckoutPhone($data['phone']);

        $insideDhaka = (bool) ($data['is_inside_dhaka'] ?? false);
        $source = in_array($data['source'] ?? null, Order::SOURCES, true) ? $data['source'] : 'web';

        // Ask BDCourier about the number before anything is written (owner,
        // 2026-12-14: fake orders). The answer decides whether this is an
        // order now or one that waits for approval — App\Support\OrderScreening.
        // Outside the transaction on purpose: it is an HTTP call of up to
        // twelve seconds, and the transaction holds row locks on the products.
        $screen = $this->cart->isEmpty()
            ? ['hold' => false, 'reason' => null, 'summary' => null, 'error' => null]
            : app(\App\Support\OrderScreening::class)->screen($data['phone']);
        // The browser, captured once: Meta's Purchase needs it now, or at the
        // moment a held order is approved — by which time the request is gone.
        $context = MetaTrackingService::captureClientContext();

        $order = DB::transaction(function () use ($data, $insideDhaka, $source, $screen, $context) {
            // Re-validate every line against live data, holding row locks so two
            // simultaneous checkouts can't both take the last unit. Throws
            // CheckoutException (rolling back) if anything no longer holds.
            [$products, $variants] = $this->validateLines();

            // Enforce the per-customer coupon limit now that we know the phone.
            //
            // This has to bounce the customer, not quietly drop the discount.
            // Almost everyone checks out as a guest, so the cap cannot be
            // evaluated while they are still on the page — they see the coupon
            // line on the summary, press Place order, and the order would be
            // written higher than the figure they agreed to. On cash on
            // delivery that surfaces at the door: the rider asks for a number
            // the customer never accepted, the parcel comes back, and the shop
            // pays freight both ways. Same treatment as a repriced line below.
            if (($coupon = $this->cart->coupon()) && $coupon->customerLimitReached($data['phone'])) {
                $this->cart->removeCoupon();

                throw new CheckoutException(
                    'The coupon '.$coupon->code.' cannot be used on this order — it has already been '
                    .'used on this number. Please review your cart before ordering.'
                );
            }

            // A code reserved for one buyer is only decided here: almost every
            // checkout is a guest, so the cart applied it without knowing who
            // was typing.
            //
            // The strength of this is worth being honest about. The phone is
            // free text and nothing verifies it, so the reservation stops a
            // code that has been shared or posted somewhere public from being
            // spent by people who do not know whose it is — it cannot stop
            // someone the owner hands both the code and her number to. Making
            // it airtight means an OTP or a login at checkout, which this
            // cash-on-delivery store deliberately does not have.
            if ($coupon && $coupon->reservedForSomeoneElse($data['phone'])) {
                $this->cart->removeCoupon();

                throw new CheckoutException(
                    'The code '.$coupon->code.' was issued to a different phone number and cannot be '
                    .'used on this order. Please review your cart before ordering.'
                );
            }

            // Re-read the coupon under a row lock before anything is written.
            // Everything above tested an unlocked snapshot taken when the cart
            // was priced, so two checkouts racing on a single-use code both
            // saw used_count = 0 and both spent it. The lock holds until this
            // transaction commits, so the loser waits and then sees the truth.
            // Each candidate is locked before it is judged, and an assigned one
            // that loses the race is dropped so the next-best can be tried —
            // never spent on the strength of an unlocked read. Bounded, because
            // a cart with an unbounded supply of failing coupons is a bug, not
            // a shopper to keep serving.
            for ($attempt = 0; $coupon && $attempt < 3; $attempt++) {
                $locked = Coupon::whereKey($coupon->id)->lockForUpdate()->first();

                $spent = ! $locked
                    || ! $locked->is_active
                    || ($locked->usage_limit !== null && $locked->used_count >= $locked->usage_limit)
                    || $locked->customerLimitReached($data['phone']);

                if (! $spent) {
                    $coupon = $locked;
                    break;
                }

                // A code she typed herself is worth stopping her for: she chose
                // it, and the total she agreed to was built on it. One assigned
                // on her behalf simply falls away.
                if (! $this->cart->couponIsAutoApplied()) {
                    $this->cart->removeCoupon();

                    throw new CheckoutException(
                        'The code '.$coupon->code.' has already been used. Please review your cart '
                        .'before ordering.'
                    );
                }

                $this->cart->suppressCoupon($coupon->id);
                $coupon = $this->cart->coupon();
            }

            // Totals are read AFTER validation, not before: validateLines() can
            // reprice a line or refresh a stale offer snapshot, and totals taken
            // beforehand would bake in the values it just corrected. It also
            // closes the window where the cart could change between pricing the
            // order and writing it.
            $subtotal = $this->cart->subtotal();
            $discount = $this->cart->discount();
            $shipping = $this->cart->shipping($insideDhaka);
            $coupon = $this->cart->coupon();

            // Loyalty points the customer chose to redeem (already in $discount).
            $pointsRedeemed = $this->cart->redeemablePoints();
            $pointsDiscount = $this->cart->pointsDiscount();

            // The balance above came with the login, up to a whole courier
            // check ago. Read it again under a lock: the same account ordering
            // on two phones at once spent the same points twice.
            if ($pointsRedeemed > 0 && ($member = auth('customer')->user())) {
                $balance = (int) Customer::whereKey($member->getKey())->lockForUpdate()->value('points');
                if ($balance < $pointsRedeemed) {
                    $member->refresh();

                    throw new CheckoutException('Your points balance has changed. Please review your cart before ordering.');
                }
            }

            // A caller may pass the total the customer actually agreed to (the
            // chat assistant does). validateLines() above can reprice a line
            // between the quote and this moment, and an order written at a
            // number nobody was shown is what the rider ends up arguing about
            // on the doorstep. Bounce it instead, inside the transaction.
            if (isset($data['expected_total'])) {
                $wouldBe = round(max(0, $subtotal - $discount + $shipping), 2);
                if (abs($wouldBe - round((float) $data['expected_total'], 2)) >= 0.01) {
                    throw new CheckoutException(
                        'The price changed while we were talking — it is '.money($wouldBe).' now, not '
                        .money((float) $data['expected_total']).'. Please confirm the new total before ordering.'
                    );
                }
            }

            // The web checkout sends the total its summary showed (before
            // wallet credit, which is reserved below). Only a HIGHER total is
            // refused: a spin prize, coupon or offer that ran out between the
            // page and the button used to drop away silently, and the order was
            // written at a figure she never saw — on cash on delivery that is
            // the rider's argument at the door (review, 2026-11-28). A lower
            // one is let through: the page priced before it knew her number,
            // and a coupon waiting for that number is hers to keep.
            if (isset($data['shown_total'])) {
                $wouldBe = round(max(0, $subtotal - $discount + $shipping), 2);
                if ($wouldBe - round((float) $data['shown_total'], 2) >= 0.01) {
                    throw new CheckoutException(
                        'Your total is now '.money($wouldBe).', not the '.money((float) $data['shown_total']).' shown at '
                        .'checkout — a discount on it has ended. Please check your bag and order again.'
                    );
                }
            }

            // Wallet credit on the number she typed (WalletService): products
            // only, after every other discount — never the delivery charge —
            // and counted inside $discount, because it is store credit. Only
            // when the checkout asked for it; the chat assistant's quote above
            // is built without it. The wallet row stays locked until commit,
            // so two orders on one number cannot both spend the same taka.
            $wallet = null;
            $walletUse = 0.0;
            if (! empty($data['use_wallet'])) {
                [$wallet, $walletUse] = app(WalletService::class)->reserve($data['phone'], max(0, $subtotal - $discount));
                $discount = round($discount + $walletUse, 2);
            }

            // Personalized offer applied to this order (marked redeemed below).
            //
            // Only when it actually paid out: customerOffer() resolves the best
            // eligible offer independently of the cascade, so an exclusive
            // coupon that beat it leaves it resolved but worth nothing. Marking
            // that redeemed would spend a one-use offer the customer never
            // received a taka from.
            $customerOffer = $this->cart->customerOffer();
            $customerOfferPaidOut = $customerOffer
                && ($this->cart->customerOfferDiscount() > 0 || $this->cart->hasCustomerFreeShipping());

            // The same race, for an offer good for one use.
            if ($customerOfferPaidOut) {
                $locked = \App\Models\CustomerOffer::whereKey($customerOffer->getKey())->lockForUpdate()->first();
                if (! $locked || ! $locked->isLive() || ! $locked->hasUsesLeft()) {
                    throw new CheckoutException('Your personal offer has already been used. Please review your cart before ordering.');
                }
            }

            // Member-pricing portion of the discount (for "saved as a member").
            $memberDiscount = $this->cart->memberSignupDiscount();

            // The reward-ladder rung reached and what it unlocked (already in
            // $discount / $shipping) — recorded so the order can explain itself
            // later even if the admin reshapes the ladder.
            $ladderTier = $this->cart->ladderTier();
            $ladderRewards = $this->cart->ladderRewards();

            // A logged-in customer always owns their own order. Check this FIRST:
            // running firstOrCreate() unconditionally created a junk customer row
            // (0 orders, never used) whenever a member shipped to a different
            // number — a gift — which then skewed segments and CRM counts.
            //
            // A guest checkout never writes an email onto the customer row,
            // new or existing (site review, 2026-12-27). The phone here is
            // free text, so anyone could type someone else's number beside
            // their own address — and an email on the row is a key to it: the
            // reset link goes there, and Google signs in whoever owns it. The
            // email she typed stays on the order (customer_email), which is
            // where the invoice is sent from.
            $signedIn = auth('customer')->user();
            $customer = $signedIn ?? Customer::firstOrCreate(
                ['phone' => $data['phone']],
                ['name' => $data['name']],
            );

            // Special dates typed at checkout (optional). First answer wins:
            // a guest's second order never overwrites what they told us before.
            foreach (array_keys(Customer::OCCASIONS) as $occasion) {
                $day = (int) ($data[$occasion.'_day'] ?? 0);
                $month = (int) ($data[$occasion.'_month'] ?? 0);
                if ($day > 0 && $month > 0 && ! $customer->hasOccasion($occasion)) {
                    $customer->forceFill([$occasion.'_day' => $day, $occasion.'_month' => $month])->saveQuietly();
                }
            }

            // Where this buyer came from, read off their own visit history.
            $attribution = Visit::attributionFor(request()->cookie('visitor_token'))
                + Visit::deviceForOrder(request()->userAgent());

            $order = $this->createWithUniqueNumber($attribution + [
                'customer_id' => $customer->id,
                'customer_name' => $data['name'],
                'customer_phone' => $data['phone'],
                'customer_email' => $data['email'] ?? null,
                'shipping_address' => $data['address'],
                'area' => $data['area'] ?? null,
                'district' => $data['district'] ?? null,
                'is_inside_dhaka' => $insideDhaka,
                'subtotal' => $subtotal,
                'shipping_cost' => $shipping,
                'discount' => $discount,
                'member_discount' => $memberDiscount,
                'ladder_tier' => $ladderTier,
                'ladder_rewards' => $ladderRewards ?: null,
                'points_redeemed' => $pointsRedeemed,
                'points_discount' => $pointsDiscount,
                'wallet_amount' => $walletUse,
                'total' => max(0, $subtotal - $discount + $shipping),
                'payment_method' => 'cod',
                'payment_status' => 'unpaid',
                'status' => $screen['hold'] ? Order::HELD : 'processing',
                'is_held' => $screen['hold'],
                'held_at' => $screen['hold'] ? now() : null,
                'hold_reason' => $screen['reason'],
                'hold_meta' => $screen['hold'] ? [
                    'summary' => $screen['summary'],
                    'error' => $screen['error'],
                    'rule' => $screen['rule'] ?? null,
                    // This checkout made the customer row: a rejection takes
                    // it away again (TransitionOrderStatus::resolveHold).
                    'new_customer' => (bool) $customer->wasRecentlyCreated,
                    'context' => $context,
                ] : null,
                'coupon_code' => $coupon?->code,
                'notes' => $data['notes'] ?? null,
                // Gift orders: the buyer's message lands in card_message so the
                // existing thank-you-card printer picks it up as-is.
                'is_gift' => (bool) ($data['is_gift'] ?? false),
                'card_message' => ($data['is_gift'] ?? false) ? ($data['card_message'] ?? null) : null,
                // 'web' is the checkout page. The chat assistant passes 'chat'
                // so the owner can see at a glance which orders it took, and so
                // its daily cap has something to count. Anything unrecognised
                // falls back rather than writing a junk value.
                'source' => $source,
            ]);

            // Whether the account itself placed this, or a guest who typed its
            // number: an account that has not proven the number is only shown
            // the first kind (Customer::visibleOrders()). Not a fillable
            // column, so it cannot arrive from a form.
            if (Customer::tracksOrderOrigin()) {
                $order->forceFill(['placed_signed_in' => $signedIn !== null])->saveQuietly();
            }

            // The locked products double as the landed-cost snapshot (margin
            // reporting stays accurate even if the product's cost changes later).
            foreach ($this->cart->items() as $item) {
                $product = $products->get($item['product_id']);

                $order->items()->create([
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'name' => $item['name'],
                    'sku' => $item['sku'],
                    'attributes' => $item['attributes'],
                    'price' => $item['price'],
                    'cost_price' => $product?->cost_price,
                    'transport_cost' => $product?->transport_cost,
                    'quantity' => $item['qty'],
                    'subtotal' => $item['price'] * $item['qty'],
                ]);

                $this->decrementStock($product, $variants->get($item['variant_id']), (int) $item['qty']);
            }

            $order->history()->create($screen['hold']
                ? ['status' => Order::HELD, 'note' => 'Placed by customer; held for approval ('.$screen['reason'].')']
                : ['status' => 'processing', 'note' => 'Order placed by customer']);

            if ($coupon) {
                $coupon->increment('used_count');
            }

            // Count this redemption of the customer's personalized offer; stamp
            // redeemed_at when its usage cap (if any) is reached.
            if ($customerOfferPaidOut && auth('customer')->check() && (int) $customerOffer->customer_id === (int) $customer->id) {
                $customerOffer->increment('redemptions');
                if (! $customerOffer->hasUsesLeft() && $customerOffer->redeemed_at === null) {
                    $customerOffer->update(['redeemed_at' => now()]);
                }
            }

            // Deduct any redeemed loyalty points (logged-in customers only).
            if ($pointsRedeemed > 0 && auth('customer')->check()) {
                app(LoyaltyService::class)->award(
                    $customer, -$pointsRedeemed, 'redeem',
                    'Redeemed on order '.$order->order_number, $order,
                );
            }

            if ($wallet && $walletUse > 0) {
                app(WalletService::class)->spend($wallet, $walletUse, $order);
            }

            // Update customer rollups. A held order is not hers yet: approving
            // it recounts them (TransitionOrderStatus, out of NOT_SALES).
            if (! $screen['hold']) {
                $customer->increment('total_orders');
                $customer->increment('total_spent', $order->total);
                $customer->update(['last_order_at' => now()]);
            }

            return $order;
        });

        // For the event that tells Meta the parcel arrived, days from now.
        // After the order is safe, and never able to lose it.
        rescue(fn () => $order->forceFill([
            'meta_ids' => array_filter(\Illuminate\Support\Arr::only($context, ['fbc', 'fbp', 'external_id'])) ?: null,
        ])->saveQuietly());

        $order = $order->fresh('items');

        if ($order->is_held) {
            return $this->finishHeld($order, $data);
        }

        // Mark any abandoned-cart lead for this phone/session as recovered.
        AbandonedCart::where('recovered', false)
            ->where(fn ($q) => $q->where('phone', $data['phone'])->orWhere('session_id', session()->getId()))
            ->update(['recovered' => true]);

        // Confirmation SMS, invoice email and Meta CAPI Purchase are queued so a
        // slow gateway never delays the buyer's redirect. The browser context is
        // captured now — the queue worker has no request to read it from.
        SendOrderPlacedEffects::dispatch($order, $context);
        // The bell reads a cached list; this order should be on it now.
        \App\Services\AdminAlerts::flush();

        // A first order from a number the shop has never sold to gets its
        // BDCourier history looked up on its own, so the COD risk is on the
        // order page before anyone opens it. Queued, off unless the shop turns
        // it on, and never for a returning customer — the job decides.
        CheckOrderCourier::queueFor($order);

        // Delivery the girl made free has now been used (Support/MascotDelivery).
        app(\App\Support\MascotDelivery::class)->spent();
        $this->cart->clear();

        return $order;
    }

    /**
     * The end of a checkout whose order is held for approval.
     *
     * To the customer it is an order like any other: her basket is emptied,
     * her abandoned-cart lead is closed, and she lands on the same thank-you
     * page. What does NOT happen is everything that makes it an order for the
     * shop: no "new order" alert, no confirmation SMS or email, no Meta
     * Purchase. Those wait for TransitionOrderStatus::resolveHold(). Staff are
     * told one thing instead: that something is waiting.
     */
    protected function finishHeld(Order $order, array $data): Order
    {
        AbandonedCart::where('recovered', false)
            ->where(fn ($q) => $q->where('phone', $data['phone'])->orWhere('session_id', session()->getId()))
            ->update(['recovered' => true]);

        try {
            app(\App\Services\NotificationService::class)->alertAdminsOrderHeld($order);
            // The bell reads a cached list; this order should be on it now.
            \Illuminate\Support\Facades\Cache::forget('admin.alerts.v1');
        } catch (\Throwable $e) {
            report($e);
        }

        // BDCourier could not be asked in time: ask again from the queue, and
        // record the order without anyone's help if the number passes.
        if ($order->hold_reason === \App\Support\OrderScreening::UNCHECKED) {
            \App\Jobs\RecheckHeldOrder::dispatch($order);
        }

        app(\App\Support\MascotDelivery::class)->spent();
        $this->cart->clear();

        return $order;
    }

    /**
     * Re-validate every cart line against live, row-locked data: the product is
     * still published, stock covers the quantity (pre-orders exempt), and the
     * price hasn't changed since it was added to the cart. On a price change the
     * cart line is repriced so the customer sees current numbers on the bounce.
     *
     * @return array{0:Collection, 1:Collection} [products, variants] keyed by id
     *
     * @throws CheckoutException
     */
    protected function validateLines(): array
    {
        $items = $this->cart->items();

        // lockForUpdate holds the rows until the transaction commits, so a
        // concurrent checkout waits here instead of overselling the last unit.
        $products = Product::with('category')
            ->whereIn('id', $items->pluck('product_id')->filter()->unique())
            ->lockForUpdate()->get()->keyBy('id');
        // `with('product')` matters: ProductVariant::effective_price falls back to
        // the parent price, so without it each variant line fired a lazy query
        // while this transaction was holding row locks.
        $variants = ProductVariant::with('product')
            ->whereIn('id', $items->pluck('variant_id')->filter()->unique())
            ->lockForUpdate()->get()->keyBy('id');

        $repriced = [];
        $offersReduced = [];

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            $variant = $item['variant_id'] ? $variants->get($item['variant_id']) : null;

            // Product (or chosen variant) has been removed, unpublished, or the
            // variant retired. A variant that is no longer active is as gone as
            // one that was deleted.
            if (! $product || $product->status !== 'published'
                || ($item['variant_id'] && (! $variant || ! $variant->is_active))) {
                $this->cart->remove($item['key']);

                throw new CheckoutException(
                    '"'.$item['name'].'" is no longer available and was removed from your cart.'
                );
            }

            // Stock check (pre-orders intentionally sell past zero).
            if (! $product->isPreorder()) {
                $qty = (int) $item['qty'];

                // Untracked stock: the manual "sold out" toggle is the only signal
                // there is, and it was never checked here — so an item marked sold
                // out while it sat in a cart still went through checkout.
                if (! $product->manage_stock && ! $product->in_stock) {
                    $this->cart->remove($item['key']);

                    throw new CheckoutException(
                        '"'.$item['name'].'" is sold out and was removed from your cart.'
                    );
                }
                if ($variant && (int) $variant->stock_quantity < $qty) {
                    throw new CheckoutException(
                        'Only '.max(0, (int) $variant->stock_quantity).' of "'.$item['name'].'" left in stock — please adjust the quantity.'
                    );
                }
                if (! $variant && $product->manage_stock && (int) $product->stock_quantity < $qty) {
                    throw new CheckoutException(
                        'Only '.max(0, (int) $product->stock_quantity).' of "'.$item['name'].'" left in stock — please adjust the quantity.'
                    );
                }
            }

            // Price check — the session snapshot must match the live price.
            $current = (float) ($variant?->effective_price ?? $product->price);
            if (round($current, 2) !== round((float) $item['price'], 2)) {
                $this->cart->repriceLine($item['key'], $current);
                $repriced[] = $item['name'];
            }

            // Offer check — quantity/bundle tiers are snapshotted when the item is
            // added, so a cart could keep claiming a discount the admin has since
            // cut or withdrawn. Refresh the snapshot either way; only make the
            // customer re-confirm when the offer got WORSE, since a better one
            // costs them nothing.
            $liveTiers = $product->offerTiers();
            $snapshot = $item['offers'] ?? [];

            if (CartService::offerSignature($liveTiers) !== CartService::offerSignature($snapshot)) {
                $this->cart->refreshLineOffers($item['key'], $liveTiers);

                $qty = (int) $item['qty'];
                if (round($product->offerPercentForQty($qty), 2) < round($this->cart->lineOfferPercent($item), 2)) {
                    $offersReduced[] = $item['name'];
                }
            }
        }

        if ($repriced !== []) {
            throw new CheckoutException(
                'Prices were updated for: '.implode(', ', $repriced).'. Please review your cart before ordering.'
            );
        }

        if ($offersReduced !== []) {
            throw new CheckoutException(
                'The offer on '.implode(', ', $offersReduced).' has changed. Please review your cart before ordering.'
            );
        }

        return [$products, $variants];
    }

    /**
     * Create the order, retrying on an order-number collision (two simultaneous
     * checkouts can generate the same sequential number; the unique index makes
     * the loser retry with the next one instead of 500ing).
     */
    /**
     * Create the order, stepping the number forward if it collides.
     *
     * The offset matters: generateNumber() is deterministic, so retrying it
     * unchanged produced the identical number and the identical duplicate-key
     * error every time — three attempts, three failures, a 500 for the customer.
     * Passing the attempt number moves each retry to the next candidate, which
     * is what makes it survive both a lost race and a gap in the sequence.
     */
    protected function createWithUniqueNumber(array $attributes): Order
    {
        $attempts = 8;

        for ($attempt = 0; ; $attempt++) {
            try {
                return Order::create(
                    ['order_number' => Order::generateNumber($attempt)] + $attributes
                );
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $attempts - 1) {
                    throw $e;
                }
            }
        }
    }

    /** Decrement stock on the already-locked models (validated ≥ qty above). */
    protected function decrementStock(?Product $product, ?ProductVariant $variant, int $qty): void
    {
        if ($variant) {
            $variant->decrement('stock_quantity', $qty);
        }
        if ($product && $product->manage_stock) {
            $product->decrement('stock_quantity', $qty);
            if ($product->stock_quantity <= 0) {
                $product->update(['in_stock' => false]);
            }
        }
    }
}
