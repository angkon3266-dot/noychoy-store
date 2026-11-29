<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Setting;
use App\Services\CartService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;

/**
 * The checkout's last-chance offer (owner, 2026-11-29).
 *
 * A shopper who has started the checkout and then goes to leave — the pointer
 * heading for the tab bar, or coming back after switching away — is shown one
 * offer, once. Claiming it mints an ordinary single-use coupon
 * (`coupons.source = 'exit_offer'`, code `STAY…`) and puts it on the cart, so
 * CartService and PlaceOrder need no knowledge of it — the same shape as the
 * spin wheel's prizes.
 *
 * It never replaces a code already on the cart (a wheel prize or one she
 * typed), shows once per visitor (session + cookie), and is good once per
 * phone number across every code it ever minted.
 */
class ExitOffer
{
    public const SOURCE = 'exit_offer';

    public const TYPES = ['free_delivery', 'flat', 'percent'];

    protected const SESSION_KEY = 'exit_offer';

    protected const COOKIE = 'nc_exit';

    protected const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function enabled(): bool
    {
        if (! (bool) Setting::get('exit_offer_enabled', false)) {
            return false;
        }

        return $this->type() === 'free_delivery' || $this->value() > 0;
    }

    public function type(): string
    {
        $type = (string) Setting::get('exit_offer_type', 'free_delivery');

        return in_array($type, self::TYPES, true) ? $type : 'free_delivery';
    }

    public function value(): float
    {
        return max(0, (float) Setting::get('exit_offer_value', 0));
    }

    public function minOrder(): float
    {
        return max(0, (float) Setting::get('exit_offer_min_order', 0));
    }

    public function validMinutes(): int
    {
        return max(5, min(1440, (int) Setting::get('exit_offer_minutes', 30)));
    }

    /** What she gets, in a few words: "free delivery", "৳100 off", "10% off". */
    public function rewardText(): string
    {
        return match ($this->type()) {
            'flat' => money($this->value()).' off',
            'percent' => rtrim(rtrim(number_format($this->value(), 1), '0'), '.').'% off',
            default => 'free delivery',
        };
    }

    public function headline(): string
    {
        return (string) (Setting::get('exit_offer_headline') ?: 'Wait — before you go');
    }

    public function body(): string
    {
        $default = 'Place your order in the next '.$this->validMinutes().' minutes and get '.$this->rewardText().' on it.';

        return (string) (Setting::get('exit_offer_body') ?: $default);
    }

    /** For the checkout page: the offer to show, or null when there is none for this shopper. */
    public function forCheckout(CartService $cart): ?array
    {
        if (! $this->enabled() || $this->alreadyHad() || $this->blockedReason($cart)) {
            return null;
        }

        return [
            'headline' => $this->headline(),
            'body' => $this->body(),
            'reward' => $this->rewardText(),
            'cta' => 'Claim '.$this->rewardText(),
            'minutes' => $this->validMinutes(),
            'minOrder' => $this->minOrder() > 0 ? money($this->minOrder()) : null,
        ];
    }

    /**
     * Claim the offer: mint the code and put it on the cart.
     *
     * @return array{ok:bool, message?:string, code?:string}
     */
    public function claim(CartService $cart): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'This offer is not available right now.'];
        }
        if ($this->alreadyHad()) {
            return ['ok' => false, 'message' => 'You have already claimed this offer.'];
        }
        if ($reason = $this->blockedReason($cart)) {
            return ['ok' => false, 'message' => $reason];
        }

        $coupon = $this->mint();
        $cart->applyCoupon($coupon);

        session([self::SESSION_KEY => $coupon->code]);
        Cookie::queue(self::COOKIE, $coupon->code, 60 * 24 * 30);

        return ['ok' => true, 'code' => $coupon->code, 'message' => ucfirst($this->rewardText()).' is on your order.'];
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

    protected function alreadyHad(): bool
    {
        return filled(session(self::SESSION_KEY)) || filled(request()->cookie(self::COOKIE));
    }

    protected function blockedReason(CartService $cart): ?string
    {
        if ($cart->count() < 1) {
            return 'Your bag is empty.';
        }
        // Never swap out a better or earned discount: a wheel prize, a code
        // she typed, or one assigned to her number.
        if ($cart->coupon() || $this->heldCode($cart)) {
            return 'A code is already on your order.';
        }

        return null;
    }

    /**
     * A live code sitting on the cart that does not apply yet — a wheel prize
     * waiting on its minimum, say. coupon() only returns one that applies now,
     * so claiming used to overwrite it and the prize was gone for good
     * (review, 2026-11-29).
     */
    protected function heldCode(CartService $cart): bool
    {
        $code = $cart->storedCouponCode();

        return $code !== null && Coupon::where('code', $code)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }

    protected function mint(): Coupon
    {
        do {
            $code = 'STAY';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Coupon::where('code', $code)->exists());

        $type = $this->type();

        return Coupon::create([
            'code' => $code,
            'label' => 'Last-chance offer · '.ucfirst($this->rewardText()),
            'source' => self::SOURCE,
            'type' => $type === 'percent' ? 'percent' : 'fixed',
            'value' => $type === 'free_delivery' ? 0 : $this->value(),
            'free_shipping' => $type === 'free_delivery',
            'applies_to' => 'all',
            'min_order' => $this->minOrder() > 0 ? $this->minOrder() : null,
            'usage_limit' => 1,
            'per_customer_limit' => 1,
            'is_exclusive' => false,
            'expires_at' => Carbon::now()->addMinutes($this->validMinutes()),
            'is_active' => true,
        ]);
    }
}
