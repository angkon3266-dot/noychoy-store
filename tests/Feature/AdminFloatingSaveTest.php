<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 27 Dec 2026: "in the admin panel keep the save button floating on
 * every setting where saving is required". One button in the layout stands in
 * for whichever form's own Save is off the screen, so every page gets it.
 */
class AdminFloatingSaveTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'float@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    public function test_every_admin_page_carries_the_floating_save(): void
    {
        foreach (['/admin/settings', '/admin/appearance', '/admin/sms', '/admin'] as $url) {
            $this->actingAs($this->admin())->get($url)
                ->assertOk()
                ->assertSee('id="nc-float-save"', false)
                // It presses the form's own button, so the page's validation and scripts still run.
                ->assertSee('requestSubmit(button)', false);
        }
    }

    public function test_the_sign_in_page_does_not(): void
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('nc-float-save', false);
    }
}
