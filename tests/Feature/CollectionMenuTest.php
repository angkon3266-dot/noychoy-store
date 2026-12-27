<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'a@b.test'],
            ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin'],
        );
    }

    protected function collection(array $attrs = []): Collection
    {
        return Collection::create(array_merge([
            'name' => 'Eid Gifts',
            'type' => 'smart',
            'match' => 'all',
            'rules' => [['field' => 'tag', 'operator' => 'is', 'value' => 'gift']],
            'is_active' => true,
            'show_in_menu' => true,
        ], $attrs));
    }

    public function test_a_menu_item_can_point_at_a_collection_and_the_url_is_resolved_on_save(): void
    {
        $c = $this->collection();

        $this->actingAs($this->admin())->post('/admin/menu', [
            'menu_desktop_trigger' => 'hover',
            'menu_json' => json_encode([[
                'label' => 'Gifts', 'type' => 'link',
                'target' => 'collection', 'collection_id' => $c->id,
                'url' => '#',
            ]]),
        ])->assertRedirect();

        $stored = Setting::get('menu');

        // Resolved once, at save time — site_menu() runs on every request, so
        // resolving there would be a query per menu item per page.
        $this->assertSame(route('collection.show', 'eid-gifts'), $stored[0]['url']);
        $this->assertSame('collection', $stored[0]['target']);
        $this->assertSame($c->id, $stored[0]['collection_id']);

        $this->assertSame(route('collection.show', 'eid-gifts'), site_menu()[0]['url']);
    }

    public function test_dropdown_children_and_mega_links_can_target_collections_too(): void
    {
        $c = $this->collection();

        $this->actingAs($this->admin())->post('/admin/menu', [
            'menu_desktop_trigger' => 'hover',
            'menu_json' => json_encode([
                ['label' => 'Shop', 'type' => 'dropdown', 'url' => '/shop', 'children' => [
                    ['label' => 'Gifts', 'target' => 'collection', 'collection_id' => $c->id],
                ]],
                ['label' => 'Big', 'type' => 'mega', 'url' => '/shop', 'columns' => [
                    ['heading' => 'By occasion', 'links' => [
                        ['label' => 'Eid', 'target' => 'collection', 'collection_id' => $c->id],
                    ]],
                ]],
            ]),
        ])->assertRedirect();

        $menu = site_menu();
        $this->assertSame(route('collection.show', 'eid-gifts'), $menu[0]['children'][0]['url']);
        $this->assertSame(route('collection.show', 'eid-gifts'), $menu[1]['columns'][0]['links'][0]['url']);
    }

    public function test_every_active_collection_is_pickable(): void
    {
        // The old "Offer in the menu builder" tick no longer hides one
        // (owner, 27 Dec 2026: "I don't see all the collection to choose from").
        $this->collection(['name' => 'Offered', 'show_in_menu' => true]);
        $this->collection(['name' => 'Pearl Edit', 'show_in_menu' => false]);
        $this->collection(['name' => 'Hidden', 'is_active' => false]);

        $this->actingAs($this->admin())->get('/admin/menu')
            ->assertOk()
            ->assertSee('Offered')
            ->assertSee('Pearl Edit')
            ->assertDontSee('"name":"Hidden"', false);
    }

    public function test_each_menu_entry_has_an_icon_from_its_words_or_the_admins_pick(): void
    {
        $this->actingAs($this->admin())->post('/admin/menu', [
            'menu_desktop_trigger' => 'hover',
            'menu_json' => json_encode([
                ['label' => 'Earrings', 'type' => 'link', 'url' => '/a'],
                ['label' => 'Rings', 'type' => 'link', 'url' => '/b', 'icon' => 'crown'],
                ['label' => 'Shop All', 'type' => 'link', 'url' => '/shop', 'icon' => '<script>'],
            ]),
        ])->assertRedirect();

        $this->assertSame([null, 'crown', null], array_column(site_menu(), 'icon'));
        $this->assertSame(['earrings', 'crown', 'discover'], array_column(site_menu(), 'glyph'));

        $words = ['Moissanite' => 'diamond', 'Necklace' => 'necklace', 'Bracelet' => 'bracelet', 'Rings' => 'ring', 'Gift for Her' => 'gift', 'Party Drops' => 'earrings', 'Anything else' => 'sparkle'];
        foreach ($words as $label => $icon) {
            $this->assertSame($icon, \App\Support\MenuIcon::for($label), $label);
        }
    }

    public function test_a_custom_target_never_keeps_a_stale_collection_id(): void
    {
        $c = $this->collection();

        $this->actingAs($this->admin())->post('/admin/menu', [
            'menu_desktop_trigger' => 'hover',
            'menu_json' => json_encode([[
                'label' => 'Manual', 'type' => 'link', 'url' => '/shop',
                'target' => 'custom', 'collection_id' => $c->id,
            ]]),
        ])->assertRedirect();

        $stored = Setting::get('menu');
        $this->assertNull($stored[0]['collection_id']);
        $this->assertSame('/shop', $stored[0]['url']);
    }

    public function test_collections_appear_in_the_sitemap(): void
    {
        $collection = $this->collection();
        // An empty one is left out until it has a piece in it.
        $this->assertStringNotContainsString('eid-gifts', $this->get('/sitemap.xml')->assertOk()->getContent());

        $piece = \App\Models\Product::create(['name' => 'Ring', 'slug' => 'ring', 'sku' => 'r', 'price' => 500, 'status' => 'published', 'stock_quantity' => 3]);
        $collection->products()->attach($piece->id);
        \Illuminate\Support\Facades\Cache::flush();

        $this->get('/sitemap.xml')->assertOk()->assertSee(route('collection.show', 'eid-gifts'), false);
    }

    public function test_an_inactive_collection_stays_out_of_the_sitemap(): void
    {
        $this->collection(['is_active' => false]);

        $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('collection.show', 'eid-gifts'), false);
    }

    public function test_the_meta_feed_category_filter_no_longer_leaks_drafts(): void
    {
        $rings = Category::create(['name' => 'Rings', 'slug' => 'rings', 'is_active' => true]);

        foreach ([['Live ring', 'live-ring', 'published'], ['Draft ring', 'draft-ring', 'draft']] as [$name, $slug, $status]) {
            $p = Product::create(['name' => $name, 'slug' => $slug, 'status' => $status, 'price' => 100, 'category_id' => $rings->id, 'in_stock' => true, 'manage_stock' => false]);
            // Meta requires an image_link, so a product with no image is skipped.
            $p->images()->create(['path' => 'products/'.$slug.'.webp', 'is_primary' => true, 'position' => 0]);
        }

        // The orWhereHas used to escape published(), so the filtered feed
        // compiled to "(published AND pivot) OR primary" and shipped drafts.
        $csv = $this->get('/feed/meta.csv?category=rings')->assertOk()->streamedContent();

        // The draft is listed only to keep it out of ads: archived, never active.
        $lines = collect(explode("
", trim($csv)))->map(fn ($l) => str_getcsv($l));
        $cols = $lines->shift();
        $rows = $lines->map(fn ($r) => array_combine($cols, array_pad($r, count($cols), '')))->keyBy('title');

        $this->assertSame('active', $rows['Live ring']['status']);
        $this->assertSame('archived', $rows['Draft ring']['status']);
        $this->assertSame('out of stock', $rows['Draft ring']['availability']);
    }
}
