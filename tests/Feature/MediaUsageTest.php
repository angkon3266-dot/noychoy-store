<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\MediaUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * One stored picture can stand in several places (site-wide review,
 * 2026-12-27). Taking it out of one of them must not break the others, and
 * renaming it must take every one of them along.
 */
class MediaUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'mu@b.test', 'password' => 'secret123', 'role' => 'admin']));
    }

    private function product(string $slug, array $extra = []): Product
    {
        return Product::create($extra + ['name' => ucfirst($slug), 'slug' => $slug, 'status' => 'published', 'price' => 900, 'in_stock' => true]);
    }

    private function photo(string $path): string
    {
        Storage::disk('public')->put($path, UploadedFile::fake()->image(basename($path), 40, 40)->getContent());

        return $path;
    }

    public function test_deleting_a_photo_from_a_duplicate_keeps_it_on_the_original(): void
    {
        $original = $this->product('tara-ring');
        $image = $original->images()->create(['path' => $this->photo('products/tara.jpg'), 'position' => 0, 'is_primary' => true]);
        Storage::disk('public')->put('products/tara@450.webp', 'small');
        $original->variants()->create(['attributes' => ['Size' => '7'], 'price' => 900, 'compare_at_price' => 1200, 'stock_quantity' => 2, 'is_active' => true, 'image_id' => $image->id]);

        $this->post(route('admin.products.duplicate', $original))->assertRedirect();
        $copy = Product::where('id', '!=', $original->id)->firstOrFail();
        $copied = $copy->images()->firstOrFail();

        // The copy's option shows the copy's own photo and old price.
        $variant = $copy->variants()->firstOrFail();
        $this->assertSame($copied->id, $variant->image_id);
        $this->assertSame('1200.00', $variant->compare_at_price);

        $this->delete(route('admin.products.images.delete', $copied))->assertRedirect();
        Storage::disk('public')->assertExists('products/tara.jpg');
        Storage::disk('public')->assertExists('products/tara@450.webp');

        // The last one to use it takes the file, and its small copy, with it.
        $this->delete(route('admin.products.images.delete', $image))->assertRedirect();
        Storage::disk('public')->assertMissing('products/tara.jpg');
        Storage::disk('public')->assertMissing('products/tara@450.webp');
    }

    public function test_changing_a_category_picture_keeps_a_file_something_else_shows(): void
    {
        $shared = $this->photo('categories/rings.jpg');
        $category = Category::create(['name' => 'Rings', 'image' => $shared, 'is_active' => true]);
        Collection::create(['name' => 'Eid', 'image' => $shared]);

        $this->put(route('admin.categories.update', $category), ['name' => 'Rings', 'image_cleared' => 1])->assertRedirect();
        $this->assertNull($category->fresh()->image);
        Storage::disk('public')->assertExists($shared);

        $own = $this->photo('categories/own.jpg');
        $category->update(['image' => $own]);
        $this->put(route('admin.categories.update', $category), ['name' => 'Rings', 'image_cleared' => 1])->assertRedirect();
        Storage::disk('public')->assertMissing($own);
    }

    public function test_the_library_marks_and_keeps_a_file_a_page_still_shows(): void
    {
        $used = $this->photo('categories/bridal.jpg');
        $loose = $this->photo('uploads/loose.jpg');
        Category::create(['name' => 'Bridal', 'image' => $used, 'is_active' => true]);

        $items = collect($this->get(route('admin.media.index'))->assertOk()->viewData('items'))->pluck('in_use', 'path');
        $this->assertTrue($items[$used]);
        $this->assertFalse($items[$loose]);

        $this->delete(route('admin.media.destroy'), ['paths' => [$used, $loose]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'a category'));
        Storage::disk('public')->assertExists($used);
        Storage::disk('public')->assertMissing($loose);
    }

    public function test_a_gallery_photo_can_still_be_deleted_from_the_library(): void
    {
        $product = $this->product('nodi-ring');
        $path = $this->photo('products/nodi.jpg');
        $product->images()->create(['path' => $path, 'position' => 0]);

        $this->delete(route('admin.media.destroy'), ['paths' => [$path]])->assertSessionHas('success');
        Storage::disk('public')->assertMissing($path);
        $this->assertSame(0, $product->images()->count());
    }

    public function test_converting_to_webp_takes_every_place_along(): void
    {
        $path = $this->photo('uploads/festive_1.jpg');
        $url = '/storage/'.$path;
        $collection = Collection::create(['name' => 'Festive', 'image' => $path]);
        $category = Category::create(['name' => 'Festive', 'image' => $path, 'is_active' => true]);
        $product = $this->product('story-ring', ['content_sections' => [['type' => 'image', 'image' => $url]]]);
        Setting::put('home_content', ['hero_image' => $path]);
        // A name that differs by one character is another file.
        $other = Collection::create(['name' => 'Other', 'image' => 'uploads/festiveX1.jpg']);

        $this->post(route('admin.media.convert'), ['paths' => [$path]])->assertSessionHas('success');

        $new = $collection->fresh()->image;
        $this->assertStringEndsWith('.webp', $new);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame($new, $category->fresh()->image);
        $this->assertSame('/storage/'.$new, $product->fresh()->content_sections[0]['image']);
        $this->assertSame($new, Setting::get('home_content')['hero_image']);
        $this->assertSame('uploads/festiveX1.jpg', $other->fresh()->image);
    }

    /** A new column that holds a picture has to be added to the list. */
    public function test_every_picture_column_is_covered(): void
    {
        $elsewhere = [
            'customers.avatar',                 // Google's own address
            'product_variants.image_id',        // a link to product_images
            'expenses.receipt_path',            // private disk
        ];

        foreach (DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false) as $table) {
            foreach (DB::connection()->getSchemaBuilder()->getColumnListing($table) as $column) {
                if (! preg_match('/image|photo|video_url|avatar|receipt_path|banner/', $column) || in_array("$table.$column", $elsewhere, true)) {
                    continue;
                }
                $this->assertContains($column, MediaUsage::PLACES[$table][0] ?? [], "$table.$column may name a stored file; add it to MediaUsage::PLACES.");
            }
        }
    }
}
