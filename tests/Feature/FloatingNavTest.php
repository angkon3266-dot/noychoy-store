<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Owner, 27 Dec 2026: a floating bag and menu button, each with its own switch. */
class FloatingNavTest extends TestCase
{
    use RefreshDatabase;

    private function assertFloating(bool $bag, bool $menu): void
    {
        $this->get('/shop')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('chrome.floatNav.bag', $bag)->where('chrome.floatNav.menu', $menu));
    }

    public function test_both_float_until_the_owner_switches_one_off_in_the_menu_screen(): void
    {
        $this->assertFloating(true, true);

        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@noychoy.test', 'password' => bcrypt('password'), 'role' => 'admin']));
        $this->get(route('admin.menu'))->assertOk()->assertSee('name="float_bag"', false)->assertSee('name="float_menu"', false);

        // An unticked box is not sent at all.
        $this->post(route('admin.menu.update'), ['menu_json' => '[]', 'menu_desktop_trigger' => 'hover', 'float_menu' => '1'])->assertSessionHasNoErrors();
        $this->assertFloating(false, true);

        $this->post(route('admin.menu.update'), ['menu_json' => '[]', 'menu_desktop_trigger' => 'hover', 'float_bag' => '1'])->assertSessionHasNoErrors();
        $this->assertFloating(true, false);
    }
}
