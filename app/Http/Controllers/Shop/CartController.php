<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Visit;
use App\Services\CartService;
use App\Services\LoyaltyService;
use App\Services\Meta\MetaTrackingService;
use App\Support\DuplicateOrders;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(protected CartService $cart) {}

    public function index()
    {
        $cart = $this->cart;

        // Offers: applied + the single nearest "add X more to unlock".
        $allOffers = \App\Models\Offer::active()->get();
        $matched = $cart->matchingOffers();
        $matchedIds = $matched->pluck('id')->all();
        $sub = $cart->subtotal() - $cart->offerDiscount();
        $nearly = $allOffers->reject(fn ($o) => in_array($o->id, $matchedIds))
            // Free delivery is never chased with "add ৳X more" (owner, 2026-12-16).
            ->filter(fn ($o) => $o->type !== 'free_shipping' && $o->min_subtotal && $o->remainingToUnlock($sub) > 0 && (! $o->members_only || auth('customer')->check()))
            ->sortBy(fn ($o) => $o->remainingToUnlock($sub))
            ->first();

        $freeThreshold = (float) free_shipping_threshold();
        $customer = auth('customer')->user();
        $memberUsage = ($customer && member_pricing()->enabled()) ? member_pricing()->usageStatus($customer) : null;

        // What people actually bought alongside what is in this cart. This
        // used to be inRandomOrder(), while the co-purchase data sat unused.
        $suggestions = collect();
        if (! $cart->isEmpty()) {
            $inCart = $cart->items()->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->all();
            $ids = \App\Support\CoPurchase::idsFor($inCart, [], 4);

            if ($ids->isNotEmpty()) {
                $suggestions = \App\Models\Product::published()->whereIn('id', $ids)
                    ->with('images', 'approvedReviews', 'category')->get()
                    ->sortBy(fn ($p) => $ids->search($p->id))->values();
            }

            // A new catalogue has no purchase history yet — fall back rather
            // than showing an empty shelf.
            if ($suggestions->count() < 4) {
                $fill = \App\Models\Product::published()
                    ->whereNotIn('id', array_merge($inCart, $suggestions->pluck('id')->all()))
                    ->with('images', 'approvedReviews', 'category')
                    ->inRandomOrder()->take(4 - $suggestions->count())->get();
                $suggestions = $suggestions->concat($fill);
            }
        }

        return \Inertia\Inertia::render('Cart', [
            'pageTitle' => 'Your Cart',
            'items' => $cart->items()->map(function ($item) use ($cart) {
                $offerPct = $cart->lineOfferPercent($item);

                return [
                    'key' => $item['key'],
                    'name' => $item['name'],
                    'url' => route('product.show', $item['slug']),
                    'image' => $item['image'],
                    'attributes' => ! empty($item['attributes'])
                        ? collect($item['attributes'])->map(fn ($v) => "$v")->implode(', ') : null,
                    'price_text' => money($item['price']),
                    'qty' => $item['qty'],
                    'line_total_text' => money($item['price'] * $item['qty']),
                    'offer' => $offerPct > 0 ? [
                        'label' => $cart->lineOfferTier($item)['label'] ?? 'Bundle offer',
                        'saving_text' => money($cart->lineOfferSaving($item)),
                    ] : null,
                    // The Admin → Offers saving on this line. The line stays
                    // at its regular price and the summary keeps the offer's
                    // own discount line (owner, 19 Sep 2026); the tag ties
                    // the two to the price the product page showed.
                    'promo' => ($promo = $cart->linePromo($item['key'])) ? [
                        'label' => $promo['label'],
                        'saving_text' => money($promo['amount']),
                        'ends' => $promo['ends'],
                    ] : null,
                ];
            })->values(),
            'summary' => [
                'subtotal_text' => money($cart->subtotal()),
                // Shown on the cart, not held back until checkout: an
                // unexplained delivery charge appearing on the final screen is
                // a classic cash-on-delivery abandonment trigger.
                'ship_inside_text' => money((int) \App\Support\DeliveryZone::rate(true)),
                'ship_outside_text' => money((int) \App\Support\DeliveryZone::rate(false)),
                // Zone picker off: one flat charge, shown as one line.
                'ship_flat_text' => \App\Support\DeliveryZone::enabled() ? null : money((int) \App\Support\DeliveryZone::flat()),
                'free_shipping' => $cart->hasFreeShipping(),
                'big_bag' => $cart->mascotBigBag(),
                // Free delivery is a saving, so say how much it is worth
                // rather than only that it is free.
                'delivery_saved_text' => $cart->deliverySaving() > 0 ? money($cart->deliverySaving()) : null,
                'discount_lines' => collect($cart->discountLines())
                    ->map(fn ($l) => ['label' => $l['label'], 'amount_text' => money($l['amount'])])->values(),
                'free_shipping_offer' => $cart->hasFreeShippingOffer(),
                // Delivery included, as at checkout.
                'total_text' => money($cart->grandTotal()),
                'outside_extra_text' => $this->outsideExtraText(),
                'hints' => $cart->offerHints(),
                'coupon_notice' => $cart->couponNotice(),
            ],
            'coupon' => ($c = $cart->coupon()) ? ['code' => $c->code] : null,
            'giftBar' => $cart->giftProgress(),
            // Only once it is won: no "add ৳X more to unlock free delivery"
            // progress bar (owner, 2026-12-16).
            'freeBar' => (theme('free_shipping_bar') && $freeThreshold > 0 && $cart->subtotal() >= $freeThreshold) ? [
                'remaining_text' => money(max(0, $freeThreshold - $cart->subtotal())),
                'unlocked' => $cart->subtotal() >= $freeThreshold,
                'pct' => min(100, (int) ($cart->subtotal() / $freeThreshold * 100)),
            ] : null,
            'offersPanel' => ($matched->isNotEmpty() || $nearly) ? [
                'matched' => $matched->map(fn ($o) => ['title' => $o->title])->values(),
                'nearly' => $nearly ? [
                    'title' => $nearly->title,
                    'remaining_text' => money($nearly->remainingToUnlock($sub)),
                    'pct' => min(100, (int) ($sub / max(1, (float) $nearly->min_subtotal) * 100)),
                ] : null,
                'register_hint' => ! auth('customer')->check()
                    && $allOffers->where('members_only', true)->where('is_active', true)->isNotEmpty(),
            ] : null,
            'memberUsage' => ($memberUsage && $memberUsage['percent'] > 0 && $memberUsage['capped']) ? [
                'remaining' => $memberUsage['remaining'],
                'max' => $memberUsage['max'],
                'resets' => store_time($memberUsage['resets_at'])?->format('d M'),
            ] : null,
            // What THIS cart would save as a member — a taka figure, next to
            // the total it applies to. The old hint only appeared when a
            // members-only offer happened to exist.
            'memberNudge' => (! $customer && ! $cart->isEmpty() && member_pricing()->enabled() && member_pricing()->basePercent() > 0) ? [
                'pct' => rtrim(rtrim(number_format(member_pricing()->basePercent(), 2), '0'), '.'),
                'saving_text' => money(round($cart->subtotal() * member_pricing()->basePercent() / 100)),
            ] : null,
            'suggestions' => \App\Support\Storefront\ProductCardData::collection($suggestions),
            'cartUrls' => [
                'update' => route('cart.update'),
                'remove' => route('cart.remove'),
                'couponApply' => route('cart.coupon'),
                'couponRemove' => route('cart.coupon.remove'),
            ],
        ])->withViewData(['pageTitle' => 'Your Cart']);
    }

    public function add(Request $request, Product $product, MetaTrackingService $tracking)
    {
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            // Optional event id generated by the browser Pixel for CAPI dedup.
            'event_id' => ['nullable', 'string', 'max:100'],
        ]);

        // Route-model binding resolves by slug without the published scope, so an
        // unpublished product's name and price could be pulled into a cart by
        // anyone who knew (or guessed) its slug. addMany() already scoped this.
        abort_unless($product->status === 'published', 404);

        $variant = null;
        if (! empty($data['variant_id'])) {
            $variant = ProductVariant::where('product_id', $product->id)
                ->where('id', $data['variant_id'])
                ->where('is_active', true)->firstOrFail();
        } elseif ($product->has_variants) {
            return back()->with('error', 'Please choose the available options first.');
        }

        $this->cart->add($product, $variant, $data['qty'] ?? 1);

        // Funnel step for the dashboard's conversion report. The line's value
        // goes with it — a funnel that counts people but not money cannot say
        // whether an abandoned cart was worth chasing. Variant price wins where
        // there is one, since that is what the shopper is actually buying.
        $addedQty = max(1, (int) ($data['qty'] ?? 1));
        Visit::record('cart_add', [
            'product_id' => $product->id,
            'value' => round((float) ($variant->price ?? $product->price) * $addedQty, 2),
        ]);

        // AddToCart — server-side (CAPI) with the SAME event id the browser Pixel
        // used, so Meta collapses the two into one deduplicated event. Sent
        // after the response: the mini-cart slide-over is blocked on the JSON
        // below, and Graph is not something it should wait behind.
        if (filled($data['event_id'] ?? null)) {
            $atcQty = (int) ($data['qty'] ?? 1);
            $atcEventId = $data['event_id'];
            $atcUser = $tracking->customerMatchData(auth('customer')->user());
            $atcContext = MetaTrackingService::captureClientContext();
            app()->terminating(fn () => $tracking->addToCart($product, $atcQty, $atcEventId, $atcUser, $variant, $atcContext));
        }

        if ($request->wantsJson()) {
            $photo = $product->thumbnail;

            return response()->json($this->miniPayload([
                'added' => $product->name,
                'added_image' => $photo ? (image_variant($photo, 450) ?: $photo) : null,
            ]));
        }

        return back()->with('success', $product->name.' added to cart.');
    }

    /**
     * What delivery outside Dhaka adds to the total shown, while the zones cost
     * different amounts and delivery is not free. Null with one flat charge:
     * then the total shown is the total.
     */
    protected function outsideExtraText(): ?string
    {
        $extra = \App\Support\DeliveryZone::rate(false) - \App\Support\DeliveryZone::rate(true);

        return $extra > 0 && ! $this->cart->isEmpty() && ! $this->cart->hasFreeShipping() ? money($extra) : null;
    }

    /** Live cart snapshot for the slide-over mini-cart / badge. */
    public function mini()
    {
        return response()->json($this->miniPayload());
    }

    protected function miniPayload(array $extra = []): array
    {
        $ceilings = $this->stockCeilings();

        return array_merge([
            'count' => $this->cart->count(),
            'subtotal' => $this->cart->subtotal(),
            'subtotal_text' => money($this->cart->subtotal()),
            'discount' => $this->cart->discount(),
            'discount_text' => money($this->cart->discount()),
            // What the customer has saved all in, free delivery included —
            // the header badge's number. Kept apart from `discount`, which is
            // what actually comes off the total.
            'saved' => $this->cart->totalSaved(),
            'saved_text' => money($this->cart->totalSaved()),
            'delivery_saved_text' => $this->cart->deliverySaving() > 0 ? money($this->cart->deliverySaving()) : null,
            'discount_lines' => collect($this->cart->discountLines())
                ->map(fn ($l) => ['label' => $l['label'], 'amount_text' => money($l['amount'])])->values(),
            'hints' => $this->cart->offerHints(),
            'gift' => $this->cart->giftProgress(),
            'coupon_notice' => $this->cart->couponNotice(),
            'free_shipping' => $this->cart->hasFreeShipping(),
            // Big enough that the girl makes delivery free and shows it (MascotDelivery::big).
            'big_bag' => $this->cart->mascotBigBag(),
            // Her gift as this bag counts it (MascotGift::held), or null.
            'her_gift' => app(\App\Support\MascotGift::class)->heldOn($this->cart),
            // Delivery and the total with it in, as on the cart page.
            'delivery_text' => money($this->cart->deliveryCharge()),
            'total' => $this->cart->grandTotal(),
            'total_text' => money($this->cart->grandTotal()),
            'outside_extra_text' => $this->outsideExtraText(),
            'items' => $this->cart->items()->map(fn ($i) => [
                'key' => $i['key'],
                'name' => $i['name'],
                'qty' => $i['qty'],
                // The drawer's "+" stops here (null = no ceiling known).
                'max_qty' => $ceilings[$i['key']] ?? null,
                'options' => collect($i['attributes'] ?? [])->map(fn ($v) => "$v")->implode(', ') ?: null,
                'price_text' => money($i['price'] * $i['qty']),
                'image' => $i['image'],
                'url' => route('product.show', $i['slug']),
                // The line's Admin → Offers saving, as on the cart page.
                'promo' => ($promo = $this->cart->linePromo($i['key'])) ? [
                    'label' => $promo['label'],
                    'saving_text' => money($promo['amount']),
                    'ends' => $promo['ends'],
                ] : null,
            ])->values(),
            // "Pairs well with" — the frequently-bought-together picks, shown
            // in the cart drawer since 2026-10-24 instead of on the product page.
            'pairs' => $this->pairs(),
        ], $extra);
    }

    /**
     * The most of each cart line that can be bought, keyed by line, for the
     * drawer's quantity buttons (owner, 2026-12-14: quantities are changed in
     * the drawer now). The rules are checkout's own (PlaceOrder::validateLines):
     * a variant is limited by its stock, a product by its stock when stock is
     * tracked, and a pre-order by nothing. A line with no limit is left out;
     * 0 is a line that has sold out since it went in the bag.
     *
     * @return array<string, int>
     */
    protected function stockCeilings(): array
    {
        $items = $this->cart->items();
        if ($items->isEmpty()) {
            return [];
        }

        $products = Product::whereIn('id', $items->pluck('product_id')->filter()->unique())
            ->with('category:id,is_preorder')->get(['id', 'category_id', 'manage_stock', 'stock_quantity', 'is_preorder'])->keyBy('id');
        $variants = \App\Models\ProductVariant::whereIn('id', $items->pluck('variant_id')->filter()->unique())
            ->get(['id', 'stock_quantity'])->keyBy('id');

        $ceilings = [];
        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            if (! $product || $product->isPreorder()) {
                continue;
            }
            $variant = $item['variant_id'] ? $variants->get($item['variant_id']) : null;

            if ($variant) {
                $ceilings[$item['key']] = max(0, min(99, (int) $variant->stock_quantity));
            } elseif ($product->manage_stock) {
                $ceilings[$item['key']] = max(0, min(99, (int) $product->stock_quantity));
            }
        }

        return $ceilings;
    }

    /**
     * Up to four pieces to go with what is in the cart: the admin's
     * cross-sells for those products first, then what other shoppers bought
     * alongside them, then best sellers — never something already in the cart,
     * never something that cannot be bought. Off with the store's "Frequently
     * bought together" switch.
     */
    protected function pairs(): array
    {
        if (! theme('show_frequently_bought', true)) {
            return [];
        }
        $inCart = $this->cart->items()->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($inCart->isEmpty()) {
            return [];
        }

        $ids = Product::whereIn('id', $inCart)->get(['id', 'cross_sell_ids'])
            ->flatMap(fn ($p) => (array) ($p->cross_sell_ids ?? []))
            ->merge(\App\Support\CoPurchase::idsFor($inCart->all(), [], 8)->all())
            ->merge(Product::published()->bestsellers()->latest()->take(8)->pluck('id'))
            ->map(fn ($id) => (int) $id)->filter()->unique()
            ->reject(fn ($id) => $inCart->contains($id))->take(12)->values();

        $products = Product::published()->with('images', 'approvedReviews', 'category')->whereIn('id', $ids)->get()
            ->filter(fn ($p) => $p->isAvailable())
            ->sortBy(fn ($p) => $ids->search($p->id))->take(4)->values();

        return \App\Support\Storefront\ProductCardData::collection($products);
    }

    /**
     * Put a saved cart back, from the recovery SMS link.
     *
     * The snapshot is replayed against live products rather than trusted: a
     * price, a stock level or a whole product can have changed since they left,
     * and the cart must reflect today's catalogue, not last night's.
     */
    public function restore(Request $request, \App\Models\AbandonedCart $cart)
    {
        abort_unless($request->hasValidSignature(), 403);

        $restored = 0;
        $missing = 0;

        foreach ((array) $cart->items as $line) {
            $product = Product::published()->find($line['product_id'] ?? null);

            if (! $product) {
                $missing++;

                continue;
            }

            $variant = null;
            if (! empty($line['variant_id'])) {
                $variant = ProductVariant::where('product_id', $product->id)
                    ->where('id', $line['variant_id'])->where('is_active', true)->first();

                // A variant product with no usable variant cannot be re-added
                // without the shopper choosing again.
                if (! $variant) {
                    $missing++;

                    continue;
                }
            } elseif ($product->has_variants) {
                $missing++;

                continue;
            }

            // ensure(), not add(): the reminder goes out while the shopper's
            // session (and so her cart) can still be alive, and add() stacked
            // the snapshot on top of it — qty 2 became 4, a second tap 6, and
            // the COD parcel went out doubled. ensure() tops the line up to
            // what she left and never past it.
            $this->cart->ensure($product, $variant, max(1, (int) ($line['qty'] ?? 1)));
            $restored++;
        }

        if (! $restored) {
            return redirect()->route('shop')
                ->with('error', 'Those pieces are no longer available — here is what we have now.');
        }

        return redirect()->route('cart')->with('success', $missing
            ? 'Your cart is back. '.$missing.' item(s) are no longer available.'
            : 'Your cart is back where you left it.');
    }

    public function buyNow(Request $request, Product $product, MetaTrackingService $tracking)
    {
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:99'],
            'event_id' => ['nullable', 'string', 'max:80'],
        ]);

        // Route-model binding resolves by slug without the published scope, so an
        // unpublished product's name and price could be pulled into a cart by
        // anyone who knew (or guessed) its slug. addMany() already scoped this.
        abort_unless($product->status === 'published', 404);

        $variant = null;
        if (! empty($data['variant_id'])) {
            $variant = ProductVariant::where('product_id', $product->id)
                ->where('id', $data['variant_id'])
                ->where('is_active', true)->firstOrFail();
        } elseif ($product->has_variants) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Please choose the available options first.'], 422);
            }

            return back()->with('error', 'Please choose the available options first.');
        }

        // Pressed twice — a double tap, or Back from the checkout and Buy now
        // again — this used to send two pieces to the checkout (owner,
        // 2026-09-19). While duplicate orders are stopped, Buy now only tops
        // the line up to the quantity chosen; a repeat press adds nothing.
        $buyQty = max(1, (int) ($data['qty'] ?? 1));
        if (DuplicateOrders::enabled()) {
            $added = $this->cart->ensure($product, $variant, $buyQty);
        } else {
            $this->cart->add($product, $variant, $buyQty);
            $added = $buyQty;
        }

        // Nothing went in, so there is no add to count and nothing to tell Meta
        // — the shopper is simply sent back to the checkout she already had.
        if ($added === 0) {
            return $this->toCheckout($request, $tracking);
        }

        // Buy now puts a piece in the cart exactly like Add to cart does, so it
        // is the same funnel step. Recording it only in add() meant the
        // strongest intent on the page was invisible to the dashboard: the
        // shopper reappeared at "Started checkout" having apparently never
        // added anything.
        Visit::record('cart_add', [
            'product_id' => $product->id,
            'value' => round((float) ($variant->price ?? $product->price) * $added, 2),
        ]);

        // Buy now is the strongest intent on the page and used to reach Meta as
        // nothing. Deferred past the response like the other storefront events.
        if (filled($data['event_id'] ?? null)) {
            $atcQty = (int) ($data['qty'] ?? 1);
            $atcEventId = $data['event_id'];
            $atcUser = $tracking->customerMatchData(auth('customer')->user());
            $atcContext = MetaTrackingService::captureClientContext();
            app()->terminating(fn () => $tracking->addToCart($product, $atcQty, $atcEventId, $atcUser, $variant, $atcContext));

            // The browser Pixel's twin, under the same id, fired by inertia.jsx
            // on the checkout page. Handed back only now that the piece went
            // in: the page used to fire it on the tap, so pressing Buy now
            // again with the piece already in the bag (the return above) still
            // reached Meta as an add (2026-12-07).
            $pixel = [[
                'event' => 'AddToCart',
                'id' => $atcEventId,
                'params' => $tracking->addToCartData($product, $atcQty, $variant),
            ]];
            if (! $request->wantsJson()) {
                session()->flash(self::PIXEL_FLASH, $pixel);
            }
        }

        return $this->toCheckout($request, $tracking, $pixel ?? []);
    }

    /**
     * Where Buy now goes next: the checkout page, or — asked for as JSON by the
     * pop-up that is already open over the page — the checkout itself in the
     * same answer, so she waits for one round trip instead of two.
     */
    protected function toCheckout(Request $request, MetaTrackingService $tracking, array $pixel = [])
    {
        if (! $request->wantsJson()) {
            return redirect()->route('checkout');
        }

        return response()->json([
            'props' => app(CheckoutController::class)->payload($request, $tracking, false),
            'count' => $this->cart->count(),
            'metaEvents' => $pixel,
        ]);
    }

    /** Session flash holding browser Pixel events for the next page (HandleInertiaRequests → metaEvents). */
    public const PIXEL_FLASH = 'meta_pixel_events';

    /** Add several products at once ("frequently bought together" bundle). */
    public function addMany(Request $request, MetaTrackingService $tracking)
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer'],
            // product id => variant id, for the pieces that come in sizes
            // (the shareable wishlist's "Add all to bag" — Nov 2026).
            // A variant product without one is still skipped, as before.
            'variants' => ['nullable', 'array'],
            'variants.*' => ['nullable', 'integer'],
            'redirect' => ['nullable', 'in:checkout'],
            // Optional event id the browser Pixel fired its AddToCart with.
            'event_id' => ['nullable', 'string', 'max:100'],
        ]);

        $products = Product::published()->whereIn('id', $data['product_ids'])->get();
        $toCheckout = ($data['redirect'] ?? null) === 'checkout';
        // The bundle's Buy now, pressed twice, doubled every piece in it — the
        // same fault as the buy box's Buy now, and the same cure. "Add
        // selected" still adds, as Add to cart does.
        $once = $toCheckout && DuplicateOrders::enabled();
        $added = 0;
        $already = 0;
        $bundleValue = 0.0;
        $firstProductId = null;
        $addedLines = [];
        foreach ($products as $product) {
            $variant = null;
            if ($product->has_variants) {
                $variantId = $data['variants'][$product->id] ?? null;
                $variant = $variantId ? ProductVariant::where('product_id', $product->id)
                    ->where('id', $variantId)->where('is_active', true)->first() : null;
                if (! $variant) {
                    continue; // variant products need explicit option selection
                }
            }
            if (! $once) {
                $this->cart->add($product, $variant, 1);
            } elseif ($this->cart->ensure($product, $variant, 1) === 0) {
                $already++;   // in the cart already — nothing added, nothing to report

                continue;
            }
            $bundleValue += (float) ($variant->price ?? $product->price);
            $firstProductId ??= $product->id;
            $addedLines[] = ['product' => $product, 'variant' => $variant, 'quantity' => 1];
            $added++;
        }

        // AddToCart for the bundle, which until 2026-09-17 reached Meta as
        // nothing: "Add selected" was the one way into the cart the Conversions
        // API never heard about. One event for the lines that actually went in
        // (not the ids that were asked for — a variant product is skipped
        // above), under the event id the browser Pixel used, deferred past the
        // response exactly like add().
        if ($added && filled($data['event_id'] ?? null)) {
            $bundleEventId = $data['event_id'];
            $bundleUser = $tracking->customerMatchData(auth('customer')->user());
            $bundleContext = MetaTrackingService::captureClientContext();
            app()->terminating(fn () => $tracking->addBundleToCart($addedLines, $bundleEventId, $bundleUser, $bundleContext));
        }

        // One funnel event for the bundle, not one per piece: the shopper made a
        // single decision, and counting it three times would flatter the
        // add-to-cart step. The value is the whole bundle.
        if ($added) {
            Visit::record('cart_add', [
                'product_id' => $firstProductId,
                'value' => round($bundleValue, 2),
            ]);
        }

        // "Buy now" sends the shopper straight to checkout with the selected
        // items — including a repeat press, whose pieces were all already in.
        if (($added || $already) && $toCheckout) {
            return redirect()->route('checkout');
        }

        // The mini-cart's JSON contract, for callers that add a whole set
        // with fetch and open the drawer (useCart().add).
        if ($request->expectsJson()) {
            return response()->json($this->miniPayload([
                'added' => $added === 1 ? '1 piece' : "$added pieces",
                'added_count' => $added,
            ]), $added ? 200 : 422);
        }

        return back()->with($added ? 'success' : 'error',
            $added ? "$added item(s) added to cart." : 'Nothing could be added (choose options on variant products).');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'string'],
            'qty' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $this->cart->update($data['key'], $data['qty']);

        if ($request->expectsJson()) {
            return response()->json($this->miniPayload());
        }

        return back();
    }

    public function remove(Request $request)
    {
        $this->cart->remove($request->string('key'));

        if ($request->expectsJson()) {
            return response()->json($this->miniPayload(['removed' => true]));
        }

        return back()->with('success', 'Item removed.');
    }

    public function applyCoupon(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);

        $typed = strtoupper(trim($request->string('code')));
        $coupon = Coupon::where('code', $typed)->first();

        // Someone reading a code off a text message types it with a space or
        // a dash in the middle as often as not. Try again without them rather
        // than telling her a code she holds is invalid.
        if (! $coupon && ($compact = preg_replace('/[^A-Z0-9]/', '', $typed)) !== '') {
            $coupon = Coupon::where('code', $compact)->first();
        }

        // Validate against the base the cart will actually apply it to (subtotal
        // after offers and member/personalised discounts), not the raw subtotal —
        // otherwise a coupon whose minimum spend only clears the raw figure gets
        // accepted here and then silently dropped, discounting nothing.
        if (! $coupon || ! $coupon->isValidFor($this->cart->couponBase(), $this->cart)) {
            return back()->with('error', 'This coupon can’t be applied to your cart (check the items, minimum spend or quantity).');
        }

        // Reserved codes: refuse a stranger here rather than letting the cart
        // show a discount that checkout will take back. The phone comes from
        // the checkout form when it has been typed, and from the login
        // otherwise; when neither is known this passes and PlaceOrder decides.
        $phone = $this->cart->checkoutPhone();

        if ($coupon->reservedForSomeoneElse($phone)) {
            return back()->with('error', 'This code is for a different phone number.');
        }

        // Per-customer cap (best-effort here; re-checked under a lock at checkout).
        if ($coupon->customerLimitReached($phone)) {
            return back()->with('error', 'You’ve already used this coupon the maximum number of times.');
        }

        $this->cart->applyCoupon($coupon);

        return back()->with('success', $coupon->free_shipping ? 'Coupon applied — free shipping unlocked!' : 'Coupon applied.');
    }

    public function removeCoupon(Request $request)
    {
        $this->cart->removeCoupon();

        // The checkout pop-up re-reads its own totals; sent "back" its DELETE
        // would be repeated on whatever page it is open over.
        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    /** Apply loyalty points to the cart (logged-in customers only). */
    public function applyPoints(Request $request)
    {
        $request->validate(['points' => ['required', 'integer', 'min:0']]);

        $customer = auth('customer')->user();
        if (! $customer) {
            return back()->with('error', 'Please log in to redeem points.');
        }

        $this->cart->redeemPoints((int) $request->integer('points'));
        $applied = $this->cart->redeemablePoints();

        if ($applied <= 0) {
            $this->cart->clearPoints();
            $min = app(LoyaltyService::class)->minRedeem();
            $msg = 'Not enough points to redeem (minimum '.$min.').';

            return $request->wantsJson() ? response()->json(['ok' => false, 'message' => $msg]) : back()->with('error', $msg);
        }

        $msg = $applied.' points applied — '.money($this->cart->pointsDiscount()).' off.';

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'message' => $msg, 'applied' => $applied])
            : back()->with('success', $msg);
    }

    public function removePoints(Request $request)
    {
        $this->cart->clearPoints();

        return $request->wantsJson() ? response()->json(['ok' => true]) : back();
    }
}
