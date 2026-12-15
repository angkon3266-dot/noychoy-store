<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use App\Services\CollectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-15: a collection can take in other collections
 * ("Collection is …"), and Save stays on the open collection.
 */
class CollectionOfCollectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function product(string $name): Product
    {
        return Product::create([
            'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'status' => 'published',
            'price' => 1000, 'manage_stock' => false, 'in_stock' => true,
        ]);
    }

    protected function smart(string $name, array $rules, string $match = 'any'): Collection
    {
        return Collection::create(['name' => $name, 'type' => 'smart', 'match' => $match, 'rules' => $rules, 'is_active' => true, 'meta_sync' => false]);
    }

    protected function names(Collection $c): array
    {
        return app(CollectionService::class)->query($c->fresh())->orderBy('name')->pluck('name')->all();
    }

    public function test_a_collection_takes_in_another_collections_products(): void
    {
        $this->product('Turquoise Drop');
        $this->product('Cocktail Ring');
        $this->product('Pearl Stud');
        $turq = $this->smart('Turquoise Edit', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);
        $party = $this->smart('Party', [
            ['field' => 'collection', 'operator' => 'is', 'value' => (string) $turq->id],
            ['field' => 'title', 'operator' => 'contains', 'value' => 'Cocktail'],
        ]);

        $this->assertSame(['Cocktail Ring', 'Turquoise Drop'], $this->names($party));

        // It follows the other collection, removals included.
        $turq->update(['excluded_product_ids' => [Product::firstWhere('name', 'Turquoise Drop')->id]]);
        $this->assertSame(['Cocktail Ring'], $this->names($party));
    }

    public function test_collection_is_not_leaves_them_out(): void
    {
        $this->product('Turquoise Drop');
        $this->product('Pearl Stud');
        $turq = $this->smart('Turquoise Edit', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);
        $rest = $this->smart('Everything else', [
            ['field' => 'price', 'operator' => 'gt', 'value' => '0'],
            ['field' => 'collection', 'operator' => 'is_not', 'value' => (string) $turq->id],
        ], 'all');

        $this->assertSame(['Pearl Stud'], $this->names($rest));
    }

    public function test_collections_that_include_each_other_do_not_loop(): void
    {
        $this->product('Turquoise Drop');
        $this->product('Cocktail Ring');
        $a = $this->smart('A', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);
        $b = $this->smart('B', [
            ['field' => 'title', 'operator' => 'contains', 'value' => 'Cocktail'],
            ['field' => 'collection', 'operator' => 'is', 'value' => (string) $a->id],
        ]);
        $a->update(['rules' => [...$a->rules, ['field' => 'collection', 'operator' => 'is', 'value' => (string) $b->id]]]);

        $this->assertSame(['Cocktail Ring', 'Turquoise Drop'], $this->names($a));
        $this->assertSame(['Cocktail Ring', 'Turquoise Drop'], $this->names($b));
    }

    public function test_a_missing_collection_matches_nothing(): void
    {
        $this->product('Turquoise Drop');
        $c = $this->smart('Ghost', [['field' => 'collection', 'operator' => 'is', 'value' => '9999']]);

        $this->assertSame([], $this->names($c));
    }

    public function test_saving_stays_on_the_collection_and_drops_a_rule_pointing_at_itself(): void
    {
        $this->product('Turquoise Drop');
        $other = $this->smart('Turquoise Edit', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);
        $c = $this->smart('Party', []);

        $this->actingAs($this->admin())->put(route('admin.collections.update', $c), [
            'name' => 'Party',
            'type' => 'smart',
            'match' => 'any',
            'rules' => [
                ['field' => 'collection', 'operator' => 'is', 'value' => (string) $other->id],
                ['field' => 'collection', 'operator' => 'is', 'value' => (string) $c->id],
            ],
        ])->assertRedirect(route('admin.collections.edit', $c));

        $this->assertSame([['field' => 'collection', 'operator' => 'is', 'value' => (string) $other->id]], $c->fresh()->rules);
        $this->assertSame(['Turquoise Drop'], $this->names($c));
    }

    public function test_edit_page_offers_other_collections_but_not_itself(): void
    {
        $other = $this->smart('Turquoise Edit', []);
        $c = $this->smart('Party', []);

        $html = $this->actingAs($this->admin())->get(route('admin.collections.edit', $c))->assertOk()->getContent();

        $this->assertStringContainsString('<option value="'.$other->id.'"', $html);
        $this->assertStringNotContainsString('<option value="'.$c->id.'" :selected="String(r.value)', $html);
    }

    public function test_preview_counts_a_collection_rule(): void
    {
        $this->product('Turquoise Drop');
        $other = $this->smart('Turquoise Edit', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);

        $this->actingAs($this->admin())->postJson(route('admin.collections.preview'), [
            'rules' => [['field' => 'collection', 'operator' => 'is', 'value' => (string) $other->id]],
            'match' => 'all',
        ])->assertJson(['count' => 1]);
    }

    public function test_changing_a_collection_refreshes_the_ones_built_from_it(): void
    {
        $p = $this->product('Turquoise Drop');
        $turq = $this->smart('Turquoise Edit', [['field' => 'title', 'operator' => 'contains', 'value' => 'Turquoise']]);
        $party = $this->smart('Party', [['field' => 'collection', 'operator' => 'is', 'value' => (string) $turq->id]]);
        $party->updated_at = now()->subDay();
        $party->saveQuietly();

        $this->actingAs($this->admin())->post(route('admin.collections.products.remove', [$turq, $p->id]));

        $this->assertTrue($party->fresh()->updated_at->isAfter(now()->subMinute()));
    }
}
