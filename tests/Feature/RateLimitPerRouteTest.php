<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottlePerRoute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 3 Dec 2026: a shopper pressed Place order and got Inertia's modal around a
 * bare "429 Too Many Requests". Her own session-recording uploads, page-seen
 * ping, buy-now and lead captures had used up the per-visitor counter every
 * plain throttle:N,M shared, and Place order's limit was ten.
 */
class RateLimitPerRouteTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '0f8b6c1e-2a3d-4e5f-8a9b-0c1d2e3f4a5b';

    public function test_the_throttle_alias_counts_per_route(): void
    {
        app(\Illuminate\Contracts\Http\Kernel::class);   // puts the aliases on the router
        $this->assertSame(ThrottlePerRoute::class, app('router')->getMiddleware()['throttle']);
    }

    public function test_recording_uploads_do_not_use_up_place_order(): void
    {
        // A recording uploads a chunk every ~8 seconds. Each counts against its
        // own route's limit (600/min), whatever the controller answers.
        for ($seq = 0; $seq < 30; $seq++) {
            $this->call('POST', '/rec/'.self::UUID.'/'.$seq, [], [], [], ['CONTENT_TYPE' => 'application/json'], '[]');
        }

        $this->from(route('checkout'))
            ->post(route('checkout.store'), ['name' => '', 'phone' => '', 'address' => ''])
            ->assertStatus(302);   // back to the form with its errors, not a 429
    }

    public function test_a_shopper_retrying_place_order_is_never_refused(): void
    {
        // Owner, 4 Dec 2026: no limit a real shopper can reach. Sixty tries in
        // a minute is far past anyone tapping, and still goes through.
        for ($i = 0; $i < 60; $i++) {
            $this->from(route('checkout'))->withHeader('X-Inertia', 'true')
                ->post(route('checkout.store'), ['name' => '', 'phone' => '', 'address' => ''])
                ->assertSessionDoesntHaveErrors('throttle');
        }
    }

    public function test_a_refused_place_order_goes_back_to_the_checkout_with_a_message(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->from(route('checkout'))->withHeader('X-Inertia', 'true')
                ->post(route('checkout.store'), ['name' => '', 'phone' => '', 'address' => '']);
        }

        $this->from(route('checkout'))->withHeader('X-Inertia', 'true')
            ->post(route('checkout.store'), ['name' => '', 'phone' => '', 'address' => ''])
            ->assertRedirect(route('checkout'))
            ->assertSessionHasErrors('throttle');
    }

    public function test_a_script_still_gets_a_plain_429(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->post(route('checkout.store'), []);
        }

        $this->post(route('checkout.store'), [])->assertStatus(429);
    }
}
