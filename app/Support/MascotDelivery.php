<?php

namespace App\Support;

use App\Models\Category;
use App\Services\CartService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;

/**
 * Free delivery from the girl (owner, 27 Dec 2026: "if someone goes to the
 * checkout and comes back, she sets the cart on fire, fireworks go off across
 * the whole screen and show that delivery has been made free … and if the
 * screen is not moved for 20 seconds she says: what happened, why did you
 * stop, wait, let me show you some premium necklaces, takes them to the
 * necklace page and makes delivery free").
 *
 * Two moments, one reward. It is a promise kept on the session, not a coupon:
 * her ৳50 gift already sits in the cart's one coupon slot, and this has to
 * work alongside it. CartService reads held() wherever it decides delivery
 * (shipping(), hasFreeShipping()), so the bag, the checkout and the order all
 * agree. It lasts as long as her gift does and is used up by the order.
 *
 * She gives it as often as she is asked until an order has used it. The
 * first version locked the browser out for 30 days the moment it was GIVEN,
 * so a shopper who got it from the still-screen tour had nothing left to be
 * given on coming back from the checkout, and saw no fire at all (owner,
 * 28 Dec 2026: "this doesn't work"). The wait now starts only once an order
 * has had its delivery free (spent()), and is the owner's to set.
 */
class MascotDelivery
{
    protected const SESSION_KEY = 'mascot_delivery';

    /** Set when an order used it. A new name: the first version's nc_fd was set on giving. */
    protected const COOKIE = 'nc_fdo';

    public function enabled(): bool
    {
        return (bool) theme('mascot_girl', true) && (bool) theme('mascot_delivery', true);
    }

    /** Is delivery free for this visitor right now because she made it so? */
    public function held(): bool
    {
        $until = session(self::SESSION_KEY);

        return is_numeric($until) && (int) $until > now()->getTimestamp();
    }

    /**
     * The store's own rule, which she announces (owner, 27 Dec 2026: "as per
     * the rules, a cart over 3000 taka gets free delivery from her by itself,
     * and she shows the fireworks"). The amount is Settings → "Free delivery
     * over" (free_shipping_threshold()), the one the checkout charges by and
     * the announcement bar prints, so she can never promise a different one.
     * Null while that promise is off or she is.
     */
    public function bigFrom(): ?float
    {
        return theme('mascot_girl', true) ? free_shipping_threshold() : null;
    }

    /** Is this bag big enough for that? */
    public function big(CartService $cart): bool
    {
        $from = $this->bigFrom();

        return $from !== null && ! $cart->isEmpty() && $cart->subtotal() >= $from;
    }

    /** The bag is emptied: the promise went with it. */
    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /** Days after an order used it before she gives it to that browser again. 0 = every order. */
    public function againAfterDays(): int
    {
        return (int) max(0, min(365, (int) (theme('mascot_delivery_days') ?? 30)));
    }

    /** An order is placed. If its delivery was free because of her, the wait starts now. */
    public function spent(): void
    {
        if ($this->held() && ($days = $this->againAfterDays()) > 0) {
            Cookie::queue(self::COOKIE, '1', 60 * 24 * $days);
        }
        $this->forget();
    }

    /** Seconds of a still screen before she speaks up and leads the way. */
    public function tourAfterSeconds(): int
    {
        return (int) max(8, min(600, (int) (theme('mascot_tour_seconds') ?? 20)));
    }

    /**
     * Where she takes a shopper who has stopped: the owner's own address if
     * one is set, else the premium necklace category, else any necklace one.
     */
    public function tourUrl(): ?string
    {
        if (! theme('mascot_tour', true)) {
            return null;
        }

        $own = trim((string) theme('mascot_tour_url'));
        if ($own !== '') {
            return str_starts_with($own, '/') && ! str_starts_with($own, '//') ? url($own) : null;
        }

        $slug = Cache::remember('mascot_tour_slug', 600, function () {
            $active = fn () => Category::query()->where('is_active', true);

            return $active()->where('slug', 'like', '%premium%necklace%')->value('slug')
                ?? $active()->where('slug', 'necklace')->value('slug')
                ?? $active()->where('slug', 'like', '%necklace%')->orderBy('id')->value('slug')
                ?? '';
        });

        return $slug !== '' ? route('category.show', $slug) : null;
    }

    /**
     * For every storefront page.
     *
     * @return array{delivery: array{offer: ?array, held: bool, tour: ?array}}
     */
    public function forChrome(CartService $cart): array
    {
        // The store's big-bag rule: from how much, and whether this bag is there already.
        $big = ($from = $this->bigFrom()) !== null
            ? ['from' => (int) $from, 'text' => money($from), 'on' => $this->big($cart)]
            : null;
        if (! $this->enabled()) {
            return ['delivery' => ['offer' => null, 'held' => false, 'tour' => null, 'big' => $big]];
        }

        $held = $this->held();
        // Nothing to give where delivery is already free for another reason.
        $offer = ! $held && blank(request()->cookie(self::COOKIE)) && ! $cart->hasFreeShipping()
            ? ['url' => route('mascot.delivery')]
            : null;
        $tour = $this->tourUrl();

        return ['delivery' => [
            'offer' => $offer,
            'held' => $held,
            'tour' => $tour ? ['url' => $tour, 'after' => $this->tourAfterSeconds()] : null,
            'big' => $big,
        ]];
    }

    /**
     * Make it free.
     *
     * @return array{ok: bool, message?: string}
     */
    public function claim(): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'This is not available right now.'];
        }
        if ($this->held()) {
            return ['ok' => true];
        }
        if (filled(request()->cookie(self::COOKIE))) {
            return ['ok' => false, 'message' => 'Your last order already had free delivery from us.'];
        }

        $hours = app(MascotGift::class)->validHours();
        session([self::SESSION_KEY => now()->addHours($hours)->getTimestamp()]);

        return ['ok' => true];
    }
}
