<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Owner, 2026-12-16: "show the first 5/10 products of my choosing when they
 * click that category or collection". Picks lead the page on its default
 * ("Featured") order only; the rest follows in the page's normal sort.
 */
class ShowFirstTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    /** Newest first by default, so each piece gets its own age (older = more days back). */
    protected function product(string $name, int $daysOld, array $attrs = []): Product
    {
        $p = Product::create(array_merge([
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'status' => 'published',
            'price' => 1000,
            'manage_stock' => false,
            'in_stock' => true,
            'tags' => 'gift',
        ], $attrs));
        DB::table('products')->where('id', $p->id)->update(['created_at' => now()->subDays($daysOld)]);

        return $p->fresh();
    }

    protected function gifts(array $attrs = []): Collection
    {
        return Collection::create(array_merge([
            'name' => 'Gifts',
            'slug' => 'gifts',
            'type' => 'smart',
            'match' => 'all',
            'sort' => 'new',
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'gift']],
            'is_active' => true,
            'meta_sync' => false,
        ], $attrs));
    }

    /** Five pieces, newest first: A (1 day) … E (5 days). */
    protected function catalogue(): array
    {
        return collect(['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5])
            ->map(fn ($days, $n) => $this->product("Piece {$n}", $days, ['price' => 1000 + $days * 100]))
            ->all();
    }

    protected function names(string $url): array
    {
        $names = [];
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$names) {
            $names = collect($page->toArray()['props']['products']['data'])->pluck('name')->all();
        });

        return $names;
    }

    // ── Admin ─────────────────────────────────────────────────────────────

    public function test_the_collection_edit_page_shows_the_picker_with_the_picks_in_order(): void
    {
        $p = $this->catalogue();
        $c = $this->gifts(['first_product_ids' => [$p['D']->id, $p['B']->id]]);

        $this->actingAs($this->admin())->get(route('admin.collections.edit', $c))
            ->assertOk()
            ->assertSee('Show these first')
            ->assertViewHas('showFirst', fn ($props) => collect($props['chosen'])->pluck('name')->all() === ['Piece D', 'Piece B']
                && count($props['options']) === 5);
    }

    public function test_saving_a_collection_keeps_the_owner_order_and_reorders(): void
    {
        $p = $this->catalogue();
        $c = $this->gifts();
        $form = fn (array $ids) => [
            'name' => 'Gifts', 'type' => 'smart', 'match' => 'all', 'sort' => 'new', 'is_active' => 1,
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'gift']],
            'first_products_json' => json_encode($ids),
        ];

        $this->actingAs($this->admin())
            ->put(route('admin.collections.update', $c), $form([$p['C']->id, $p['E']->id, $p['C']->id, 'x', 0]))
            ->assertRedirect(route('admin.collections.edit', $c));
        $this->assertSame([$p['C']->id, $p['E']->id], $c->fresh()->firstIds());

        // Dragged into a new order.
        $this->put(route('admin.collections.update', $c), $form([$p['E']->id, $p['A']->id, $p['C']->id]));
        $this->assertSame([$p['E']->id, $p['A']->id, $p['C']->id], $c->fresh()->firstIds());

        // Everything removed.
        $this->put(route('admin.collections.update', $c), $form([]));
        $this->assertSame([], $c->fresh()->firstIds());
        $this->assertNull($c->fresh()->first_product_ids);
    }

    public function test_a_save_without_the_card_leaves_the_picks_alone(): void
    {
        $p = $this->catalogue();
        $c = $this->gifts(['first_product_ids' => [$p['B']->id]]);

        $this->actingAs($this->admin())->put(route('admin.collections.update', $c), [
            'name' => 'Gifts', 'type' => 'smart', 'match' => 'all', 'is_active' => 1,
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'gift']],
            // A page whose script failed posts an empty value.
            'first_products_json' => '',
        ]);

        $this->assertSame([$p['B']->id], $c->fresh()->firstIds());
    }

    public function test_picks_are_capped(): void
    {
        $ids = range(1, Collection::SHOW_FIRST_MAX + 5);

        $this->assertCount(Collection::SHOW_FIRST_MAX, Collection::cleanFirstIds($ids));
    }

    public function test_saving_a_category_keeps_the_owner_order(): void
    {
        $rings = Category::create(['name' => 'Rings', 'slug' => 'rings', 'is_active' => true]);
        $a = $this->product('Ring A', 1, ['category_id' => $rings->id]);
        $b = $this->product('Ring B', 2, ['category_id' => $rings->id]);

        $this->actingAs($this->admin())->get(route('admin.categories.edit', $rings))
            ->assertOk()->assertSee('Show these first');

        $this->put(route('admin.categories.update', $rings), [
            'name' => 'Rings', 'is_active' => 1,
            'first_products_json' => json_encode([$b->id, $a->id]),
        ])->assertRedirect();

        $this->assertSame([$b->id, $a->id], $rings->fresh()->firstIds());
    }

    // ── Storefront ───────────────────────────────────────────────────────

    public function test_picks_lead_the_collection_page_then_its_normal_order(): void
    {
        $p = $this->catalogue();
        $this->gifts(['first_product_ids' => [$p['D']->id, $p['B']->id]]);

        $this->assertSame(['Piece D', 'Piece B', 'Piece A', 'Piece C', 'Piece E'], $this->names('/collection/gifts'));

        $this->get('/collection/gifts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sort', 'featured')->where('canFeature', true));
    }

    public function test_the_rest_follows_the_collections_own_default_sort(): void
    {
        $p = $this->catalogue();
        $this->gifts(['sort' => 'price_desc', 'first_product_ids' => [$p['A']->id]]);

        // A is the cheapest, yet first; the rest dearest first.
        $this->assertSame(['Piece A', 'Piece E', 'Piece D', 'Piece C', 'Piece B'], $this->names('/collection/gifts'));
    }

    public function test_a_sort_the_shopper_picks_ignores_the_picks_and_featured_brings_them_back(): void
    {
        $p = $this->catalogue();
        $this->gifts(['first_product_ids' => [$p['D']->id]]);

        $this->assertSame(['Piece A', 'Piece B', 'Piece C', 'Piece D', 'Piece E'], $this->names('/collection/gifts?sort=price_asc'));
        $this->get('/collection/gifts?sort=price_asc')->assertInertia(fn (AssertableInertia $page) => $page->where('sort', 'price_asc'));

        $this->assertSame(['Piece D', 'Piece A', 'Piece B', 'Piece C', 'Piece E'], $this->names('/collection/gifts?sort=featured'));
    }

    public function test_a_page_without_picks_has_no_featured_sort(): void
    {
        $this->catalogue();
        $this->gifts();

        $this->get('/collection/gifts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sort', 'new')->where('canFeature', false));
        // An old ?sort=featured link falls back to the page's own order.
        $this->assertSame(['Piece A', 'Piece B', 'Piece C', 'Piece D', 'Piece E'], $this->names('/collection/gifts?sort=featured'));
        $this->get('/collection/gifts?sort=featured')->assertInertia(fn (AssertableInertia $page) => $page->where('sort', 'new'));
    }

    public function test_drafted_or_removed_picks_are_skipped_not_added(): void
    {
        $p = $this->catalogue();
        $outsider = $this->product('Plain Piece', 6, ['tags' => 'plain']);
        $p['C']->update(['status' => 'draft']);
        $this->gifts(['first_product_ids' => [$p['C']->id, $outsider->id, $p['E']->id]]);

        $this->assertSame(['Piece E', 'Piece A', 'Piece B', 'Piece D'], $this->names('/collection/gifts'));
    }

    public function test_filters_still_apply_to_picks(): void
    {
        $p = $this->catalogue();
        $this->gifts(['first_product_ids' => [$p['E']->id, $p['C']->id]]);

        // E costs 1,500: over the cap, so it is filtered out; C still leads.
        $this->assertSame(['Piece C', 'Piece A', 'Piece B', 'Piece D'], $this->names('/collection/gifts?price_max=1400'));
    }

    public function test_picks_sit_on_page_one_and_never_repeat_on_page_two(): void
    {
        Setting::put('theme', ['products_per_page' => 2]);
        $p = $this->catalogue();
        $this->gifts(['first_product_ids' => [$p['E']->id, $p['C']->id]]);

        $pages = [
            $this->names('/collection/gifts'),
            $this->names('/collection/gifts?page=2'),
            $this->names('/collection/gifts?page=3'),
        ];

        $this->assertSame(['Piece E', 'Piece C'], $pages[0]);
        $this->assertSame(['Piece A', 'Piece B'], $pages[1]);
        $this->assertSame(['Piece D'], $pages[2]);
    }

    public function test_a_search_inside_the_collection_opens_on_best_match(): void
    {
        $p = $this->catalogue();
        $this->gifts(['first_product_ids' => [$p['D']->id]]);

        $this->get('/collection/gifts?q=Piece')->assertInertia(fn (AssertableInertia $page) => $page
            ->whereNot('sort', 'featured'));
    }

    public function test_picks_lead_the_category_page(): void
    {
        $rings = Category::create(['name' => 'Rings', 'slug' => 'rings', 'is_active' => true]);
        $a = $this->product('Ring A', 1, ['category_id' => $rings->id]);
        $b = $this->product('Ring B', 2, ['category_id' => $rings->id]);
        $c = $this->product('Ring C', 3, ['category_id' => $rings->id]);
        $rings->update(['first_product_ids' => [$c->id]]);

        $this->assertSame(['Ring C', 'Ring A', 'Ring B'], $this->names('/category/rings'));
        $this->assertSame(['Ring A', 'Ring B', 'Ring C'], $this->names('/category/rings?sort=new'));
    }
}
