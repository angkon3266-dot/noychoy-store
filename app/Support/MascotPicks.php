<?php

namespace App\Support;

use App\Models\Product;
use App\Support\Storefront\ProductCardData;

/**
 * Her picks (owner, 27 Dec 2026: "now and then she shows a highlighted piece
 * as a pop-up and says: this one would suit you. I choose the list in the
 * admin panel. Every 40 seconds").
 *
 * The owner ticks the pieces in Appearance → Animated characters. The page
 * only carries where to ask and how often (`chrome.mascot.picks`); the pieces
 * are fetched once she is about to show the first one, so no page load pays
 * for them (the side pop-up's way, Storefront/SidePop).
 */
class MascotPicks
{
    public const MAX = 12;

    /** @return array<int, int> the owner's pieces, in the order picked */
    public static function ids(): array
    {
        return collect((array) theme('mascot_picks', []))
            ->map(fn ($id) => (int) $id)->filter()->unique()->take(self::MAX)->values()->all();
    }

    /** Seconds between two of them. */
    public static function every(): int
    {
        return (int) max(15, min(600, (int) (theme('mascot_pick_seconds') ?? 40)));
    }

    /** The `chrome.mascot.picks` prop, or null when there is nothing to show. */
    public static function forChrome(): ?array
    {
        if (! theme('mascot_girl', true) || ! self::ids()) {
            return null;
        }

        return ['url' => route('mascot.picks'), 'every' => self::every()];
    }

    /**
     * What the pop-up shows of each. Sold-out and unpublished pieces drop out.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cards(): array
    {
        $ids = self::ids();
        if (! $ids) {
            return [];
        }
        $order = array_flip($ids);
        $products = Product::published()->where('in_stock', true)->whereHas('images')
            ->whereIn('id', $ids)->with('images', 'approvedReviews', 'category')->get()
            ->sortBy(fn ($p) => $order[$p->id] ?? 999)->values();

        return collect(ProductCardData::collection($products))->map(fn ($card) => [
            'id' => $card['id'],
            'name' => $card['name'],
            'url' => $card['url'],
            'image' => $card['thumb450'] ?: $card['thumb'],
            'price_text' => $card['price_text'],
            'compare_text' => $card['compare_text'],
        ])->values()->all();
    }
}
