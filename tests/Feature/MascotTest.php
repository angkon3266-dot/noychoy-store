<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The shop's animated characters (owner, 27 Dec 2026): the girl on the edge of
 * the shop, the delivery boy who runs a piece to the cart, and the checkout
 * bag with the thank-you party. Each is on from the start and has its own
 * switch in Appearance; the pages read them from chrome.mascot.
 */
class MascotTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'mascot@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    public function test_all_three_are_on_until_the_owner_says_otherwise(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.girl', true)
            ->where('chrome.mascot.runner', true)
            ->where('chrome.mascot.party', true));
    }

    public function test_each_has_its_own_switch_in_appearance(): void
    {
        $this->actingAs($this->admin())->get(route('admin.appearance'))
            ->assertOk()
            ->assertSee('Animated characters')
            ->assertSee('name="mascot_girl"', false)
            ->assertSee('name="mascot_runner"', false)
            ->assertSee('name="mascot_party"', false);

        // An unticked box is not sent: the girl and the party go, the boy stays.
        $this->actingAs($this->admin())
            ->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'mascot_runner' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) theme('mascot_girl'));
        $this->assertTrue((bool) theme('mascot_runner'));
        $this->assertFalse((bool) theme('mascot_party'));

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.girl', false)
            ->where('chrome.mascot.runner', true)
            ->where('chrome.mascot.party', false));
    }

    public function test_the_switches_can_be_found_from_the_admin_search(): void
    {
        $this->assertTrue(collect(\App\Support\AdminNav::searchIndex($this->admin()))->contains(fn ($row) => str_contains(json_encode($row), 'Animated characters')));
    }
}
