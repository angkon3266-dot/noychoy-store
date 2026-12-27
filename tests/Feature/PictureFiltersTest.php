<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The picture row above a listing (owner, 27 Dec 2026: "the filter is
 * interesting with above image clicking, have that too"): only what the page
 * itself splits into.
 */
class PictureFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function piece(string $name, Category $cat, array $attrs = [], array $details = []): Product
    {
        $p = Product::create($attrs + [
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'category_id' => $cat->id,
            'price' => 1000, 'manage_stock' => false, 'in_stock' => true,
            'custom_fields' => collect($details)->map(fn ($v, $k) => ['label' => $k, 'value' => $v, 'show' => true])->values()->all(),
        ]);
        $p->images()->create(['path' => 'products/'.Str::slug($name).'.webp', 'is_primary' => true, 'position' => 0]);

        return $p;
    }

    protected function category(string $name, array $attrs = []): Category
    {
        return Category::create($attrs + ['name' => $name, 'slug' => Str::slug($name), 'is_active' => true]);
    }

    protected function pictures(string $url): ?array
    {
        $row = null;
        $this->get($url)->assertOk()->assertInertia(function ($p) use (&$row) {
            $row = $p->toArray()['props']['pictures'];
        });

        return $row;
    }

    /** [slug => count] of a row's tiles, in order. */
    protected function counts(?array $row): array
    {
        return array_column($row['tiles'] ?? [], 'count', 'value');
    }

    public function test_the_shop_page_leads_to_its_main_categories(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $mens = $this->category('Mens rings', ['parent_id' => $rings->id]);
        $this->category('Empty one');
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $mens);
        $this->piece('Set A', $sets);

        $row = $this->pictures('/shop');

        $this->assertNull($row['param']);
        $this->assertSame(['count' => 3, 'url' => route('shop'), 'active' => true], $row['all']);
        $this->assertSame(['rings' => 2, 'sets' => 1], $this->counts($row), 'main categories only, a sub-category counted in its parent');
        $this->assertSame(route('category.show', 'rings'), $row['tiles'][0]['url']);
        $this->assertStringContainsString('set-a', $row['tiles'][1]['image']);
    }

    public function test_a_category_shows_only_its_own_sub_categories(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $mens = $this->category('Mens rings', ['parent_id' => $rings->id]);
        $this->category('Bridal sets', ['parent_id' => $sets->id]);
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $mens);
        $this->piece('Set A', $sets);

        $row = $this->pictures('/category/rings');
        $this->assertSame(['mens-rings' => 1], $this->counts($row));

        $on = $this->pictures('/category/rings?category[]=mens-rings');
        $this->assertTrue($on['tiles'][0]['active']);
        $this->get('/category/rings?category[]=mens-rings')->assertInertia(fn ($p) => $p->where('products.total', 1));
    }

    public function test_a_category_with_nothing_under_it_has_no_row(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets', ['filters' => ['enabled' => true, 'facets' => []]])];
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $rings);
        $this->piece('Set A', $sets, [], ['Stone' => 'Moissanite']);
        $this->piece('Set B', $sets, [], ['Stone' => 'Pearl']);

        $this->assertNull($this->pictures('/category/rings'), 'not its sister categories');
        $this->assertNull($this->pictures('/category/sets'), 'not the stones of its sidebar');
    }

    public function test_a_single_sub_category_gives_way_to_the_collections_and_never_repeats_the_page(): void
    {
        // Live on 27 Dec 2026: Earrings showed one tile (42 of its 47 pieces)
        // instead of its collections, Necklace one tile with all ten.
        $earrings = $this->category('Earrings', ['filters' => ['enabled' => true, 'facets' => []]]);
        $premium = $this->category('Premium earrings', ['parent_id' => $earrings->id]);
        $necklace = $this->category('Necklace');
        $all = $this->category('Premium necklace', ['parent_id' => $necklace->id]);
        $a = $this->piece('Ear A', $premium);
        $b = $this->piece('Ear B', $premium);
        $this->piece('Ear C', $earrings);
        $this->piece('Neck A', $all);
        $this->piece('Neck B', $all);

        $this->assertSame(['premium-earrings' => 2], $this->counts($this->pictures('/category/earrings')), 'the only thing under it');

        foreach (['Pearl Edit' => $a, 'Party Drops' => $b] as $name => $piece) {
            Collection::create(['name' => $name, 'type' => 'manual', 'match' => 'all', 'is_active' => true])->products()->attach($piece->id);
        }
        \Illuminate\Support\Facades\Cache::flush();

        $this->assertEqualsCanonicalizing(['pearl-edit', 'party-drops'], array_keys($this->counts($this->pictures('/category/earrings'))));
        $this->assertNull($this->pictures('/category/necklace'));
    }

    public function test_a_category_without_sub_categories_shows_its_menu_links(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $a = $this->piece('Ring A', $rings);
        $this->piece('Ring B', $rings);
        $s = $this->piece('Set A', $sets);
        foreach (['Halo rings' => $a, 'Bridal sets' => $s] as $name => $piece) {
            Collection::create(['name' => $name, 'type' => 'manual', 'match' => 'all', 'is_active' => true])->products()->attach($piece->id);
        }
        Setting::put('menu', [[
            'label' => 'Rings', 'type' => 'dropdown', 'url' => route('category.show', 'rings'),
            'children' => [
                ['label' => 'All rings', 'url' => route('category.show', 'rings')],
                ['label' => 'Halo', 'url' => route('collection.show', 'halo-rings')],
                ['label' => 'Bridal', 'url' => route('collection.show', 'bridal-sets')],
                ['label' => 'Help', 'url' => '/contact'],
            ],
        ]]);

        $row = $this->pictures('/category/rings');

        $this->assertSame(['halo-rings' => 1], $this->counts($row), 'only links that share a piece with the page');
        $this->assertSame(['Halo', route('collection.show', 'halo-rings')], [$row['tiles'][0]['label'], $row['tiles'][0]['url']]);
        $this->assertSame(['count' => 2, 'url' => route('category.show', 'rings'), 'active' => true], $row['all']);
    }

    public function test_a_search_narrows_by_category_in_place(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $this->piece('Pearl ring', $rings);
        $this->piece('Pearl ring two', $rings);
        $this->piece('Pearl set', $sets);

        $row = $this->pictures('/shop?q=pearl');

        $this->assertSame('category[]', $row['param']);
        $this->assertSame(['rings' => 2, 'sets' => 1], $this->counts($row));
    }

    public function test_a_page_that_does_not_split_has_no_row(): void
    {
        $this->piece('Ring A', $this->category('Rings'));

        $this->assertNull($this->pictures('/shop'));
        $this->assertNull($this->pictures('/shop?q=nothing-like-this'));
    }
}
