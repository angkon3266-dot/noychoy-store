<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Storefront\MoissaniteSpecs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Owner, 2026-12-14: moissanite pieces show carat / metal / weight where the
 * "why buy" list was, and the menu splits Moissanite into Ring / Earring /
 * Necklace.
 */
class MoissaniteSpecsTest extends TestCase
{
    use RefreshDatabase;

    private function piece(string $name, array $details, array $extra = []): Product
    {
        return Product::create(array_merge([
            'name' => $name, 'status' => 'published', 'price' => 4780,
            'manage_stock' => false, 'in_stock' => true,
            'custom_fields' => collect($details)->map(fn ($v, $k) => ['label' => $k, 'value' => $v, 'show' => true])->values()->all(),
            'pdp_points' => [['icon' => 'trackBox', 'title' => 'GRA Certificate Included', 'text' => null]],
        ], $extra));
    }

    public function test_the_card_is_read_from_the_pieces_details(): void
    {
        $studs = $this->piece('Petal Brilliance Moissanite Silver Studs', [
            'Stone' => 'Moissanite (D colour, VVS1)',
            'Stone Size' => '4mm (0.4ct) each earring',
            'Metal' => '925 Sterling Silver',
            'Silver Weight' => '1.25 G',
            'Finish' => 'Rhodium Plated',
            'Earring Size' => '1cm',
        ]);

        $this->get(route('product.show', $studs))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pieceCard.heading', 'Moissanite details')
                // "What is it?" beside the heading opens the moissanite note.
                ->where('pieceCard.about.notes', ['moissanite'])
                ->where('pieceCard.items', fn ($items) => collect($items)->map(fn ($i) => [$i['key'], $i['label'], $i['value']])->all() === [
                    ['carat', 'Carat', '0.4 ct each'],
                    ['size', 'Stone size', '4 mm'],
                    ['grade', 'Colour & clarity', 'D · VVS1'],
                    ['metal', 'Metal', '925 Sterling Silver'],
                    ['weight', 'Weight', '1.25 g'],
                    ['finish', 'Finish', 'Rhodium Plated'],
                    ['fit', 'Earring Size', '1cm'],
                    ['certificate', 'Certificate', 'GRA certificate included'],
                ])
                // Metal and Finish keep their explainers; parsed rows have none.
                ->where('pieceCard.items.3.notes', ['silver-925'])
                ->where('pieceCard.items.5.notes', ['rhodium'])
                ->where('pieceCard.items.0.notes', []));
    }

    public function test_the_stone_size_forms_the_live_pieces_use(): void
    {
        $this->assertSame('0.1 ct × 4 each', MoissaniteSpecs::carat('3mm (.1ct) * 4 each earring'));
        $this->assertSame('1 ct', MoissaniteSpecs::carat('1ct'));
        $this->assertSame('0.5 ct each', MoissaniteSpecs::carat('0.5ct each earring'));
        $this->assertNull(MoissaniteSpecs::carat('5 x 7mm each (2 pear stones)'));
        $this->assertSame('5 × 7 mm', MoissaniteSpecs::millimetres('5 x 7mm each (2 pear stones)'));
        $this->assertNull(MoissaniteSpecs::millimetres('1ct'));
    }

    public function test_a_piece_in_the_moissanites_category_gets_the_card_without_guessing(): void
    {
        $moissanites = Category::create(['name' => 'Moissanites', 'slug' => 'moissanites', 'is_active' => true]);
        $rings = Category::create(['name' => 'Moissanite Rings', 'slug' => 'moissanite-rings', 'parent_id' => $moissanites->id, 'is_active' => true]);

        // Stone line says only "Moissanite", no carat, no GRA claim.
        $ring = $this->piece('Toi et Moi Pear Moissanite Bypass Ring', [
            'Stone' => 'Lab stone', 'Stone Size' => '5 x 7mm each (2 pear stones)',
            'Metal' => '925 Sterling Silver', 'Silver Weight' => '2.1 G', 'Ring Size' => 'Adjustable',
        ], ['pdp_points' => null]);
        $ring->categories()->attach($rings->id);

        $specs = MoissaniteSpecs::for($ring->fresh());
        $keys = array_column($specs['items'], 'key');

        $this->assertSame(['size', 'metal', 'weight', 'fit'], $keys);
        $this->assertSame('Ring Size', $specs['items'][3]['label']);
    }

    public function test_every_other_piece_shows_its_details_as_the_card(): void
    {
        $cz = $this->piece('Pearl Scallop CZ Stud Earrings', [
            'Stone' => 'Cubic Zirconia & Pearl', 'Metal' => 'Brass', 'Finish' => 'Rhodium Plated',
        ]);

        $this->get(route('product.show', $cz))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pieceCard.heading', 'Product details')
                ->where('pieceCard.about', null)
                ->has('pieceCard.items', 3)
                ->where('pieceCard.items.0.label', 'Stone')
                ->where('pieceCard.items.0.value', 'Cubic Zirconia & Pearl')
                // "Pearl" opens the pearl note (owner, 2026-12-14: no "imitation").
                ->where('pieceCard.items.0.notes', ['cz', 'imitation-pearl'])
                ->where('product.guide.notes.imitation-pearl.title', 'Pearl')
                ->where('pieceCard.items.2.notes', ['rhodium'])
                // The explainers those rows open travel with the page.
                ->has('product.guide.notes.cz')
                ->has('product.guide.notes.rhodium'));
    }

    public function test_the_stone_line_says_pearl_and_names_the_zirconia(): void
    {
        $migration = require database_path('migrations/2026_12_14_110000_say_pearl_in_product_details.php');

        $stones = [
            'Imitation Pearl' => 'Cubic Zirconia, Pearl',
            'Cubic Zirconia & Imitation Pearl' => 'Cubic Zirconia & Pearl',
            'Cubic Zirconia, Simulated Pearl' => 'Cubic Zirconia, Pearl',
            'Cubic Zirconia, Imitation (Simulated) Pearl' => 'Cubic Zirconia, Pearl',
            'Cubic Zirconia (micro pavé), Imitation Pearl' => 'Cubic Zirconia (micro pavé), Pearl',
            // The turquoise keeps its word: the owner asked about pearls.
            'Cubic Zirconia, Imitation Pearl & Turquoise' => 'Cubic Zirconia, Pearl & Imitation Turquoise',
            'Cubic Zirconia, Imitation Turquoise' => 'Cubic Zirconia, Imitation Turquoise',
            'Pearl & Cubic Zirconia' => 'Pearl & Cubic Zirconia',
            'Cubic Zirconia' => 'Cubic Zirconia',
            'Moissanite (D colour, VVS1)' => 'Moissanite (D colour, VVS1)',
        ];
        foreach ($stones as $before => $after) {
            $this->assertSame($after, $migration::stone($before));
        }

        $this->assertSame('Lustrous white pearls with pearl accents.', $migration::wording('Lustrous white imitation pearls with imitation-pearl accents.'));
        $this->assertSame('Pearls, with lustrous pearls.', $migration::wording('Simulated pearls, with imitation pearls convincing to the eye.'));

        $piece = $this->piece('Parisian Pearl Cascade Earrings', ['Stone' => 'Imitation Pearl', 'Metal' => 'Brass']);
        $piece->forceFill(['description' => '<p>Premium-quality imitation pearls in a soft pink lustre.</p>'])->saveQuietly();

        $migration->up();

        $piece->refresh();
        $this->assertSame('Cubic Zirconia, Pearl', $piece->customFieldList()[0]['value']);
        $this->assertSame('Brass', $piece->customFieldList()[1]['value']);
        $this->assertSame('<p>Premium-quality pearls in a soft pink lustre.</p>', $piece->description);

        $migration->down();
        $this->assertSame('Imitation Pearl', $piece->refresh()->customFieldList()[0]['value']);
    }

    public function test_a_piece_with_no_details_keeps_the_why_buy_list(): void
    {
        $bare = $this->piece('Blooming Garden Ring', []);

        $this->get(route('product.show', $bare))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pieceCard', null)->has('pdpPoints.items', 1));
    }

    public function test_the_migration_splits_moissanite_and_fixes_the_menu(): void
    {
        Storage::fake();
        $moissanites = Category::create(['name' => 'Moissanites', 'slug' => 'moissanites', 'is_active' => true]);
        $earrings = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true, 'filters' => [
            'enabled' => true, 'facets' => [['key' => 'collections', 'label' => 'Collection', 'on' => true, 'collections' => [8]]],
        ]]);
        $collection = Collection::create(['name' => 'The Moissanite', 'slug' => 'moissanite', 'type' => 'smart', 'is_active' => true]);

        $studs = $this->piece('Lucky Clover Moissanite Silver Studs', []);
        $ring = $this->piece('Toi et Moi Pear Moissanite Bypass Ring', []);
        $pendant = $this->piece('Teardrop Brilliance 1ct Moissanite Pendant Necklace', []);
        foreach ([$studs, $ring, $pendant] as $p) {
            $p->categories()->attach($moissanites->id);
        }
        $orphan = $this->piece('Geometric Yellow Zircon Earrings', []);

        Setting::put('menu', [
            ['label' => 'Moissanite', 'type' => 'link', 'url' => 'https://x/collection/moissanite', 'target' => 'collection', 'collection_id' => $collection->id,
                'children' => [['label' => 'Earring', 'url' => 'https://x/category/earring']], 'columns' => []],
            ['label' => 'Earrings', 'type' => 'dropdown', 'url' => 'https://x/category/earrings', 'children' => [['label' => 'All Earrings', 'url' => 'https://x/category/earrings']], 'columns' => []],
        ]);

        $migration = require database_path('migrations/2026_12_14_100300_split_moissanite_by_piece_type.php');
        $migration->up();
        $migration->up(); // twice: nothing doubles

        $this->assertSame(['moissanite-earrings', 'moissanites', 'earrings'], $this->slugs($studs, ['moissanite-earrings', 'moissanites', 'earrings']));
        $this->assertTrue($ring->categories()->where('slug', 'moissanite-rings')->exists());
        $this->assertTrue($pendant->categories()->where('slug', 'moissanite-necklaces')->exists());
        $this->assertFalse($ring->categories()->where('slug', 'earrings')->exists());
        $this->assertSame($earrings->id, $orphan->fresh()->category_id);
        $this->assertSame([8, $collection->id], $earrings->fresh()->filters['facets'][0]['collections']);

        // The category page still lists every piece through its children.
        $this->assertSame(3, $moissanites->shopQuery()->count());

        $menu = Setting::get('menu');
        $this->assertSame('dropdown', $menu[0]['type']);
        $this->assertSame(['Ring', 'Earring', 'Necklace'], array_column($menu[0]['children'], 'label'));
        $this->assertSame(route('category.show', 'moissanite-rings'), $menu[0]['children'][0]['url']);
        $this->assertSame(['All Earrings', 'Moissanite Earrings'], array_column($menu[1]['children'], 'label'));
        Storage::assertExists('moissanite-split-backup-2026-12-14.json');
    }

    public function test_the_earring_collections_keep_earrings_only(): void
    {
        Storage::fake();
        $earrings = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true]);
        $statement = Category::create(['name' => 'Premium Statement Earrings', 'slug' => 'statement-earrings', 'parent_id' => $earrings->id, 'is_active' => true]);
        $rings = Category::create(['name' => 'Ring', 'slug' => 'rings', 'is_active' => true]);

        $drop = $this->piece('Pearl Cascade Bridal Earrings', [], ['category_id' => $statement->id]);
        $draft = $this->piece('Draft Pearl Studs', [], ['status' => 'draft']);
        $draft->categories()->attach($earrings->id);
        $ring = $this->piece('Halo Pearl Statement Ring', [], ['category_id' => $rings->id]);

        $pearl = Collection::create(['name' => 'Pearl Edit', 'slug' => 'pearl-edit', 'type' => 'manual', 'is_active' => true]);
        $other = Collection::create(['name' => 'Gift for Her', 'slug' => 'gift-for-her', 'type' => 'manual', 'is_active' => true]);
        $pearl->products()->attach([$drop->id => ['position' => 1], $draft->id => ['position' => 2], $ring->id => ['position' => 3]]);
        $other->products()->attach([$ring->id => ['position' => 1]]);

        (require database_path('migrations/2026_12_14_100400_keep_earring_collections_to_earrings.php'))->up();

        $this->assertEqualsCanonicalizing([$drop->id, $draft->id], $pearl->products()->pluck('products.id')->all());
        $this->assertSame([$ring->id], $other->products()->pluck('products.id')->all());
        Storage::assertExists('earring-collections-backup-2026-12-14.json');
    }

    private function slugs(Product $p, array $order): array
    {
        $have = $p->categories()->pluck('slug')->all();

        return array_values(array_filter($order, fn ($s) => in_array($s, $have, true)));
    }
}
