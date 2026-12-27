<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Guide;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\IndexNow;
use App\Support\Seo\Meta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The search work of 25 Dec 2026: duplicates out, category copy, guides, IndexNow. */
class SeoGrowthTest extends TestCase
{
    use RefreshDatabase;

    private function stocked(string $slug = 'moissanites', string $name = 'Moissanites'): Category
    {
        $category = Category::create(['slug' => $slug, 'name' => $name, 'is_active' => true]);
        Product::create([
            'name' => $name.' piece', 'slug' => $slug.'-piece', 'sku' => $slug, 'price' => 2650,
            'category_id' => $category->id, 'status' => 'published', 'stock_quantity' => 5,
        ]);

        return $category;
    }

    private function guide(array $with = []): Guide
    {
        return Guide::create($with + [
            'title' => 'Moissanite price in Bangladesh', 'summary' => 'It depends on the stone.',
            'body' => '<h2>Prices</h2>[price-table]<h2>Sizes</h2>[ring-sizes]', 'is_published' => true,
        ]);
    }

    private function viaIndexPhp(string $uri, string $method = 'GET')
    {
        return $this->call($method, $uri, [], [], [], [
            'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => public_path('index.php'),
        ]);
    }

    /** The page's text before any JavaScript runs, and its Product schema. */
    private function served(string $uri): array
    {
        $html = $this->get($uri)->assertOk()->getContent();
        $shell = substr($html, strpos($html, '<div id="seo-shell"'));
        preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);

        return [$shell, collect(json_decode($m[1], true)['@graph'])->firstWhere('@type', 'Product')];
    }

    public function test_a_product_page_serves_its_details_and_reviews_to_a_crawler(): void
    {
        $this->stocked();
        $piece = Product::firstWhere('slug', 'moissanites-piece');
        $piece->update(['colors' => ['White', 'Silver'], 'custom_fields' => [
            ['label' => 'Metal', 'value' => '925 Sterling Silver', 'show' => true],
            ['label' => 'Supplier', 'value' => 'Hidden Factory', 'show' => false],
        ]]);
        $piece->reviews()->create(['author_name' => 'Farhana', 'rating' => 5, 'body' => 'Shines like the photo.', 'status' => 'approved']);
        $piece->reviews()->create(['author_name' => 'Nobody Yet', 'rating' => 1, 'body' => 'Waiting for approval.', 'status' => 'pending']);

        [$shell, $schema] = $this->served('/product/moissanites-piece');

        $this->assertStringContainsString('Metal: 925 Sterling Silver', $shell);
        $this->assertStringContainsString('Farhana, 5/5: Shines like the photo.', $shell);
        $this->assertStringNotContainsString('Hidden Factory', $shell);
        $this->assertStringNotContainsString('Waiting for approval', $shell);

        $this->assertSame('925 Sterling Silver', $schema['material']);
        $this->assertSame('White, Silver', $schema['color']);
        $this->assertSame([['@type' => 'PropertyValue', 'name' => 'Metal', 'value' => '925 Sterling Silver']], $schema['additionalProperty']);
        $this->assertCount(1, $schema['review']);
        $this->assertSame('Farhana', $schema['review'][0]['author']['name']);
        $this->assertSame(1, $schema['aggregateRating']['reviewCount']);
    }

    public function test_a_phone_is_offered_the_middle_size_of_the_main_photo(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        foreach (['ring', 'ring@450', 'ring@900'] as $file) {
            \Illuminate\Support\Facades\Storage::disk('public')->put("products/$file.webp", 'x');
        }
        $this->stocked();
        Product::firstWhere('slug', 'moissanites-piece')->images()->create(['path' => 'products/ring.webp', 'is_primary' => true, 'position' => 0]);

        $html = $this->get('/product/moissanites-piece')->assertOk()->getContent();

        // The preload and the gallery must name the same candidates, or the phone fetches two photos.
        $this->assertMatchesRegularExpression('/imagesrcset="[^"]*ring@450\.webp 450w, [^"]*ring@900\.webp 900w, [^"]*ring\.webp 1600w"/', $html);
        $this->get('/product/moissanites-piece')->assertInertia(fn ($page) => $page
            ->where('product.images.0.srcset', fn ($set) => str_contains($set, 'ring@900.webp 900w')));
    }

    public function test_a_product_without_a_code_or_reviews_still_has_a_sku_and_claims_nothing(): void
    {
        $this->stocked();
        $piece = Product::firstWhere('slug', 'moissanites-piece');
        $piece->update(['sku' => null]);

        [$shell, $schema] = $this->served('/product/moissanites-piece');

        $this->assertSame(meta_content_id($piece->fresh()), $schema['sku']);
        foreach (['mpn', 'material', 'additionalProperty', 'review', 'aggregateRating'] as $unknown) {
            $this->assertArrayNotHasKey($unknown, $schema);
        }
        $this->assertStringNotContainsString('Customer reviews', $shell);
    }

    public function test_the_contact_page_serves_the_ways_to_reach_the_shop(): void
    {
        Setting::put('store_email', 'help@example.test');

        $html = $this->get('/contact')->assertOk()->getContent();
        $shell = substr($html, strpos($html, '<div id="seo-shell"'));

        $this->assertStringContainsString('mailto:help@example.test', $shell);
    }

    public function test_llms_txt_describes_the_shop_and_leaves_out_what_is_empty(): void
    {
        $this->stocked();
        Category::create(['slug' => 'anklets', 'name' => 'Anklets', 'is_active' => true]);
        $guide = $this->guide();

        $text = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringStartsWith('# '.store_name(), $text);
        $this->assertStringContainsString('[Moissanites]('.url('/category/moissanites').')', $text);
        $this->assertStringContainsString($guide->url(), $text);
        $this->assertStringContainsString('cash on delivery', $text);
        $this->assertStringNotContainsString('Anklets', $text);
    }

    public function test_a_collection_merged_into_another_opens_that_one_while_it_is_off(): void
    {
        $old = Collection::create(['slug' => 'pearl-edit', 'name' => 'Pearl Edit', 'type' => 'manual', 'is_active' => false]);
        $this->get('/collection/pearl-edit')->assertNotFound();   // nothing to open yet

        Collection::create(['slug' => 'the-pearl-edit', 'name' => 'The Pearl Edit', 'type' => 'manual', 'is_active' => true]);
        $this->get('/collection/pearl-edit')->assertStatus(301)->assertRedirect(url('/collection/the-pearl-edit'));

        $old->update(['is_active' => true]);
        $this->get('/collection/pearl-edit')->assertOk();
    }

    public function test_an_old_wordpress_address_moves_to_what_sells_the_same_thing(): void
    {
        foreach (['rings', 'earrings', 'necklace', '925-silver-ring', 'premium-statement-bracelet'] as $slug) {
            $this->stocked($slug, $slug);
        }

        foreach ([
            '/home' => '/',
            '/all-category' => '/shop',
            '/wishlist-2' => '/wishlist',
            '/product-category' => '/shop',
            '/product-category/womens' => '/shop',
            '/womens' => '/shop',
            '/product-category/womens/womens-ring' => '/category/rings',
            '/product-category/womens/womens-earring/womens-luxury-earrings' => '/category/earrings',
            '/product-category/womens/womens-ring/womens-925-silver-ring' => '/category/925-silver-ring',
            '/product-category/womens/womens-bracelet/womens-premium-bracelet' => '/category/premium-statement-bracelet',
            '/product-category/item/necklace' => '/category/necklace',
            '/womens/necklaces' => '/category/necklace',
        ] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect(url($new));
        }

        // Nothing like it here, so it says so rather than sending people somewhere odd.
        foreach (['/product-category/mens/mens-bracelets', '/womens/watches/luxury', '/womens/anklets',
            '/product-category/pre-booking', '/mens/rings'] as $gone) {
            $this->get($gone)->assertNotFound();
        }

        // Its category was deleted or switched off: never a redirect to a 404.
        $this->get('/womens/bracelets')->assertNotFound();
    }

    public function test_an_index_php_address_moves_to_the_clean_one(): void
    {
        $this->stocked();

        $root = url('/');   // read first: a request through index.php changes what url() says
        $this->viaIndexPhp($root.'/index.php/shop?sort=new')->assertStatus(301)->assertRedirect($root.'/shop?sort=new');
        $this->viaIndexPhp($root.'/index.php')->assertStatus(301)->assertRedirect($root.'/');
        // Never off the site, whatever follows index.php.
        $this->viaIndexPhp($root.'/index.php//evil.test')->assertNotFound();
        $this->viaIndexPhp($root.'/shop')->assertOk();
        // A webhook posted there keeps its body.
        $this->assertNotSame(301, $this->viaIndexPhp($root.'/index.php/contact', 'POST')->getStatusCode());
    }

    public function test_the_page_feeds_are_not_listed_by_search_engines(): void
    {
        foreach (['menu.visuals', 'recent-purchases'] as $feed) {
            $this->assertSame('noindex', $this->get(route($feed))->headers->get('X-Robots-Tag'), $feed);
        }
    }

    public function test_the_fixed_pages_each_describe_themselves(): void
    {
        $seen = [];
        foreach (['/', '/about', '/contact', '/discover', '/privacy-policy', '/terms-and-conditions', '/refund-policy'] as $path) {
            preg_match('/<meta name="description" content="([^"]*)"/', $this->get($path)->assertOk()->getContent(), $m);
            $this->assertNotEmpty($m[1] ?? null, $path);
            $this->assertStringNotContainsString(':store', $m[1]);
            $seen[$path] = $m[1];
        }
        $this->assertCount(7, array_unique($seen), 'two pages share a description');
    }

    public function test_an_empty_category_stays_out_of_search_until_it_is_stocked(): void
    {
        $this->stocked();
        $empty = Category::create(['slug' => 'mens', 'name' => 'Mens', 'is_active' => true]);

        $this->get('/category/mens')->assertOk()->assertSee('name="robots" content="noindex, follow"', false);
        $this->get('/category/moissanites')->assertDontSee('content="noindex', false);
        $map = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('/category/moissanites<', $map);
        $this->assertStringNotContainsString('/category/mens<', $map);

        Product::first()->replicate(['serial'])->fill(['slug' => 'cuff', 'sku' => 'cuff', 'category_id' => $empty->id])->save();
        Cache::flush();
        $this->get('/category/mens')->assertDontSee('content="noindex', false);
        $this->assertStringContainsString('/category/mens<', $this->get('/sitemap.xml')->getContent());
    }

    public function test_every_sitemap_date_is_one_the_format_accepts(): void
    {
        $this->stocked();
        $this->guide();

        preg_match_all('/<lastmod>([^<]*)</', $this->get('/sitemap.xml')->assertOk()->getContent(), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $date) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', $date);
        }
    }

    public function test_the_seo_boxes_of_a_category_and_collection_are_used(): void
    {
        $this->stocked()->update(['meta_title' => 'Moissanite Jewellery in Bangladesh', 'meta_description' => 'Written for Google.', 'description' => 'Written for shoppers.']);
        Collection::create(['slug' => 'edit', 'name' => 'Edit', 'is_active' => true, 'meta_title' => 'Pearl Earrings', 'meta_description' => 'Pearls for Google.']);

        $this->get('/category/moissanites')
            ->assertSee('<title>Moissanite Jewellery in Bangladesh | '.store_name().'</title>', false)
            ->assertSee('name="description" content="Written for Google."', false)
            ->assertSee('Written for shoppers.');
        $this->get('/collection/edit')->assertSee('<title>Pearl Earrings | ', false)->assertSee('Pearls for Google.');
    }

    public function test_a_title_that_names_the_brand_does_not_get_it_twice(): void
    {
        Setting::put('store_name', 'NoyChoy.com');

        $this->assertSame('Free gifts | NoyChoy', Meta::title('Free gifts | NoyChoy'));
        $this->assertSame('Rings | NoyChoy.com', Meta::title('Rings'));
    }

    public function test_a_guide_is_readable_without_javascript_and_shows_todays_prices(): void
    {
        $category = $this->stocked();
        $guide = $this->guide(['category_id' => $category->id]);

        $html = $this->get('/guides/'.$guide->slug)->assertOk()->getContent();
        $this->assertStringContainsString('<h2>Prices</h2>', $html);
        $this->assertStringContainsString('Moissanites piece</a></td><td>', $html);
        $this->assertStringContainsString('2,650', $html);
        $this->assertStringContainsString('Inside width of a ring that fits', $html);
        $this->assertStringNotContainsString('[price-table]', $html);
        $this->assertStringContainsString('"@type":"Article"', str_replace(': ', ':', $html));

        $this->get('/guides')->assertOk()->assertSee($guide->title);
        $this->get('/category/moissanites')->assertSee($guide->url(), false);
        $this->assertStringContainsString('/guides/'.$guide->slug.'<', $this->get('/sitemap.xml')->getContent());
    }

    public function test_a_draft_guide_is_seen_by_the_admin_only(): void
    {
        $guide = $this->guide(['is_published' => false]);

        $this->get('/guides')->assertNotFound();
        $this->get($guide->url())->assertNotFound();
        $admin = User::create(['name' => 'A', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->actingAs($admin)->get($guide->url())->assertOk()->assertSee('noindex, nofollow', false);
    }

    public function test_the_admin_writes_edits_and_deletes_a_guide(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->actingAs($admin);

        $this->post(route('admin.guides.store'), ['title' => 'How to wear pearls', 'body' => '<p>Often.</p>', 'is_published' => 1])->assertSessionHasNoErrors();
        $guide = Guide::firstOrFail();
        $this->assertSame('how-to-wear-pearls', $guide->slug);
        $this->get(route('admin.guides.edit', $guide))->assertOk()->assertSee('How to wear pearls');

        $this->put(route('admin.guides.update', $guide), ['title' => 'Pearls', 'slug' => 'how-to-wear-pearls'])->assertSessionHasNoErrors();
        $this->assertFalse($guide->fresh()->is_published);
        $this->put(route('admin.guides.update', $guide), ['title' => 'Pearls', 'slug' => 'Not OK'])->assertSessionHasErrors('slug');

        $this->delete(route('admin.guides.destroy', $guide));
        $this->assertSame(0, Guide::count());
    }

    public function test_the_shipped_copy_fills_empty_boxes_only(): void
    {
        $migration = require database_path('migrations/2026_12_25_100100_write_category_copy_and_guides.php');

        // Another shop: nothing of ours is written.
        $rings = Category::create(['slug' => 'rings', 'name' => 'Ring', 'is_active' => true]);
        $migration->up();
        $this->assertNull($rings->fresh()->description);
        $this->assertSame(0, Guide::count());

        $rings->update(['description' => 'The owner wrote this.']);
        $this->stocked();
        $migration->up();
        $migration->up();
        $this->assertSame('The owner wrote this.', $rings->fresh()->description);
        $this->assertSame('Rings for Women in Bangladesh', $rings->fresh()->meta_title);
        $this->assertSame(5, Guide::published()->count());

        foreach (Category::all() as $c) {   // what the admin form will accept on the next save
            $this->assertLessThanOrEqual(500, mb_strlen((string) $c->description));
            $this->assertLessThanOrEqual(160, mb_strlen((string) $c->meta_description));
        }
        foreach (Guide::all() as $g) {
            $this->assertLessThanOrEqual(160, mb_strlen($g->summary));
            $html = $this->get($g->url())->assertOk()->getContent();
            $this->assertStringNotContainsString('[ring-sizes]', $html);
        }
    }

    public function test_bing_is_told_once_about_changed_pages(): void
    {
        $this->stocked();
        config(['app.url' => 'http://localhost']);
        $this->app['env'] = 'production';
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);

        $this->get('/'.IndexNow::key().'.txt')->assertOk()->assertSee(IndexNow::key());
        $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();

        $this->artisan('seo:indexnow')->assertSuccessful();
        Http::assertSent(fn ($r) => $r['key'] === IndexNow::key() && str_ends_with($r['keyLocation'], '/'.IndexNow::key().'.txt')
            && collect($r['urlList'])->contains(fn ($u) => str_ends_with($u, '/category/moissanites')));

        // Nothing changed since: silence.
        $this->travel(1)->days();
        $this->artisan('seo:indexnow')->assertSuccessful();
        Http::assertSentCount(1);

        Product::first()->touch();
        $this->travel(1)->minutes();
        $this->artisan('seo:indexnow')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_the_delivery_price_told_to_google_is_the_one_checkout_bills(): void
    {
        $this->stocked();
        Setting::put('shipping_inside', 80);
        Setting::put('shipping_outside', 80);
        Setting::put('shipping_zone_picker', false);
        Cache::flush();

        $rates = array_map(fn ($d) => $d['shippingRate']['value'], \App\Support\Seo\Schema::shippingDetails());
        $this->assertSame(['80.00', '80.00'], $rates);
        $text = $this->get('/llms.txt')->assertOk()->getContent();
        // One charge for the whole country is told as one fact (27 Dec 2026).
        $this->assertStringContainsString('Delivery charge: '.money(80).' everywhere in Bangladesh', $text);
        $this->assertStringNotContainsString('outside Dhaka: '.money(80), $text);

        // Two zones that cost different amounts are still told apart.
        Setting::put('shipping_outside', 130);
        Setting::put('shipping_zone_picker', true);
        Cache::flush();
        $text = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringContainsString('inside Dhaka: '.money(80), $text);
        $this->assertStringContainsString('outside Dhaka: '.money(130), $text);
    }

    public function test_the_words_after_the_dash_stay_in_the_headline_but_small(): void
    {
        Setting::put('home_content', ['hero_heading' => 'Jewelry in Bangladesh — Earrings & Sets', 'hero_highlight' => 'Sets']);
        Cache::flush();

        $html = home_content_heading('x');
        $this->assertSame('Jewelry in Bangladesh — Earrings & Sets', html_entity_decode(strip_tags($html)));
        $this->assertStringContainsString('<small class="hero-tail">Earrings &amp; <span class="x">Sets</span></small>', $html);

        Setting::put('home_content', ['hero_heading' => 'Jewelry that tells your story', 'hero_highlight' => '']);
        Cache::flush();
        $this->assertStringNotContainsString('hero-tail', home_content_heading());
    }

    public function test_when_bing_refuses_the_list_goes_in_through_yandex(): void
    {
        $this->stocked();
        $this->app['env'] = 'production';
        Http::fake(['api.indexnow.org/*' => Http::response('busy', 429), 'yandex.com/*' => Http::response('', 202)]);

        $this->artisan('seo:indexnow')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertNotNull(Setting::get(IndexNow::SENT_AT));
    }

    public function test_a_refused_list_is_sent_again_and_a_test_copy_sends_nothing(): void
    {
        $this->stocked();
        Http::fake(['*' => Http::response('no', 403)]);

        $this->artisan('seo:indexnow')->assertSuccessful();
        Http::assertNothingSent();

        $this->app['env'] = 'production';
        $this->artisan('seo:indexnow')->assertFailed();
        $this->assertNull(Setting::get(IndexNow::SENT_AT));
    }
}
