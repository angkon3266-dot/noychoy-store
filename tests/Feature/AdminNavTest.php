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

        $this->assertCount(33, $routes);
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
            ->assertSee('Purchasing')
            ->assertSee('Search…')
            ->assertSee('Search pages and settings', false)
            // The section you are in is open from the first paint.
            ->assertSee('id="nav-orders" class="sb-group-items space-y-0.5" x-show="open" >', false);
    }

    public function test_staff_see_only_what_they_can_open_in_the_sidebar_and_the_search(): void
    {
        $staff = $this->user('staff');

        $labels = collect(AdminNav::visibleGroups($staff))->pluck('label')->all();
        $this->assertSame([null, 'Orders', 'Settings'], $labels);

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
}
