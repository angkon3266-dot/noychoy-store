<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CustomerOffer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SavedCart;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Session-backed shopping cart. Lightweight — no DB rows until checkout.
 */
class CartService
{
    protected string $sessionKey = 'cart';

    protected string $couponKey = 'cart_coupon';

    protected string $pointsKey = 'cart_points';

    /**
     * The phone typed into the checkout form. Not an identity the shopper
     * proved — it is what she says her number is — but on a
     * cash-on-delivery store it is the only one an order carries, and it is
     * what assigned coupons are matched on.
     */
    protected string $phoneKey = 'checkout_phone';

    /**
     * Per-request memo. This service is a singleton, so one cart render used to
     * recompute the whole discount cascade a dozen times — `discount()` alone
     * cost 11 queries, six of them the identical member-usage count, because
     * couponBase() and baseBeforePoints() each re-derived every earlier stage.
     * Every mutating method clears this.
     */
    protected array $memo = [];

    /**
     * A second, independent cart in the same session, under its own keys.
     *
     * The chat assistant builds an order the shopper never put in her basket.
     * Pricing it through this class — rather than reimplementing the cascade —
     * is the only way its ladder rungs, quantity offers, member pricing and
     * free delivery come out identical to the website; giving it separate keys
     * is the only way doing so cannot disturb, or be disturbed by, whatever she
     * has already collected in the real cart.
     *
     * Safe because every collaborator (GiftLadder, Coupon, Offer,
     * CouponAutoApply) is handed the cart as an argument rather than resolving
     * the container singleton — so an instance made here prices itself, and
     * `new PlaceOrder($scoped)` writes an order from it.
     */
    public static function scoped(string $scope): static
    {
        $cart = new static;
        $cart->sessionKey = 'cart:'.$scope;
        $cart->couponKey = 'cart_coupon:'.$scope;
        $cart->pointsKey = 'cart_points:'.$scope;
        $cart->phoneKey = 'checkout_phone:'.$scope;

        return $cart;
    }

    protected function memo(string $key, \Closure $fn)
    {
        return $this->memo[$key] ??= $fn();
    }

    /** Drop memoised totals — called by every method that changes the cart. */
    protected function forgetMemo(): void
    {
        $this->memo = [];
        $this->spinGiftOut = null;
        $this->offerCache = null;
        $this->resolvedCustomerOffer = null;
        $this->customerOfferResolved = false;
        app(CouponAutoApply::class)->flush();
    }

    public function items(): Collection
    {
        return collect($this->lines());
    }

    /**
     * The raw cart lines, after putting a saved bag back if this session has
     * none yet. Every method that reads the lines to change them goes through
     * here: the first request of a new session can be the add itself (a tab
     * left open past the session's two hours), and writing the new piece over
     * an unread saved bag would lose the rest of it.
     */
    protected function lines(): array
    {
        $this->restoreSaved();

        return session($this->sessionKey, []);
    }

    public function add(Product $product, ?ProductVariant $variant, int $qty = 1): void
    {
        $qty = max(1, $qty);
        $key = static::lineKey($product->id, $variant?->id);
        $items = $this->lines();

        if (isset($items[$key])) {
            $items[$key]['qty'] += $qty;
        } else {
            $items[$key] = static::lineFor($product, $variant, $qty);
        }

        session([$this->sessionKey => $items]);
        $this->forgetMemo();
        $this->persist();
    }

    /**
     * Make sure the cart holds at least $qty of this piece, adding only what is
     * missing — Buy now's add while duplicate orders are stopped
     * (App\Support\DuplicateOrders).
     *
     * A second press finds the piece already there and adds nothing, so a
     * double tap, or Back from the checkout and Buy now again, no longer sends
     * two to the checkout. It never lowers a quantity the shopper chose: two
     * already in the cart stay two when Buy now asks for one.
     *
     * @return int pieces actually added (0 when the cart already had enough)
     */
    public function ensure(Product $product, ?ProductVariant $variant, int $qty = 1): int
    {
        $qty = max(1, $qty);
        $have = (int) ($this->lines()[static::lineKey($product->id, $variant?->id)]['qty'] ?? 0);

        if ($have >= $qty) {
            return 0;
        }

        $this->add($product, $variant, $qty - $have);

        return $qty - $have;
    }

    /**
     * The cart line add() would write for this product, variant and quantity.
     *
     * Public, static and clear of the session since 17 Sep 2026, so the
     * reward-ladder quote on the product page and in Frequently bought together
     * prices a hypothetical piece exactly as the cart will price the real one —
     * the variant's own price where it has one, the product's otherwise. Two
     * copies of that rule would drift, and the first sign would be a product
     * page promising a saving the cart does not give.
     *
     * @return array{key:string, product_id:int, variant_id:?int, name:string, slug:string, sku:?string,
     *               price:float, qty:int, attributes:array, image:?string, offers:array, category_id:?int, on_sale:bool}
     */
    public static function lineFor(Product $product, ?ProductVariant $variant, int $qty = 1): array
    {
        return [
            'key' => static::lineKey($product->id, $variant?->id),
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $variant?->sku ?? $product->sku,
            'price' => $variant?->effective_price ?? (float) $product->price,
            'qty' => max(1, $qty),
            'attributes' => $variant?->attributes ?? [],
            'image' => $product->thumbnail,
            'offers' => $product->offerTiers($variant),
            'category_id' => $product->category_id,
            'on_sale' => $product->is_on_sale,
        ];
    }

    /** Overwrite a line's snapshotted unit price (checkout re-validation). */
    public function repriceLine(string $key, float $price): void
    {
        $items = session($this->sessionKey, []);
        if (isset($items[$key])) {
            $items[$key]['price'] = $price;
            session([$this->sessionKey => $items]);
            $this->forgetMemo();
        }
    }

    /**
     * Overwrite a line's snapshotted quantity-offer tiers (checkout re-validation).
     *
     * Tiers are captured when the item is added, so a cart could otherwise carry
     * a withdrawn "buy 2, save 30%" offer for as long as the session lived.
     */
    public function refreshLineOffers(string $key, array $offers): void
    {
        $items = session($this->sessionKey, []);
        if (isset($items[$key])) {
            $items[$key]['offers'] = $offers;
            session([$this->sessionKey => $items]);
            $this->forgetMemo();
        }
    }

    /**
     * Stable signature of a line's offer tiers — min_qty and percent only, so a
     * JSON round-trip through the session (ints becoming floats and back) does
     * not read as a change.
     */
    public static function offerSignature(array $tiers): string
    {
        return collect($tiers)
            ->map(fn ($t) => ((int) ($t['min_qty'] ?? 1)).':'.number_format((float) ($t['percent'] ?? 0), 2, '.', ''))
            ->sort()->implode(',');
    }

    public function update(string $key, int $qty): void
    {
        $items = $this->lines();
        if (! isset($items[$key])) {
            return;
        }
        if ($qty <= 0) {
            unset($items[$key]);
        } else {
            $items[$key]['qty'] = $qty;
        }
        session([$this->sessionKey => $items]);
        $this->forgetMemo();
        $this->persist();
    }

    /**
     * The most of each cart line that can be bought, keyed by line, for the
     * quantity buttons in the drawer (owner, 2026-12-14) and on the checkout
     * (owner, 2026-12-28). The rules are checkout's own (PlaceOrder::validateLines):
     * a variant is limited by its stock, a product by its stock when stock is
     * tracked, and a pre-order by nothing. A line with no limit is left out;
     * 0 is a line that has sold out since it went in the bag.
     *
     * @return array<string, int>
     */
    public function stockCeilings(): array
    {
        $ceilings = [];
        foreach ($this->shelf() as [$item, $product, $variant]) {
            if (! $product || $product->isPreorderFor($variant)) {
                continue;
            }

            if ($variant) {
                $ceilings[$item['key']] = max(0, min(99, (int) $variant->stock_quantity));
            } elseif ($product->manage_stock) {
                $ceilings[$item['key']] = max(0, min(99, (int) $product->stock_quantity));
            }
        }

        return $ceilings;
    }

    /**
     * Each line's chosen options in words, and that it is a pre-order if it is
     * one ("Black, Pre-order"), as the bag and the checkout print them. Read
     * from the product as it is now: a bag is kept for weeks, and the stock may
     * have arrived since the piece went in.
     *
     * @return array<string, ?string> line key => words, null when there are none
     */
    public function lineOptions(string $glue = ', '): array
    {
        return array_map(function ($line) use ($glue) {
            [$item, $product, $variant] = $line;

            return collect($item['attributes'] ?? [])->map(fn ($v) => "$v")->values()
                ->when($product?->isPreorderFor($variant), fn ($c) => $c->push('Pre-order'))
                ->implode($glue) ?: null;
        }, $this->shelf());
    }

    /**
     * Every line with the product and variation behind it as they are now.
     *
     * @return array<string, array{0:array, 1:?Product, 2:?ProductVariant}>
     */
    protected function shelf(): array
    {
        $items = $this->items();
        if ($items->isEmpty()) {
            return [];
        }

        $products = Product::whereIn('id', $items->pluck('product_id')->filter()->unique())
            ->with('category:id,is_preorder')
            ->get(['id', 'category_id', 'manage_stock', 'stock_quantity', 'is_preorder', 'has_variants'])->keyBy('id');
        $variants = ProductVariant::whereIn('id', $items->pluck('variant_id')->filter()->unique())
            ->get(['id', 'stock_quantity', 'is_preorder'])->keyBy('id');

        return $items->mapWithKeys(fn ($item) => [$item['key'] => [
            $item,
            $products->get($item['product_id']),
            $item['variant_id'] ? $variants->get($item['variant_id']) : null,
        ]])->all();
    }

    public function remove(string $key): void
    {
        $items = $this->lines();
        unset($items[$key]);
        session([$this->sessionKey => $items]);
        $this->forgetMemo();
        $this->persist();
    }

    public function clear(): void
    {
        // An empty list rather than no list at all: "no list" is how
        // restoreSaved() recognises a new session, and a bag just emptied by
        // an order must not be looked up again on the next page.
        session()->forget([$this->couponKey, $this->pointsKey]);
        // The girl's free delivery was for this bag: an order (or emptying it) spends it.
        app(\App\Support\MascotDelivery::class)->forget();
        session([$this->sessionKey => []]);
        $this->forgetMemo();
        $this->persist();
    }

    // ── The bag outlives the session ────────────────────────────────────────
    //
    // A session ends after two idle hours, and the bag went with it: add a
    // piece in the morning, come back in the evening, find it empty (review of
    // 27 Dec 2026). The lines are now also kept in saved_carts under the
    // two-year visitor cookie and put back when a new session starts. Only the
    // shopper's own bag is kept: the assistant's scoped carts are not hers to
    // find later.

    /** The visitor cookie, or null where there is nobody to keep a bag for. */
    protected function savedCartOwner(): ?string
    {
        if ($this->sessionKey !== 'cart' || ! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }

        $token = request()->cookie('visitor_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Keep a copy of the bag as it now stands (or drop the copy when it is
     * empty). Never allowed to fail the cart change that called it.
     */
    protected function persist(): void
    {
        if (! $token = $this->savedCartOwner()) {
            return;
        }

        $items = collect(session($this->sessionKey, []))->map(fn ($line) => [
            'product_id' => (int) ($line['product_id'] ?? 0),
            'variant_id' => ($line['variant_id'] ?? null) ? (int) $line['variant_id'] : null,
            'qty' => max(1, (int) ($line['qty'] ?? 1)),
        ])->filter(fn ($line) => $line['product_id'] > 0)->values()->all();

        try {
            if ($items === []) {
                SavedCart::where('visitor_token', $token)->delete();

                return;
            }

            SavedCart::updateOrCreate(['visitor_token' => $token], [
                'items' => $items,
                'coupon_code' => session($this->couponKey) ?: null,
            ]);

            // Housekeeping without a scheduled job: now and then, drop the
            // copies nobody came back for.
            if (random_int(1, 200) === 1) {
                SavedCart::where('updated_at', '<', now()->subDays(SavedCart::KEEP_DAYS))->delete();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Put the saved bag back, once, at the start of a session.
     *
     * "Start of a session" is a session with no cart list at all; the list is
     * written here even when nothing was saved, so this costs one query per
     * session and none per page. Lines are rebuilt from the catalogue as it is
     * today (price, offers, picture), and a piece that is no longer published,
     * or whose variation is gone, is left out.
     */
    protected function restoreSaved(): void
    {
        if (session()->has($this->sessionKey) || ! $token = $this->savedCartOwner()) {
            return;
        }

        // A visitor whose cookie was made on this very request has no history.
        if (request()->attributes->get(\App\Http\Middleware\TrackVisit::FRESH)) {
            return;
        }

        $items = [];

        try {
            $saved = SavedCart::where('visitor_token', $token)
                ->where('updated_at', '>=', now()->subDays(SavedCart::KEEP_DAYS))
                ->first();

            foreach ((array) ($saved?->items ?? []) as $line) {
                $product = Product::published()->find($line['product_id'] ?? null);
                if (! $product) {
                    continue;
                }

                $variant = null;
                if (! empty($line['variant_id'])) {
                    $variant = ProductVariant::where('product_id', $product->id)
                        ->where('id', $line['variant_id'])->where('is_active', true)->first();
                    if (! $variant) {
                        continue;
                    }
                } elseif ($product->has_variants) {
                    continue;
                }

                $rebuilt = static::lineFor($product, $variant, min(99, max(1, (int) ($line['qty'] ?? 1))));
                $items[$rebuilt['key']] = $rebuilt;
            }

            // The code comes back with the bag; whether it still applies is
            // decided where it always is, in the discount cascade.
            if ($items !== [] && filled($saved->coupon_code) && ! session()->has($this->couponKey)) {
                session([$this->couponKey => $saved->coupon_code]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        session([$this->sessionKey => $items]);
        $this->forgetMemo();
    }

    public function count(): int
    {
        return (int) $this->items()->sum('qty');
    }

    public function isEmpty(): bool
    {
        return $this->items()->isEmpty();
    }

    public function subtotal(): float
    {
        return (float) $this->items()->sum(fn ($i) => $i['price'] * $i['qty']);
    }

    /**
     * Cart lines with the unlocked gift units removed — what the customer is
     * actually paying for. Every percentage stage below the gift in the
     * cascade prices against THIS, not items(): otherwise a 10% offer on a
     * ৳2,000-paid + ৳500-gift cart discounts 10% of ৳2,500 and the store
     * leaks pct × gift value on every stacked percentage.
     */
    public function discountableItems(): Collection
    {
        return $this->memo('discountable_items', function () {
            $items = $this->withCategories($this->items());
            $free = app(\App\Support\GiftLadder::class)->freeUnitsByLine($this);
            // The wheel's free gift is held out the same way (spinGiftHold()).
            if ($hold = $this->spinGiftHold()) {
                $free[$hold['key']] = ($free[$hold['key']] ?? 0) + 1;
            }
            if ($free === []) {
                return $items;
            }

            return $items
                ->map(function ($i) use ($free) {
                    $i['qty'] -= min((int) $i['qty'], $free[$i['key']] ?? 0);

                    return $i;
                })
                ->filter(fn ($i) => $i['qty'] > 0)
                ->values();
        });
    }

    /**
     * The spin wheel's free gift: one unit of the piece, held out of every
     * percentage stage, for the gift coupon alone to zero.
     *
     * The gift is a fixed coupon worth the piece's price, scoped to that
     * piece. Left in the discountable lines, the offers, quantity tiers and
     * member rates each took their percentage of it first, and the coupon
     * then still took its full price — the overflow coming off her other
     * pieces. A ৳1,000 ring and a ৳500 gift under a 20% offer cost ৳700, not
     * ৳800 (review, 2026-11-28). The reward ladder's own gift has always been
     * held out like this (GiftLadder::freeUnitsByLine()).
     *
     * Decided from the coupon row and the bag alone — never from the coupon's
     * validity, which is priced from these very lines. cascade() then checks
     * the gift coupon really applied, and prices again without the hold if it
     * did not (say the bag is under its minimum), so the gift is never held
     * out of the offers for nothing.
     *
     * @return array{key:string, coupon_id:int}|false
     */
    protected function spinGiftHold(): array|false
    {
        return $this->memo('spin_gift_hold', function () {
            $line = $this->spinGiftLine();
            if (! $line) {
                return false;
            }

            $ladderFree = app(\App\Support\GiftLadder::class)->freeUnitsByLine($this);
            $item = $this->items()->firstWhere('key', $line['key']);

            return $item && (int) $item['qty'] - ($ladderFree[$line['key']] ?? 0) >= 1 ? $line : false;
        });
    }

    /**
     * The bag line carrying the wheel's free gift, from the coupon row and the
     * bag alone — it never asks the reward ladder, because the ladder asks it:
     * the gift unit is not a piece she paid for, so it must not count towards
     * a rung (review, 2026-11-29 — a ৳1,000 ring plus a ৳500 wheel gift had
     * unlocked "2 pieces → 10% off", 10% of ৳1,500 included).
     *
     * @return array{key:string, coupon_id:int}|false
     */
    public function spinGiftLine(): array|false
    {
        return $this->memo('spin_gift_line', function () {
            $coupon = $this->storedCoupon();

            if (! $coupon || $coupon->source !== \App\Support\SpinWheel::SOURCE || $coupon->applies_to !== 'products'
                || isset($this->suppressedCoupons[$coupon->id]) || $coupon->id === $this->spinGiftOut || ! $coupon->is_active
                || $coupon->expires_at?->isPast()
                || ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit)) {
                return false;
            }

            $giftId = (int) (($coupon->product_ids ?? [])[0] ?? 0);

            foreach ($this->items() as $item) {
                if ((int) $item['product_id'] === $giftId && (int) $item['qty'] >= 1) {
                    return ['key' => $item['key'], 'coupon_id' => (int) $coupon->id];
                }
            }

            return false;
        });
    }

    /**
     * The gift unit this wheel coupon zeroes, as a one-unit line — what the
     * coupon is scoped to and priced from while the unit is held out of the
     * discountable lines. Null for any other coupon.
     */
    public function heldSpinGift(Coupon $coupon): ?Collection
    {
        $hold = $this->spinGiftHold();

        if (! $hold || $hold['coupon_id'] !== (int) $coupon->id) {
            return null;
        }

        $line = $this->withCategories($this->items())->firstWhere('key', $hold['key']);

        return $line ? collect([array_merge($line, ['qty' => 1])]) : null;
    }

    /**
     * Stamp each line with every category its product is filed under — the
     * primary one and any extra — so an offer scoped to categories covers a
     * line exactly when it covers the product's page (Offer::appliesToProduct).
     *
     * A line's own `category_id` is only the primary, snapshotted when it was
     * added. Once offer prices were printed on products (19 Sep 2026), a piece
     * filed under a second category would have listed at "20% off" and been
     * charged in full. Only looked up while something prices by category: an
     * offer, a member-discount override (MemberPricingService::percentFor)
     * or a live coupon scoped to categories (Coupon::itemEligible) — the last
     * two read only the primary until 2026-11-28, so a card and the cart
     * could quote one piece two ways.
     */
    protected function withCategories(Collection $items): Collection
    {
        $this->offerCache ??= Offer::active()->get();

        if ($items->isEmpty() || ! $this->pricesByCategory()) {
            return $items;
        }

        $ids = $items->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $primary = Product::withTrashed()->whereIn('id', $ids)->pluck('category_id', 'id');
        $filed = \Illuminate\Support\Facades\DB::table('category_product')
            ->whereIn('product_id', $ids)->get(['product_id', 'category_id'])->groupBy('product_id');

        return $items->map(function ($i) use ($primary, $filed) {
            $id = (int) $i['product_id'];
            $i['category_ids'] = collect([$primary[$id] ?? $i['category_id'] ?? null])
                ->merge(collect($filed[$id] ?? [])->pluck('category_id'))
                ->filter()->map(fn ($c) => (int) $c)->unique()->values()->all();

            return $i;
        });
    }

    /** Is anything live that prices a line by its categories? */
    protected function pricesByCategory(): bool
    {
        return $this->memo('prices_by_category', fn () => $this->offerCache->contains('applies_to', 'categories')
            // Guests too: the checkout tells them what registering would save.
            || app(MemberPricingService::class)->hasCategoryOverrides()
            || Coupon::byCategoryLive()
            || (bool) auth('customer')->user()?->offers()->live()->where('applies_to', 'categories')->exists());
    }

    // ── Quantity / bundle offers ────────────────────────────────────────────

    /** Best applicable offer percent for a single line, given its quantity. */
    public function lineOfferPercent(array $item): float
    {
        $best = 0.0;
        foreach ($item['offers'] ?? [] as $tier) {
            if (($item['qty'] ?? 0) >= ($tier['min_qty'] ?? PHP_INT_MAX)) {
                $best = max($best, (float) ($tier['percent'] ?? 0));
            }
        }

        return $best;
    }

    /** The offer tier currently applying to a line — used for its label. */
    public function lineOfferTier(array $item): ?array
    {
        $best = null;
        foreach ($item['offers'] ?? [] as $tier) {
            if (($item['qty'] ?? 0) >= ($tier['min_qty'] ?? PHP_INT_MAX)
                && (float) ($tier['percent'] ?? 0) >= (float) ($best['percent'] ?? 0)) {
                $best = $tier;
            }
        }

        return $best;
    }

    /** Money saved on a single line by its quantity offer. */
    public function lineOfferSaving(array $item): float
    {
        return round($item['price'] * $item['qty'] * $this->lineOfferPercent($item) / 100, 2);
    }

    /** Total saved across the cart from quantity/bundle offers (paid units only). */
    public function offerDiscount(): float
    {
        return (float) $this->discountableItems()->sum(fn ($i) => $this->lineOfferSaving($i));
    }

    // ── Automatic offers (Admin → Offers) ──────────────────────────────────

    protected ?Collection $offerCache = null;

    protected function isMember(): bool
    {
        return auth('customer')->check();
    }

    /** Base that order-level offers apply to: what is paid, after per-product offers. */
    protected function promoBase(): float
    {
        $paid = (float) $this->discountableItems()->sum(fn ($i) => $i['price'] * $i['qty']);

        return max(0, $paid - $this->offerDiscount());
    }

    /** All active offers whose conditions the current cart meets. */
    public function matchingOffers(): Collection
    {
        $this->offerCache ??= Offer::active()->get();
        $member = $this->isMember();

        return $this->offerCache->filter(fn (Offer $o) => $o->matches($this, $member))->values();
    }

    /**
     * Admin → Offers percentages, line by line.
     *
     * Every paid line takes the best offer that covers it and whose conditions
     * the cart meets, plus — for a signed-in customer — the best members-only
     * one on top. That is the pick the listed price makes
     * (App\Support\OfferPricing::offerFor), so a piece shown at ৳800 is charged
     * ৳800 whatever else is in the basket. It used to be the ONE offer worth
     * most across the whole cart, which let a 20% storewide offer overrule a
     * 30% category offer on the very pieces whose pages said 30% — harmless
     * while an offer was only a note, a broken promise once it is the price
     * (19 Sep 2026). Unrounded; promoByOffer() rounds.
     *
     * @return list<array{key:string, offer:Offer, amount:float}>
     */
    protected function promoLines(): array
    {
        return $this->memo('promo_lines', function () {
            // Best first; ties keep the admin's sort order.
            $offers = $this->matchingOffers()
                ->filter(fn (Offer $o) => $o->type === 'order_percent' && (float) $o->percent > 0)
                ->sortByDesc(fn (Offer $o) => (float) $o->percent);

            $lines = [];
            foreach ($offers->isEmpty() ? [] : $this->discountableItems() as $item) {
                foreach ([false, true] as $membersOnly) {
                    $best = $offers->first(fn (Offer $o) => $o->members_only === $membersOnly && $o->lineEligible($item));

                    if ($best) {
                        $lines[] = [
                            'key' => $item['key'],
                            'offer' => $best,
                            'amount' => $item['price'] * $item['qty'] * (float) $best->percent / 100,
                        ];
                    }
                }
            }

            return $lines;
        });
    }

    /**
     * What each offer takes off, before the cascade's cap — rounded per offer,
     * as a single percentage of its lines always was.
     *
     * @return array<int, float> offer id => amount
     */
    protected function promoByOffer(): array
    {
        return $this->memo('promo_by_offer', function () {
            $amounts = [];
            foreach ($this->promoLines() as $line) {
                $amounts[$line['offer']->id] = ($amounts[$line['offer']->id] ?? 0) + $line['amount'];
            }

            return array_map(fn ($amount) => round($amount, 2), $amounts);
        });
    }

    /** Auto-offer discount: every line's best offer, plus the members' one (stacks). */
    protected function rawPromoDiscount(): float
    {
        return $this->memo('promo_raw', fn () => round(min($this->promoBase(), array_sum($this->promoByOffer())), 2));
    }

    /**
     * The offer saving on one cart line as applied, for the tag under it —
     * "20% Flat Off · you save ৳250". Scaled like discountLines() when the
     * cascade's cap bites, and null when nothing reached the line (no offer
     * covers it, or an exclusive coupon displaced the offers).
     *
     * @return array{label:string, amount:float, ends:?int}|null
     */
    public function linePromo(string $key): ?array
    {
        $raw = array_sum($this->promoByOffer());
        $scale = $raw > 0 ? $this->promoDiscount() / $raw : 0.0;
        $mine = collect($this->promoLines())->where('key', $key);
        $amount = round($mine->sum('amount') * $scale, 2);

        if ($amount <= 0) {
            return null;
        }

        // Everyone's offer names the tag; a members-only one only adds to it.
        $offer = $mine->first()['offer'];

        return [
            'label' => $offer->badge_label ?: ($offer->title ?: \App\Support\OfferPricing::percentText((float) $offer->percent).'% off'),
            'amount' => $amount,
            // The deadline the cart counts down to, if the offer has one.
            'ends' => $offer->endsAtUnix(),
        ];
    }

    /** Auto-offer discount actually applied (capped to the remaining base). */
    public function promoDiscount(): float
    {
        return $this->cascade()['promo'];
    }

    /** Effective discount percentage (for display only). */
    public function promoPercent(): float
    {
        $base = $this->promoBase();

        return $base > 0 ? round($this->promoDiscount() / $base * 100, 1) : 0;
    }

    public function hasFreeShippingOffer(): bool
    {
        return $this->matchingOffers()->contains(fn (Offer $o) => $o->type === 'free_shipping');
    }

    /**
     * The full discount cascade, computed once per request.
     *
     * Discounts apply in order, and each is capped to whatever is LEFT of the
     * subtotal. That cap is the point: every stage used to compute against the
     * raw subtotal independently, so a 20% quantity offer plus a 20% coupon
     * took 20% of the original price twice, and a large enough stack drove
     * `discount` past `subtotal` — storing a negative profit and a total
     * floored at zero, i.e. a free order with free shipping.
     *
     * @return array{gift:float, offer:float, promo:float, member:float, customer:float,
     *               coupon:float, coupon_model:?Coupon, points:float,
     *               points_redeemed:int, base_before_coupon:float, total:float}
     */
    protected function cascade(): array
    {
        if (isset($this->memo['cascade'])) {
            return $this->memo['cascade'];
        }

        $result = $this->computeCascade();

        // The wheel's gift unit was held out of the offers for its coupon; if
        // that coupon did not apply after all, price again with it back in.
        // The gift coupon sits that second pass out: it already lost the first
        // one, priced fairly. Left in, the offers now took their percentage of
        // the gift unit, the other coupon could shrink below the gift's worth,
        // and the gift coupon then won with nothing held out — the double
        // discount the hold exists to stop (review, 2026-11-29).
        $hold = $this->spinGiftHold();
        if ($hold && (int) ($result['coupon_model']?->id ?? 0) !== $hold['coupon_id']) {
            $this->memo = [];
            $this->spinGiftOut = $hold['coupon_id'];
            $result = $this->computeCascade();
        }

        return $this->memo['cascade'] = $result;
    }

    /** One pass of the cascade — see cascade(). */
    protected function computeCascade(): array
    {
        return (function () {
            $remaining = $this->subtotal();

            // Take an amount off the remaining base, never more than is left.
            $take = function (float $amount) use (&$remaining): float {
                $amount = round(max(0, min($amount, $remaining)), 2);
                $remaining -= $amount;

                return $amount;
            };

            // The reward ladder goes first: its free gift zeroes a specific unit
            // outright, so every percentage further down applies to what is
            // actually paid, and its own money rungs are the store's standing
            // promise rather than a discount that competes with a coupon.
            $gift = $take($this->rawGiftDiscount());

            // An exclusive coupon does not stack — it competes with the other
            // discounts, and whichever saves the customer more is the one that
            // applies. Decided once, here, so every stage below agrees.
            [$stackOthers, $allowCoupon] = $this->exclusiveVerdict($remaining);

            $offer = $take($stackOthers ? $this->offerDiscount() : 0.0);
            $promo = $take($stackOthers ? $this->rawPromoDiscount() : 0.0);
            $member = $take($stackOthers ? $this->rawMemberSignupDiscount() : 0.0);
            $customer = $take($stackOthers ? $this->rawCustomerOfferDiscount() : 0.0);

            // The coupon is validated against — and limited to — what is left,
            // so "20% off" never means 20% of a price already discounted away.
            $baseBeforeCoupon = $remaining;
            $couponModel = $allowCoupon ? $this->couponFor($baseBeforeCoupon) : null;
            $couponWorth = $couponModel ? $couponModel->discountFor($baseBeforeCoupon, $this) : 0.0;
            // Her gift and her tip count in full only from the stacking
            // amount up; under it, only the biggest thing she gave does.
            if ($couponModel?->source === \App\Support\MascotGift::SOURCE && ($cap = $this->mascotCounts()['coupon']) !== null) {
                $couponWorth = min($couponWorth, $cap);
            }
            $coupon = $take($couponWorth);

            // Points are clamped to their own remaining base, in whole steps.
            $redeemed = $this->clampPoints($remaining);
            $points = $take(app(LoyaltyService::class)->pointsValue($redeemed));

            return [
                'gift' => $gift,
                'offer' => $offer,
                'promo' => $promo,
                'member' => $member,
                'customer' => $customer,
                'coupon' => $coupon,
                'coupon_model' => $couponModel,
                'points' => $points,
                'points_redeemed' => $redeemed,
                'base_before_coupon' => round($baseBeforeCoupon, 2),
                'total' => round($gift + $offer + $promo + $member + $customer + $coupon + $points, 2),
            ];
        })();
    }

    // ── Reward ladder (Admin → Offers) ─────────────────────────────────────

    /** Taka the unlocked ladder rungs take off: flat + percent + the free gift. */
    protected function rawGiftDiscount(): float
    {
        return $this->memo('gift_raw', fn () => app(\App\Support\GiftLadder::class)->discountFor($this));
    }

    /** Gift discount actually applied (first in the cascade, so never capped in practice). */
    public function giftDiscount(): float
    {
        return $this->cascade()['gift'];
    }

    /** Ladder progress payload for the cart page / mini-cart, or null. */
    public function giftProgress(): ?array
    {
        return $this->memo('gift_progress', fn () => app(\App\Support\GiftLadder::class)->progressFor($this));
    }

    /** Whether an unlocked ladder rung makes delivery free. */
    public function ladderFreeDelivery(): bool
    {
        return $this->memo('ladder_free_delivery', fn () => app(\App\Support\GiftLadder::class)->freeDeliveryFor($this));
    }

    /** The ladder rung the cart has climbed to (0 = none / ladder off). */
    public function ladderTier(): int
    {
        return $this->memo('ladder_tier', fn () => app(\App\Support\GiftLadder::class)->tierFor($this));
    }

    /**
     * Every unlocked ladder reward, for the order record.
     *
     * @return array<int, array{n:int, label:string, amount:float}>
     */
    public function ladderRewards(): array
    {
        return $this->memo('ladder_rewards', fn () => app(\App\Support\GiftLadder::class)->rewardsFor($this));
    }

    /**
     * Extra "thanks for registering" discount for logged-in customers (Admin →
     * Offers). Capped to 2 orders per rolling 7 days per customer.
     */
    protected function rawMemberSignupDiscount(): float
    {
        return $this->memo('member_raw', function () {
            $customer = auth('customer')->user();
            if (! $customer) {
                return 0.0;
            }
            $pricing = app(MemberPricingService::class);
            if (! $pricing->enabled()) {
                return 0.0;
            }
            // Cap: at most `max_uses` orders in a rolling `window_days` window per
            // customer (both editable in Admin → Offers). max_uses = 0 → no limit.
            $maxUses = (int) Setting::get('register_offer_max_uses', 2);
            if ($maxUses > 0) {
                $windowDays = max(1, (int) Setting::get('register_offer_window_days', 7));
                $usedInWindow = Order::where('customer_id', $customer->id)
                    ->where('created_at', '>=', now()->subDays($windowDays))
                    ->count();
                if ($usedInWindow >= $maxUses) {
                    return 0.0;
                }
            }

            // Per-line member discount so per-category / per-product overrides
            // apply. Paid units only — a free gift unit earns no member percent.
            $total = 0.0;
            foreach ($this->discountableItems() as $item) {
                $pct = $pricing->percentForLine((int) $item['product_id'], $item['category_ids'] ?? $item['category_id'] ?? null);
                if ($pct > 0) {
                    $total += $item['price'] * $item['qty'] * $pct / 100;
                }
            }

            return round($total, 2);
        });
    }

    /** Member discount actually applied (capped to the remaining base). */
    public function memberSignupDiscount(): float
    {
        return $this->cascade()['member'];
    }

    // ── Personalized customer offers (auto-applied best eligible) ──────────────

    /** The single best live personalized offer for the logged-in customer. */
    public function customerOffer(): ?CustomerOffer
    {
        if ($this->customerOfferResolved) {
            return $this->resolvedCustomerOffer;
        }
        $this->customerOfferResolved = true;
        $this->resolvedCustomerOffer = null;

        $customer = auth('customer')->user();
        if (! $customer) {
            return null;
        }

        $best = null;
        $bestAmount = -1.0;
        foreach ($customer->offers()->live()->get() as $offer) {
            $amount = $offer->discountFor($this);
            $value = $amount > 0 ? $amount : ($offer->grantsFreeShipping($this) ? 0.01 : -1);
            if ($value > $bestAmount) {
                $bestAmount = $value;
                $best = $offer;
            }
        }

        return $this->resolvedCustomerOffer = $best;
    }

    protected function rawCustomerOfferDiscount(): float
    {
        return round((float) ($this->customerOffer()?->discountFor($this) ?? 0), 2);
    }

    /** Personalised offer discount actually applied (capped to the remaining base). */
    public function customerOfferDiscount(): float
    {
        return $this->cascade()['customer'];
    }

    public function hasCustomerFreeShipping(): bool
    {
        return (bool) $this->customerOffer()?->grantsFreeShipping($this);
    }

    protected ?CustomerOffer $resolvedCustomerOffer = null;

    protected bool $customerOfferResolved = false;

    // ── Coupons ───────────────────────────────────────────────────────────
    public function applyCoupon(Coupon $coupon): void
    {
        session([$this->couponKey => $coupon->code]);
        $this->forgetMemo();
        $this->persist();
    }

    public function removeCoupon(): void
    {
        session()->forget($this->couponKey);
        $this->forgetMemo();
        $this->persist();
    }

    /**
     * What a coupon is actually calculated against: the subtotal after quantity
     * offers, auto offers, member and personalised discounts. Public so the
     * apply-coupon endpoint can validate against the SAME base the cart will
     * use — it used to check the raw subtotal, report "Coupon applied", then
     * silently drop the coupon when this lower base failed its minimum spend.
     */
    public function couponBase(): float
    {
        return $this->cascade()['base_before_coupon'];
    }

    /** The code she put on the cart (typed, or won on the spin wheel), if any. */
    public function storedCouponCode(): ?string
    {
        return session($this->couponKey) ?: null;
    }

    /** The coupon code sitting in the session, whatever its validity. */
    protected function storedCoupon(): ?Coupon
    {
        $code = session($this->couponKey);
        if (! $code) {
            return null;
        }

        return $this->memo('coupon_row', fn () => Coupon::where('code', $code)->first());
    }

    /**
     * The coupon this order gets: the better of the code she typed and the one
     * assigned to her, or null.
     *
     * Only one coupon ever applies. The owner's rule is that a coupon stacks
     * with the offers and the member discount — different things — but two
     * coupons compete, and the customer keeps whichever is worth more.
     */
    protected function couponFor(float $base): ?Coupon
    {
        $typed = $this->storedCoupon();

        if ($typed && (isset($this->suppressedCoupons[$typed->id]) || $typed->id === $this->spinGiftOut
            || ! $this->couponUsableHere($typed, $base))) {
            $typed = null;
        }

        $auto = app(CouponAutoApply::class)->bestFor($this->checkoutPhone(), $this, $base);

        if ($auto && isset($this->suppressedCoupons[$auto->id])) {
            $auto = null;
        }

        if (! $typed) {
            return $auto;
        }
        if (! $auto || $auto->is($typed)) {
            return $typed;
        }

        // Delivery counts on both sides, for the same reason it does in
        // exclusiveVerdict(): a code worth 5% and free delivery beats a flat
        // 10% on a small order.
        $worth = fn (Coupon $c) => $c->discountFor($base, $this) + $this->couponShippingValue($c);

        // Ties go to the code she typed — she went to the trouble, and the
        // assigned one is still there for her next order.
        return $worth($auto) > $worth($typed) ? $auto : $typed;
    }

    /** Is this coupon valid for this cart, and allowed for whoever is shopping? */
    protected function couponUsableHere(Coupon $coupon, float $base): bool
    {
        if (! $coupon->isValidFor($base, $this)) {
            return false;
        }

        // A reserved code is judged against the *logged-in* customer only, not
        // the checkout phone — deliberately, and not an oversight.
        //
        // Dropping it here for a guest would be worse than leaving it: she was
        // shown a discounted total, and a silently smaller discount at the last
        // step means the rider asks for a number she never agreed to. PlaceOrder
        // refuses the order outright instead, with an explanation, which is the
        // behaviour the reserved-code feature was built around.
        return ! $coupon->reservedForSomeoneElse(auth('customer')->user()?->phone);
    }

    /**
     * Who is checking out, as far as the cart knows.
     *
     * The phone from the checkout form once it has been entered (captured by
     * LeadController the moment it is typed), falling back to the logged-in
     * customer's own. This is the identity everything personal keys on: on a
     * cash-on-delivery store almost nobody logs in, so a session login is not
     * an identity the shop can rely on having.
     */
    public function checkoutPhone(): ?string
    {
        $phone = session($this->phoneKey) ?: auth('customer')->user()?->phone;

        return filled($phone) ? bd_phone((string) $phone) : null;
    }

    /**
     * Was the applied coupon assigned rather than typed?
     *
     * The two fail differently. A typed code that turns out to be spent has to
     * bounce the customer — she chose it and the total she agreed to depends on
     * it. An assigned one she never asked for should simply fall away.
     */
    public function couponIsAutoApplied(): bool
    {
        $coupon = $this->coupon();

        return $coupon !== null && $coupon->code !== session($this->couponKey);
    }

    /**
     * Take a coupon out of the running for the rest of this request.
     *
     * Used when the row lock at checkout finds an assigned coupon was spent
     * between pricing and writing: the order re-prices without it instead of
     * failing in the customer's face over a discount she never asked for.
     *
     * @var array<int,true>
     */
    protected array $suppressedCoupons = [];

    /**
     * The wheel's gift coupon, sitting out cascade()'s second pass. Reset
     * with the memo, so a changed bag gets a fresh first pass.
     */
    protected ?int $spinGiftOut = null;

    public function suppressCoupon(int $couponId): void
    {
        $this->suppressedCoupons[$couponId] = true;
        $this->forgetMemo();
    }

    /** Remember who is checking out, so assigned coupons can find them. */
    public function rememberCheckoutPhone(?string $phone): void
    {
        if (blank($phone)) {
            session()->forget($this->phoneKey);

            return;
        }

        session([$this->phoneKey => bd_phone($phone)]);
        $this->forgetMemo();
    }

    /**
     * Whether the other discounts stack, and whether the coupon applies.
     *
     * Only an exclusive coupon changes anything here: it is weighed against
     * everything it would otherwise stack on top of, and the larger saving
     * wins. The milestone gift and redeemed points are deliberately outside
     * the comparison — the gift is a physical item already in the cart, and
     * points are the customer's own currency, not a discount the shop chose
     * to give.
     *
     * @return array{0:bool,1:bool} [stack the other discounts?, allow the coupon?]
     */
    protected function exclusiveVerdict(float $base): array
    {
        // The winning coupon, typed or assigned — an auto-applied exclusive
        // has to be weighed exactly like a typed one, or it would quietly stack
        // on discounts it was meant to replace.
        $coupon = $this->couponFor($base);

        if (! $coupon || ! $coupon->is_exclusive) {
            return [true, true];
        }

        $others = $this->offerDiscount()
            + $this->rawPromoDiscount()
            + $this->rawMemberSignupDiscount()
            + $this->rawCustomerOfferDiscount();

        // Delivery counts. A coupon that loses is dropped whole — including
        // its free_shipping — so weighing money against money would discard a
        // "5% and free delivery" code in favour of a 10% offer that leaves her
        // paying the courier, and then tell her the offer saved her more.
        $alone = $coupon->discountFor($base, $this) + $this->couponShippingValue($coupon);

        // Ties go to the existing discounts: they need no code typed, and a
        // coupon left unspent can still be used on another order.
        return $alone > round($others, 2) ? [false, true] : [true, false];
    }

    /**
     * What this coupon's free delivery is actually worth right now — nothing
     * if the cart already ships free for some other reason.
     *
     * Deliberately does not call shipping()/hasFreeShipping(): both read
     * coupon(), which is resolved by the cascade this feeds.
     */
    /**
     * Public face of couponShippingValue, for the auto-apply resolver: it has
     * to compare candidates the same way exclusiveVerdict() does, or a coupon
     * carrying free delivery would be judged on its percentage alone.
     */
    public function deliveryValueOf(Coupon $coupon): float
    {
        return $this->couponShippingValue($coupon);
    }

    protected function couponShippingValue(Coupon $coupon): float
    {
        if (! $coupon->free_shipping) {
            return 0.0;
        }
        if ($this->hasFreeShippingOffer() || $this->hasCustomerFreeShipping() || $this->ladderFreeDelivery() || $this->hasMascotFreeDelivery()) {
            return 0.0;
        }
        $threshold = free_shipping_threshold();
        if ($threshold !== null && $this->subtotal() >= $threshold) {
            return 0.0;
        }

        // The zone is unknown in the cart, so value it at the rate most
        // customers pay (the one flat charge while the zone picker is off).
        return \App\Support\DeliveryZone::rate(false);
    }

    /**
     * Why an applied code is showing no discount, in the customer's words.
     *
     * An exclusive coupon that loses the comparison is silently dropped from
     * the totals. Without this the shopper types the code from her SMS, sees
     * the total not move, and assumes the code is broken.
     */
    public function couponNotice(): ?string
    {
        $coupon = $this->storedCoupon();

        if (! $coupon || $this->isEmpty()) {
            return null;
        }

        if ($coupon->reservedForSomeoneElse($this->checkoutPhone())) {
            return 'Code '.$coupon->code.' is for a different phone number.';
        }

        // She typed a code but an assigned one is worth more, so the total moved
        // by an amount her code does not explain. Say which one won.
        $winner = $this->coupon();
        if ($winner && ! $winner->is($coupon)) {
            return 'Code '.$coupon->code.' was not used — the discount already on this order saves you more.';
        }

        if ($coupon->source === \App\Support\MascotGift::SOURCE && ($waiting = $this->mascotNotice())) {
            return $waiting;
        }

        if ($coupon->is_exclusive && $this->couponDiscount() <= 0 && $this->discount() > 0) {
            return 'Code '.$coupon->code.' is saved for another order — the offers already on this one save you more.';
        }

        return null;
    }

    public function coupon(): ?Coupon
    {
        return $this->cascade()['coupon_model'];
    }

    /** Discount from the applied coupon only. */
    public function couponDiscount(): float
    {
        return $this->cascade()['coupon'];
    }

    // ── Loyalty points redemption ───────────────────────────────────────────

    /** Customer requests to redeem N points (snapped/clamped when read). */
    public function redeemPoints(int $points): void
    {
        session([$this->pointsKey => max(0, $points)]);
        $this->forgetMemo();
    }

    public function clearPoints(): void
    {
        session()->forget($this->pointsKey);
        $this->forgetMemo();
    }

    /** Whole points redeemable against a given remaining base (0 for guests). */
    protected function clampPoints(float $base): int
    {
        $loyalty = app(LoyaltyService::class);
        if (! $loyalty->enabled()) {
            return 0;
        }
        $customer = auth('customer')->user();
        $requested = (int) session($this->pointsKey, 0);
        if (! $customer || $requested <= 0) {
            return 0;
        }

        return $loyalty->clampRedeemable($requested, (int) $customer->points, $base);
    }

    /** Whole points that will actually be redeemed for this cart (0 for guests). */
    public function redeemablePoints(): int
    {
        return $this->cascade()['points_redeemed'];
    }

    /** Taka value of the redeemed points. */
    public function pointsDiscount(): float
    {
        return $this->cascade()['points'];
    }

    /** Total discount — capped, so it can never exceed the subtotal. */
    public function discount(): float
    {
        return $this->cascade()['total'];
    }

    /**
     * Human-readable breakdown of why a discount was applied, so customers
     * understand each saving. Each entry: ['label' => string, 'amount' => float].
     *
     * @return array<int, array{label:string, amount:float}>
     */
    public function discountLines(): array
    {
        $lines = [];
        $cascade = $this->cascade();

        // One line per unlocked ladder rung that is worth money, so the
        // customer sees where each saving came from. The ladder goes first in
        // the cascade, so these amounts are never scaled.
        if ($cascade['gift'] > 0) {
            foreach (app(\App\Support\GiftLadder::class)->discountLinesFor($this) as $line) {
                $lines[] = $line;
            }
        }

        // One line per offer that took something off — everyone's offers, then
        // the members' — shown at the amount actually applied: when the cap
        // bites, the raw amounts are scaled down so the breakdown still adds
        // up to discount() instead of over-explaining the saving.
        $byOffer = $this->promoByOffer();
        $rawPromo = array_sum($byOffer);
        $scale = $rawPromo > 0 ? $cascade['promo'] / $rawPromo : 0.0;
        $offers = collect($this->promoLines())->pluck('offer')->keyBy('id');
        arsort($byOffer);

        foreach ([false, true] as $membersOnly) {
            foreach ($byOffer as $id => $raw) {
                $offer = $offers[$id];
                if ($offer->members_only !== $membersOnly || round($raw * $scale, 2) <= 0) {
                    continue;
                }

                $lines[] = [
                    'label' => $membersOnly
                        ? ($offer->title ?: 'Member discount').' · members'
                        : ($offer->title ?: \App\Support\OfferPricing::percentText((float) $offer->percent).'% off'),
                    'amount' => round($raw * $scale, 2),
                ];
            }
        }

        if ($cascade['offer'] > 0) {
            $lines[] = ['label' => 'Quantity / bundle offer', 'amount' => $cascade['offer']];
        }

        if ($this->memberSignupDiscount() > 0) {
            $pct = (float) Setting::get('register_offer_percent', config('loyalty.register_discount_percent', 0));
            $label = 'Member discount'.($pct > 0 ? ' ('.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% off)' : '');
            $lines[] = ['label' => $label, 'amount' => round($this->memberSignupDiscount(), 2)];
        }

        if (($cOffer = $this->customerOffer()) && $this->customerOfferDiscount() > 0) {
            $lines[] = ['label' => ($cOffer->title ?: 'Your exclusive offer').' · for you', 'amount' => round($this->customerOfferDiscount(), 2)];
        }

        if (($coupon = $this->coupon()) && $this->couponDiscount() > 0) {
            $lines[] = ['label' => 'Coupon '.$coupon->code, 'amount' => round($this->couponDiscount(), 2)];
        }

        if ($this->pointsDiscount() > 0) {
            $lines[] = ['label' => $this->redeemablePoints().' points redeemed', 'amount' => round($this->pointsDiscount(), 2)];
        }

        return $lines;
    }

    /**
     * Free delivery the girl gave this visitor (Support/MascotDelivery): a
     * promise on the session, read here so the bag, the checkout and the
     * order all charge the same.
     */
    public function hasMascotFreeDelivery(): bool
    {
        return app(\App\Support\MascotDelivery::class)->held() && $this->mascotCounts()['delivery'];
    }

    /** A bag at the store's free-delivery amount: the one she sets the fireworks off for (MascotDelivery::big). */
    public function mascotBigBag(): bool
    {
        return $this->memo('mascot_big_bag', fn () => app(\App\Support\MascotDelivery::class)->big($this));
    }

    /**
     * Which of the girl's gifts count on this bag (Support/MascotGift::counts):
     * all of them from the stacking amount up, the single biggest under it.
     * Uses nothing that needs the discounts worked out, because working them
     * out asks this.
     *
     * @return array{coupon: ?float, delivery: bool, stacked: bool}
     */
    public function mascotCounts(): array
    {
        return $this->memo('mascot_counts', function () {
            $threshold = free_shipping_threshold();
            $freeAnyway = $this->hasFreeShippingOffer() || $this->hasCustomerFreeShipping() || $this->ladderFreeDelivery()
                || ($threshold !== null && $this->subtotal() >= $threshold);

            return app(\App\Support\MascotGift::class)->counts($this, app(\App\Support\MascotDelivery::class)->held(), $freeAnyway);
        });
    }

    /**
     * Her gifts that are waiting for a bigger bag, in the shopper's words, or
     * null. Shown where a code's notice is shown.
     */
    public function mascotNotice(): ?string
    {
        if ($this->isEmpty() || $this->mascotCounts()['stacked']) {
            return null;
        }
        $gift = app(\App\Support\MascotGift::class);
        $parts = $gift->parts();
        $given = (int) ($parts['gift'] > 0) + (int) ($parts['tip'] > 0) + (int) app(\App\Support\MascotDelivery::class)->held();
        if ($given < 2) {
            return null;
        }
        $more = max(0, $gift->stackMin() - $this->subtotal());

        return 'Add '.money($more).' more and all her gifts count together. Until then the biggest one is on this order.';
    }

    /** True if free delivery is currently unlocked (coupon, offer, ladder rung, the girl's promise or threshold). */
    public function hasFreeShipping(): bool
    {
        if ($this->coupon()?->free_shipping || $this->hasFreeShippingOffer() || $this->hasCustomerFreeShipping() || $this->ladderFreeDelivery() || $this->hasMascotFreeDelivery()) {
            return true;
        }
        $threshold = free_shipping_threshold();

        return $threshold !== null && $this->subtotal() >= $threshold;
    }

    /**
     * Almost-unlocked offers to nudge the customer ("Add ৳X more to get …").
     *
     * @return array<int, string>
     */
    public function offerHints(): array
    {
        $hints = [];
        $member = $this->isMember();
        $subtotal = $this->subtotal();

        foreach (Offer::active()->get() as $offer) {
            if ($offer->members_only && ! $member) {
                continue;
            }
            if ($offer->matches($this, $member)) {
                continue; // already applied
            }
            // No "Add ৳X more to unlock free delivery" (owner, 2026-12-16):
            // free delivery is still given when earned, just not chased.
            if ($offer->type === 'free_shipping') {
                continue;
            }
            if ($offer->min_subtotal !== null) {
                $base = $offer->applies_to === 'all' ? $subtotal : $offer->eligibleSubtotal($this);
                $remaining = $offer->remainingToUnlock($base);
                if ($remaining > 0 && $remaining <= max(1500, (float) $offer->min_subtotal)) {
                    $reward = $offer->type === 'free_shipping' ? 'free delivery' : ($offer->title ?: 'a discount');
                    $hints[] = 'Add '.money($remaining).' more to unlock '.$reward.'.';
                }
            }
        }

        return array_slice($hints, 0, 2);
    }

    public function shipping(bool $insideDhaka = false): float
    {
        // Free shipping from a coupon, an active offer or an unlocked ladder
        // rung overrides everything.
        if ($this->coupon()?->free_shipping || $this->hasFreeShippingOffer() || $this->hasCustomerFreeShipping() || $this->ladderFreeDelivery() || $this->hasMascotFreeDelivery()) {
            return 0.0;
        }
        $threshold = free_shipping_threshold();
        if ($threshold !== null && $this->subtotal() >= $threshold) {
            return 0.0;
        }

        // Rates come from Admin → Settings (so they always match what the
        // checkout page shows), with config/.env as the fallback default.
        // With the zone picker off (Admin → Settings) every order pays the
        // one flat charge instead.
        return \App\Support\DeliveryZone::rate($insideDhaka);
    }

    public function total(bool $insideDhaka = false): float
    {
        return max(0, $this->subtotal() - $this->discount() + $this->shipping($insideDhaka));
    }

    /**
     * What free delivery is worth on this cart.
     *
     * The zone is not known until checkout, so this is the LOWER of the two
     * rates: a saving quoted to a customer should be one she is certain to
     * get, never the best case. Inside Dhaka ৳80 / outside ৳90 means free
     * delivery is worth "at least ৳80".
     */
    public function deliveryRate(): float
    {
        $inside = \App\Support\DeliveryZone::rate(true);
        $outside = \App\Support\DeliveryZone::rate(false);

        return round(max(0.0, min($inside, $outside)), 2);
    }

    /**
     * Delivery as it stands in this cart's total: nothing once it is free (or
     * the cart is empty), the charge otherwise. The lower rate while the zones
     * cost different amounts and she has not picked hers yet, as deliveryRate().
     */
    public function deliveryCharge(): float
    {
        return $this->isEmpty() || $this->hasFreeShipping() ? 0.0 : $this->deliveryRate();
    }

    /**
     * What this cart comes to: pieces − discounts + delivery. The bag, the cart
     * page and the checkout all show this sum (owner, 2026-12-24: the cart's
     * "estimated total" left delivery out, and checkout then asked for more).
     */
    public function grandTotal(): float
    {
        return round(max(0.0, $this->subtotal() - $this->discount()) + $this->deliveryCharge(), 2);
    }

    /** The delivery charge this cart is not paying — 0 when it still would. */
    public function deliverySaving(): float
    {
        return $this->isEmpty() || ! $this->hasFreeShipping() ? 0.0 : $this->deliveryRate();
    }

    /**
     * Everything the cart has saved, for display only: money off the pieces
     * PLUS the delivery charge once delivery is free. Deliberately separate
     * from discount(), which is money that comes off the order total —
     * delivery is a line of its own, and adding it there would bill wrong.
     *
     * Free delivery on its own is not a saving to announce (owner, 2026-12-25:
     * "if only delivery charge is free, don't show you are saving amount") —
     * the delivery line already says Free. Checkout.jsx follows the same rule.
     */
    public function totalSaved(): float
    {
        $pieces = $this->compareAtSaving() + $this->discount();

        return $pieces < 1 ? 0.0 : round($pieces + $this->deliverySaving(), 2);
    }

    /**
     * Per line, the compare-at ("was") price the shop prints above the real
     * one, for each line on a markdown: [key => unit compare-at]. Read fresh,
     * not from the session snapshot, so a markdown ended since the add no
     * longer counts. The rule is the product page's (Product.jsx): a variant's
     * own compare-at, the product's otherwise, only when above the unit price,
     * and never on a line under a live Admin → Offers deal, whose page strikes
     * the regular price instead.
     *
     * @return array<string, float>
     */
    public function compareAtPrices(): array
    {
        return $this->memo('compare_at_prices', function () {
            $items = $this->items();
            if ($items->isEmpty()) {
                return [];
            }
            $products = Product::whereIn('id', $items->pluck('product_id')->unique())->get(['id', 'compare_at_price'])->keyBy('id');
            $variants = ProductVariant::whereIn('id', $items->pluck('variant_id')->filter()->unique())->get(['id', 'compare_at_price'])->keyBy('id');

            $out = [];
            foreach ($items as $i) {
                $compare = (float) ($i['variant_id']
                    ? $variants->get($i['variant_id'])?->compare_at_price
                    : $products->get($i['product_id'])?->compare_at_price);
                if ($compare > (float) $i['price'] && ! $this->linePromo($i['key'])) {
                    $out[$i['key']] = round($compare, 2);
                }
            }

            return $out;
        });
    }

    /**
     * What the markdowns are worth: compare-at less the price, times the
     * quantity, over every marked-down line. Display only, like totalSaved():
     * the cart is already priced at the lower figure, so nothing here bills.
     */
    public function compareAtSaving(): float
    {
        $compare = $this->compareAtPrices();

        return round((float) $this->items()->sum(fn ($i) => isset($compare[$i['key']])
            ? ($compare[$i['key']] - (float) $i['price']) * $i['qty'] : 0), 2);
    }

    protected static function lineKey(int $productId, ?int $variantId): string
    {
        return $productId.':'.($variantId ?? '0');
    }
}
