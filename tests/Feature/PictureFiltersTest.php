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
 * interesting with above image clicking, have that too"): the menu, one step
 * down from where the shopper is.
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

    protected function collection(string $name, Product ...$pieces): Collection
    {
        $c = Collection::create(['name' => $name, 'type' => 'manual', 'match' => 'all', 'is_active' => true]);
        $c->products()->attach(collect($pieces)->pluck('id'));

        return $c;
    }

    /** The owner's own menu in small: Earrings and Rings with links under them, Necklace without. */
    protected function shopWithMenu(): void
    {
        [$ear, $ring, $neck, $women] = array_map(fn ($n) => $this->category($n), ['Earrings', 'Rings', 'Necklace', 'Women Jewelry']);
        $silver = $this->category('Silver ring', ['parent_id' => $ring->id]);
        $this->category('Premium necklace', ['parent_id' => $neck->id]);
        [$a, $b] = [$this->piece('Ear A', $ear), $this->piece('Ear B', $ear)];
        $this->piece('Ear C', $ear);
        $this->piece('Ring A', $silver);
        $this->piece('Neck A', $neck);
        $this->piece('Women A', $women);
        $this->collection('Party Drops', $a, $b);
        $this->collection('Bridal', $b);
        $this->collection('Empty edit');
        $c = fn ($s) => route('category.show', $s);
        $k = fn ($s) => route('collection.show', $s);

        Setting::put('menu', [
            ['label' => 'Rings', 'type' => 'mega', 'url' => $c('rings'), 'columns' => [
                ['heading' => 'By metal', 'links' => [['label' => 'Silver', 'url' => $c('silver-ring')]]],
            ]],
            ['label' => 'Earrings', 'type' => 'dropdown', 'url' => $c('earrings'), 'children' => [
                ['label' => 'All Earrings', 'url' => $c('earrings')],
                ['label' => 'Bridal & Festive', 'url' => $k('bridal')],
                ['label' => 'Party Drops', 'url' => '/collection/party-drops'],
                ['label' => 'Empty', 'url' => $k('empty-edit')],
                ['label' => 'Help', 'url' => '/contact'],
            ]],
            // A plain link keeps the links it had as a dropdown; the menu does not show them.
            ['label' => 'Necklace', 'type' => 'link', 'url' => $c('necklace'), 'children' => [['label' => 'Old', 'url' => $k('bridal')]]],
            ['label' => 'Shop All', 'type' => 'link', 'url' => route('shop')],
        ]);
    }

    public function test_the_shop_page_shows_the_menus_main_items(): void
    {
        $this->shopWithMenu();

        $row = $this->pictures('/shop?sort=new');

        $this->assertSame(['Rings' => 1, 'Earrings' => 3, 'Necklace' => 1], array_column($row['tiles'], 'count', 'label'), 'its order, and nothing the menu does not have');
        $this->assertSame(['count' => 6, 'url' => route('shop'), 'active' => true], $row['all']);
        $this->assertSame(route('category.show', 'earrings'), $row['tiles'][1]['url']);
        $this->assertStringContainsString('neck-a', $row['tiles'][2]['image']);
    }

    public function test_a_main_items_page_shows_the_links_under_it(): void
    {
        $this->shopWithMenu();

        $row = $this->pictures('/category/earrings');
        $this->assertSame(['Bridal & Festive' => 1, 'Party Drops' => 2], array_column($row['tiles'], 'count', 'label'));
        $this->assertSame(['count' => 3, 'url' => route('category.show', 'earrings'), 'active' => true], $row['all']);

        $this->assertSame(['Silver' => 1], array_column($this->pictures('/category/rings')['tiles'], 'count', 'label'), 'the columns of a mega menu too');
    }

    public function test_a_page_with_nothing_under_it_in_the_menu_has_no_row(): void
    {
        $this->shopWithMenu();

        foreach (['/collection/party-drops', '/collection/bridal', '/category/silver-ring', '/category/necklace', '/category/women-jewelry', '/shop?q=ear', '/best-sellers'] as $url) {
            $this->assertNull($this->pictures($url), $url);
        }
    }

    public function test_a_menu_link_may_be_a_filtered_address(): void
    {
        $this->shopWithMenu();
        Setting::put('menu', [['label' => 'Earrings', 'type' => 'dropdown', 'url' => '/category/earrings', 'children' => [
            ['label' => 'Party Drops', 'url' => '/category/earrings?collection[]=party-drops'],
        ]]]);

        $this->assertSame(['Party Drops' => 2], array_column($this->pictures('/category/earrings?sort=price_asc')['tiles'], 'count', 'label'));
        $this->assertNull($this->pictures('/category/earrings?collection[0]=party-drops'), 'the Party Drops page itself');
    }

    public function test_an_unset_menu_works_from_the_categories(): void
    {
        $rings = $this->category('Rings');
        $this->piece('Ring A', $this->category('Mens rings', ['parent_id' => $rings->id]));

        $this->assertSame(['Rings' => 1], array_column($this->pictures('/shop')['tiles'], 'count', 'label'));
        $this->assertSame(['Mens rings' => 1], array_column($this->pictures('/category/rings')['tiles'], 'count', 'label'));
        $this->assertNull($this->pictures('/category/mens-rings'));
    }

    /** Owner, 27 Dec 2026: "how to change the filter images". */
    public function test_a_picture_set_on_the_category_or_collection_is_the_one_shown(): void
    {
        $this->shopWithMenu();
        $before = collect($this->pictures('/shop')['tiles'])->pluck('image', 'label');
        $this->assertStringContainsString('products/', $before['Earrings']);

        Category::where('slug', 'earrings')->update(['image' => 'categories/my-earrings.webp']);
        Collection::where('name', 'Party Drops')->update(['image' => 'collections/my-party.webp']);

        $shop = collect($this->pictures('/shop')['tiles'])->pluck('image', 'label');
        $this->assertStringEndsWith('categories/my-earrings.webp', $shop['Earrings']);
        $this->assertSame($before['Rings'], $shop['Rings']);
        $this->assertStringEndsWith('collections/my-party.webp', collect($this->pictures('/category/earrings')['tiles'])->pluck('image', 'label')['Party Drops']);
    }
}
