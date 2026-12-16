<?php

namespace Tests\Feature;

use App\Http\Middleware\ReadOnlySession;
use App\Models\Category;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 16 Dec 2026 review: the bag drawer, the search box, the mega-menu and the
 * purchase pop-up all fetch in the background, and each saved its copy of the
 * session back when it finished — a copy that could predate a Buy now landing
 * meanwhile, leaving a checkout on screen over an empty cart. Background reads
 * never write the session; cart writes take turns on the session lock.
 */
class CartSessionRaceRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_background_reads_never_write_the_session(): void
    {
        app(HttpKernel::class);
        $router = app('router');

        foreach (['cart.mini', 'search.suggest', 'menu.visuals', 'recent-purchases', 'product.options'] as $name) {
            $this->assertContains(
                ReadOnlySession::class,
                $router->gatherRouteMiddleware($router->getRoutes()->getByName($name)),
                "$name must be read-only",
            );
        }
    }

    public function test_cart_writes_take_the_session_lock(): void
    {
        foreach (['cart.add', 'cart.add-many', 'cart.buynow', 'cart.update', 'cart.remove', 'cart.coupon', 'cart.coupon.remove', 'cart.points', 'cart.points.remove'] as $name) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($name)->locksFor(), "$name must lock the session");
        }
    }

    public function test_the_drawer_still_reads_the_cart(): void
    {
        $category = Category::firstOrCreate(['slug' => 'rings'], ['name' => 'Rings']);
        $product = Product::create([
            'name' => 'Drawer Ring', 'slug' => 'drawer-ring', 'status' => 'published', 'price' => 900,
            'category_id' => $category->id, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
        app(CartService::class)->add($product, null, 2);

        $this->getJson(route('cart.mini'))->assertOk()->assertJsonPath('count', 2);
    }
}
