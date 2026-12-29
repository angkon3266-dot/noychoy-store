<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The row of pictures above a listing: the menu, one step down from where the
 * shopper is. The menu (Admin → Menu) decides everything in it: which tiles,
 * their names and their order. Owner, 27 Dec 2026:
 *
 *   "when someone opens shop all it will show only header category like
 *   Earring, ring, necklace so on. When however someone opens earring show all,
 *   they will see earring sub menu like bridal, festival, party etc. When
 *   someone open party drop from earring they won't see any more filter option
 *   on top as it doesn't have any sub menu listed. Same goes for everything."
 *
 *   - Shop: the menu's main items.
 *   - A main item's own page: the links under it, without the one that leads
 *     back to the same page ("All earrings").
 *   - Any other page, a search included: no row.
 *
 * Each tile is a link, with how many pieces its page holds. One that leads to
 * no pieces, or somewhere else (Contact), is left out. The photo is the one
 * the owner gave the category or collection; without one, the best-loved piece
 * of that group, and never the same piece twice in one row.
 */
class PictureFilters
{
    public const MAX = 14;

    public function __construct(protected CollectionFilters $index) {}

    /**
     * @return array{all: array{count:int, url:string, active:bool}, tiles: array<int,array{value:string,label:string,count:int,image:?string,active:bool,url:string}>}|null
     */
    public function for(Request $request): ?array
    {
        if (filled($request->query('q'))) {
            return null;
        }

        $here = $this->address($request->fullUrl());
        $menu = site_menu();

        if ($request->routeIs('shop') && $here === $this->address(route('shop'))) {
            return $this->row($menu, $here, Product::inShopAll()->count(), route('shop'));
        }

        foreach ($menu as $item) {
            if ($this->address($item['url']) !== $here || ! ($page = $this->page($item['url']))) {
                continue;
            }
            $links = match ($item['type']) {
                'dropdown' => $item['children'],
                'mega' => collect($item['columns'])->flatMap(fn ($c) => $c['links'])->all(),
                default => [],
            };

            return $this->row($links, $here, count($page), $item['url']);
        }

        return null;
    }

    /** @param  array<int,array<string,mixed>>  $links  menu entries: label and url */
    protected function row(array $links, string $here, int $total, string $url): ?array
    {
        $tiles = [];
        foreach ($links as $link) {
            $to = $this->address($link['url']);
            if ($to === $here || isset($tiles[$to]) || ! ($members = $this->page($link['url']))) {
                continue;
            }
            $tiles[$to] = ['label' => $link['label'], 'url' => $link['url'], 'members' => $members];
        }
        if (! $tiles) {
            return null;
        }

        $tiles = array_slice($tiles, 0, self::MAX, true);
        $own = $this->own(array_column($tiles, 'url'));
        $photos = $own + $this->photos(array_map(fn ($t) => $t['members'], array_diff_key($tiles, $own)));

        return [
            'all' => ['count' => $total, 'url' => $url, 'active' => true],
            'tiles' => collect($tiles)->map(fn ($t, $to) => [
                'value' => (string) $to, 'label' => $t['label'], 'count' => count($t['members']),
                'image' => $photos[$to] ?? null, 'active' => false, 'url' => $t['url'],
            ])->values()->all(),
        ];
    }

    /**
     * What makes a listing the page it is: its path, and a category or
     * collection picked in the address (a menu link may be written as
     * /category/earrings?collection[]=pearl-edit). Sorting, price and the rest
     * leave it the same page.
     */
    protected function address(?string $url): string
    {
        [$path, $picked] = $this->parts($url);

        return $path.($picked ? '?'.http_build_query($picked) : '');
    }

    /** @return array{0: string, 1: array<string, array<int,string>>} */
    protected function parts(?string $url): array
    {
        $path = trim(rawurldecode((string) parse_url((string) $url, PHP_URL_PATH)), '/');
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        $picked = [];
        foreach (['category', 'collection'] as $key) {
            $values = array_values(array_filter((array) ($query[$key] ?? []), 'is_string'));
            sort($values);
            if ($values) {
                $picked[$key] = $values;
            }
        }

        return [$path, $picked];
    }

    /**
     * The pieces on the page a menu link leads to, or null when it is not a
     * listing or has none.
     *
     * @return array<int,true>|null
     */
    protected function page(?string $url): ?array
    {
        [$path, $picked] = $this->parts($url);

        if (preg_match('~^(category|collection)/([^/]+)$~', $path, $m)) {
            $members = $this->pieces($m[1], $m[2]);
        } elseif ($path === 'shop' && $picked) {
            $members = null;
        } else {
            return null;
        }

        foreach ($picked as $kind => $slugs) {
            $any = array_replace([], ...array_map(fn ($slug) => $this->pieces($kind, $slug), $slugs));
            $members = $members === null ? $any : array_intersect_key($members, $any);
        }

        return $members ?: null;
    }

    /** @return array<int,true> the published pieces of one category or collection */
    protected function pieces(string $kind, string $slug): array
    {
        if ($kind === 'collection') {
            $collection = Collection::active()->firstWhere('slug', $slug);

            return $collection ? $this->index->members($collection) : [];
        }

        $category = Category::where('is_active', true)->firstWhere('slug', $slug);

        return $category ? Cache::remember('storefront.pictures.category.'.StorefrontFilters::version().'.'.$category->id, 600,
            fn () => $category->shopQuery()->pluck('products.id', 'products.id')->map(fn () => true)->all()) : [];
    }

    /**
     * The pictures set in Admin → Categories and Admin → Collections, for the
     * links that lead to one of them and nothing narrower.
     *
     * @param  array<int, string>  $urls
     * @return array<string, string> address => picture
     */
    protected function own(array $urls): array
    {
        $slugs = ['category' => [], 'collection' => []];
        foreach ($urls as $url) {
            [$path, $picked] = $this->parts($url);
            if (! $picked && preg_match('~^(category|collection)/([^/]+)$~', $path, $m)) {
                $slugs[$m[1]][] = $m[2];
            }
        }

        $own = [];
        foreach (['category' => Category::class, 'collection' => Collection::class] as $kind => $model) {
            foreach ($slugs[$kind] ? $model::whereIn('slug', $slugs[$kind])->whereNotNull('image')->pluck('image', 'slug') : [] as $slug => $image) {
                if ($url = theme_asset($image)) {
                    $own[$kind.'/'.$slug] = image_variant($url, 450) ?: $url;
                }
            }
        }

        return $own;
    }

    /**
     * A photo for each tile: its most-viewed piece that no other tile shows.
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
