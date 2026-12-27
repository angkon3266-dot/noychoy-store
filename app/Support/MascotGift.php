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
 */
class MascotGift
{
    public const SOURCE = 'mascot_gift';

    protected const SESSION_KEY = 'mascot_gift';

    protected const COOKIE = 'nc_gift';

    protected const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function enabled(): bool
    {
        return (bool) theme('mascot_girl', true) && (bool) theme('mascot_gift', true) && $this->amount() > 0;
    }

    public function amount(): float
    {
        return max(0, min(1000, (float) (theme('mascot_gift_amount') ?? 50)));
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
            return ['offer' => null, 'held' => null];
        }

        $code = session(self::SESSION_KEY);
        if (filled($code)) {
            $coupon = $cart->storedCouponCode() === $code ? $this->live((string) $code) : null;

            return ['offer' => null, 'held' => $coupon ? $this->held($coupon) : null];
        }

        if (filled(request()->cookie(self::COOKIE)) || $cart->storedCouponCode() !== null) {
            return ['offer' => null, 'held' => null];
        }

        return ['offer' => [
            'amount' => (int) round($this->amount()),
            'text' => money($this->amount()),
            'after' => $this->afterSeconds(),
            'url' => route('mascot.gift'),
        ], 'held' => null];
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
        if (filled(session(self::SESSION_KEY)) || filled(request()->cookie(self::COOKIE))) {
            return ['ok' => false, 'message' => 'You have already had this gift.'];
        }
        // Never swap out a wheel prize, a code she typed, or one waiting on its minimum.
        if ($cart->storedCouponCode() !== null) {
            return ['ok' => false, 'message' => 'A code is already on your order.'];
        }

        $coupon = $this->mint();
        $cart->applyCoupon($coupon);

        session([self::SESSION_KEY => $coupon->code]);
        Cookie::queue(self::COOKIE, $coupon->code, 60 * 24 * 30);

        return ['ok' => true, 'held' => $this->held($coupon)];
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

    protected function held(Coupon $coupon): array
    {
        return ['amount' => (int) round((float) $coupon->value), 'text' => money((float) $coupon->value)];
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

    protected function mint(): Coupon
    {
        do {
            $code = 'GIFT';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Coupon::where('code', $code)->exists());

        return Coupon::create([
            'code' => $code,
            'label' => 'A gift from us · '.money($this->amount()).' off',
            'source' => self::SOURCE,
            'type' => 'fixed',
            'value' => $this->amount(),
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
