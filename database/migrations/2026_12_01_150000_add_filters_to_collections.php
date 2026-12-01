<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-01: "In the premium collections collection I want to have
 * custom filter - build these setting too. Filter like category etc etc",
 * then: the earring collections (Pearl Edit, Bridal & Festive, Everyday
 * Earrings, Party Drops) are also the Earrings menu — filter Earrings by
 * them, and "each collection will have their own custom filter option".
 *
 * `filters` on collections and categories holds a page's own filter sidebar
 * (App\Services\CollectionFilters). Empty means the store-wide sidebar from
 * Appearance, as before, so every other page is unchanged.
 *
 * Switched on here, with starting sets built from what the pieces really
 * carry (checked on production the same day):
 *  - Premium Collections: its five families, price bands that split its
 *    ৳450–6,320 range, Metal, Stone, Finish, ring Size, Colour, On offer.
 *  - Earrings (category): Collection first — the four earring collections —
 *    then its sub-categories, price, Stone, Metal, Finish, Colour, On offer.
 *  - The four earring collections: on, with the default set the engine builds
 *    from each one's pieces (an empty facet list means "defaults").
 * The owner rearranges any of it from the collection's or category's edit page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->json('filters')->nullable()->after('sort');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->json('filters')->nullable();
        });

        $bands = [[0, 999], [1000, 1499], [1500, 2999], [3000, null]];

        $premium = DB::table('collections')->where('slug', 'premium-collections')->first();
        if ($premium && $premium->filters === null) {
            $categories = DB::table('categories')
                ->whereIn('slug', ['earrings', 'rings', 'necklace', 'bracelet', 'moissanites'])
                ->pluck('id', 'slug');
            $ordered = collect(['earrings', 'rings', 'necklace', 'bracelet', 'moissanites'])
                ->map(fn ($slug) => $categories[$slug] ?? null)->filter()->values()->all();

            DB::table('collections')->where('id', $premium->id)->update(['filters' => json_encode([
                'enabled' => true,
                'facets' => [
                    ['key' => 'category', 'label' => 'Category', 'on' => true, 'categories' => $ordered],
                    ['key' => 'price', 'label' => 'Price', 'on' => true, 'ranges' => $bands],
                    ['key' => 'cf:Metal', 'label' => 'Metal', 'on' => true],
                    ['key' => 'cf:Stone', 'label' => 'Stone', 'on' => true],
                    ['key' => 'cf:Finish', 'label' => 'Finish', 'on' => true],
                    ['key' => 'opt:Size', 'label' => 'Ring size', 'on' => true],
                    ['key' => 'colors', 'label' => 'Colour', 'on' => true],
                    ['key' => 'on_sale', 'label' => 'On offer', 'on' => true],
                    ['key' => 'in_stock', 'label' => 'In stock only', 'on' => true],
                ],
            ])]);
        }

        $earringCollections = ['pearl-edit', 'bridal-festive', 'everyday-earrings', 'party-drops'];
        $collectionIds = DB::table('collections')->whereIn('slug', $earringCollections)->pluck('id', 'slug');

        $earrings = DB::table('categories')->where('slug', 'earrings')->first();
        if ($earrings && $earrings->filters === null) {
            DB::table('categories')->where('id', $earrings->id)->update(['filters' => json_encode([
                'enabled' => true,
                'facets' => [
                    ['key' => 'collections', 'label' => 'Collection', 'on' => true,
                        'collections' => collect($earringCollections)->map(fn ($s) => $collectionIds[$s] ?? null)->filter()->values()->all()],
                    ['key' => 'category', 'label' => 'Style', 'on' => true, 'categories' => []],
                    ['key' => 'price', 'label' => 'Price', 'on' => true, 'ranges' => $bands],
                    ['key' => 'cf:Stone', 'label' => 'Stone', 'on' => true],
                    ['key' => 'cf:Metal', 'label' => 'Metal', 'on' => true],
                    ['key' => 'cf:Finish', 'label' => 'Finish', 'on' => true],
                    ['key' => 'colors', 'label' => 'Colour', 'on' => true],
                    ['key' => 'on_sale', 'label' => 'On offer', 'on' => true],
                    ['key' => 'in_stock', 'label' => 'In stock only', 'on' => true],
                ],
            ])]);
        }

        DB::table('collections')->whereIn('slug', $earringCollections)->whereNull('filters')
            ->update(['filters' => json_encode(['enabled' => true, 'facets' => []])]);
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropColumn('filters');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('filters');
        });
    }
};
