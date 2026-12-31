<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The shop's animated characters (owner, 27 Dec 2026): the girl on the edge of
 * the shop, and the checkout bag with the thank-you party. Each is on from the start and has its own
 * switch in Appearance; the pages read them from chrome.mascot.
 */
class MascotTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'mascot@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    public function test_both_are_on_until_the_owner_says_otherwise(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.girl', true)
            ->where('chrome.mascot.party', true));
    }

    public function test_each_has_its_own_switch_in_appearance(): void
    {
        $this->actingAs($this->admin())->get(route('admin.appearance'))
            ->assertOk()
            ->assertSee('Animated characters')
            ->assertSee('name="mascot_girl"', false)
            ->assertSee('name="mascot_party"', false);

        // An unticked box is not sent: the girl goes, the party stays. The
        // delivery boy who ran a piece to the cart is gone (owner, 30 Dec 2026).
        $this->actingAs($this->admin())
            ->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'mascot_party' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) theme('mascot_girl'));
        $this->assertTrue((bool) theme('mascot_party'));

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page
            ->where('chrome.mascot.girl', false)
            ->missing('chrome.mascot.runner')
            ->where('chrome.mascot.party', true));
    }

    public function test_the_fire_on_the_cart_has_its_own_switch(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.cartFire', true));
        $this->actingAs($this->admin())->get(route('admin.appearance'))->assertOk()->assertSee('name="cart_fire"', false);

        $this->actingAs($this->admin())
            ->post(route('admin.appearance.update'), ['homepage_template' => 'storefront'])
            ->assertSessionHasNoErrors();

        $this->get('/shop')->assertInertia(fn (Assert $page) => $page->where('chrome.cartFire', false));
    }

    public function test_the_switches_can_be_found_from_the_admin_search(): void
    {
        $this->assertTrue(collect(\App\Support\AdminNav::searchIndex($this->admin()))->contains(fn ($row) => str_contains(json_encode($row), 'Animated characters')));
    }
}
