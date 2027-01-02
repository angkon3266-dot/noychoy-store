<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\Storefront\ProductCardData;
use Illuminate\Support\Facades\Cache;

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
     * The shop's best sellers, for a shopper who taps her (owner, 27 Dec
     * 2026: "tap her and she pulls the best seller up from below on a rope").
     * Where to ask (`chrome.mascot.best`), or null with that switched off.
     */
    public static function bestForChrome(): ?array
    {
        return theme('mascot_girl', true) && (theme('mascot_best') ?? true) ? ['url' => route('mascot.best')] : null;
    }

    /**
     * What has really sold most in the last two months (cancelled, returned
     * and held orders left out), then the pieces flagged as bestsellers, then
     * the newest: a new shop has something to pull up too. Worked out once
     * an hour, as ids; prices are read fresh.
     *
     * @return array<int, int>
     */
    public static function bestIds(int $limit = 6): array
    {
        return (array) Cache::remember('mascot.best.v1.'.$limit.'.'.implode('-', Category::hiddenFromShopIds()), 3600, function () use ($limit) {
            $sellable = fn () => Product::inShopAll()->where('in_stock', true)->whereHas('images');

            $sold = OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereNull('orders.deleted_at')
                ->whereNotIn('orders.status', Order::NOT_SALES)
                ->where('orders.created_at', '>=', now()->subDays(60))
                ->whereNotNull('order_items.product_id')
                ->groupBy('order_items.product_id')
                ->orderByRaw('SUM(order_items.quantity) DESC')
                ->limit($limit * 4)
                ->pluck('order_items.product_id')
                ->map(fn ($id) => (int) $id);

            $ids = $sold->isEmpty() ? collect() : $sold->intersect($sellable()->whereIn('id', $sold)->pluck('id'))->values();
            if ($ids->count() < $limit) {
                $ids = $ids->merge($sellable()->bestsellers()->latest()->take($limit)->pluck('id'))->unique()->values();
            }
            if ($ids->count() < $limit) {
                $ids = $ids->merge($sellable()->latest()->take($limit)->pluck('id'))->unique()->values();
            }

            return $ids->take($limit)->map(fn ($id) => (int) $id)->all();
        });
    }

    /**
     * What the pop-up shows of each. Sold-out and unpublished pieces drop out.
     *
     * @param  array<int, int>|null  $ids  the owner's picks when not given
     * @return array<int, array<string, mixed>>
     */
    public static function cards(?array $ids = null): array
    {
        $ids ??= self::ids();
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
