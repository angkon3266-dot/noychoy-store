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
 * agree. It lasts as long as her gift does, is used up by the order (the cart
 * being cleared forgets it), and is given once per browser in 30 days.
 */
class MascotDelivery
{
    protected const SESSION_KEY = 'mascot_delivery';

    protected const COOKIE = 'nc_fd';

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

    /** The order is placed (or the bag emptied): the promise is spent. */
    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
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
        if (! $this->enabled()) {
            return ['delivery' => ['offer' => null, 'held' => false, 'tour' => null]];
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
            return ['ok' => false, 'message' => 'You have already had free delivery from us.'];
        }

        $hours = app(MascotGift::class)->validHours();
        session([self::SESSION_KEY => now()->addHours($hours)->getTimestamp()]);
        Cookie::queue(self::COOKIE, '1', 60 * 24 * 30);

        return ['ok' => true];
    }
}
