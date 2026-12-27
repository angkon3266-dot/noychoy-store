<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The grouped admin sidebar and its search (owner, 2026-11-30). */
class AdminNavTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.'@b.test', 'password' => bcrypt('x'), 'role' => $role]);
    }

    public function test_every_link_is_a_real_route_and_appears_once(): void
    {
        $routes = collect(AdminNav::groups())->flatMap(fn ($g) => array_column($g['items'], 0));

        $this->assertCount(32, $routes);   // +1 on 2026-12-14: Orders → Waiting for approval; +1 on 2026-12-18: Marketing → Meta ads; +1 on 2026-12-23: Restock list; +1 on 2026-12-25: Catalogue → Returns; +1 on 2026-12-27: Online store → Side pop-up; +1 on 2026-12-27: Online store → Text size
        $this->assertSame($routes->count(), $routes->unique()->count());
        foreach ($routes as $route) {
            $this->assertTrue(Route::has('admin.'.$route), $route);
        }
    }

    public function test_the_sidebar_shows_sections_and_the_search(): void
    {
        $this->actingAs($this->user('admin'))->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Online store')
            ->assertSee('Buying &amp; costs', false)
            ->assertSee('Catalogue')
            ->assertSee('Search…')
            ->assertSee('Search pages and settings', false)
            // The section you are in is open from the first paint.
            ->assertSee('id="nav-orders" class="sb-group-items space-y-0.5" x-show="open" >', false);
    }

    public function test_staff_see_only_what_they_can_open_in_the_sidebar_and_the_search(): void
    {
        $staff = $this->user('staff');

        $labels = collect(AdminNav::visibleGroups($staff))->pluck('label')->all();
        $this->assertSame([null, 'Orders'], $labels);

        $found = collect(AdminNav::searchIndex($staff))->pluck('label');
        $this->assertTrue($found->contains('Orders'));
        $this->assertFalse($found->contains('Products'));
        $this->assertFalse($found->contains('Abandoned-cart SMS'));
    }

    public function test_settings_inside_pages_are_searchable_and_land_on_the_setting(): void
    {
        $index = collect(AdminNav::searchIndex($this->user('admin')));

        $sms = $index->firstWhere('label', 'Abandoned-cart SMS');
        $this->assertSame('setting', $sms['kind']);
        $this->assertStringEndsWith('/admin/notifications#find=Abandoned-cart%20SMS', $sms['url']);

        $spin = $index->firstWhere('label', 'Spin & win wheel');
        $this->assertStringEndsWith('/admin/offers#spin-wheel', $spin['url']);

        $fonts = $index->firstWhere('label', 'Fonts');
        $this->assertSame('branding', $fonts['tab']);

        // Every target is a page that exists.
        foreach ($index as $entry) {
            $this->assertStringContainsString('/admin', $entry['url'], $entry['label']);
        }
    }

    public function test_the_settings_page_gathers_the_set_once_pages_as_cards(): void
    {
        $admin = $this->user('admin');
        $html = $this->actingAs($admin)->get(route('admin.settings.hub'))->assertOk();
        foreach (['Store settings', 'Integrations', 'Staff &amp; roles', 'Claude connector', 'Knowledge', 'History, backups &amp; audit'] as $title) {
            $html->assertSee($title, false);
        }

        // The one Settings link stays lit on the pages its cards open.
        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.settings.hub').'"', false)
            ->assertSee('whitespace-nowrap is-active"', false);

        // Moved off the sidebar, still found by Ctrl+K.
        $labels = collect(AdminNav::searchIndex($admin))->pluck('label');
        foreach (['Staff & roles', 'Claude connector', 'Knowledge', 'My profile', 'System Config'] as $label) {
            $this->assertTrue($labels->contains($label), $label);
        }
    }

    public function test_staff_have_no_settings_page_but_keep_their_profile(): void
    {
        $staff = $this->user('staff');
        $this->assertSame(['profile'], array_column(AdminNav::settingsCards($staff), 'route'));

        $this->actingAs($staff)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.profile').'"', false)
            ->assertDontSee('href="'.route('admin.settings.hub').'"', false);
        $this->actingAs($staff)->get(route('admin.settings.hub'))->assertForbidden();
    }
}
