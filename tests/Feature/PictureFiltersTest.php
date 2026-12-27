<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The picture row above a listing (owner, 27 Dec 2026: "the filter is
 * interesting with above image clicking, have that too"). A tile is the
 * sidebar's own filter drawn as a photo: same address, same count.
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

    public function test_the_shop_page_splits_into_its_categories_fullest_first(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $this->category('Empty one');
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $rings);
        $this->piece('Set A', $sets);

        $row = $this->pictures('/shop');

        $this->assertSame('category[]', $row['param']);
        $this->assertSame(['count' => 3, 'url' => null, 'active' => true], $row['all']);
        $this->assertSame([['rings', 2], ['sets', 1]], array_map(fn ($t) => [$t['value'], $t['count']], $row['tiles']));
        $this->assertStringContainsString('set-a', $row['tiles'][1]['image']);
    }

    public function test_a_tapped_picture_is_the_sidebar_filter_and_the_others_keep_their_counts(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $rings);
        $this->piece('Set A', $sets);

        $row = $this->pictures('/shop?category[]=rings');

        $this->assertFalse($row['all']['active']);
        $this->assertSame([true, false], array_column($row['tiles'], 'active'));
        $this->assertSame([2, 1], array_column($row['tiles'], 'count'));
        $this->get('/shop?category[]=rings')->assertInertia(fn ($p) => $p->where('products.total', 2));
    }

    public function test_a_category_that_splits_no_further_shows_its_sisters_as_links(): void
    {
        [$rings, $sets] = [$this->category('Rings'), $this->category('Sets')];
        $this->piece('Ring A', $rings);
        $this->piece('Ring B', $rings);
        $this->piece('Set A', $sets);

        $row = $this->pictures('/category/rings');

        $this->assertNull($row['param']);
        $this->assertSame(route('shop'), $row['all']['url']);
        $this->assertSame([true, false], array_column($row['tiles'], 'active'));
        $this->assertSame(route('category.show', 'sets'), $row['tiles'][1]['url']);
    }

    public function test_a_page_with_its_own_filters_splits_by_its_first_detail(): void
    {
        $rings = $this->category('Rings', ['filters' => ['enabled' => true, 'facets' => []]]);
        $this->piece('Ring A', $rings, [], ['Stone' => 'Moissanite']);
        $this->piece('Ring B', $rings, [], ['Stone' => 'Moissanite']);
        $this->piece('Ring C', $rings, [], ['Stone' => 'Pearl']);

        $row = $this->pictures('/category/rings');

        $this->assertSame('cf[Stone][]', $row['param']);
        $this->assertSame(['Moissanite' => 2, 'Pearl' => 1], collect($row['tiles'])->pluck('count', 'value')->sortDesc()->all());
        $pearl = collect($row['tiles'])->firstWhere('value', 'Pearl');
        $this->get('/category/rings?'.http_build_query(['cf' => ['Stone' => [$pearl['value']]]]))
            ->assertInertia(fn ($p) => $p->where('products.total', $pearl['count']));
    }

    public function test_a_page_that_does_not_split_has_no_row(): void
    {
        $this->piece('Ring A', $this->category('Rings'));

        $this->assertNull($this->pictures('/shop'));
        $this->assertNull($this->pictures('/shop?q=nothing-like-this'));
    }
}
