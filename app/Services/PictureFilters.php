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
 * way the page splits, with its name and how many pieces it holds.
 *
 * It says only where to go next from here (owner, the same day: "When I will
 * press Necklace, if there are any sub category of necklace it will show that
 * only. I don't want it to show everything everywhere. If it doesn't have any
 * sub category it won't show"):
 *
 *   - Shop: the main categories, each a link to its own page.
 *   - A category: what it splits into, and nothing else. That is its
 *     sub-categories; or the collections offered in its own sidebar (Earrings:
 *     Pearl Edit, Party Drops…); or the links under it in the menu. A single
 *     sub-category is not a split, so it waits behind the other two, and one
 *     that holds every piece here is never shown. Nothing left: no row.
 *   - A collection, a search, best sellers: its collections or categories.
 *
 * Where a tile is one of the page's filters it carries the same parameter and
 * value as the tick box in the sidebar, so the two always agree, a tap narrows
 * the grid in place and a filtered link stays shareable.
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
        if (! $category && $request->routeIs('shop') && blank($request->query('q'))) {
            return $this->mainCategories($request);
        }

        $items = $this->index->index($base)['items'];
        if (count($items) < 2) {
            return null;
        }

        $byParam = collect($groups)->keyBy('param');
        $collections = $byParam->get('collection[]');
        $categories = $byParam->get('category[]');

        if (! $category) {
            foreach (array_filter([$collections, $categories]) as $group) {
                if ($row = $this->row($group, $items, $base, $request, $own)) {
                    return $row;
                }
            }

            return null;
        }

        $subs = $this->subCategories($category, $categories, $items, $base, $request, $own);
        if ($subs && count($subs['tiles']) > 1) {
            return $subs;
        }

        if ($collections && $row = $this->row($collections, $items, $base, $request, $own)) {
            return $row;
        }

        $menu = $this->menuLinks($category, $items);

        return $menu && count($menu['tiles']) > 1 ? $menu : ($subs ?? $menu);
    }

    /** The shop page: each main category that has pieces, fullest first, as a link. */
    protected function mainCategories(Request $request): ?array
    {
        $picked = (array) $request->query('category', []);
        $tiles = Category::where('is_active', true)->whereNull('parent_id')->orderBy('name')->get()
            ->map(fn (Category $c) => $this->categoryLink($c, in_array($c->slug, $picked, true)))
            ->sortByDesc(fn ($t) => count($t['members']))->values()->all();

        return $this->links($tiles, [
            'count' => Product::published()->count(), 'url' => route('shop'), 'active' => $picked === [],
        ], min: 2);
    }

    /** A category's own sub-categories: filters where the sidebar has them, else links. */
    protected function subCategories(Category $category, ?array $group, array $items, Builder $base, Request $request, bool $own): ?array
    {
        $children = Category::where('parent_id', $category->id)->where('is_active', true)->orderBy('position')->orderBy('name')->get();
        if ($children->isEmpty()) {
            return null;
        }

        if ($group) {
            $slugs = $children->pluck('slug')->all();
            $group['options'] = array_values(array_filter($group['options'], fn ($o) => in_array($o['value'], $slugs, true)));
            if ($row = $this->row($group, $items, $base, $request, $own, min: 1)) {
                return $row;
            }
        }

        return $this->links($this->splitting($children->map(fn (Category $c) => $this->categoryLink($c))->all(), $items), $this->allOf($category, $items));
    }

    /**
     * The links the owner put under this category in the menu (Rings: Mens
     * rings, Moissanite rings…), when they are collections or categories that
     * share a piece with it.
     */
    protected function menuLinks(Category $category, array $items): ?array
    {
        $path = fn (?string $url) => trim((string) parse_url((string) $url, PHP_URL_PATH), '/');
        $here = $path(route('category.show', $category));
        $entry = collect(site_menu())->first(fn ($i) => $path($i['url']) === $here);
        if (! $entry) {
            return null;
        }

        $tiles = [];
        foreach ([...$entry['children'], ...collect($entry['columns'])->flatMap(fn ($c) => $c['links'])->all()] as $link) {
            if (! preg_match('~^(category|collection)/([^/]+)$~', $path($link['url']), $m) || $path($link['url']) === $here) {
                continue;
            }
            if ($m[1] === 'category') {
                $c = Category::where('slug', $m[2])->where('is_active', true)->first();
                $tile = $c ? $this->categoryLink($c) : null;
            } else {
                $c = \App\Models\Collection::active()->where('slug', $m[2])->first();
                $tile = $c ? ['value' => $c->slug, 'url' => route('collection.show', $c->slug), 'members' => $this->index->members($c), 'active' => false] : null;
            }
            if ($tile && array_intersect_key($tile['members'], $items)) {
                $tiles[$tile['url']] = ['label' => $link['label']] + $tile;
            }
        }

        return $this->links($this->splitting(array_values($tiles), $items), $this->allOf($category, $items));
    }

    /** Without the tiles that hold every piece of this page: a tap on one changes nothing. */
    protected function splitting(array $tiles, array $items): array
    {
        return array_values(array_filter($tiles, fn ($t) => array_diff_key($items, $t['members']) !== []));
    }

    /** @return array{value: string, label: string, url: string, members: array<int,true>, active: bool} */
    protected function categoryLink(Category $c, bool $active = false): array
    {
        return [
            'value' => $c->slug, 'label' => $c->name, 'url' => route('category.show', $c), 'active' => $active,
            'members' => Cache::remember('storefront.pictures.category.'.StorefrontFilters::version().'.'.$c->id, 600,
                fn () => $c->shopQuery()->pluck('products.id', 'products.id')->map(fn () => true)->all()),
        ];
    }

    protected function allOf(Category $category, array $items): array
    {
        return ['count' => count($items), 'url' => route('category.show', $category), 'active' => true];
    }

    /** Tiles that lead to pages of their own; empty ones are left out. */
    protected function links(array $tiles, array $all, int $min = 1): ?array
    {
        $tiles = array_slice(array_values(array_filter($tiles, fn ($t) => $t['members'])), 0, self::MAX);
        if (count($tiles) < $min) {
            return null;
        }
        $photos = $this->photos(array_column($tiles, 'members', 'value'));

        return [
            'param' => null,
            'all' => $all,
            'tiles' => array_map(fn ($t) => [
                'param' => null, 'value' => $t['value'], 'label' => $t['label'], 'count' => count($t['members']),
                'image' => $photos[$t['value']] ?? null, 'active' => $t['active'], 'url' => $t['url'],
            ], $tiles),
        ];
    }

    /** One group as a row of tiles, or null when it does not split the page. */
    protected function row(array $group, array $items, Builder $base, Request $request, bool $own, int $min = 2): ?array
    {
        $param = (string) $group['param'];
        $options = array_column($group['options'], null, 'value');
        $members = $this->members($param, array_keys($options), $items, $own);

        // An option nothing here carries, or that everything carries, is not a choice.
        $total = count($items);
        $members = array_filter($members, fn ($ids) => count($ids) > 0 && count($ids) < $total);
        if (count($members) < $min) {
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

        // A page's own sidebar takes a category with its sub-categories; the
        // store-wide one (StorefrontFilters::apply) by itself.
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
}
