<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use App\Services\CollectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 2026-12-15: list a collection's products on its edit page and take one out. */
class CollectionRemoveProductTest extends TestCase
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
        return Product::create(array_merge([
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'status' => 'published',
            'price' => 1000,
            'manage_stock' => false,
            'in_stock' => true,
        ], $attrs));
    }

    protected function turquoise(): Collection
    {
        return Collection::create([
            'name' => 'Turquoise Edit',
            'type' => 'smart',
            'match' => 'any',
            'rules' => [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']],
            'is_active' => true,
            'meta_sync' => false,
        ]);
    }

    protected function members(Collection $c): array
    {
        return app(CollectionService::class)->query($c->fresh())->orderBy('name')->pluck('name')->all();
    }

    public function test_edit_page_lists_the_products_with_a_remove_button(): void
    {
        $a = $this->product('Turquoise Drop');
        $this->product('Turquoise Ring');
        $pearl = $this->product('Pearl Stud');
        $c = $this->turquoise();

        $html = $this->actingAs($this->admin())->get(route('admin.collections.edit', $c))->assertOk()->getContent();

        $this->assertStringContainsString('Products in this collection (2)', $html);
        $this->assertStringContainsString('Turquoise Drop', $html);
        $this->assertStringContainsString(route('admin.collections.products.remove', [$c, $a->id]), $html);
        // Listed in the pin picker, but not in the collection.
        $this->assertStringNotContainsString(route('admin.collections.products.remove', [$c, $pearl->id]), $html);
    }

    public function test_removing_from_an_automatic_collection_keeps_it_out(): void
    {
        $a = $this->product('Turquoise Drop');
        $this->product('Turquoise Ring');
        $c = $this->turquoise();

        $this->actingAs($this->admin())
            ->post(route('admin.collections.products.remove', [$c, $a->id]))
            ->assertRedirect(route('admin.collections.edit', $c));

        $this->assertSame([$a->id], $c->fresh()->excludedIds());
        $this->assertSame(['Turquoise Ring'], $this->members($c));

        // Shown under "Removed" with a way back.
        $html = $this->get(route('admin.collections.edit', $c))->getContent();
        $this->assertStringContainsString('Removed from this collection (1)', $html);

        $this->post(route('admin.collections.products.restore', [$c, $a->id]))->assertRedirect();
        $this->assertSame([], $c->fresh()->excludedIds());
        $this->assertSame(['Turquoise Drop', 'Turquoise Ring'], $this->members($c));
    }

    public function test_removing_a_pinned_piece_unpins_it_too(): void
    {
        $pin = $this->product('Gold Hoop');
        $this->product('Turquoise Ring');
        $c = $this->turquoise();
        $c->products()->attach($pin->id, ['position' => 0]);
        $this->assertContains('Gold Hoop', $this->members($c));

        $this->actingAs($this->admin())->post(route('admin.collections.products.remove', [$c, $pin->id]));

        $this->assertSame(0, $c->products()->count());
        $this->assertSame(['Turquoise Ring'], $this->members($c));
    }

    public function test_ticking_a_removed_piece_on_save_puts_it_back(): void
    {
        $a = $this->product('Turquoise Drop');
        $c = $this->turquoise();
        $c->update(['excluded_product_ids' => [$a->id]]);
        $this->assertSame([], $this->members($c));

        $this->actingAs($this->admin())->put(route('admin.collections.update', $c), [
            'name' => 'Turquoise Edit',
            'type' => 'smart',
            'match' => 'any',
            'rules' => [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']],
            'product_ids' => [$a->id],
        ])->assertRedirect();

        $this->assertSame([], $c->fresh()->excludedIds());
        $this->assertSame(['Turquoise Drop'], $this->members($c));
    }

    public function test_removing_from_a_hand_picked_collection_unpicks_it(): void
    {
        $a = $this->product('Turquoise Drop');
        $b = $this->product('Turquoise Ring');
        $c = Collection::create(['name' => 'Picks', 'type' => 'manual', 'match' => 'all', 'is_active' => true, 'meta_sync' => false]);
        $c->products()->attach([$a->id => ['position' => 0], $b->id => ['position' => 1]]);

        $this->actingAs($this->admin())->post(route('admin.collections.products.remove', [$c, $a->id]));

        $this->assertSame(['Turquoise Ring'], $this->members($c));
        $this->assertSame([], $c->fresh()->excludedIds());
    }
}
