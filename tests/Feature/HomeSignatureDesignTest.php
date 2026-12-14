<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\HomeController;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\HomePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The "Signature" homepage design — the owner's Figma (2026-12-14: "I need to
 * redesign the noychoy.com homepage - here's an idea in figma"). A React
 * design like Couture and Editorial: same payload and builder, its own layout
 * in resources/js/Shared/HomeSignature.jsx.
 */
class HomeSignatureDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function seedStore(): void
    {
        $category = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true, 'image' => 'categories/e.webp']);
        foreach (range(1, 4) as $n) {
            $p = Product::create([
                'name' => "Piece $n", 'slug' => 'piece-'.$n.'-'.Str::random(4), 'sku' => uniqid(), 'price' => 1000 + $n,
                'category_id' => $category->id, 'status' => 'published', 'stock_quantity' => 5,
                'is_featured' => true, 'is_bestseller' => true,
            ]);
            $p->images()->create(['path' => "products/p$n.webp", 'position' => 0, 'is_primary' => true]);
        }
    }

    protected function migration(): object
    {
        return require database_path('migrations/2026_12_14_100000_switch_homepage_to_signature_design.php');
    }

    public function test_signature_is_a_react_design_with_its_own_layout(): void
    {
        $this->seedStore();
        Setting::put('theme', ['homepage_template' => 'signature']);
        Setting::put('home_content', [
            'hero_slides' => [['image' => 'hero/a.webp', 'link' => '/shop', 'alt' => 'A']],
            'occasions' => [
                ['label' => 'No picture', 'link' => '/shop', 'image' => null],
                ['label' => 'Anniversary', 'link' => '/collection/anniversary', 'image' => 'occasions/a.webp'],
            ],
        ]);

        $this->assertTrue(HomePage::isReact('signature'));
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('template', 'signature')
            ->where('chrome.inertiaHome', true)
            // The gift guide's photo falls back to the first occasion that has one.
            ->where('occasions.image', Storage::disk('public')->url('occasions/a.webp')));
    }

    public function test_the_gift_guide_photo_is_uploaded_in_the_builder(): void
    {
        Storage::fake('public');
        $admin = User::firstOrCreate(['email' => 'sig@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);

        $this->actingAs($admin)->post('/admin/appearance', [
            'homepage_template' => 'signature',
            'occasions_image' => UploadedFile::fake()->image('gift.jpg', 1400, 950),
        ])->assertSessionHasNoErrors();
        Cache::forget(HomeController::CACHE_KEY);

        $stored = Setting::get('home_content');
        $this->assertStringStartsWith('branding/', $stored['occasions_image']);
        Storage::disk('public')->assertExists($stored['occasions_image']);
        $this->assertSame('signature', theme('homepage_template'));
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('occasions.image', Storage::disk('public')->url($stored['occasions_image'])));
    }

    public function test_the_migration_switches_the_design_and_rewrites_only_the_old_wording(): void
    {
        Setting::put('theme', ['homepage_template' => 'couture', 'font_heading' => 'Playfair Display']);
        Setting::put('home_content', [
            'hero_eyebrow' => 'NoyChoy.Com',
            'hero_heading' => 'Unique as you are.',
            'hero_subtitle' => 'Handpicked pieces, delivered across Bangladesh with cash on delivery.',
            'categories_title' => 'Browse Our Categories',
            'best_selling_title' => 'My own best sellers title',   // the owner's, kept
            'occasions_title' => 'Shop by occasion',
            'section_order' => ['ribbon', 'categories', 'spotlight', 'occasions', 'best', 'reviews'],
        ]);

        $this->migration()->up();

        $home = Setting::get('home_content');
        $this->assertSame('signature', Setting::get('theme')['homepage_template']);
        $this->assertSame('Playfair Display', Setting::get('theme')['font_heading']);
        $this->assertSame('Jewelry by NoyChoy', $home['hero_eyebrow']);
        $this->assertSame('you are.', $home['hero_highlight']);
        $this->assertSame('Handpicked jewelry for everyday moments and the occasions you’ll always remember.', $home['hero_subtitle']);
        $this->assertSame('Shop by category', $home['categories_title']);
        $this->assertSame('My own best sellers title', $home['best_selling_title']);
        $this->assertSame('Give something meaningful.', $home['occasions_title']);
        $order = $home['section_order'];
        $this->assertSame('best', $order[array_search('categories', $order, true) + 1]);
        $this->assertLessThan(array_search('spotlight', $order, true), array_search('best', $order, true));

        $this->migration()->down();

        $home = Setting::get('home_content');
        $this->assertSame('couture', Setting::get('theme')['homepage_template']);
        $this->assertSame('NoyChoy.Com', $home['hero_eyebrow']);
        $this->assertSame('Browse Our Categories', $home['categories_title']);
        $this->assertSame('My own best sellers title', $home['best_selling_title']);
    }

    public function test_the_grand_pearl_cascade_photo_becomes_the_first_hero_slide_once(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/worn.webp', 'img');
        $p = Product::create([
            'name' => 'Grand Pearl Cascade Bridal Set', 'slug' => 'grand-pearl-cascade-bridal-set', 'sku' => uniqid(), 'price' => 5000,
            'status' => 'published', 'stock_quantity' => 2,
        ]);
        $p->images()->create(['path' => 'products/flat.webp', 'position' => 0, 'is_primary' => false]);
        $p->images()->create(['path' => 'products/worn.webp', 'position' => 1, 'is_primary' => true]);
        Setting::put('home_content', ['hero_slides' => [['image' => 'hero/old.webp', 'link' => '/shop']]]);

        $migration = require database_path('migrations/2026_12_14_100100_add_grand_pearl_cascade_hero_slide.php');
        $migration->up();
        $migration->up();   // a second run adds nothing

        $slides = Setting::get('home_content')['hero_slides'];
        $this->assertCount(2, $slides);
        $this->assertSame('products/worn.webp', $slides[0]['image']);
        $this->assertSame('/product/grand-pearl-cascade-bridal-set', $slides[0]['link']);
        $this->assertSame('hero/old.webp', $slides[1]['image']);

        $migration->down();
        $this->assertSame([['image' => 'hero/old.webp', 'link' => '/shop']], Setting::get('home_content')['hero_slides']);
    }

    public function test_the_header_and_footer_settings_take_the_figma_values_only_where_unchanged(): void
    {
        Setting::put('theme', ['homepage_template' => 'signature', 'announcement_bg' => '#B08768', 'announcement_color' => '#123456', 'footer_brand' => 'NoyChoy.Com']);
        $migration = require database_path('migrations/2026_12_14_100200_apply_figma_header_footer_settings.php');

        $migration->up();
        $theme = Setting::get('theme');
        $this->assertSame('#17283d', $theme['announcement_bg']);
        $this->assertSame('#123456', $theme['announcement_color']);   // the owner's own colour stays
        $this->assertSame('NoyChoy', $theme['footer_brand']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('chrome.footer.brand', 'NoyChoy'));

        $migration->down();
        $this->assertSame('#b08768', Setting::get('theme')['announcement_bg']);
        $this->assertSame('NoyChoy.Com', Setting::get('theme')['footer_brand']);
    }

    public function test_new_arrivals_move_after_best_sellers_and_reach_the_page(): void
    {
        $this->seedStore();
        Setting::put('theme', ['homepage_template' => 'signature']);
        Setting::put('home_content', [
            'show_new_arrivals' => true,
            'new_arrivals_title' => 'New Arrival Products',
            'section_order' => ['ribbon', 'categories', 'best', 'spotlight', 'reviews', 'new'],
        ]);
        $migration = require database_path('migrations/2026_12_14_100300_put_new_arrivals_after_best_sellers.php');

        $migration->up();
        $home = Setting::get('home_content');
        $this->assertSame(['ribbon', 'categories', 'best', 'new', 'spotlight', 'reviews'], $home['section_order']);
        $this->assertSame('New arrivals', $home['new_arrivals_title']);
        Cache::flush();
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('newArrivals.show', true)
            ->where('newArrivals.title', 'New arrivals')
            ->has('newArrivals.cards', 4)
        );

        $migration->up();   // running twice changes nothing
        $this->assertSame(['ribbon', 'categories', 'best', 'new', 'spotlight', 'reviews'], Setting::get('home_content')['section_order']);

        $migration->down();
        $home = Setting::get('home_content');
        $this->assertSame('new', last($home['section_order']));
        $this->assertSame('New Arrival Products', $home['new_arrivals_title']);
    }

    public function test_an_owner_title_for_new_arrivals_is_kept(): void
    {
        Setting::put('home_content', ['new_arrivals_title' => 'Fresh in', 'section_order' => ['best', 'new']]);
        (require database_path('migrations/2026_12_14_100300_put_new_arrivals_after_best_sellers.php'))->up();
        $this->assertSame('Fresh in', Setting::get('home_content')['new_arrivals_title']);
    }

    public function test_the_migration_leaves_a_store_on_another_design_alone(): void
    {
        Setting::put('theme', ['homepage_template' => 'editorial']);

        $this->migration()->up();

        $this->assertSame('editorial', Setting::get('theme')['homepage_template']);
    }
}
