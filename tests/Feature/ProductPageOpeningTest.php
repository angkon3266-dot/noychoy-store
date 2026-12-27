<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Owner, 27 Dec 2026: how a product page opens, coming from its card. */
class ProductPageOpeningTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create(['name' => 'Opening Ring', 'slug' => 'opening-ring', 'price' => 900, 'stock_quantity' => 5, 'is_active' => true, 'status' => 'published']);
    }

    public function test_the_photo_on_the_card_is_the_first_one_on_the_page(): void
    {
        $product = $this->product();
        foreach (['a', 'b', 'main', 'c'] as $i => $name) {
            $product->images()->create(['path' => "products/{$name}.jpg", 'position' => $i, 'is_primary' => $name === 'main']);
        }

        $this->get(route('product.show', $product))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('product.images', fn ($images) => collect($images)->map(fn ($i) => basename($i['url'], '.jpg'))->all() === ['main', 'a', 'b', 'c']));
    }

    public function test_the_description_opens_first_until_the_owner_chooses_reviews(): void
    {
        $product = $this->product();
        $leads = fn (bool $reviews) => $this->get(route('product.show', $product))->assertInertia(fn (AssertableInertia $page) => $page->where('ui.reviewsFirst', $reviews));
        $leads(false);

        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@noychoy.test', 'password' => bcrypt('password'), 'role' => 'admin']));
        $this->get(route('admin.appearance'))->assertOk()->assertSee('name="product_first_tab"', false);
        $this->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'product_first_tab' => 'reviews'])->assertSessionHasNoErrors();
        $leads(true);
        $this->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'product_first_tab' => 'price'])->assertSessionHasErrors('product_first_tab');
    }
}
