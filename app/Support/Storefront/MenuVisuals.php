<?php

namespace App\Support\Storefront;

use App\Models\Category;
use App\Models\Collection as ProductCollection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CollectionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pictures for the desktop mega-menu (owner, 2026-12-04: "the menu looks
 * quite normal, elevate it").
 *
 * Each sub-link in an open panel becomes a picture tile, and each panel gets
 * one "most loved" piece beside them. The menu itself stays text in the
 * shared `chrome` prop; this is fetched once, on idle or on the first hover,
 * so no page pays for it.
 *
 * A tile's picture is the collection's or category's own image when the
 * owner set one, otherwise its best-selling piece — and never the same piece
 * twice in one panel.
 */
class MenuVisuals
{
    /** @return array{tiles: array<string, array>, featured: array<int, array>} */
    public static function forMenu(array $items): array
    {
        $plan = Cache::remember(
            'storefront:menu-visuals:'.md5(json_encode($items)),
            600,
            fn () => self::plan($items),
        );

        // Prices are read fresh: an offer can start or end inside the cache window.
        $pool = Product::published()->with(['images', 'approvedReviews'])
            ->whereIn('id', array_values(array_filter($plan['featured'])))
            ->get()->keyBy('id');

        $featured = [];
        foreach ($plan['featured'] as $index => $id) {
            if ($id && $pool->has($id)) {
                $featured[$index] = ProductCardData::make($pool->get($id));
            }
        }

        return ['tiles' => $plan['tiles'], 'featured' => $featured];
    }

    /**
     * Picture tiles for chosen collections — the homepage's Collection edit
     * ("The Earring Edit"). Same picture rule as the menu.
     *
     * @param  \Illuminate\Support\Collection<int, ProductCollection>  $collections
     */
    public static function collectionTiles($collections): array
    {
        $key = 'storefront:collection-tiles:'.md5($collections->map(fn ($c) => $c->id.'@'.$c->updated_at?->getTimestamp())->implode(','));

        return Cache::remember($key, 600, function () use ($collections) {
            $sold = self::sold();
            $used = [];

            return $collections->map(function (ProductCollection $c) use ($sold, &$used) {
                $ranked = self::ranked(app(CollectionService::class)->query($c)->inShopAll(), $sold);
                $image = self::storedImage($c->image);
                if (! $image) {
                    foreach ($ranked as $id) {
                        if (! in_array($id, $used, true) && ($src = Product::with('images')->find($id)?->thumbnail)) {
                            $image = $src;
                            $used[] = $id;
                            break;
                        }
                    }
                }

                return [
                    'name' => $c->name,
                    'url' => route('collection.show', $c->slug),
                    'text' => Str::limit(trim(strip_tags((string) $c->description)), 120),
                    'count' => count($ranked),
                    'image' => $image ? (image_variant($image, 900) ?: image_variant($image, 450) ?: $image) : null,
                    'srcset' => image_srcset($image),
                ];
            })->filter(fn ($t) => $t['count'] > 0)->values()->all();
        });
    }

    /** Units sold per product, sales that stood only. */
    protected static function sold()
    {
        return OrderItem::query()
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', Order::NOT_SALES))
            ->whereNotNull('product_id')
            ->select('product_id', DB::raw('SUM(quantity) as q'))
            ->groupBy('product_id')
            ->pluck('q', 'product_id');
    }

    /** Which picture and piece goes where. Ids and URLs only, so it caches cleanly. */
    protected static function plan(array $items): array
    {
        $sold = self::sold();

        $thumbs = [];   // product id => thumbnail URL, filled lazily
        $thumb = function (int $id) use (&$thumbs) {
            if (! array_key_exists($id, $thumbs)) {
                $thumbs[$id] = Product::with('images')->find($id)?->thumbnail;
            }

            return $thumbs[$id];
        };

        $tiles = [];
        $featured = [];

        foreach ($items as $index => $item) {
            $type = $item['type'] ?? 'link';
            if ($type === 'link') {
                continue;   // a plain link opens no panel
            }

            $links = $type === 'mega'
                ? collect($item['columns'] ?? [])->flatMap(fn ($c) => $c['links'] ?? [])->all()
                : ($item['children'] ?? []);

            $used = [];
            foreach ($links as $link) {
                $url = (string) ($link['url'] ?? '');
                if ($url === '' || $url === '#' || $url === ($item['url'] ?? null)) {
                    continue;
                }

                $target = self::resolve($url);
                if (! $target) {
                    continue;
                }

                $ranked = self::ranked($target['query'], $sold);
                $image = $target['image'];
                if (! $image) {
                    foreach ($ranked as $id) {
                        if (! in_array($id, $used, true) && ($src = $thumb($id))) {
                            $image = $src;
                            $used[] = $id;
                            break;
                        }
                    }
                }

                $tiles[$url] = [
                    'image' => $image ? (image_variant($image, 450) ?: $image) : null,
                    'count' => count($ranked),
                ];
            }

            // The panel's own piece: the best seller under the item's link,
            // or across its sub-links when the item links nowhere useful.
            $own = ($item['url'] ?? null) ? self::resolve($item['url']) : null;
            $pool = $own
                ? self::ranked($own['query'], $sold)
                : collect($links)->map(fn ($l) => self::resolve((string) ($l['url'] ?? '')))
                    ->filter()->flatMap(fn ($t) => self::ranked($t['query'], $sold))->unique()
                    ->sortByDesc(fn ($id) => (int) ($sold[$id] ?? 0))->values()->all();

            $featured[$index] = collect($pool)->first(fn ($id) => ! in_array($id, $used, true) && $thumb($id))
                ?? collect($pool)->first();
        }

        return ['tiles' => $tiles, 'featured' => $featured];
    }

    /**
     * A storefront URL → what it lists. Collections, categories and the shop
     * are understood; anything else (a page, an outside link) is not pictured.
     *
     * @return array{query: Builder, image: ?string}|null
     */
    protected static function resolve(string $url): ?array
    {
        $path = '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');

        if (preg_match('#^/collection/([^/]+)$#', $path, $m)) {
            // A menu link to a collection that was merged into another still
            // opens the other (CatalogController::collection): picture that one.
            $collection = ProductCollection::active()->where('slug', $m[1])->first()
                ?? ProductCollection::active()->where('slug', config('seo.merged_collections')[$m[1]] ?? '')->first();

            return $collection ? [
                'query' => app(CollectionService::class)->query($collection),
                'image' => self::storedImage($collection->image),
            ] : null;
        }

        if (preg_match('#^/category/([^/]+)$#', $path, $m)) {
            $category = Category::active()->where('slug', $m[1])->first();
            if (! $category) {
                return null;
            }
            $ids = Category::active()->where('parent_id', $category->id)->pluck('id')->push($category->id)->all();

            return [
                'query' => Product::published()->where(fn ($w) => $w->whereIn('category_id', $ids)
                    ->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids))),
                'image' => self::storedImage($category->image),
            ];
        }

        if ($path === '/shop') {
            return ['query' => Product::inShopAll(), 'image' => null];
        }

        return null;
    }

    /** Ids, best sellers first, then newest. */
    protected static function ranked(Builder $query, $sold): array
    {
        return (clone $query)->get(['products.id', 'products.created_at'])
            ->sortBy([
                fn ($a, $b) => (int) ($sold[$b->id] ?? 0) <=> (int) ($sold[$a->id] ?? 0),
                fn ($a, $b) => $b->created_at <=> $a->created_at,
            ])
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    protected static function storedImage(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return Str::startsWith($path, ['http://', 'https://']) ? $path : Storage::disk('public')->url($path);
    }
}
