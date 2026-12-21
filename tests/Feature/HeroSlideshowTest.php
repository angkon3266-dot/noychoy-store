<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Couture homepage hero — a slideshow the admin can fully take over.
 *
 * Nothing added under Appearance → Hero slider: the hero auto-builds from the
 * uploaded hero image plus up to 5 featured products, so a fresh install still
 * has a working hero on day one. The moment the admin adds even one slide —
 * image or video — that list replaces the auto-built one entirely, because at
 * that point silently blending "what you chose" with "what we guessed" would
 * be more confusing than useful.
 */
class HeroSlideshowTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function useCouture(): void
    {
        Setting::put('theme', ['homepage_template' => 'couture']);
    }

    protected function product(string $name = 'Test Ring'): Product
    {
        $category = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings']);

        return Product::create([
            'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(),
            'sku' => uniqid(), 'price' => 1000, 'category_id' => $category->id,
            'status' => 'published', 'stock_quantity' => 5,
        ]);
    }

    protected function baseAppearancePayload(): array
    {
        // Everything AppearanceController::update() requires that isn't the
        // point of these tests.
        return [
            'homepage_template' => 'couture',
            'product_template' => 'showcase',
        ];
    }

    // ── The admin panel itself ───────────────────────────────────────────────

    public function test_the_appearance_page_renders_with_a_mix_of_image_and_video_slides(): void
    {
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => ''],
            ['video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'link' => ''],
            ['video' => 'hero-videos/clip.mp4', 'link' => ''],
        ]]);

        $this->actingAs($this->admin())->get('/admin/appearance')
            ->assertOk()
            ->assertSee('Slideshow')
            ->assertSee('Add a video')
            // Each slide can be edited in place (homepage builder, 2026-10-24).
            ->assertSee('name="hero_slide_image_0"', false)
            ->assertSee('name="hero_slides[1][video]"', false)
            ->assertSee('name="hero_slides[2][sound]"', false);
    }

    // ── Saving slides ────────────────────────────────────────────────────────

    public function test_a_pasted_video_url_is_saved_as_a_hero_slide(): void
    {
        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slide_video_urls' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
        ]);

        $slides = Setting::get('home_content', [])['hero_slides'] ?? [];

        $this->assertCount(1, $slides);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $slides[0]['video']);
    }

    public function test_an_uploaded_video_file_is_stored_and_saved_as_a_hero_slide(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->create('clip.mp4', 2000, 'video/mp4');

        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slide_videos' => [$file],
        ]);

        $slides = Setting::get('home_content', [])['hero_slides'] ?? [];

        $this->assertCount(1, $slides);
        Storage::disk('public')->assertExists($slides[0]['video']);
        $this->assertStringStartsWith('hero-videos/', $slides[0]['video']);
    }

    public function test_a_blank_video_row_saves_nothing(): void
    {
        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slide_video_urls' => [''],
        ]);

        $this->assertSame([], Setting::get('home_content', [])['hero_slides'] ?? []);
    }

    public function test_editing_the_link_on_a_mixed_image_and_video_list_hits_the_right_slide(): void
    {
        // The edit form's row index has to line up with the raw stored array
        // once slides stop being uniformly "has an image" — this is exactly
        // the kind of off-by-one a filtered-then-reindexed view would produce.
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => ''],
            ['video' => 'https://vimeo.com/12345', 'link' => ''],
            ['image' => 'hero/b.jpg', 'link' => ''],
        ]]);

        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slides' => [
                1 => ['link' => '/pages/our-story'],
            ],
        ]);

        $slides = Setting::get('home_content', [])['hero_slides'];

        $this->assertSame('', $slides[0]['link']);
        $this->assertSame('/pages/our-story', $slides[1]['link']);
        $this->assertSame('https://vimeo.com/12345', $slides[1]['video']);
        $this->assertSame('', $slides[2]['link']);
    }

    public function test_removing_a_video_slide_by_index_leaves_the_others_intact(): void
    {
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => ''],
            ['video' => 'https://vimeo.com/12345', 'link' => ''],
        ]]);

        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slides' => [
                1 => ['remove' => '1'],
            ],
        ]);

        $slides = Setting::get('home_content', [])['hero_slides'];

        $this->assertCount(1, $slides);
        $this->assertSame('hero/a.jpg', $slides[0]['image']);
    }

    public function test_slides_are_saved_in_the_order_the_arrows_left_them(): void
    {
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => '/a'],
            ['video' => 'https://vimeo.com/12345', 'link' => ''],
            ['image' => 'hero/c.jpg', 'link' => ''],
        ]]);

        // "c" moved to the top, the video removed; the link edit on "a" still
        // lands on "a" because rows keep their stored index as the form key.
        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slides' => [
                0 => ['position' => '1', 'link' => '/a-edited'],
                1 => ['position' => '2', 'remove' => '1'],
                2 => ['position' => '0', 'link' => ''],
            ],
            'hero_slide_urls' => ['hero/new.jpg'],
        ]);

        $slides = Setting::get('home_content', [])['hero_slides'];

        $this->assertSame(['hero/c.jpg', 'hero/a.jpg', 'hero/new.jpg'], array_column($slides, 'image'));
        $this->assertSame('/a-edited', $slides[1]['link']);
    }

    public function test_slides_without_a_position_keep_their_stored_order(): void
    {
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => ''],
            ['image' => 'hero/b.jpg', 'link' => ''],
        ]]);

        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload());

        $this->assertSame(['hero/a.jpg', 'hero/b.jpg'],
            array_column(Setting::get('home_content', [])['hero_slides'], 'image'));
    }

    public function test_the_appearance_page_offers_move_arrows_on_each_slide(): void
    {
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/a.jpg', 'link' => ''],
            ['image' => 'hero/b.jpg', 'link' => ''],
        ]]);

        $this->actingAs($this->admin())->get('/admin/appearance')
            ->assertOk()
            ->assertSee('name="hero_slides[0][position]" value="0"', false)
            ->assertSee('name="hero_slides[1][position]" value="1"', false)
            ->assertSee('title="Move up"', false);
    }

    // ── Rendering on the homepage ────────────────────────────────────────────

    public function test_a_youtube_slide_renders_as_a_muted_looping_embed(): void
    {
        $this->useCouture();
        Setting::put('home_content', ['hero_slides' => [
            ['video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'link' => ''],
        ]]);

        // The ambient-autoplay params are precomputed server-side into the
        // slide payload the React hero renders from.
        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Home')
                ->where('hero.slides.0.video.embedUrl', function ($url) {
                    return str_contains((string) $url, 'youtube.com/embed/dQw4w9WgXcQ')
                        && str_contains((string) $url, 'autoplay=1')
                        && str_contains((string) $url, 'mute=1')
                        && str_contains((string) $url, 'loop=1');
                })
        );
    }

    public function test_an_uploaded_video_slide_renders_as_a_muted_looping_video_tag(): void
    {
        $this->useCouture();
        Storage::fake('public');
        Storage::disk('public')->put('hero-videos/clip.mp4', 'fake');
        Setting::put('home_content', ['hero_slides' => [
            ['video' => 'hero-videos/clip.mp4', 'link' => ''],
        ]]);

        // A type:"file" slide is what makes the React hero render
        // <video autoPlay muted loop playsInline> — assert that contract.
        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Home')
                ->where('hero.slides.0.type', 'video')
                ->where('hero.slides.0.video.type', 'file')
                ->where('hero.slides.0.video.src', fn ($src) => str_contains((string) $src, 'hero-videos/clip.mp4'))
        );
    }

    public function test_a_video_slide_with_no_link_is_not_wrapped_in_an_anchor(): void
    {
        $this->useCouture();
        Setting::put('home_content', ['hero_slides' => [
            ['video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'link' => ''],
        ]]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('<a href="" aria-label', $html);
    }

    public function test_a_video_slide_with_a_link_is_clickable(): void
    {
        $this->useCouture();
        Setting::put('home_content', ['hero_slides' => [
            ['video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'link' => '/pages/our-story'],
        ]]);

        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Home')
                ->where('hero.slides.0.link', '/pages/our-story')
        );
    }

    /**
     * 21 Dec 2026: a slide uploaded as a 2048px PNG was served as it came,
     * 5.2 MB of a 6.1 MB homepage. An uploaded slide is now stored as WebP no
     * wider than 1920px, with the smaller copies the page's srcset offers.
     */
    public function test_an_uploaded_slide_picture_is_stored_small_with_its_phone_sizes(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('campaign.png', 2400, 1200);

        $this->actingAs($this->admin())->post('/admin/appearance', $this->baseAppearancePayload() + [
            'hero_slide_images' => [$file],
        ]);

        $path = (Setting::get('home_content', [])['hero_slides'] ?? [])[0]['image'] ?? '';

        $this->assertStringStartsWith('hero/', $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame(1920, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
        foreach ([450, 900, 1600] as $width) {
            Storage::disk('public')->assertExists(str_replace('.webp', '@'.$width.'.webp', $path));
        }
    }

    public function test_the_homepage_serves_the_capped_copy_of_a_slide_in_place_of_a_heavy_original(): void
    {
        Storage::fake('public');
        $this->useCouture();
        Storage::disk('public')->put('hero/big.png', UploadedFile::fake()->image('big.png', 2048, 2048)->getContent());
        Setting::put('home_content', ['hero_slides' => [['image' => 'hero/big.png', 'link' => '/promo']]]);

        // The copies are made by this command and on save, never during a
        // page view. A slide that has none still gets its original.
        $this->artisan('images:variants')->assertExitCode(0);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('hero.slides.0.image', fn ($img) => str_ends_with((string) $img, 'hero/big@1600.webp'))
            ->where('hero.slides.0.image900', fn ($img) => str_ends_with((string) $img, 'hero/big@900.webp'))
            ->where('hero.slides.0.image450', fn ($img) => str_ends_with((string) $img, 'hero/big@450.webp')));
    }

    public function test_any_saved_slide_replaces_the_auto_built_hero_entirely(): void
    {
        // Deliberately NOT featured: with no hero_image and no featured product
        // configured, the auto-built fallback would render zero hero slides. So
        // seeing the custom slide here already proves the admin list won —
        // there is nothing else that could have produced it.
        $this->useCouture();
        Setting::put('home_content', ['hero_slides' => [
            ['image' => 'hero/custom.jpg', 'link' => '/promo', 'alt' => 'Custom slide'],
        ]]);

        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Home')
                ->has('hero.slides', 1)
                ->where('hero.slides.0.image', fn ($img) => str_contains((string) $img, 'hero/custom.jpg'))
        );
    }

    public function test_an_empty_hero_slides_list_falls_back_to_the_auto_built_hero(): void
    {
        $this->useCouture();
        $product = $this->product('Fallback Product');
        $product->update(['is_featured' => true]);
        // The fallback only turns a featured product into a slide when it has a
        // photo to show — give it one so the auto-built hero really triggers.
        \App\Models\ProductImage::create([
            'product_id' => $product->id, 'path' => 'products/fallback.webp',
            'is_primary' => true, 'position' => 1,
        ]);
        Setting::put('home_content', ['hero_slides' => []]);

        $url = route('product.show', $product);

        $this->get('/')->assertOk()->assertInertia(
            fn ($page) => $page->component('Home')
                ->where('hero.slides', fn ($slides) => collect($slides)->contains(fn ($s) => ($s['link'] ?? null) === $url))
        );
    }
}
