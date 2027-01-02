<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\CollectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * /pre-book (owner, 2 Jan 2027: "a new page where I can add items that are pre
 * book only and that won't show to shop all page"), 15% off as the card says.
 */
class PreBookPageTest extends TestCase
{
    use RefreshDatabase;

    protected Category $rings;

    protected Category $prebook;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rings = Category::create(['name' => 'Rings', 'is_active' => true]);
        // The migration does nothing on an empty shop; run it again on this one.
        (require database_path('migrations/2027_01_02_110000_pre_book_page.php'))->up();
        $this->prebook = Category::firstWhere('slug', 'pre-book');
    }

    protected function piece(string $name, ?Category $category = null, array $more = []): Product
    {
        return Product::create($more + [
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'category_id' => $category?->id,
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => 0, 'in_stock' => false,
        ]);
    }

    protected function booked(string $name): Product
    {
        $p = $this->piece($name, $this->rings);
        $p->fileUnder([$this->rings->id, $this->prebook->id]);

        return $p;
    }

    protected function cards(string $url): \Illuminate\Support\Collection
    {
        $props = [];
        $this->get($url)->assertOk()->assertInertia(function ($p) use (&$props) {
            $props = $p->toArray()['props'];
        });

        return collect($props['products']['data'])->sortBy('name')->values();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'prebook@b.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    public function test_pre_book_pieces_are_on_their_page_at_15_percent_off_and_not_in_shop_all(): void
    {
        $this->booked('Booked Ring');
        $this->piece('Ordinary Pre-order', $this->rings, ['is_preorder' => true]);

        $card = $this->cards('/pre-book');
        $this->assertSame(['Booked Ring'], $card->pluck('name')->all());
        $this->assertEquals(850, $card[0]['price']);
        $this->assertSame(money(1000), $card[0]['compare_text']);
        $this->assertTrue($card[0]['preorder']);

        $shop = $this->cards('/shop');
        $this->assertSame(['Ordinary Pre-order'], $shop->pluck('name')->all());
        $this->assertEquals(1000, $shop[0]['price']);
    }

    public function test_the_cart_charges_15_percent_less_even_with_no_stock(): void
    {
        $this->post(route('cart.add', $this->booked('Booked Ring')), ['qty' => 2])->assertSessionHasNoErrors();

        $this->assertEquals(1700, app(CartService::class)->subtotal() - app(CartService::class)->discount());
    }

    public function test_the_address_always_opens(): void
    {
        $this->get('/pre-book')->assertOk();
        $this->get('/category/pre-book?sort=price_asc')->assertRedirect(route('pre-book', ['sort' => 'price_asc']));

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $this->prebook))->assertSessionHas('error');
        $this->assertModelExists($this->prebook);

        $this->prebook->update(['is_active' => false]);
        $this->get('/pre-book')->assertRedirect(route('shop'));
    }

    public function test_it_is_not_added_to_the_automatic_category_lists(): void
    {
        $this->assertSame(['Rings'], Category::mainListed()->pluck('name')->all());
        $this->assertNotContains('Pre-book', array_column(site_menu(), 'label'));
    }

    public function test_pieces_are_added_from_the_products_list_and_keep_their_categories(): void
    {
        $ring = $this->piece('New Ring', $this->rings);
        $this->actingAs($this->admin());
        $this->get(route('admin.products.index'))->assertOk()->assertSee('Add to Pre-book');

        $this->post(route('admin.products.bulk'), ['action' => 'prebook', 'ids' => [$ring->id]])->assertSessionHasNoErrors();

        $ring->refresh();
        $this->assertTrue($ring->is_preorder);
        $this->assertSame($this->rings->id, $ring->category_id);
        $this->assertEqualsCanonicalizing([$this->rings->id, $this->prebook->id], $ring->categories->pluck('id')->all());
    }

    public function test_the_product_form_makes_a_pre_book_piece_a_pre_order(): void
    {
        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'name' => 'Form Ring', 'price' => 1000, 'status' => 'published', 'type' => 'simple',
            'category_id' => $this->rings->id, 'category_ids' => [$this->rings->id, $this->prebook->id],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Product::firstWhere('name', 'Form Ring')->is_preorder);
    }

    public function test_collection_conditions_take_pre_book_pieces(): void
    {
        $this->booked('Booked Ring');
        $this->piece('Main Category Only', $this->prebook);
        $this->piece('Ordinary Pre-order', $this->rings, ['is_preorder' => true]);
        $this->piece('Plain Ring', $this->rings);

        $names = fn (array $rule) => app(CollectionService::class)
            ->query(Collection::create(['name' => Str::random(8), 'type' => 'smart', 'match' => 'all', 'is_active' => true, 'rules' => [$rule]]))
            ->orderBy('name')->pluck('name')->all();

        $this->assertSame(['Booked Ring', 'Main Category Only', 'Ordinary Pre-order'], $names(['field' => 'preorder', 'operator' => 'is_true']));
        $this->assertSame(['Plain Ring'], $names(['field' => 'preorder', 'operator' => 'is_false']));
        $this->assertSame(['Booked Ring', 'Main Category Only'], $names(['field' => 'category', 'operator' => 'is', 'value' => $this->prebook->id]));
    }

    public function test_running_the_migration_twice_makes_one_category_and_one_offer(): void
    {
        (require database_path('migrations/2027_01_02_110000_pre_book_page.php'))->up();

        $this->assertSame(1, Category::where('slug', 'pre-book')->count());
        $this->assertSame(1, Offer::count());
    }
}
