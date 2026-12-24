<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-24: deleting a product threw her filters away and jumped back
 * to the top. The list now updates in place (admin-product-list.js), which
 * leans on the server answering an action with the same filtered list, and on
 * the attributes the script finds its way around by.
 */
class ProductListInPlaceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    private function product(string $name, array $attributes = []): Product
    {
        return Product::create($attributes + ['name' => $name, 'status' => 'published', 'price' => 550]);
    }

    public function test_deleting_goes_back_to_the_filtered_list(): void
    {
        $gone = $this->product('Pearl Ring');
        $kept = $this->product('Pearl Necklace');
        $other = $this->product('Gold Bangle', ['status' => 'draft']);
        $list = route('admin.products.index', ['status' => 'published', 'per_page' => 'all']);

        $this->actingAs($this->admin())->from($list)
            ->followingRedirects()
            ->delete(route('admin.products.destroy', $gone))
            ->assertOk()
            ->assertSee('Product deleted.')
            ->assertSee('data-product-row="'.$kept->id.'"', false)
            ->assertDontSee('data-product-row="'.$gone->id.'"', false)
            ->assertDontSee('data-product-row="'.$other->id.'"', false);

        $this->assertSoftDeleted($gone);
    }

    public function test_deleting_without_a_page_to_go_back_to_lands_on_the_list(): void
    {
        $this->actingAs($this->admin())
            ->delete(route('admin.products.destroy', $this->product('Pearl Ring')))
            ->assertRedirect(route('admin.products.index'));
    }

    public function test_duplicating_from_the_list_names_the_copy_instead_of_opening_it(): void
    {
        $product = $this->product('Pearl Ring');

        $response = $this->actingAs($this->admin())
            ->postJson(route('admin.products.duplicate', $product))
            ->assertOk()
            ->assertJsonPath('message', '“Pearl Ring (copy)” added as a draft.');

        $copy = Product::where('id', '!=', $product->id)->sole();
        $this->assertSame($copy->id, $response->json('id'));
        $this->assertSame('draft', $copy->status);
    }

    public function test_a_refused_bulk_action_says_why(): void
    {
        $product = $this->product('Pearl Ring');
        $list = route('admin.products.index');

        $this->actingAs($this->admin())->from($list)
            ->followingRedirects()
            ->post(route('admin.products.bulk'), ['action' => 'category', 'ids' => [$product->id], 'category_ids' => [999]])
            ->assertOk()
            ->assertSee('bg-red-50 border border-red-200', false);
    }

    public function test_the_list_carries_what_the_script_looks_for(): void
    {
        $this->product('Pearl Ring');
        $page = $this->actingAs($this->admin())->get(route('admin.products.index'))->assertOk()->getContent();
        $script = file_get_contents(resource_path('js/admin-product-list.js'));

        foreach (['data-product-list', 'data-list-filters', 'data-list-pages', 'data-list-export'] as $hook) {
            $this->assertStringContainsString($hook, $page);
            $this->assertStringContainsString($hook, $script);
        }
        $this->assertStringContainsString('data-row-action="delete"', $page);
        $this->assertStringContainsString('data-row-action="duplicate"', $page);
        $this->assertStringContainsString('productList(', $page);
    }
}
