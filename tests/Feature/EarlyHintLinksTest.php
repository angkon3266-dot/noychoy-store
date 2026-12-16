<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 17 Dec 2026: Cloudflare's Early Hints only replays Link headers, and the
 * storefront sent none — the preload list sat inside the HTML, which reaches
 * Dhaka ~300 ms after the request. A full product page now names its hero,
 * stylesheet and scripts in the headers; an Inertia visit (JSON) does not.
 */
class EarlyHintLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function product(): Product
    {
        $category = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings']);
        $product = Product::create([
            'name' => 'Hint Ring', 'slug' => 'hint-ring', 'status' => 'published', 'price' => 1000,
            'category_id' => $category->id, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
        ProductImage::create(['product_id' => $product->id, 'path' => 'products/hint.webp', 'is_primary' => true]);

        return $product;
    }

    public function test_a_full_product_page_names_its_hero_and_assets_in_the_link_header(): void
    {
        $link = $this->get(route('product.show', $this->product()))->assertOk()->headers->get('Link');

        $this->assertNotNull($link);
        $this->assertStringContainsString('products/hint.webp>; rel=preload; as=image', $link);
        $this->assertMatchesRegularExpression('/\.css>; rel="preload"; as="style"/', $link);
    }

    public function test_an_inertia_visit_carries_no_link_header(): void
    {
        $product = $this->product();
        $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
            ->get(route('product.show', $product))->assertOk()
            ->assertHeaderMissing('Link');
    }
}
