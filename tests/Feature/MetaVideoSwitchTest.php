<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Meta\MetaProductMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner, 2026-12-16: "I decide which product's video Meta may use in
 * catalogue ads, even when the website shows it." One switch per product, on
 * by default; off must take a clip already in the catalogue back out — through
 * both the hourly CSV feed (replace schedule, so blank cells clear it) and the
 * API sync (`"video": []`).
 */
class MetaVideoSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function product(string $name, array $attrs = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings']);

        $product = Product::create(array_merge([
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published',
            'price' => 1000, 'category_id' => $category->id, 'stock_quantity' => 5, 'in_stock' => true,
            'video_urls' => ['product-videos/clip.mp4'],
        ], $attrs));

        ProductImage::create(['product_id' => $product->id, 'path' => 'products/x.jpg', 'is_primary' => true]);

        return $product->fresh();
    }

    /** @return array<string, string> the feed row for the only product */
    protected function feedRow(): array
    {
        $csv = $this->get('/feed/meta.csv')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $cols = str_getcsv($lines[0]);

        return array_combine($cols, array_pad(str_getcsv($lines[1]), count($cols), ''));
    }

    public function test_a_new_product_sends_its_video_by_default(): void
    {
        $product = $this->product('Default On');

        $this->assertTrue($product->meta_video);
        $this->assertStringEndsWith('/storage/product-videos/clip.mp4', $this->feedRow()['video[0].url']);
        $this->assertCount(1, app(MetaProductMapper::class)->items($product)[0]['data']['video']);
    }

    public function test_switched_off_the_feed_leaves_the_video_cells_blank(): void
    {
        $this->product('Website Only', ['meta_video' => false]);

        $row = $this->feedRow();

        $this->assertSame('', $row['video[0].url']);
        $this->assertSame('', $row['video[1].url']);
    }

    public function test_switched_off_the_api_sync_tells_meta_to_delete_the_video(): void
    {
        $product = $this->product('Website Only', ['meta_video' => false]);

        $data = app(MetaProductMapper::class)->items($product)[0]['data'];

        $this->assertArrayHasKey('video', $data);
        $this->assertSame([], $data['video']);
    }

    public function test_the_website_still_shows_the_video_when_meta_is_off(): void
    {
        $product = $this->product('Website Only', ['meta_video' => false]);

        $this->assertCount(1, $product->galleryVideos());
        $this->assertSame([], $product->metaVideoUrls());
    }

    public function test_the_product_form_turns_it_off_and_on_and_leaves_it_alone(): void
    {
        $product = $this->product('Form Toggle');
        $base = ['name' => $product->name, 'slug' => $product->slug, 'price' => 1000, 'status' => 'published'];

        // Unticked: the hidden 0 is all that arrives.
        $this->actingAs($this->admin())->put(route('admin.products.update', $product), $base + ['meta_video' => '0'])->assertRedirect();
        $this->assertFalse($product->fresh()->meta_video);

        // A save that doesn't carry the field must not switch it back on.
        $this->put(route('admin.products.update', $product), $base)->assertRedirect();
        $this->assertFalse($product->fresh()->meta_video);

        $this->put(route('admin.products.update', $product), $base + ['meta_video' => '1'])->assertRedirect();
        $this->assertTrue($product->fresh()->meta_video);
    }

    public function test_bulk_switches_several_products_at_once(): void
    {
        $a = $this->product('Ring A');
        $b = $this->product('Ring B');
        $untouched = $this->product('Ring C');

        $this->actingAs($this->admin())->post(route('admin.products.bulk'), [
            'action' => 'meta_video_off', 'ids' => [$a->id, $b->id],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertFalse($a->fresh()->meta_video);
        $this->assertFalse($b->fresh()->meta_video);
        $this->assertTrue($untouched->fresh()->meta_video);

        $this->post(route('admin.products.bulk'), ['action' => 'meta_video_on', 'ids' => [$a->id]])->assertRedirect();
        $this->assertTrue($a->fresh()->meta_video);
    }

    /** The sync engine skips unchanged payloads, so switching off must move the hash. */
    public function test_switching_off_changes_the_payload_hash(): void
    {
        $product = $this->product('Hash Check');
        $mapper = app(MetaProductMapper::class);
        $before = hash('sha256', json_encode($mapper->items($product)));

        $product->update(['meta_video' => false]);

        $this->assertNotSame($before, hash('sha256', json_encode($mapper->items($product->fresh()))));
    }

    public function test_the_edit_page_shows_the_switch(): void
    {
        $product = $this->product('Edit Page');

        $this->actingAs($this->admin())->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee("Send this product's videos to Meta", false)
            ->assertSee('name="meta_video"', false);
    }
}
