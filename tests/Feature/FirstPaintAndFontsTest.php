<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Speed work of 27 Dec 2026: the server draws the header and the product
 * photo before React arrives, and the storefront's fonts are one cut file per
 * family instead of a dozen.
 */
class FirstPaintAndFontsTest extends TestCase
{
    use RefreshDatabase;

    private function photo(string $path): string
    {
        $img = imagecreatetruecolor(1200, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 150, 100));
        ob_start();
        imagewebp($img, null, 80);
        Storage::disk('public')->put($path, ob_get_clean());
        imagedestroy($img);

        return $path;
    }

    private function product(): Product
    {
        Storage::fake('public');
        $product = Product::create([
            'name' => 'First Paint Ring', 'slug' => 'first-paint-ring', 'status' => 'published',
            'price' => 1200, 'manage_stock' => false,
        ]);
        ProductImage::create(['product_id' => $product->id, 'path' => $this->photo('products/lead.webp'), 'is_primary' => true, 'position' => 0]);
        app(ImageOptimizer::class)->variant('products/lead.webp', 450);
        app(ImageOptimizer::class)->variant('products/lead.webp', 900);

        return $product;
    }

    /** The first-paint block of a page, or '' when the page has none. */
    private function firstPaint(string $html): string
    {
        $from = strpos($html, '<div id="first-paint"');
        $to = strpos($html, '<div id="seo-shell"');

        return $from === false ? '' : substr($html, $from, ($to ?: strlen($html)) - $from);
    }

    public function test_a_product_page_arrives_with_its_photo_already_in_the_html(): void
    {
        $product = $this->product();

        $html = $this->get('/product/'.$product->slug)->assertOk()->getContent();
        $block = $this->firstPaint($html);

        $this->assertNotSame('', $block, 'the product page has no first paint');
        // The same photo, sizes and priority React will ask for, so the
        // browser fetches it once and React's copy is no bigger.
        $this->assertStringContainsString('lead.webp', $block);
        $this->assertStringContainsString('lead@450.webp 450w', $block);
        $this->assertStringContainsString('sizes="(min-width: 1024px) 50vw, 100vw"', $block);
        $this->assertStringContainsString('fetchpriority="high"', $block);
        $this->assertStringContainsString('First Paint Ring', $block);
        // Inside #app, so React clears it on mount, and ahead of the shell.
        $this->assertMatchesRegularExpression('/<div id="app"><div id="first-paint"/', $html);
        // A price is never drawn here: an offer can change it, and a wrong
        // price for two seconds is worse than none.
        $this->assertStringNotContainsString('1,200', $block);
    }

    public function test_the_shop_page_gets_the_header_at_once_and_nothing_it_cannot_place(): void
    {
        $block = $this->firstPaint($this->get('/shop')->assertOk()->getContent());

        $this->assertStringContainsString('class="wordmark', $block);
        $this->assertStringNotContainsString('aspect-square', $block);
    }

    public function test_pages_it_cannot_draw_faithfully_are_left_as_they_were(): void
    {
        // Not a landing page.
        $this->assertSame('', $this->firstPaint($this->get('/cart')->assertOk()->getContent()));

        // A message on the page would push everything down by its height.
        $product = $this->product();
        $html = $this->withSession(['error' => 'Something to read first'])->get('/product/'.$product->slug)->assertOk()->getContent();
        $this->assertSame('', $this->firstPaint($html));
    }

    public function test_the_storefront_fonts_are_one_file_a_family_and_all_on_disk(): void
    {
        $fonts = storefront_fonts();

        $this->assertEqualsCanonicalizing(
            ['Inter', 'Plus Jakarta Sans', 'Playfair Display', 'Instrument Sans', 'Playfair Wordmark'],
            array_column($fonts, 'family'),
        );
        foreach ($fonts as $font) {
            $this->assertFileExists(public_path($font['file']));
        }
        // Everything, every weight, in less than the old build's 200 KB.
        $this->assertLessThan(130_000, array_sum(array_map(fn ($f) => filesize(public_path($f['file'])), $fonts)));

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(count($fonts), substr_count($html, '@font-face'), 'one rule per family, no more');
        $this->assertSame(2, substr_count($html, 'as="font"'), 'the shop name and Inter are fetched early, nothing else');
    }
}
