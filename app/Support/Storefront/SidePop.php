<?php

namespace App\Support\Storefront;

use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CollectionService;
use Illuminate\Database\Eloquent\Builder;

/**
 * The pop-up docked on the edge of the storefront (owner, 27 Dec 2026: "it
 * have pop up, I want to have that too with new arrivals or whatever I want").
 *
 * A thin gradient handle rests on the edge of the screen and opens a small
 * panel of pieces. What it holds is the owner's: Admin → Online store → Side
 * pop-up. The page only carries the words and where to ask (`chrome`); the
 * pieces are fetched after the page has settled, so no page load pays for them.
 */
class SidePop
{
    public const KEY = 'side_pop';

    public const SOURCES = [
        'new' => 'New arrivals',
        'best' => 'Best sellers',
        'sale' => 'On sale now',
        'collection' => 'A collection',
        'products' => 'Pieces I pick',
        'none' => 'No pieces, only my message',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'label' => 'New arrivals',
            'title' => 'Just arrived',
            'message' => '',
            'source' => 'new',
            'collection_id' => null,
            'product_ids' => [],
            'limit' => 4,
            'image' => null,
            'button_text' => 'See all new pieces',
            'button_link' => '/shop?sort=new',
            'side' => 'left',
            'peek' => true,
            'auto_open' => 0,   // seconds; 0 = never by itself
        ];
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        $saved = Setting::get(self::KEY, []);

        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    /** The shared `chrome.sidePop` prop, or null when it is off. */
    public static function chrome(): ?array
    {
        $s = self::settings();
        if (! $s['enabled'] || blank($s['label'])) {
            return null;
        }

        return [
            'label' => $s['label'],
            'title' => $s['title'] ?: $s['label'],
            'message' => $s['message'] ?: null,
            'image' => theme_asset($s['image']),
            'button' => filled($s['button_text']) && filled($s['button_link'])
                ? ['text' => $s['button_text'], 'url' => $s['button_link']] : null,
            'side' => $s['side'] === 'right' ? 'right' : 'left',
            'peek' => (bool) $s['peek'],
            'autoOpen' => (int) $s['auto_open'],
            // Null: nothing to fetch, the message is the whole pop-up.
            'feed' => $s['source'] === 'none' ? null : route('side-pop'),
            // Changes with the settings, so a new message shows again to
            // someone who has already opened the last one.
            'key' => substr(md5(json_encode($s)), 0, 10),
        ];
    }

    /** The pieces to show, in order; sold-out ones never take a place. */
    public static function products(): \Illuminate\Support\Collection
    {
        $s = self::settings();
        $limit = max(1, min(8, (int) $s['limit']));
        $buyable = fn (Builder $q) => $q->where('in_stock', true)->whereHas('images');

        // It opens on the homepage too, so its own picks leave out what the
        // homepage leaves out; a collection or ticked pieces are the owner's.
        $query = match ($s['source']) {
            'best' => Product::inShopAll()->bestsellers()->tap($buyable)->latest(),
            'sale' => Product::inShopAll()->tap($buyable)->where(fn ($w) => $w
                ->whereRaw(offer_pricing()->listedPriceSql().' < products.price')
                ->orWhereColumn('compare_at_price', '>', 'price'))->latest(),
            'collection' => ($c = Collection::active()->find((int) $s['collection_id']))
                ? app(CollectionService::class)->query($c)->tap($buyable)->latest('products.created_at') : null,
            'products' => Product::published()->tap($buyable)->whereIn('id', (array) $s['product_ids']),
            'none' => null,
            default => Product::inShopAll()->tap($buyable)->latest(),
        };

        if (! $query) {
            return collect();
        }

        $query->with('images', 'approvedReviews', 'category');

        if ($s['source'] === 'products') {
            $order = array_flip(array_values((array) $s['product_ids']));

            return $query->get()->sortBy(fn ($p) => $order[$p->id] ?? 999)->take($limit)->values();
        }

        return $query->take($limit)->get();
    }
}
