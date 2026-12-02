<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use App\Services\CollectionFilters;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * A collection's / category's own filter sidebar (CollectionFilters):
 * Premium Collections by Stone, Metal, Finish, ring size and price; Earrings
 * by the collections it is split into.
 */
class CollectionFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function product(string $name, array $attrs = [], array $details = []): Product
    {
        return Product::create(array_merge([
            'name' => $name,
            'slug' => Str::slug($name),
            'status' => 'published',
            'price' => 1000,
            'manage_stock' => false,
            'in_stock' => true,
            'tags' => 'premium',
            'custom_fields' => collect($details)->map(fn ($v, $k) => ['label' => $k, 'value' => $v, 'show' => true])->values()->all(),
        ], $attrs));
    }

    protected function premium(?array $filters = null): Collection
    {
        return Collection::create([
            'name' => 'Premium collections',
            'slug' => 'premium-collections',
            'type' => 'smart',
            'match' => 'all',
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'premium']],
            'is_active' => true,
            'filters' => $filters ?? ['enabled' => true, 'facets' => []],
        ]);
    }

    /** The groups the page sent, keyed by facet key. */
    protected function sidebar(string $url): array
    {
        $groups = [];
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$groups) {
            $groups = collect($p->toArray()['props']['filters'])->keyBy('key')->all();
        });

        return $groups;
    }

    protected function total(string $url): int
    {
        $total = -1;
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$total) {
            $total = $p->toArray()['props']['products']['total'];
        });

        return $total;
    }

    protected function seedPremium(): void
    {
        $this->product('Pearl Halo Studs', ['price' => 850], ['Stone' => 'Cubic Zirconia & Pearl', 'Metal' => 'Brass', 'Finish' => 'Gold Plated']);
        $this->product('Ice Drops', ['price' => 1250], ['Stone' => 'Cubic Zirconia', 'Metal' => 'Brass', 'Finish' => 'Rhodium Plated']);
        $this->product('Moissanite Solitaire', ['price' => 5200, 'options' => [['name' => 'Size', 'values' => ['6', '7', '10']]]], ['Stone' => 'Moissanite (D colour, VVS1)', 'Metal' => '925 Sterling Silver', 'Finish' => 'Rhodium Plated']);
        $this->product('Moissanite Band', ['price' => 4800, 'options' => [['name' => 'Szie', 'values' => ['7', '8']]]], ['Stone' => 'Moissanite', 'Metal' => '925 Silver', 'Finish' => 'Rhodium Plated']);
        $this->product('Not premium', ['tags' => 'plain'], ['Stone' => 'Glass']);
    }

    public function test_details_become_filters_split_merged_and_counted(): void
    {
        $this->seedPremium();
        $this->premium();

        $g = $this->sidebar('/collection/premium-collections');

        $stone = collect($g['cf:Stone']['options'])->pluck('count', 'label')->all();
        // "Cubic Zirconia & Pearl" offers both; the bracketed spec is dropped
        // and the two moissanite spellings are one option.
        $this->assertSame(['Cubic Zirconia' => 2, 'Moissanite' => 2, 'Pearl' => 1], collect($stone)->sortKeys()->all());
        $this->assertArrayNotHasKey('Glass', $stone);
        $this->assertSame('cf[Stone][]', $g['cf:Stone']['param']);

        // "925 Silver" is the same metal as "925 Sterling Silver".
        $metal = collect($g['cf:Metal']['options'])->pluck('count', 'label')->all();
        $this->assertSame(['925 Sterling Silver' => 2, 'Brass' => 2], collect($metal)->sortKeys()->all());

        // The "Szie" typo joins Size, in natural order.
        $this->assertSame(['6', '7', '8', '10'], collect($g['opt:Size']['options'])->pluck('value')->all());
        $this->assertSame(2, collect($g['opt:Size']['options'])->firstWhere('value', '7')['count']);

        // Everything is in stock, so "In stock only" could not narrow anything.
        $this->assertArrayNotHasKey('in_stock', $g);
    }

    public function test_picking_filters_narrows_the_grid_and_keeps_counts_across_facets(): void
    {
        $this->seedPremium();
        $this->premium();

        $this->assertSame(4, $this->total('/collection/premium-collections'));
        $this->assertSame(1, $this->total('/collection/premium-collections?cf[Stone][]=Pearl'));
        // OR within a filter…
        $this->assertSame(3, $this->total('/collection/premium-collections?cf[Stone][]=Pearl&cf[Stone][]=moissanite'));
        // …AND across filters.
        $this->assertSame(1, $this->total('/collection/premium-collections?cf[Stone][]=Moissanite&attr[Size][]=10'));
        $this->assertSame(2, $this->total('/collection/premium-collections?attr[Size][]=7'));

        $g = $this->sidebar('/collection/premium-collections?cf[Stone][]=Pearl');
        $pearl = collect($g['cf:Stone']['options'])->firstWhere('label', 'Pearl');
        $this->assertTrue($pearl['checked']);
        // The Stone group's own counts ignore the Stone pick; Metal's respect it.
        $this->assertSame(2, collect($g['cf:Stone']['options'])->firstWhere('label', 'Moissanite')['count']);
        $this->assertSame(0, collect($g['cf:Metal']['options'])->firstWhere('label', '925 Sterling Silver')['count']);
    }

    public function test_price_bands_judge_the_listed_price_and_hide_empty_bands(): void
    {
        $this->seedPremium();
        $this->premium(['enabled' => true, 'facets' => [
            ['key' => 'price', 'label' => 'Price', 'on' => true, 'ranges' => [[0, 999], [1000, 1499], [1500, 2999], [3000, null]]],
        ]]);

        $g = $this->sidebar('/collection/premium-collections');
        $this->assertSame(['0-999', '1000-1499', '3000-'], collect($g['price']['options'])->pluck('value')->all());
        $this->assertSame(['Under ৳1,000', '৳1,000 – ৳1,499', '৳3,000 & above'], collect($g['price']['options'])->pluck('label')->all());

        $this->assertSame(2, $this->total('/collection/premium-collections?price_range[]=3000-'));
        $this->assertSame(2, $this->total('/collection/premium-collections?price_range[]=0-999&price_range[]=1000-1499'));
    }

    public function test_the_owner_order_labels_and_switches_are_what_the_sidebar_shows(): void
    {
        $this->seedPremium();
        $this->premium(['enabled' => true, 'facets' => [
            ['key' => 'cf:Finish', 'label' => 'Plating', 'on' => true],
            ['key' => 'cf:Stone', 'label' => 'Gemstone', 'on' => true],
            ['key' => 'cf:Metal', 'label' => 'Metal', 'on' => false],
        ]]);

        $this->get('/collection/premium-collections')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('filters.0.label', 'Plating')
            ->where('filters.1.label', 'Gemstone')
            ->where('filters.1.param', 'cf[Stone][]')
            ->count('filters', 2));

        // A renamed filter still answers to the products' own label in the URL.
        $this->assertSame(1, $this->total('/collection/premium-collections?cf[Stone][]=Pearl'));
        // A filter switched off is ignored even if a link carries it.
        $this->assertSame(4, $this->total('/collection/premium-collections?cf[Metal][]=Brass'));
    }

    public function test_a_collection_without_its_own_filters_keeps_the_store_wide_sidebar(): void
    {
        $this->seedPremium();
        $c = $this->premium(['enabled' => false, 'facets' => []]);

        $this->assertFalse(app(CollectionFilters::class)->active($c));
        $this->get('/collection/premium-collections')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('filters', fn ($groups) => collect($groups)->every(fn ($g) => ! isset($g['key']))));
    }

    public function test_the_earrings_page_filters_by_the_collections_it_is_split_into(): void
    {
        $earrings = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true]);
        $studs = Category::create(['name' => 'Studs', 'slug' => 'studs', 'is_active' => true, 'parent_id' => $earrings->id]);
        $ring = Category::create(['name' => 'Ring', 'slug' => 'rings', 'is_active' => true]);

        $pearlA = $this->product('Pearl Drop', ['category_id' => $earrings->id]);
        $pearlB = $this->product('Pearl Stud', ['category_id' => $studs->id]);
        $party = $this->product('Party Hoop', ['category_id' => $earrings->id]);
        $this->product('Plain Ring', ['category_id' => $ring->id]);

        $pearl = Collection::create(['name' => 'Pearl Edit', 'slug' => 'pearl-edit', 'type' => 'manual', 'match' => 'all', 'is_active' => true]);
        $pearl->products()->sync([$pearlA->id => ['position' => 0], $pearlB->id => ['position' => 1]]);
        $drops = Collection::create(['name' => 'Party Drops', 'slug' => 'party-drops', 'type' => 'manual', 'match' => 'all', 'is_active' => true]);
        $drops->products()->sync([$party->id => ['position' => 0]]);

        $earrings->update(['filters' => ['enabled' => true, 'facets' => [
            ['key' => 'collections', 'label' => 'Collection', 'on' => true, 'collections' => [$pearl->id, $drops->id]],
            ['key' => 'category', 'label' => 'Style', 'on' => true],
        ]]]);

        $g = $this->sidebar('/category/earrings');
        $this->assertSame('collection[]', $g['collections']['param']);
        $this->assertSame(['Pearl Edit' => 2, 'Party Drops' => 1], collect($g['collections']['options'])->pluck('count', 'label')->all());
        // The Style group starts from the page's own sub-categories.
        $this->assertSame(['studs'], collect($g['category']['options'])->pluck('value')->all());

        $this->assertSame(3, $this->total('/category/earrings'));
        $this->assertSame(2, $this->total('/category/earrings?collection[]=pearl-edit'));
        $this->assertSame(1, $this->total('/category/earrings?collection[]=pearl-edit&category[]=studs'));
        $this->assertSame(3, $this->total('/category/earrings?collection[]=pearl-edit&collection[]=party-drops'));
    }

    public function test_the_admin_saves_collection_filters_and_a_broken_field_cannot_wipe_them(): void
    {
        $this->seedPremium();
        $c = $this->premium(['enabled' => false, 'facets' => []]);

        $html = $this->actingAs($this->admin())->get(route('admin.collections.edit', $c))->assertOk()->getContent();
        $this->assertStringContainsString('Shopper filters', $html);
        $this->assertStringContainsString('shopperFilters(', $html);

        $form = [
            'name' => 'Premium collections', 'type' => 'smart', 'match' => 'all', 'is_active' => 1,
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'premium']],
        ];

        $this->put(route('admin.collections.update', $c), $form + ['filters_json' => json_encode([
            'enabled' => true,
            'facets' => [
                ['key' => 'price', 'label' => ' Budget ', 'on' => true, 'ranges' => "0-999\n1,000-2,999\n3000+\nnonsense"],
                ['key' => 'cf:Stone', 'label' => '<b>Stone</b>', 'on' => 'true'],
                ['key' => 'evil[key]', 'label' => 'x', 'on' => true],
                ['key' => 'cf:Stone', 'label' => 'duplicate', 'on' => false],
            ],
        ])])->assertRedirect();

        $saved = $c->fresh()->filters;
        $this->assertTrue($saved['enabled']);
        $this->assertSame(['price', 'cf:Stone'], array_column($saved['facets'], 'key'));
        $this->assertSame('Budget', $saved['facets'][0]['label']);
        $this->assertSame([[0, 999], [1000, 2999], [3000, null]], $saved['facets'][0]['ranges']);
        $this->assertSame('Stone', $saved['facets'][1]['label']);
        $this->assertTrue($saved['facets'][1]['on']);

        // A page whose script failed posts no JSON: the settings stay.
        $this->put(route('admin.collections.update', $c), $form + ['filters_json' => ''])->assertRedirect();
        $this->assertSame($saved, $c->fresh()->filters);

        // Saved facets come first, new ones follow switched off.
        $engine = app(CollectionFilters::class);
        $rows = $engine->settings($c->fresh(), $engine->index($engine->scopeFor($c->fresh())));
        $this->assertSame(['price', 'cf:Stone'], array_slice(array_column($rows, 'key'), 0, 2));
        $this->assertFalse(collect($rows)->firstWhere('key', 'cf:Metal')['on']);
    }

    public function test_the_admin_saves_category_filters(): void
    {
        $earrings = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true]);
        $this->product('Pearl Drop', ['category_id' => $earrings->id], ['Stone' => 'Pearl']);

        $this->actingAs($this->admin())->get(route('admin.categories.edit', $earrings))
            ->assertOk()->assertSee('Shopper filters');

        $this->put(route('admin.categories.update', $earrings), [
            'name' => 'Earrings', 'is_active' => 1,
            'filters_json' => json_encode(['enabled' => true, 'facets' => [['key' => 'cf:Stone', 'label' => 'Stone', 'on' => true]]]),
        ])->assertRedirect();

        $this->assertTrue(app(CollectionFilters::class)->active($earrings->fresh()));
        $this->assertSame('cf:Stone', $earrings->fresh()->filters['facets'][0]['key']);
    }

    public function test_the_admin_search_finds_each_pages_filter_settings(): void
    {
        $c = $this->premium();
        $cat = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true]);

        $index = collect(AdminNav::searchIndex($this->admin()));

        $entry = $index->firstWhere('label', 'Shopper filters · Premium collections');
        $this->assertNotNull($entry);
        $this->assertSame(route('admin.collections.edit', $c).'#find=Shopper%20filters', $entry['url']);
        $this->assertSame(route('admin.categories.edit', $cat).'#find=Shopper%20filters', $index->firstWhere('label', 'Shopper filters · Earrings')['url']);
        $this->actingAs($this->admin())->get(route('admin.categories.edit', $cat))->assertOk();
    }

    public function test_a_collection_opens_in_its_own_default_sort_until_the_shopper_picks_one(): void
    {
        // Newest first would be Cheap → Dear → Mid; the collection says price low to high.
        $this->product('Dear', ['price' => 3000])->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->product('Mid', ['price' => 2000])->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->product('Cheap', ['price' => 500])->forceFill(['created_at' => now()->subDay()])->save();
        $this->premium()->update(['sort' => 'price_asc']);

        $names = function (string $url, ?string $sort) {
            $out = [];
            $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$out, $sort) {
                $p->where('sort', $sort);
                $out = collect($p->toArray()['props']['products']['data'])->pluck('name')->all();
            });

            return $out;
        };

        $this->assertSame(['Cheap', 'Mid', 'Dear'], $names('/collection/premium-collections', 'price_asc'));
        // The shopper's own pick still wins.
        $this->assertSame(['Cheap', 'Dear', 'Mid'], $names('/collection/premium-collections?sort=new', 'new'));
        // And with filters picked, the page's default order holds.
        $this->assertSame(['Cheap', 'Mid', 'Dear'], $names('/collection/premium-collections?in_stock=1', 'price_asc'));
    }
}
