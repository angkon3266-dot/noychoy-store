<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The site-wide half of the 27 Dec 2026 review: the shop's own error pages,
 * the HTTPS header, and the forwarded host name that is no longer believed.
 */
class SiteHardening20261227Test extends TestCase
{
    use RefreshDatabase;

    public function test_a_wrong_link_shows_the_shops_own_page_with_a_way_back(): void
    {
        config(['app.debug' => false]);

        $this->get('/no-such-page-anywhere')
            ->assertNotFound()
            ->assertSee('We can’t find that page', false)
            ->assertSee('href="/shop"', false)
            ->assertSee('noindex', false);
    }

    public function test_a_wrong_link_in_the_admin_points_back_to_the_dashboard(): void
    {
        config(['app.debug' => false]);

        $this->get('/admin/no-such-page-anywhere')
            ->assertSee('Back to the dashboard', false)
            ->assertDontSee('Track an order', false);
    }

    public function test_a_dead_link_followed_inside_the_shop_opens_as_a_whole_page(): void
    {
        config(['app.debug' => false]);

        $this->get('/no-such-page-anywhere', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/no-such-page-anywhere'));
    }

    public function test_a_developer_still_gets_the_plain_error_while_debugging(): void
    {
        config(['app.debug' => true]);

        $this->get('/no-such-page-anywhere', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertNotFound();
    }

    public function test_the_https_header_is_sent_when_switched_on_and_not_otherwise(): void
    {
        $this->get('/robots.txt')->assertHeaderMissing('Strict-Transport-Security');

        config(['security.headers.Strict-Transport-Security' => 'max-age=15552000']);

        $this->get('/robots.txt')->assertHeader('Strict-Transport-Security', 'max-age=15552000');
    }

    public function test_a_made_up_forwarded_host_never_reaches_the_links_a_page_builds(): void
    {
        // From one of Cloudflare's own addresses, so every header it is
        // allowed to carry is believed.
        $page = $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
            ->get('/robots.txt', ['X-Forwarded-Host' => 'made-up.example'])
            ->assertOk();

        $this->assertStringNotContainsString('made-up.example', $page->getContent());
    }

    public function test_the_stored_secure_cookie_switch_is_turned_on_only_where_the_shop_is_https(): void
    {
        $migration = require database_path('migrations/2026_12_27_240000_secure_cookies_on_the_https_site.php');
        \Illuminate\Support\Facades\DB::table('system_configs')->insert([
            'section' => 'security', 'key' => 'security.session_secure', 'value' => '0', 'is_encrypted' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $stored = fn () => \Illuminate\Support\Facades\DB::table('system_configs')->where('key', 'security.session_secure')->value('value');

        // A development copy on plain http keeps its cookies as they are.
        config(['app.url' => 'http://localhost']);
        $migration->up();
        $this->assertSame('0', $stored());

        config(['app.url' => 'https://noychoy.com']);
        $migration->up();
        $this->assertSame('1', $stored());

        // And the stored value is what the running site then uses.
        app(\App\Services\SystemConfig\SystemConfigRepository::class)->flush();
        app(\App\Services\SystemConfig\ConfigApplier::class)->apply();
        $this->assertTrue(config('session.secure'));
    }
}
