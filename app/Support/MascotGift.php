<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Order;
use App\Services\CartService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;

/**
 * The girl's gift (owner, 27 Dec 2026: "if nobody buys anything and browses
 * for long, she can give a ৳50 gift and say: here, take ৳50, buy something at
 * least … after the gift it sits at the cart and keeps turning; add something
 * and it is deducted by itself").
 *
 * A shopper on a phone with an empty bag, who has been looking round for a
 * while, is handed one small amount off. Claiming it mints an ordinary
 * single-use coupon (`coupons.source = 'mascot_gift'`, code `GIFT…`) and puts
 * it on the cart, so CartService and PlaceOrder need no knowledge of it: the
 * same shape as the spin wheel's prizes and the checkout's last-chance offer.
 * It waits on the (empty) bag and comes off the first piece added.
 *
 * Once per visitor (session + cookie), once per phone number across every
 * code it ever minted, and never on top of a code already on the cart.
 *
 * Her purse (owner, 27 Dec 2026: "grab and shake her and she throws up the
 * ৳50 … pull her down and she fines ৳2 … swing her and, pleased, she tips
 * ৳10, once … 50 / 10 / free delivery may stack when the value is over
 * 1500"). The gift, the tip and the fines are parts of the one code: its
 * value is gift + tip − fines, never below nothing, so a fine only ever
 * takes back what she gave and no price goes up. A fine before she has given
 * anything is owed, and comes off what she gives next.
 *
 * Under the stacking amount only the biggest single thing she gave counts
 * (free delivery, the gift or the tip); from it upward they all do. See
 * counts(), which CartService asks before it honours either.
 */
class MascotGift
{
    public const SOURCE = 'mascot_gift';

    protected const SESSION_KEY = 'mascot_gift';

    protected const PARTS_KEY = 'mascot_gift_parts';

    protected const COOKIE = 'nc_gift';

    protected const TIP_COOKIE = 'nc_tip';

    /** How many times one visitor can be fined: after that she just sulks. */
    public const MAX_FINES = 5;

    protected const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function enabled(): bool
    {
        return (bool) theme('mascot_girl', true) && (bool) theme('mascot_gift', true) && $this->amount() > 0;
    }

    public function amount(): float
    {
        return max(0, min(1000, (float) (theme('mascot_gift_amount') ?? 50)));
    }

    /** What she tips a shopper who swings her (0 switches it off). */
    public function tipAmount(): float
    {
        return max(0, min(500, (float) (theme('mascot_tip_amount') ?? 10)));
    }

    /** What pulling her down costs, out of her own gifts (0 switches it off). */
    public function fineAmount(): float
    {
        return max(0, min(50, (float) (theme('mascot_fine_amount') ?? 2)));
    }

    /** From this bag value her gift, her tip and her free delivery all count together (0 = always). */
    public function stackMin(): float
    {
        return max(0, (float) (theme('mascot_stack_min') ?? 1500));
    }

    /**
     * How long the screen stands untouched, the bag empty, before she gives
     * it (owner, 27 Dec 2026: "after one idle minute she gives the ৳50").
     */
    public function afterSeconds(): int
    {
        return (int) max(20, min(3600, round((float) (theme('mascot_gift_minutes') ?? 1) * 60)));
    }

    public function validHours(): int
    {
        return max(1, min(720, (int) (theme('mascot_gift_hours') ?? 24)));
    }

    /**
     * For every storefront page: `offer` while she may still give it, `held`
     * once it has been given and is waiting on (or already off) the bag.
     *
     * @return array{offer: ?array, held: ?array}
     */
    public function forChrome(CartService $cart): array
    {
        if (! $this->enabled()) {
            return ['offer' => null, 'held' => null, 'tip' => null, 'fine' => null, 'stack' => null];
        }

        $coupon = $this->coupon($cart);
        $parts = $this->parts();
        // Her own code may be added to; anybody else's is left alone.
        $free = $coupon !== null || $cart->storedCouponCode() === null;

        $offer = $free && ! $this->hadGift() ? [
            'amount' => (int) round($this->amount()),
            'text' => money($this->amount()),
            'after' => $this->afterSeconds(),
            'url' => route('mascot.gift'),
        ] : null;

        $tip = $free && $this->tipAmount() > 0 && ! $this->hadTip() ? [
            'amount' => (int) round($this->tipAmount()),
            'text' => money($this->tipAmount()),
            'url' => route('mascot.tip'),
        ] : null;

        $fine = $this->fineAmount() > 0 && $parts['pulls'] < self::MAX_FINES ? [
            'amount' => (int) round($this->fineAmount()),
            'text' => money($this->fineAmount()),
            'url' => route('mascot.fine'),
        ] : null;

        $min = $this->stackMin();

        return [
            'offer' => $offer,
            'held' => $coupon ? $this->held($coupon, $cart) : null,
            'tip' => $tip,
            'fine' => $fine,
            'stack' => $min > 0 ? ['min' => (int) round($min), 'text' => money($min)] : null,
        ];
    }

    /**
     * What is in her purse for this visitor: the gift and the tip that are in
     * the live code, the fines against it, and how often she has been pulled.
     *
     * @return array{gift: float, tip: float, fines: float, pulls: int}
     */
    public function parts(): array
    {
        $p = session(self::PARTS_KEY);
        if (! is_array($p)) {
            // A gift from before the purse: the whole code is the gift.
            $p = filled(session(self::SESSION_KEY)) ? ['gift' => $this->amount()] : [];
        }

        return [
            'gift' => max(0, (float) ($p['gift'] ?? 0)),
            'tip' => max(0, (float) ($p['tip'] ?? 0)),
            'fines' => max(0, (float) ($p['fines'] ?? 0)),
            'pulls' => max(0, (int) ($p['pulls'] ?? 0)),
        ];
    }

    /** Her code, while it is on this cart and can still be spent. */
    protected function coupon(CartService $cart): ?Coupon
    {
        $code = session(self::SESSION_KEY);

        return filled($code) && $cart->storedCouponCode() === $code ? $this->live((string) $code) : null;
    }

    protected function hadGift(): bool
    {
        return filled(session(self::SESSION_KEY)) && ! is_array(session(self::PARTS_KEY))
            || (bool) (session(self::PARTS_KEY)['had_gift'] ?? false)
            || filled(request()->cookie(self::COOKIE));
    }

    protected function hadTip(): bool
    {
        return (bool) (session(self::PARTS_KEY)['had_tip'] ?? false) || filled(request()->cookie(self::TIP_COOKIE));
    }

    /**
     * Write the purse down and make her code worth it: gift + tip − fines.
     * The code is minted the first time there is something in it. A purse
     * whose code is gone (spent on an order, or taken off the cart) starts
     * again from nothing, keeping only what she must not give twice.
     */
    protected function settle(CartService $cart, array $parts, array $adding, array $had = []): ?Coupon
    {
        $hadGift = ($had['gift'] ?? false) || $this->hadGift();
        $hadTip = ($had['tip'] ?? false) || $this->hadTip();

        $coupon = $this->coupon($cart);
        if (! $coupon && filled(session(self::SESSION_KEY))) {
            // Her old code is gone: keep only what is being put in now.
            $parts = array_intersect_key($parts, array_flip($adding))
                + ['gift' => 0.0, 'tip' => 0.0, 'fines' => 0.0, 'pulls' => $parts['pulls']];
            session()->forget(self::SESSION_KEY);
        }

        $worth = round(max(0, $parts['gift'] + $parts['tip'] - $parts['fines']), 2);

        if ($coupon) {
            $coupon->update(['value' => $worth, 'label' => 'A gift from us · '.money($worth).' off']);
        } elseif ($parts['gift'] + $parts['tip'] > 0) {
            $coupon = $this->mint($worth);
            $cart->applyCoupon($coupon);
            session([self::SESSION_KEY => $coupon->code]);
        }

        session([self::PARTS_KEY => [
            'gift' => (float) $parts['gift'], 'tip' => (float) $parts['tip'],
            'fines' => (float) $parts['fines'], 'pulls' => (int) $parts['pulls'],
            'had_gift' => $hadGift, 'had_tip' => $hadTip,
        ]]);

        return $coupon;
    }

    /**
     * What counts on this cart (owner: "50 / 10 / free delivery may stack
     * when the value is over 1500"). From the stacking amount up, all of it.
     * Under it, only the single biggest: free delivery, the gift, or the tip.
     *
     * `coupon` is the most her code may take off (null = all of it) and
     * `delivery` whether her free delivery is honoured. Reads the session and
     * the bag's own value only: CartService calls this while it is still
     * working the discounts out.
     *
     * @return array{coupon: ?float, delivery: bool, stacked: bool}
     */
    public function counts(CartService $cart, bool $deliveryHeld, bool $freeAnyway): array
    {
        $min = $this->stackMin();
        if ($min <= 0 || $cart->subtotal() >= $min) {
            return ['coupon' => null, 'delivery' => $deliveryHeld, 'stacked' => true];
        }

        // Only what is in her code on this cart: one that was spent or taken off counts for nothing.
        $parts = filled(session(self::SESSION_KEY)) && $cart->storedCouponCode() === session(self::SESSION_KEY)
            ? $this->parts()
            : ['gift' => 0.0, 'tip' => 0.0, 'fines' => 0.0];
        $delivery = $deliveryHeld && ! $freeAnyway ? (float) DeliveryZone::rate(false) : 0.0;
        $best = max($delivery, $parts['gift'], $parts['tip']);

        if ($delivery > 0 && $delivery >= $best) {
            return ['coupon' => 0.0, 'delivery' => true, 'stacked' => false];
        }
        // Delivery free for another reason costs her nothing to leave on.
        $kept = $parts['gift'] >= $parts['tip'] ? $parts['gift'] : $parts['tip'];

        return ['coupon' => round(max(0, $kept - $parts['fines']), 2), 'delivery' => $deliveryHeld && $freeAnyway, 'stacked' => false];
    }

    /**
     * Give it: mint the code and put it on the cart.
     *
     * @return array{ok:bool, message?:string, held?:array}
     */
    public function claim(CartService $cart): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'This gift is not available right now.'];
        }
        if ($this->hadGift()) {
            return ['ok' => false, 'message' => 'You have already had this gift.'];
        }
        // Never swap out a wheel prize, a code she typed, or one waiting on its minimum.
        if (! $this->coupon($cart) && $cart->storedCouponCode() !== null) {
            return ['ok' => false, 'message' => 'A code is already on your order.'];
        }

        $coupon = $this->settle($cart, ['gift' => $this->amount()] + $this->parts(), ['gift'], ['gift' => true]);
        Cookie::queue(self::COOKIE, $coupon->code, 60 * 24 * 30);

        return ['ok' => true, 'held' => $this->held($coupon, $cart)];
    }

    /**
     * Her tip to a shopper who swung her: once, into the same code.
     *
     * @return array{ok:bool, message?:string, held?:array}
     */
    public function tip(CartService $cart): array
    {
        if (! $this->enabled() || $this->tipAmount() <= 0) {
            return ['ok' => false, 'message' => 'This is not available right now.'];
        }
        if ($this->hadTip()) {
            return ['ok' => false, 'message' => 'You have already had her tip.'];
        }
        if (! $this->coupon($cart) && $cart->storedCouponCode() !== null) {
            return ['ok' => false, 'message' => 'A code is already on your order.'];
        }

        $coupon = $this->settle($cart, ['tip' => $this->tipAmount()] + $this->parts(), ['tip'], ['tip' => true]);
        Cookie::queue(self::TIP_COOKIE, '1', 60 * 24 * 30);

        return ['ok' => true, 'held' => $this->held($coupon, $cart), 'tip' => ['amount' => (int) round($this->tipAmount()), 'text' => money($this->tipAmount())]];
    }

    /**
     * Her fine for being pulled down: out of what she gave, or owed against
     * what she gives next. Never added to a price.
     *
     * @return array{ok:bool, message?:string, held?:?array, fine?:array, owed?:bool}
     */
    public function fine(CartService $cart): array
    {
        if (! $this->enabled() || $this->fineAmount() <= 0) {
            return ['ok' => false, 'message' => 'This is not available right now.'];
        }
        $parts = $this->parts();
        if ($parts['pulls'] >= self::MAX_FINES) {
            return ['ok' => false, 'message' => 'She has fined you enough.'];
        }

        $parts['fines'] += $this->fineAmount();
        $parts['pulls']++;
        $coupon = $this->settle($cart, $parts, ['fines']);

        return [
            'ok' => true,
            'fine' => ['amount' => (int) round($this->fineAmount()), 'text' => money($this->fineAmount())],
            'held' => $coupon ? $this->held($coupon, $cart) : null,
            'owed' => $coupon === null,
        ];
    }

    /** What is waiting at the cart for this bag, or null: the bag's own answer after every change. */
    public function heldOn(CartService $cart): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $coupon = $this->coupon($cart);

        return $coupon ? $this->held($coupon, $cart) : null;
    }

    /** Has this phone number already placed an order with one of these codes? */
    public static function phoneHasUsedOne(?string $phone): bool
    {
        if (blank($phone)) {
            return false;
        }

        return Order::where('customer_phone', $phone)
            ->whereIn('coupon_code', Coupon::select('code')->where('source', self::SOURCE))
            ->exists();
    }

    /** Given so far, and how many of those were spent on an order. */
    public static function tally(): array
    {
        return [
            'given' => Coupon::where('source', self::SOURCE)->count(),
            'used' => Coupon::where('source', self::SOURCE)->where('used_count', '>', 0)->count(),
        ];
    }

    /**
     * What is waiting at the cart. `waiting` when a bag under the stacking
     * amount has something bigger of hers on it, so this is not coming off yet.
     */
    protected function held(Coupon $coupon, ?CartService $cart = null): array
    {
        $worth = (float) $coupon->value;
        // A fresh look at the bag: the one in hand may have worked its sums out before the code changed.
        $bag = $cart ? new CartService : null;
        $cap = $bag && ! $bag->isEmpty() ? $bag->mascotCounts()['coupon'] : null;
        $counted = $cap === null ? $worth : min($cap, $worth);

        return [
            'amount' => (int) round($worth),
            'text' => money($worth),
            'waiting' => $counted < $worth,
            'counted' => (int) round($counted),
            'counted_text' => money($counted),
        ];
    }

    /** The code, while it can still be spent. */
    protected function live(string $code): ?Coupon
    {
        return Coupon::where('code', $code)
            ->where('source', self::SOURCE)
            ->where('is_active', true)
            ->where('used_count', 0)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
    }

    protected function mint(?float $worth = null): Coupon
    {
        $worth ??= $this->amount();

        do {
            $code = 'GIFT';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Coupon::where('code', $code)->exists());

        return Coupon::create([
            'code' => $code,
            'label' => 'A gift from us · '.money($worth).' off',
            'source' => self::SOURCE,
            'type' => 'fixed',
            'value' => $worth,
            'free_shipping' => false,
            'applies_to' => 'all',
            'min_order' => null,
            'usage_limit' => 1,
            'per_customer_limit' => 1,
            'is_exclusive' => false,
            'expires_at' => Carbon::now()->addHours($this->validHours()),
            'is_active' => true,
        ]);
    }
}
