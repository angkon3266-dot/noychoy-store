<?php

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Owner, 2026-12-14: "Add Ring, Earring under Moissanite … ring, earring and
 * necklace too under moissanite … also look at the earring collections".
 *
 * - Three sub-categories under Moissanites (Rings / Earrings / Necklaces). A
 *   category page lists its children's pieces, so /category/moissanites still
 *   shows everything, and the smart collection "The Moissanite" (category is
 *   Moissanites) keeps matching because the pieces keep that category too.
 * - Every Moissanites piece is filed into one of them by its name.
 * - Moissanite studs and drops join Earrings, so "All Earrings" and its
 *   filters show them; "The Moissanite" becomes an option in the Earrings
 *   page's Collection filter. An earring piece left with no category at all
 *   (#243) is filed under Earrings.
 * - The menu's Moissanite item turns from a plain link (which never shows its
 *   children) into a dropdown of Ring / Earring / Necklace — its old children
 *   pointed at the general Necklace category and at /category/earring, which
 *   does not exist. The Earrings dropdown gains "Moissanite Earrings".
 *
 * Everything it changes is written to storage/app/moissanite-split-backup-
 * 2026-12-14.json first. A store without a Moissanites category (tests, a
 * fresh install) is left alone.
 */
return new class extends Migration
{
    private const TYPES = [
        'rings' => ['name' => 'Moissanite Rings', 'menu' => 'Ring', 'match' => '/\brings?\b/i'],
        'earrings' => ['name' => 'Moissanite Earrings', 'menu' => 'Earring', 'match' => '/\b(studs?|earrings?)\b/i'],
        'necklaces' => ['name' => 'Moissanite Necklaces', 'menu' => 'Necklace', 'match' => '/\b(necklaces?|pendants?)\b/i'],
    ];

    public function up(): void
    {
        $parent = Category::where('slug', 'moissanites')->first();
        if (! $parent) {
            return;
        }
        $earrings = Category::where('slug', 'earrings')->first();
        $collection = Collection::where('slug', 'moissanite')->first();

        $backup = [
            'menu' => Setting::get('menu'),
            'earrings_filters' => $earrings?->filters,
            'products' => [],
        ];

        // 1. The sub-categories.
        $subs = [];
        foreach (self::TYPES as $key => $type) {
            $subs[$key] = Category::firstOrCreate(
                ['slug' => 'moissanite-'.$key],
                ['name' => $type['name'], 'parent_id' => $parent->id, 'is_active' => true, 'position' => count($subs) + 1],
            );
        }

        // 2. File each piece. Products listed under Moissanites either way.
        $pieces = Product::where('category_id', $parent->id)
            ->orWhereHas('categories', fn ($q) => $q->where('categories.id', $parent->id))
            ->with('categories:id')->get();

        foreach ($pieces as $product) {
            $add = [];
            foreach (self::TYPES as $key => $type) {
                if (preg_match($type['match'], $product->name)) {
                    $add[] = $subs[$key]->id;
                    if ($key === 'earrings' && $earrings) {
                        $add[] = $earrings->id;
                    }
                    break;
                }
            }
            $add = array_values(array_diff($add, $product->categories->pluck('id')->all()));
            if ($add) {
                $backup['products'][$product->id] = $product->categories->pluck('id')->all();
                $product->categories()->syncWithoutDetaching($add);
                $product->touch();
            }
        }

        // 3. Earring pieces with no category at all.
        if ($earrings) {
            Product::whereNull('category_id')->whereDoesntHave('categories')
                ->where('name', 'like', '%Earring%')->get()
                ->each(function (Product $product) use ($earrings, &$backup) {
                    $backup['products'][$product->id] = [];
                    $product->categories()->syncWithoutDetaching([$earrings->id]);
                    $product->forceFill(['category_id' => $earrings->id])->save();
                });
        }

        // 4. "The Moissanite" in the Earrings page's Collection filter.
        if ($earrings && $collection && is_array($earrings->filters)) {
            $filters = $earrings->filters;
            foreach ($filters['facets'] ?? [] as $i => $facet) {
                if (($facet['key'] ?? null) === 'collections' && ! in_array($collection->id, $facet['collections'] ?? [], true)) {
                    $filters['facets'][$i]['collections'][] = $collection->id;
                }
            }
            $earrings->forceFill(['filters' => $filters])->save();
        }

        // 5. The menu.
        Storage::put('moissanite-split-backup-2026-12-14.json', json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $menu = Setting::get('menu');
        if (! is_array($menu) || $menu === []) {
            return;
        }
        $link = fn (string $label, Category $c) => [
            'label' => $label, 'new_tab' => false,
            'url' => route('category.show', $c->slug), 'target' => 'custom', 'collection_id' => null,
        ];

        foreach ($menu as $i => $item) {
            $label = strtolower(trim((string) ($item['label'] ?? '')));
            if ($label === 'moissanite' || ($collection && ($item['collection_id'] ?? null) === $collection->id)) {
                $menu[$i]['type'] = 'dropdown';
                $menu[$i]['view_all_mobile'] = true;
                $menu[$i]['columns'] = [];
                $menu[$i]['children'] = array_map(
                    fn ($key) => $link(self::TYPES[$key]['menu'], $subs[$key]),
                    array_keys(self::TYPES),
                );
            } elseif ($label === 'earrings') {
                $url = route('category.show', $subs['earrings']->slug);
                if (! collect($item['children'] ?? [])->contains('url', $url)) {
                    $menu[$i]['children'][] = $link('Moissanite Earrings', $subs['earrings']);
                }
            }
        }
        Setting::put('menu', $menu);
    }

    public function down(): void
    {
        // Restore by hand from storage/app/moissanite-split-backup-2026-12-14.json.
    }
};
