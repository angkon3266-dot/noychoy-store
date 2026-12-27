<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Storefront\ButtonGradient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 27 Dec 2026: "orange to off white and build option to change this in admin". */
class ButtonGradientTest extends TestCase
{
    use RefreshDatabase;

    private ?User $admin = null;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@noychoy.test', 'password' => bcrypt('password'), 'role' => 'admin']);
    }

    public function test_the_shop_starts_with_orange_fading_to_off_white(): void
    {
        $this->get('/shop')->assertOk()->assertSee('--sun-from: #f38b18; --sun-to: #fcfaf6; --sun-ink: #17283d;', false);
    }

    public function test_the_owner_changes_both_colours_and_keeps_the_rest_of_the_theme(): void
    {
        Setting::put('theme', ['primary' => '#123456']);

        $this->actingAs($this->admin())->get(route('admin.appearance'))->assertOk()->assertSee('name="button_from"', false);
        $this->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'button_from' => '#7A1F3D', 'button_to' => '#3b0f1e'])
            ->assertSessionHasNoErrors();

        $this->assertSame('#123456', theme('primary'));
        // Two dark colours: the words turn white.
        $this->get('/shop')->assertSee('--sun-from: #7a1f3d; --sun-to: #3b0f1e; --sun-ink: #ffffff;', false);
    }

    public function test_one_solid_colour_with_the_owners_own_colour_for_the_words(): void
    {
        $save = fn (array $fields) => $this->actingAs($this->admin ??= $this->admin())
            ->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'button_from' => '#7a1f3d', 'button_to' => '#fcfaf6'] + $fields)
            ->assertSessionHasNoErrors();

        $save(['button_style' => 'solid', 'button_ink' => '#FFE9C7']);
        $this->get('/shop')->assertSee('--sun-from: #7a1f3d; --sun-to: #7a1f3d; --sun-ink: #ffe9c7;', false);

        // Back to automatic: worked out from the one colour, so white.
        $save(['button_style' => 'solid', 'button_ink' => '']);
        $this->assertSame('--sun-from: #7a1f3d; --sun-to: #7a1f3d; --sun-ink: #ffffff;', ButtonGradient::css());

        // The second colour was kept for when the gradient comes back.
        $save(['button_style' => 'gradient', 'button_ink' => '']);
        $this->assertStringContainsString('--sun-to: #fcfaf6;', ButtonGradient::css());
    }

    public function test_only_a_real_colour_reaches_the_page(): void
    {
        $this->actingAs($this->admin())->post(route('admin.appearance.update'), ['button_from' => 'red;}body{display:none'])
            ->assertSessionHasErrors('button_from');

        Setting::put('theme', ['button_from' => 'red;}', 'button_to' => null]);
        $this->assertSame('--sun-from: #f38b18; --sun-to: #fcfaf6; --sun-ink: #17283d;', ButtonGradient::css());
    }
}
