<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Owner, 27 Dec 2026: the changing product photos, "a bit faster, add option in admin to control it". */
class CardPhotoSpeedTest extends TestCase
{
    use RefreshDatabase;

    private function assertSeconds(float $seconds): void
    {
        $this->get('/shop')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('chrome.photoSeconds', fn ($v) => (float) $v === $seconds));
    }

    public function test_the_owner_chooses_how_long_each_photo_stays_or_switches_it_off(): void
    {
        $this->assertSeconds(2);

        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@noychoy.test', 'password' => bcrypt('password'), 'role' => 'admin']));
        foreach (['1.5' => 1.5, '0' => 0.0] as $choice => $seconds) {
            $this->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'card_photo_seconds' => (string) $choice])->assertSessionHasNoErrors();
            $this->assertSeconds($seconds);
            $this->get(route('admin.appearance'))->assertSee('<option value="'.$choice.'" selected', false);
        }

        $this->post(route('admin.appearance.update'), ['homepage_template' => 'storefront', 'card_photo_seconds' => '0.1'])
            ->assertSessionHasErrors('card_photo_seconds');
    }
}
