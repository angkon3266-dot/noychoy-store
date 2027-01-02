<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Owner, 2 Jan 2027: a search button in the header on every page, phones and computers. */
class HeaderSearchButtonTest extends TestCase
{
    use RefreshDatabase;

    private function migration()
    {
        return require database_path('migrations/2027_01_02_100000_search_button_in_the_header.php');
    }

    private function assertSearch(bool $shown): void
    {
        Setting::flushMemo();
        $this->get('/shop')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('chrome.menu.showSearch', $shown));
    }

    public function test_the_migration_switches_it_on_and_keeps_the_other_settings(): void
    {
        Setting::put('theme', ['menu_show_search' => false, 'menu_cta_label' => 'Shop Gift']);
        $this->assertSearch(false);

        $this->migration()->up();

        $this->assertSearch(true);
        $this->assertSame('Shop Gift', theme('menu_cta_label'));

        $this->migration()->down();
        $this->assertSearch(false);
    }

    public function test_a_shop_that_never_saved_the_setting_is_left_on_the_default(): void
    {
        $this->migration()->up();

        $this->assertNull(Setting::get('theme'));
        $this->assertSearch(true);
    }

    public function test_the_owner_can_still_switch_it_off_in_the_menu_screen(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@noychoy.test', 'password' => bcrypt('password'), 'role' => 'admin']));

        $this->post(route('admin.menu.update'), ['menu_json' => '[]', 'menu_desktop_trigger' => 'hover'])->assertSessionHasNoErrors();
        $this->assertSearch(false);

        $this->post(route('admin.menu.update'), ['menu_json' => '[]', 'menu_desktop_trigger' => 'hover', 'menu_show_search' => '1'])->assertSessionHasNoErrors();
        $this->assertSearch(true);
    }
}
