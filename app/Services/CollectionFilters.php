<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Collection as ProductCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A collection's own filter sidebar (owner, 2026-12-01: "In the premium
 * collections collection I want to have custom filter … Filter like category
 * etc etc").
 *
 * The store-wide sidebar (StorefrontFilters, Appearance → Storefront filters)
 * stays what every other page uses. A collection that switches this on gets a
 * sidebar built from what ITS products actually carry — their Details (Stone,
 * Metal, Finish…), variation options (Size), colours, categories and price —
 * which the owner can switch on and off, reorder and rename on the
 * collection's edit page. Settings live in `collections.filters`:
 *
 *   { enabled: bool, facets: [ { key, label, on, categories?: int[], ranges?: [[min, max|null]] } ] }
 *
 * Facet keys: collections, category, price, colors, tags, in_stock, on_sale,
 * cf:<Detail label>, opt:<option name>. The list order is the sidebar order.
 *
 * Categories carry the same settings (owner, same day: the Earrings page
 * filters by the collections it is split into — Pearl Edit, Bridal & Festive,
 * Everyday Earrings, Party Drops — and each collection keeps its own sidebar).
 * The "owner" below is either model; both have a `filters` column.
 *
 * Matching runs in PHP over a cached index of the collection's products rather
 * than as SQL LIKEs over JSON columns: details are hand-written ("Cubic
 * Zirconia & Pearl", "Moissanite (D colour, VVS1)"), and splitting and merging
 * them is what makes the filter honest. A collection is tens to hundreds of
 * pieces, so the index is small; the grid itself still paginates in SQL, with
 * the matching ids.
 *
 * URL parameters are the store-wide ones (category[], price_range[], colors[],
 * tags[], cf[Label][], attr[Name][], in_stock, on_sale) plus collection[], so a filtered link is
 * readable and the React grid needs no second dialect. Detail and option
 * filters are keyed by the products' own label, never the owner's renamed
 * one, so renaming a filter never breaks a link already shared.
 */
class CollectionFilters
{
    public const FIXED = ['collections', 'category', 'price', 'colors', 'tags', 'in_stock', 'on_sale'];

    /** Collection memberships, memoised for this request: id => [product id => true]. */
    protected array $members = [];

    protected ?\Illuminate\Support\Collection $collectionsCache = null;

    /** Whether this collection / category uses its own sidebar rather than the store-wide one. */
    public function active(Model $owner): bool
    {
        return is_array($owner->filters) && ! empty($owner->filters['enabled']);
    }

    /** The products a collection or category page lists, before any filter. */
    public function scopeFor(Model $owner): Builder
    {
        return $owner instanceof Category
            ? $owner->shopQuery()
            : app(CollectionService::class)->query($owner);
    }

    /**
     * Everything the storefront needs: the matching product ids (null when no
     * filter is chosen) and the sidebar groups, in the shape Catalog.jsx draws.
     *
     * @return array{ids: ?array<int,int>, groups: array<int,array<string,mixed>>}
     */
    public function resolve(Model $owner, Builder $scope, Request $request): array
    {
        $index = $this->index($scope);
        $facets = array_values(array_filter(
            $this->settings($owner, $index),
            fn ($f) => $f['on'] && $f['available'],
        ));
        $categories = $this->categoryTree();

        // What the visitor picked, per facet, as a predicate over one index row.
        $tests = [];
        foreach ($facets as $f) {
            if ($test = $this->selectionTest($f, $request, $categories)) {
                $tests[$f['key']] = $test;
            }
        }

        // A free min/max price (gift finder style links) narrows everything.
        $min = $request->filled('price_min') ? (float) $request->query('price_min') : null;
        $max = $request->filled('price_max') ? (float) $request->query('price_max') : null;
        $items = array_filter($index['items'], fn ($i) => ($min === null || $i['price'] >= $min) && ($max === null || $i['price'] <= $max));

        $passes = function (array $item, ?string $except) use ($tests): bool {
            foreach ($tests as $key => $test) {
                if ($key !== $except && ! $test($item)) {
                    return false;
                }
            }

            return true;
        };

        $ids = null;
        if ($tests || $min !== null || $max !== null) {
            $ids = array_keys(array_filter($items, fn ($i) => $passes($i, null)));
        }

        $groups = [];
        foreach ($facets as $f) {
            // Counts ignore this facet's own picks, so ticking "Pearl" does not
            // zero out "Cubic Zirconia" — the usual OR-within, AND-across rule.
            $pool = array_filter($items, fn ($i) => $passes($i, $f['key']));
            if ($group = $this->group($f, $pool, $index, $request, $categories)) {
                $groups[] = $group;
            }
        }

        return ['ids' => $ids, 'groups' => $groups];
    }

    /**
     * The owner's facet list merged with what the products carry now: saved
     * facets keep their order, label and switch; anything new the products
     * have grown since is appended, switched off. Never saved yet: a sensible
     * default list, built from the products.
     *
     * @return array<int,array<string,mixed>>
     */
    public function settings(Model $owner, array $index): array
    {
        $available = $this->availableFacets($index, $owner);
        $saved = is_array($owner->filters) ? (array) ($owner->filters['facets'] ?? []) : [];
        $configured = $saved !== [];

        $out = [];
        foreach ($saved as $f) {
            $key = is_array($f) ? (string) ($f['key'] ?? '') : '';
            if ($key === '' || isset($out[$key])) {
                continue;
            }
            $meta = $available[$key] ?? null;
            $out[$key] = $this->facet($key, $f, $meta, $index, $owner);
        }

        foreach ($this->defaultOrder($available) as $key) {
            if (! isset($out[$key])) {
                $out[$key] = $this->facet($key, ['on' => $configured ? false : $available[$key]['default_on']], $available[$key], $index, $owner);
            }
        }

        return array_values($out);
    }

    /** One facet's settings, filled in with defaults and what it can offer. */
    protected function facet(string $key, array $saved, ?array $meta, array $index, Model $owner): array
    {
        $facet = [
            'key' => $key,
            'label' => trim((string) ($saved['label'] ?? '')) ?: ($meta['label'] ?? $this->defaultLabel($key)),
            'on' => (bool) ($saved['on'] ?? false),
            'available' => $meta !== null,
            'kind' => $this->kind($key),
            'source' => $meta['source'] ?? $this->sourceLabel($key),
            'summary' => $meta['summary'] ?? 'None of these products carry it right now.',
        ];

        if ($key === 'category') {
            $ids = array_values(array_filter(array_map('intval', (array) ($saved['categories'] ?? []))));
            $facet['categories'] = $ids ?: $this->defaultCategories($index, $owner);
            $facet['category_choices'] = $this->categoryChoices($index, $owner);
        }

        if ($key === 'collections') {
            $ids = array_values(array_filter(array_map('intval', (array) ($saved['collections'] ?? []))));
            $choices = $this->collectionChoices($index, $owner);
            $facet['collections'] = $ids ?: array_column($choices, 'id');
            $facet['collection_choices'] = $choices;
        }

        if ($key === 'price') {
            $facet['ranges'] = $this->sanitiseRanges((array) ($saved['ranges'] ?? [])) ?: config('collection_filters.default_price_ranges');
        }

        return $facet;
    }

    // ------------------------------------------------------------------
    // The index — one row per product, every facet's values, cached.
    // ------------------------------------------------------------------

    public function index(Builder $scope): array
    {
        $listed = offer_pricing()->listedPriceSql();

        // The listed-price SQL carries the live offers, so a new or ended
        // offer moves the cache key and the price bands are never stale.
        $key = 'collection.filters.index.'.StorefrontFilters::version().'.'.md5(implode('|', [
            $scope->toSql(), serialize($scope->getBindings()), $listed,
        ]));

        return Cache::remember($key, 600, fn () => $this->buildIndex($scope, $listed));
    }

    protected function buildIndex(Builder $scope, string $listed): array
    {
        $products = (clone $scope)->reorder()
            ->select([
                'products.id', 'products.category_id', 'products.options', 'products.tags', 'products.colors',
                'products.custom_label', 'products.custom_value', 'products.custom_fields',
                'products.in_stock', 'products.price', 'products.compare_at_price',
            ])
            ->selectRaw("{$listed} as listed_price")
            ->orderBy('products.id')
            ->get();

        $pivot = $products->isEmpty() ? collect() : DB::table('category_product')
            ->whereIn('product_id', $products->pluck('id'))
            ->get(['product_id', 'category_id'])
            ->groupBy('product_id');

        // First spelling seen wins, so "Cubic zirconia" and "Cubic Zirconia"
        // become one option — whichever way the catalogue wrote it first.
        $casing = [];
        $canon = function (string $scope, string $value) use (&$casing): string {
            $lower = mb_strtolower($value);

            return $casing[$scope][$lower] ??= $value;
        };

        $valueAliases = $this->lowerKeys(config('collection_filters.value_aliases', []));
        $optionAliases = $this->lowerKeys(config('collection_filters.option_aliases', []), false);

        $items = [];
        foreach ($products as $p) {
            $price = (float) $p->listed_price;
            $regular = (float) $p->price;

            $cf = [];
            foreach ($p->customFieldList() as $field) {
                $label = $canon('label', $this->clean($field['label']));
                $aliases = $valueAliases[mb_strtolower($label)] ?? [];
                foreach ($this->tokens($field['value']) as $token) {
                    $token = $aliases[mb_strtolower($token)] ?? $token;
                    $cf[$label][] = $canon('cf:'.$label, $token);
                }
            }

            $opt = [];
            foreach ((array) ($p->options ?? []) as $option) {
                $name = $this->clean((string) ($option['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $name = $canon('option', $optionAliases[mb_strtolower($name)] ?? $name);
                foreach ((array) ($option['values'] ?? []) as $v) {
                    if (($v = $this->clean((string) $v)) !== '') {
                        $opt[$name][] = $canon('opt:'.$name, $v);
                    }
                }
            }

            $items[$p->id] = [
                'id' => $p->id,
                'cats' => array_values(array_unique(array_filter(array_merge(
                    [(int) $p->category_id],
                    ($pivot[$p->id] ?? collect())->pluck('category_id')->map(fn ($c) => (int) $c)->all(),
                )))),
                // Whole taka, as the cards print it.
                'price' => (int) round($price),
                'in_stock' => (bool) $p->in_stock,
                'on_sale' => $price < $regular - 0.001 || ((float) $p->compare_at_price > $regular),
                'colors' => array_values(array_unique(array_map(fn ($c) => $canon('colors', $c), $p->color_list))),
                'tags' => array_values(array_unique(array_map(
                    fn ($t) => $canon('tags', $t),
                    array_filter(array_map(fn ($t) => $this->clean($t), explode(',', (string) $p->tags))),
                ))),
                'cf' => array_map(fn ($v) => array_values(array_unique($v)), $cf),
                'opt' => array_map(fn ($v) => array_values(array_unique($v)), $opt),
            ];
        }

        return ['items' => $items, 'total' => count($items)];
    }

    /**
     * "Cubic Zirconia, Imitation Pearl & Turquoise" → three values; the
     * bracketed spec on "Moissanite (D colour, VVS1)" is dropped.
     *
     * @return array<int,string>
     */
    public function tokens(string $value): array
    {
        $value = preg_replace('/\s*\([^)]*\)/u', '', $value) ?? $value;
        $parts = preg_split('/\s*(?:&|,|\+)\s*/u', $value) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($t) => $this->clean($t), $parts), fn ($t) => $t !== '')));
    }

    protected function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    protected function lowerKeys(array $map, bool $nested = true): array
    {
        $out = [];
        foreach ($map as $k => $v) {
            $out[mb_strtolower((string) $k)] = $nested && is_array($v) ? $this->lowerKeys($v, false) : $v;
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // What the products can offer as filters.
    // ------------------------------------------------------------------

    /** @return array<string,array{label:string,source:string,summary:string,default_on:bool,count:int}> */
    public function availableFacets(array $index, ?Model $owner = null): array
    {
        $items = $index['items'];
        $out = [];

        // Other collections these pieces also belong to. Starts switched on
        // for a category page (that is what the Earrings page is split by);
        // off on a collection, where it is rarely what a shopper wants.
        if ($items && ($choices = $this->collectionChoices($index, $owner))) {
            $out['collections'] = ['count' => count($choices), 'default_on' => $owner instanceof Category,
                'summary' => $this->summarise(array_column($choices, 'count', 'name'))];
        }

        $catCount = count(array_filter($items, fn ($i) => $i['cats']));
        if ($catCount) {
            $out['category'] = ['count' => $catCount, 'default_on' => true];
        }
        if ($items) {
            $prices = array_column($items, 'price');
            $out['price'] = ['count' => count($items), 'default_on' => true,
                'summary' => money(min($prices)).' to '.money(max($prices))];
        }

        foreach (['colors', 'tags'] as $key) {
            $values = $this->valueCounts($items, fn ($i) => $i[$key]);
            if ($values) {
                $out[$key] = ['count' => array_sum($values), 'default_on' => $key === 'colors', 'summary' => $this->summarise($values)];
            }
        }

        $stock = count(array_filter($items, fn ($i) => $i['in_stock']));
        if ($items) {
            $out['in_stock'] = ['count' => $stock, 'default_on' => true,
                'summary' => $stock === count($items) ? 'Every piece here is in stock today, so it stays hidden until one is not.' : $stock.' of '.count($items).' in stock'];
        }
        $sale = count(array_filter($items, fn ($i) => $i['on_sale']));
        if ($items) {
            $out['on_sale'] = ['count' => $sale, 'default_on' => true,
                'summary' => $sale ? $sale.' on offer right now' : 'Nothing here is on offer right now, so it stays hidden until something is.'];
        }

        $defaultDetails = array_map('mb_strtolower', config('collection_filters.default_on_details', []));
        $defaultOptions = array_map('mb_strtolower', config('collection_filters.default_on_options', []));

        foreach (['cf' => $defaultDetails, 'opt' => $defaultOptions] as $bucket => $defaults) {
            $names = [];
            foreach ($items as $i) {
                foreach (array_keys($i[$bucket]) as $name) {
                    $names[$name] = ($names[$name] ?? 0) + 1;
                }
            }
            arsort($names);
            foreach ($names as $name => $n) {
                $values = $this->valueCounts($items, fn ($i) => $i[$bucket][$name] ?? []);
                $out[$bucket.':'.$name] = [
                    'count' => $n,
                    'default_on' => in_array(mb_strtolower($name), $defaults, true),
                    'summary' => $n.' '.($n === 1 ? 'piece' : 'pieces').' · '.$this->summarise($values),
                ];
            }
        }

        foreach ($out as $key => &$meta) {
            $meta['label'] = $this->defaultLabel($key);
            $meta['source'] = $this->sourceLabel($key);
            $meta['summary'] ??= $meta['count'].' pieces';
        }

        return $out;
    }

    /** The order a never-configured collection starts in. */
    protected function defaultOrder(array $available): array
    {
        $keys = array_keys($available);
        $first = ['collections', 'category', 'price'];
        foreach (config('collection_filters.default_on_details', []) as $d) {
            $first[] = $this->findKey($keys, 'cf:'.$d);
        }
        foreach (config('collection_filters.default_on_options', []) as $o) {
            $first[] = $this->findKey($keys, 'opt:'.$o);
        }
        $first = array_merge($first, ['colors', 'in_stock', 'on_sale']);

        $first = array_values(array_filter($first, fn ($k) => $k !== null && isset($available[$k])));
        $rest = array_values(array_filter($keys, fn ($k) => ! in_array($k, $first, true) && $k !== 'tags'));
        $tail = isset($available['tags']) ? ['tags'] : [];

        return array_values(array_unique(array_merge($first, $rest, $tail)));
    }

    protected function findKey(array $keys, string $wanted): ?string
    {
        foreach ($keys as $k) {
            if (mb_strtolower($k) === mb_strtolower($wanted)) {
                return $k;
            }
        }

        return null;
    }

    public function kind(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'cf:') => 'detail',
            str_starts_with($key, 'opt:') => 'option',
            default => $key,
        };
    }

    public function defaultLabel(string $key): string
    {
        return match (true) {
            $key === 'collections' => 'Collection',
            $key === 'category' => 'Category',
            $key === 'price' => 'Price',
            $key === 'colors' => 'Colour',
            $key === 'tags' => 'Tags',
            $key === 'in_stock' => 'In stock only',
            $key === 'on_sale' => 'On offer',
            default => substr($key, strpos($key, ':') + 1),
        };
    }

    protected function sourceLabel(string $key): string
    {
        return match (true) {
            $key === 'collections' => 'The collections these pieces are also in',
            $key === 'category' => 'The categories these pieces are filed under',
            $key === 'price' => 'Listed price, after any live offer',
            $key === 'colors' => 'Each product\'s Colours',
            $key === 'tags' => 'Each product\'s Tags',
            $key === 'in_stock' => 'A single tick box',
            $key === 'on_sale' => 'A single tick box: pieces with a live offer or a compare-at price',
            str_starts_with($key, 'cf:') => 'Product Details → '.substr($key, 3),
            str_starts_with($key, 'opt:') => 'Variation option → '.substr($key, 4),
            default => '',
        };
    }

    /** @return array<string,int> value => products carrying it, most first */
    protected function valueCounts(array $items, callable $values): array
    {
        $counts = [];
        foreach ($items as $i) {
            foreach ($values($i) as $v) {
                $counts[$v] = ($counts[$v] ?? 0) + 1;
            }
        }
        arsort($counts);

        return $counts;
    }

    protected function summarise(array $counts): string
    {
        $shown = array_slice(array_keys($counts), 0, 5);
        $more = count($counts) - count($shown);

        return implode(', ', $shown).($more > 0 ? ' +'.$more.' more' : '');
    }

    // ------------------------------------------------------------------
    // Categories.
    // ------------------------------------------------------------------

    /** @return array<int,array{id:int,name:string,slug:string,parent_id:?int,is_active:bool}> */
    protected function categoryTree(): array
    {
        return Category::get(['id', 'name', 'slug', 'parent_id', 'is_active'])
            ->mapWithKeys(fn ($c) => [$c->id => [
                'id' => (int) $c->id, 'name' => $c->name, 'slug' => $c->slug,
                'parent_id' => $c->parent_id ? (int) $c->parent_id : null, 'is_active' => (bool) $c->is_active,
            ]])->all();
    }

    /** A category and its sub-categories, as the category page itself counts them. */
    protected function withChildren(int $id, array $tree): array
    {
        return array_merge([$id], array_keys(array_filter($tree, fn ($c) => $c['parent_id'] === $id)));
    }

    /** Every active category any of these pieces is filed under, with counts (for the admin). */
    public function categoryChoices(array $index, ?Model $owner = null): array
    {
        $tree = $this->categoryTree();
        $out = [];
        foreach ($tree as $id => $c) {
            // A category page filtering by itself would offer one box that
            // matches everything.
            if (! $c['is_active'] || ($owner instanceof Category && $id === $owner->id)) {
                continue;
            }
            $family = $this->withChildren($id, $tree);
            $n = count(array_filter($index['items'], fn ($i) => array_intersect($i['cats'], $family)));
            if ($n) {
                $parent = $c['parent_id'] ? ($tree[$c['parent_id']]['name'] ?? null) : null;
                $out[] = ['id' => $id, 'name' => $parent ? $parent.' › '.$c['name'] : $c['name'], 'count' => $n];
            }
        }
        usort($out, fn ($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $out;
    }

    /**
     * Where a fresh Category filter starts: on a category page its own
     * sub-categories; on a collection, the top-level families its pieces'
     * main categories belong to.
     */
    protected function defaultCategories(array $index, ?Model $owner = null): array
    {
        $tree = $this->categoryTree();
        if ($owner instanceof Category) {
            return array_values(array_map(fn ($c) => $c['id'], array_filter(
                $tree, fn ($c) => $c['parent_id'] === $owner->id && $c['is_active'],
            )));
        }
        $counts = [];
        foreach ($index['items'] as $i) {
            $primary = $i['cats'][0] ?? null;
            if (! $primary || ! isset($tree[$primary])) {
                continue;
            }
            $top = $tree[$primary]['parent_id'] && isset($tree[$tree[$primary]['parent_id']]) ? $tree[$primary]['parent_id'] : $primary;
            if ($tree[$top]['is_active']) {
                $counts[$top] = ($counts[$top] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_keys($counts);
    }

    // ------------------------------------------------------------------
    // Collections.
    // ------------------------------------------------------------------

    /**
     * Which products a collection holds, as a set. Cached with the catalogue
     * version (any product save) and the collection's own last change.
     *
     * @return array<int,true>
     */
    public function members(ProductCollection $collection): array
    {
        return $this->members[$collection->id] ??= Cache::remember(
            'collection.filters.members.'.StorefrontFilters::version().'.'.$collection->id.'.'.$collection->updated_at?->timestamp,
            600,
            fn () => array_fill_keys(app(CollectionService::class)->query($collection)->pluck('products.id')->map(fn ($id) => (int) $id)->all(), true),
        );
    }

    /** Active collections, once per request. */
    protected function activeCollections(): \Illuminate\Support\Collection
    {
        return $this->collectionsCache ??= ProductCollection::active()->orderBy('position')->orderBy('name')->get();
    }

    /** Active collections sharing at least one piece with this page, with counts (for the admin). */
    public function collectionChoices(array $index, ?Model $owner = null): array
    {
        $out = [];
        foreach ($this->activeCollections() as $c) {
            if ($owner instanceof ProductCollection && $c->id === $owner->id) {
                continue;
            }
            $members = $this->members($c);
            $n = count(array_filter($index['items'], fn ($i) => isset($members[$i['id']])));
            if ($n) {
                $out[] = ['id' => (int) $c->id, 'name' => $c->name, 'slug' => $c->slug, 'count' => $n];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Price bands.
    // ------------------------------------------------------------------

    /** @return array<int,array{0:int,1:?int}> */
    public function sanitiseRanges(array $ranges): array
    {
        $out = [];
        foreach ($ranges as $r) {
            if (! is_array($r) || ! isset($r[0]) || ! is_numeric($r[0])) {
                continue;
            }
            $min = max(0, (int) $r[0]);
            $max = isset($r[1]) && is_numeric($r[1]) ? (int) $r[1] : null;
            if ($max !== null && $max < $min) {
                continue;
            }
            $out[] = [$min, $max];
        }

        return array_slice($out, 0, 12);
    }

    /** "0-999" / "1000 - 1499" / "3000+" lines → bands. */
    public function parseRanges(string $text): array
    {
        $ranges = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = str_replace([',', '৳', 'tk', 'Tk', ' '], '', trim($line));
            if (preg_match('/^(\d+)(?:\+|-|–)$/u', $line, $m)) {
                $ranges[] = [(int) $m[1], null];
            } elseif (preg_match('/^(\d+)(?:-|–)(\d+)$/u', $line, $m)) {
                $ranges[] = [(int) $m[1], (int) $m[2]];
            }
        }

        return $this->sanitiseRanges($ranges);
    }

    public function rangeValue(array $r): string
    {
        return $r[0].'-'.($r[1] ?? '');
    }

    public function rangeLabel(array $r): string
    {
        [$min, $max] = $r;

        return match (true) {
            $max === null => money($min).' & above',
            $min <= 0 => 'Under '.money($max + 1),
            default => money($min).' – '.money($max),
        };
    }

    // ------------------------------------------------------------------
    // The visitor's picks.
    // ------------------------------------------------------------------

    /** A predicate for this facet's picks, or null when nothing is picked. */
    protected function selectionTest(array $facet, Request $request, array $tree): ?callable
    {
        $key = $facet['key'];
        $picked = $this->picked($facet, $request);
        if ($picked === []) {
            return null;
        }

        switch ($facet['kind']) {
            case 'collections':
                $sets = [];
                foreach ($this->activeCollections() as $c) {
                    if (in_array(mb_strtolower($c->slug), $picked, true)) {
                        $sets[] = $this->members($c);
                    }
                }

                return fn ($i) => (bool) array_filter($sets, fn ($set) => isset($set[$i['id']]));

            case 'category':
                $ids = [];
                foreach ($tree as $id => $c) {
                    if (in_array(mb_strtolower($c['slug']), $picked, true)) {
                        $ids = array_merge($ids, $this->withChildren($id, $tree));
                    }
                }

                return fn ($i) => (bool) array_intersect($i['cats'], $ids);

            case 'price':
                $bands = [];
                foreach ($picked as $v) {
                    if (preg_match('/^(\d+)-(\d*)$/', $v, $m)) {
                        $bands[] = [(int) $m[1], $m[2] === '' ? null : (int) $m[2]];
                    }
                }

                return fn ($i) => (bool) array_filter($bands, fn ($b) => $i['price'] >= $b[0] && ($b[1] === null || $i['price'] <= $b[1]));

            case 'in_stock':
            case 'on_sale':
                return fn ($i) => $i[$key];

            default:
                return fn ($i) => (bool) array_intersect(array_map('mb_strtolower', $this->values($i, $key)), $picked);
        }
    }

    /** The lower-cased values picked for a facet, read from its URL parameter. */
    protected function picked(array $facet, Request $request): array
    {
        $key = $facet['key'];
        $raw = match ($facet['kind']) {
            'collections' => $request->query('collection', []),
            'category' => $request->query('category', []),
            'price' => $request->query('price_range', []),
            'colors' => $request->query('colors', []),
            'tags' => $request->query('tags', []),
            'in_stock', 'on_sale' => $request->boolean($key) ? ['1'] : [],
            'detail' => $this->keyed((array) $request->query('cf', []), substr($key, 3)),
            'option' => $this->keyed((array) $request->query('attr', []), substr($key, 4)),
            default => [],
        };

        return array_values(array_filter(array_map(fn ($v) => mb_strtolower(trim((string) $v)), (array) $raw), fn ($v) => $v !== ''));
    }

    /** cf[Stone][] / attr[Size][], matched without regard to case or a known typo. */
    protected function keyed(array $param, string $name): array
    {
        $aliases = $this->lowerKeys(config('collection_filters.option_aliases', []), false);
        $out = [];
        foreach ($param as $k => $values) {
            $k = (string) $k;
            $k = $aliases[mb_strtolower($k)] ?? $k;
            if (mb_strtolower($k) === mb_strtolower($name)) {
                $out = array_merge($out, (array) $values);
            }
        }

        return $out;
    }

    protected function values(array $item, string $key): array
    {
        return match (true) {
            $key === 'colors', $key === 'tags' => $item[$key],
            str_starts_with($key, 'cf:') => $item['cf'][substr($key, 3)] ?? [],
            str_starts_with($key, 'opt:') => $item['opt'][substr($key, 4)] ?? [],
            default => [],
        };
    }

    // ------------------------------------------------------------------
    // Sidebar groups.
    // ------------------------------------------------------------------

    protected function group(array $f, array $pool, array $index, Request $request, array $tree): ?array
    {
        $key = $f['key'];
        $picked = $this->picked($f, $request);
        $isColor = $key === 'colors' || ($f['kind'] === 'option' && preg_match('/colou?r/i', $key));
        $options = [];

        switch ($f['kind']) {
            case 'collections':
                $byId = $this->activeCollections()->keyBy('id');
                foreach ($f['collections'] as $id) {
                    $c = $byId[$id] ?? null;
                    if (! $c) {
                        continue;
                    }
                    $members = $this->members($c);
                    $has = fn ($i) => isset($members[$i['id']]);
                    if (! array_filter($index['items'], $has)) {
                        continue;
                    }
                    $options[] = $this->option($c->slug, $c->name, count(array_filter($pool, $has)), $picked);
                }
                break;

            case 'category':
                foreach ($f['categories'] as $id) {
                    $c = $tree[$id] ?? null;
                    if (! $c || ! $c['is_active']) {
                        continue;
                    }
                    $family = $this->withChildren($id, $tree);
                    $has = fn ($i) => (bool) array_intersect($i['cats'], $family);
                    // A category none of these pieces is in is not an option.
                    if (! array_filter($index['items'], $has)) {
                        continue;
                    }
                    $options[] = $this->option($c['slug'], $c['name'], count(array_filter($pool, $has)), $picked);
                }
                break;

            case 'price':
                foreach ($f['ranges'] as $r) {
                    $in = fn ($i) => $i['price'] >= $r[0] && ($r[1] === null || $i['price'] <= $r[1]);
                    if (! array_filter($index['items'], $in)) {
                        continue;
                    }
                    $options[] = $this->option($this->rangeValue($r), $this->rangeLabel($r), count(array_filter($pool, $in)), $picked);
                }
                break;

            case 'in_stock':
            case 'on_sale':
                $n = count(array_filter($pool, fn ($i) => $i[$key]));
                $everywhere = count(array_filter($index['items'], fn ($i) => $i[$key]));
                $on = $picked !== [];
                // A tick box that cannot narrow anything is noise: everything
                // here is in stock, or nothing is on offer. Judged on the whole
                // page, so it does not vanish while other filters are ticked.
                if (! $on && ($everywhere === 0 || $everywhere === count($index['items']))) {
                    return null;
                }

                return [
                    'key' => $key, 'type' => 'toggle', 'label' => $f['label'], 'param' => $key, 'is_color' => false,
                    'options' => [['value' => '1', 'label' => $f['label'], 'hex' => null, 'checked' => $on, 'count' => $n]],
                ];

            default:
                $all = $this->valueCounts($index['items'], fn ($i) => $this->values($i, $key));
                // array_keys() turns "7" into 7; the products hold strings.
                $values = array_map('strval', array_keys($all));
                if ($f['kind'] === 'option') {
                    natcasesort($values);
                }
                foreach ($values as $v) {
                    $n = count(array_filter($pool, fn ($i) => in_array($v, $this->values($i, $key), true)));
                    $options[] = array_merge($this->option($v, $v, $n, $picked), ['hex' => $isColor ? color_hex($v) : null]);
                }
        }

        if (! $options) {
            return null;
        }

        // One value every piece on the page shares (all Brass, say) can never
        // narrow the grid, so the group only takes up room. Judged on the whole
        // page rather than what is left after other picks, or groups would
        // vanish and reappear as the shopper ticks.
        if ($picked === [] && count($options) === 1 && $f['kind'] !== 'collections') {
            $only = $options[0]['value'];
            $total = count($index['items']);
            $covered = match ($f['kind']) {
                'category' => count(array_filter($index['items'], fn ($i) => (bool) array_intersect($i['cats'], $this->withChildren((int) collect($tree)->firstWhere('slug', $only)['id'], $tree)))),
                'price' => count(array_filter($index['items'], function ($i) use ($only) {
                    [$min, $max] = array_pad(explode('-', $only), 2, '');

                    return $i['price'] >= (int) $min && ($max === '' || $i['price'] <= (int) $max);
                })),
                default => count(array_filter($index['items'], fn ($i) => in_array($only, $this->values($i, $key), true))),
            };
            if ($covered === $total) {
                return null;
            }
        }

        return [
            'key' => $key,
            'type' => $isColor ? 'attribute' : 'checkbox',
            'label' => $f['label'],
            'param' => match ($f['kind']) {
                'collections' => 'collection[]',
                'category' => 'category[]',
                'price' => 'price_range[]',
                'detail' => 'cf['.substr($key, 3).'][]',
                'option' => 'attr['.substr($key, 4).'][]',
                default => $key.'[]',
            },
            'is_color' => (bool) $isColor,
            'options' => array_values($options),
        ];
    }

    protected function option(string $value, string $label, int $count, array $picked): array
    {
        return [
            'value' => $value,
            'label' => $label,
            'hex' => null,
            'checked' => in_array(mb_strtolower($value), $picked, true),
            'count' => $count,
        ];
    }

    // ------------------------------------------------------------------
    // Saving.
    // ------------------------------------------------------------------

    /** The admin form's JSON → what is stored. Unknown keys and junk are dropped. */
    public function sanitise(mixed $input): ?array
    {
        if (! is_array($input)) {
            return null;
        }

        $facets = [];
        $seen = [];
        foreach ((array) ($input['facets'] ?? []) as $f) {
            if (! is_array($f)) {
                continue;
            }
            $key = trim((string) ($f['key'] ?? ''));
            $valid = in_array($key, self::FIXED, true)
                || (preg_match('/^(cf|opt):(.{1,80})$/u', $key) && ! str_contains($key, '[') && ! str_contains($key, ']'));
            if (! $valid || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $row = [
                'key' => $key,
                'label' => mb_substr(trim(strip_tags((string) ($f['label'] ?? ''))), 0, 60),
                'on' => filter_var($f['on'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
            if ($key === 'category') {
                $row['categories'] = array_values(array_unique(array_filter(array_map('intval', (array) ($f['categories'] ?? [])))));
            }
            if ($key === 'collections') {
                $row['collections'] = array_values(array_unique(array_filter(array_map('intval', (array) ($f['collections'] ?? [])))));
            }
            if ($key === 'price') {
                $row['ranges'] = is_string($f['ranges'] ?? null)
                    ? $this->parseRanges($f['ranges'])
                    : $this->sanitiseRanges((array) ($f['ranges'] ?? []));
            }
            $facets[] = $row;

            if (count($facets) >= 40) {
                break;
            }
        }

        return [
            'enabled' => filter_var($input['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'facets' => $facets,
        ];
    }
}
