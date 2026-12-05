<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\HomeController;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The hero band as product cards (owner, 2026-12-05): photo, name, price and
 * real rating, from best sellers, a tag, a category, a collection or
 * hand-picked products, at most 15.
 */
class HomeHeroProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('theme', ['homepage_template' => 'couture']);
    }

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'hero@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    protected function product(string $name, array $attrs = [], bool $photo = true, ?Category $category = null): Product
    {
        $category ??= Category::firstOrCreate(['slug' => 'earrings'], ['name' => 'Earrings']);
        $p = Product::create(array_merge([
            'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(), 'sku' => uniqid(),
            'price' => 2290, 'category_id' => $category->id, 'status' => 'published', 'stock_quantity' => 5,
        ], $attrs));
        if ($photo) {
            ProductImage::create(['product_id' => $p->id, 'path' => 'products/'.$p->slug.'.webp', 'position' => 0, 'is_primary' => true]);
        }

        return $p;
    }

    protected function save(array $home, array $extra = []): void
    {
        $this->actingAs($this->admin())->post('/admin/appearance', ['homepage_template' => 'couture', 'home' => $home] + $extra)
            ->assertSessionHasNoErrors();
        Cache::forget(HomeController::CACHE_KEY);
        auth('web')->logout();
    }

    public function test_by_default_the_band_shows_best_seller_cards_with_name_price_and_category(): void
    {
        $this->product('Pearl Bloom Studs', ['is_bestseller' => true]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('hero.mode', 'products')
            ->has('hero.cards', 1)
            ->where('hero.cards.0.name', 'Pearl Bloom Studs')
            ->where('hero.cards.0.category', 'Earrings')
            ->where('hero.cards.0.rating', null)
            ->has('hero.cards.0.price_text'));
    }

    public function test_rating_comes_only_from_approved_reviews(): void
    {
        $p = $this->product('Rose Halo Ring');
        Review::create(['product_id' => $p->id, 'author_name' => 'A', 'rating' => 5, 'body' => 'Lovely', 'status' => 'approved']);
        Review::create(['product_id' => $p->id, 'author_name' => 'B', 'rating' => 4, 'body' => 'Nice', 'status' => 'approved']);
        Review::create(['product_id' => $p->id, 'author_name' => 'C', 'rating' => 1, 'body' => 'Spam', 'status' => 'pending']);
        $this->save(['hero_source' => 'products'], ['home_products_present' => ['hero' => 1], 'home_products' => ['hero' => [$p->id]]]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('hero.cards.0.rating', 4.5)
            ->where('hero.cards.0.review_count', 2));
    }

    public function test_a_tag_picks_whole_tags_only_and_skips_products_without_a_photo(): void
    {
        $this->product('Gold Hoops', ['tags' => 'Gold, hoops']);
        $this->product('Rose Gold Hoops', ['tags' => 'rose-gold']);
        $this->product('Gold Chain No Photo', ['tags' => 'gold'], photo: false);
        $this->save(['hero_source' => 'tag', 'hero_tag' => 'gold']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('hero.cards', 1)
            ->where('hero.cards.0.name', 'Gold Hoops'));
    }

    public function test_category_and_collection_sources(): void
    {
        $rings = Category::create(['name' => 'Rings', 'slug' => 'rings']);
        $this->product('Solitaire Ring', [], true, $rings);
        $this->product('Drop Earrings');

        $this->save(['hero_source' => 'category', 'hero_category_id' => (string) $rings->id]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('hero.cards', 1)->where('hero.cards.0.name', 'Solitaire Ring'));

        $this->product('Pearl Pendant', ['tags' => 'pearl']);
        $c = Collection::create(['name' => 'Pearls', 'type' => 'smart', 'match' => 'all',
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'pearl']], 'is_active' => true]);
        $this->save(['hero_source' => 'collection', 'hero_collection_id' => (string) $c->id]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('hero.cards', 1)->where('hero.cards.0.name', 'Pearl Pendant'));
    }

    public function test_at_most_fifteen_cards_even_when_more_are_picked(): void
    {
        $ids = collect(range(1, 18))->map(fn ($n) => $this->product('Piece '.$n)->id)->all();
        $this->save(['hero_source' => 'products', 'hero_limit' => '40'], ['home_products_present' => ['hero' => 1], 'home_products' => ['hero' => $ids]]);

        $this->assertSame('15', Setting::get('home_content')['hero_limit']);
        $this->assertCount(15, Setting::get('home_content')['hero_product_ids']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('hero.cards', 15)->where('hero.cards.0.name', 'Piece 1'));
    }

    public function test_the_owner_can_switch_back_to_the_picture_slides(): void
    {
        $this->product('Pearl Bloom Studs', ['is_bestseller' => true]);
        $this->save(['hero_mode' => 'slides']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('hero.mode', 'slides')
            ->has('hero.cards', 0));
    }
}
