<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The row of pictures above a listing (owner, 27 Dec 2026: "the filter is
 * interesting with above image clicking, have that too"): one photo for each
 * way the page splits, with its name and how many pieces it holds. A tap
 * narrows the grid in place.
 *
 * It is the page's own filters drawn as pictures, not a second set: a tile
 * carries the same parameter and value as the tick box in the sidebar, so the
 * two always agree and a filtered link stays shareable. Which filter becomes
 * the pictures:
 *
 *   1. Collection, where the page has it (Earrings: Pearl Edit, Party Drops…)
 *   2. Category (the shop page; a category's own sub-categories)
 *   3. the first detail or option of a page with its own sidebar (Stone, Metal)
 *   4. on a category that splits no further, its sister categories, as links
 *
 * The photo is the best-loved piece of that group, and never the same piece
 * twice in one row.
 */
class PictureFilters
{
    public const MAX = 14;

    public function __construct(
        protected CollectionFilters $index,
        protected StorefrontFilters $storeWide,
    ) {}

    /**
     * @param  array<int,array<string,mixed>>  $groups  the sidebar as sent to the page
     * @param  bool  $own  the groups come from CollectionFilters and carry counts
     * @return array{param: ?string, all: array{count:?int, url:?string, active:bool}, tiles: array<int,array<string,mixed>>}|null
     */
    public function for(Builder $base, Request $request, array $groups, bool $own, ?Category $category = null): ?array
    {
        $items = $this->index->index($base)['items'];
        if (count($items) < 2) {
            return null;
        }

        foreach ($this->candidates($groups, $own, $category) as $group) {
            if ($row = $this->row($group, $items, $base, $request, $own)) {
                return $row;
            }
        }

        return $category ? $this->sisters($category) : null;
    }

    /** The groups that could be drawn as pictures, best first. */
    protected function candidates(array $groups, bool $own, ?Category $category): array
    {
        $byParam = collect($groups)->keyBy('param');
        $out = [$byParam->get('collection[]')];

        if ($cats = $byParam->get('category[]')) {
            // The store-wide list names every category of the shop. On a
            // category page only its own sub-categories split it.
            if (! $own && $category) {
                $children = Category::where('parent_id', $category->id)->where('is_active', true)->pluck('slug')->all();
                $cats['options'] = array_values(array_filter($cats['options'], fn ($o) => in_array($o['value'], $children, true)));
            }
            $out[] = $cats;
        }

        if ($own) {
            foreach ($groups as $g) {
                if (preg_match('/^(cf|attr)\[|^colors\[/', (string) $g['param'])) {
                    $out[] = $g;
                }
            }
        }

        return array_filter($out);
    }

    /** One group as a row of tiles, or null when it does not split the page. */
    protected function row(array $group, array $items, Builder $base, Request $request, bool $own): ?array
    {
        $param = (string) $group['param'];
        $options = array_column($group['options'], null, 'value');
        $members = $this->members($param, array_keys($options), $items, $own);

        // An option nothing here carries, or that everything carries, is not a choice.
        $total = count($items);
        $members = array_filter($members, fn ($ids) => count($ids) > 0 && count($ids) < $total);
        if (count($members) < 2) {
            return null;
        }

        // The store-wide list is alphabetical: the fullest first reads better
        // as pictures. A page's own sidebar keeps the owner's order.
        if (! $own) {
            uasort($members, fn ($a, $b) => count($b) <=> count($a));
        }
        $members = array_slice($members, 0, self::MAX, true);

        $pool = $this->pool($param, $items, $base, $request, $own);
        $photos = $this->photos($members);

        $tiles = [];
        foreach ($members as $value => $ids) {
            $o = $options[$value];
            $tiles[] = [
                'param' => $param,
                'value' => (string) $value,
                'label' => $o['label'],
                'count' => $o['count'] ?? count(array_intersect_key($ids, $pool ?? $items)),
                'image' => $photos[$value] ?? null,
                'active' => (bool) $o['checked'],
                'url' => null,
            ];
        }

        return [
            'param' => $param,
            'all' => ['count' => $pool === null ? null : count($pool), 'url' => null, 'active' => ! in_array(true, array_column($tiles, 'active'), true)],
            'tiles' => $tiles,
        ];
    }

    /**
     * Which pieces each option holds, matched as the filter behind the tick
     * box matches them.
     *
     * @return array<string, array<int,true>> value => [product id => true]
     */
    protected function members(string $param, array $values, array $items, bool $own): array
    {
        $out = array_fill_keys(array_map('strval', $values), []);

        if ($param === 'collection[]') {
            foreach (\App\Models\Collection::active()->whereIn('slug', $values)->get() as $c) {
                $out[$c->slug] = array_intersect_key($this->index->members($c), $items);
            }

            return $out;
        }

        if ($param === 'category[]') {
            // A page's own sidebar takes a category with its sub-categories;
            // the store-wide one (StorefrontFilters::apply) by itself.
            $cats = Category::whereIn('slug', $values)->pluck('slug', 'id')->all();
            $children = $own ? Category::whereIn('parent_id', array_keys($cats))->pluck('parent_id', 'id')->all() : [];
            foreach ($items as $id => $item) {
                foreach ($item['cats'] as $cat) {
                    foreach (array_filter([$cat, $children[$cat] ?? null]) as $c) {
                        if (isset($cats[$c])) {
                            $out[$cats[$c]][$id] = true;
                        }
                    }
                }
            }

            return $out;
        }

        preg_match('/^(cf|attr|colors)(?:\[(.*)\])?\[\]$/', $param, $m);
        $bucket = ['cf' => 'cf', 'attr' => 'opt', 'colors' => 'colors'][$m[1] ?? ''] ?? null;
        foreach ($items as $id => $item) {
            $has = $bucket === 'colors' ? $item['colors'] : ($item[$bucket][$m[2] ?? ''] ?? []);
            foreach ($has as $value) {
                if (isset($out[$value])) {
                    $out[$value][$id] = true;
                }
            }
        }

        return $out;
    }

    /**
     * The pieces left by every filter but this one. Null on a page with its own
     * sidebar and other filters on: CollectionFilters has counted each option
     * already, and only "All" would need the sum.
     */
    protected function pool(string $param, array $items, Builder $base, Request $request, bool $own): ?array
    {
        $name = preg_replace('/\[.*$/', '', $param);
        $others = collect($request->query())->except([$name, 'page', 'sort', 'q'])
            ->only(['attr', 'cf', 'tags', 'colors', 'price_range', 'price_min', 'price_max', 'in_stock', 'on_sale', 'category', 'collection']);
        if ($others->isEmpty()) {
            return $items;
        }
        if ($own) {
            return null;
        }

        $query = (clone $base)->reorder();
        $this->storeWide->apply($query, Request::create('/', 'GET', $others->all()));

        return array_intersect_key($items, $query->pluck('products.id', 'products.id')->all());
    }

    /**
     * A photo for each option: its most-viewed piece that no other tile shows.
     *
     * @param  array<string, array<int,true>>  $members
     * @return array<string, string>
     */
    protected function photos(array $members): array
    {
        $key = 'storefront.pictures.'.StorefrontFilters::version().'.'.md5(serialize($members));

        return Cache::remember($key, 600, function () use ($members) {
            $ids = array_keys(array_replace([], ...array_values($members)));
            $ranked = Product::whereIn('id', $ids)->whereHas('images')
                ->orderByDesc('in_stock')->orderByDesc('is_bestseller')->orderByDesc('views')->orderByDesc('id')
                ->pluck('id')->all();

            // The smallest group picks first, or the big ones take its only piece.
            $pick = [];
            $order = $members;
            uasort($order, fn ($a, $b) => count($a) <=> count($b));
            foreach ($order as $value => $set) {
                $mine = array_values(array_filter($ranked, fn ($id) => isset($set[$id])));
                $pick[$value] = collect($mine)->first(fn ($id) => ! in_array($id, $pick, true)) ?? ($mine[0] ?? null);
            }

            $products = Product::with('images')->whereIn('id', array_filter($pick))->get()->keyBy('id');

            return collect($pick)->map(fn ($id) => $this->photo($products[$id] ?? null))->filter()->all();
        });
    }

    protected function photo(?Product $p): ?string
    {
        $url = $p?->thumbnail;

        return $url ? (image_variant($url, 450) ?: $url) : null;
    }

    /** A category that splits no further: its sister categories, each a link. */
    protected function sisters(Category $category): ?array
    {
        $rows = Cache::remember('storefront.pictures.sisters.'.StorefrontFilters::version().'.'.$category->id, 600, function () use ($category) {
            $sisters = Category::where('is_active', true)->where('parent_id', $category->parent_id)->orderBy('name')->get();
            $members = [];
            foreach ($sisters as $c) {
                $members[$c->id] = $c->shopQuery()->pluck('products.id', 'products.id')->map(fn () => true)->all();
            }
            $members = array_filter($members);
            uasort($members, fn ($a, $b) => count($b) <=> count($a));
            $photos = $this->photos($members);

            return collect($members)->map(fn ($ids, $id) => [
                'id' => (int) $id, 'label' => $sisters->firstWhere('id', $id)->name, 'slug' => $sisters->firstWhere('id', $id)->slug,
                'count' => count($ids), 'image' => $photos[$id] ?? null,
            ])->values()->take(self::MAX)->all();
        });

        if (count($rows) < 2) {
            return null;
        }

        return [
            'param' => null,
            'all' => [
                'count' => Product::published()->count(),
                'url' => $category->parent ? route('category.show', $category->parent) : route('shop'),
                'active' => false,
            ],
            'tiles' => array_map(fn ($r) => [
                'param' => null, 'value' => $r['slug'], 'label' => $r['label'], 'count' => $r['count'],
                'image' => $r['image'], 'active' => $r['id'] === $category->id, 'url' => route('category.show', $r['slug']),
            ], $rows),
        ];
    }
}
