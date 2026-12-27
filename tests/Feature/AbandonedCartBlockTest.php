<?php

namespace Tests\Feature;

use App\Console\Commands\RunAbandonedCartSms;
use App\Jobs\SendAbandonedCartSms;
use App\Models\AbandonedCart;
use App\Models\BlockedPhone;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Blocking a number from the abandoned-carts desk (owner, 2026-11-29): the
 * same list as Customers → Blocked numbers, and a blocked lead is never texted.
 */
class AbandonedCartBlockTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'a@b.test'], ['name' => 'Admin', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    protected function lead(string $phone = '01712345678', array $extra = []): AbandonedCart
    {
        return AbandonedCart::create(array_merge([
            'session_id' => 'sess-'.uniqid(), 'phone' => $phone, 'name' => 'Shopper',
            'items' => [['product_id' => null, 'variant_id' => null, 'name' => 'Ring', 'qty' => 1, 'price' => 1500]],
            'subtotal' => 1500, 'item_count' => 1, 'last_step' => 'checkout',
        ], $extra));
    }

    protected function enableSms(): void
    {
        Setting::put('integrations', [
            'sms_enabled' => true, 'sms_base_url' => 'https://sms.test',
            'sms_api_key' => 'key', 'sms_secret_key' => 'secret', 'sms_caller_id' => 'NoyChoy',
        ]);
    }

    public function test_the_list_offers_a_block_button_and_marks_blocked_numbers(): void
    {
        $this->lead('01712345678');
        $this->lead('01812345678');
        BlockedPhone::block('01812345678', 'Fake orders');

        $this->actingAs($this->admin())->get(route('admin.abandoned.index', ['filter' => 'all']))
            ->assertOk()
            ->assertSee('Block 01712345678', false)
            ->assertDontSee('Block 01812345678', false)
            ->assertSee('Blocked</span>', false)
            ->assertSee('Block numbers');
    }

    public function test_bulk_block_adds_every_selected_number_once(): void
    {
        $a = $this->lead('01712345678');
        $b = $this->lead('+8801712345678');   // the same person, typed differently
        $c = $this->lead('01912345678');

        $this->actingAs($this->admin())->post(route('admin.abandoned.bulk'), [
            'bulk_action' => 'block', 'ids' => [$a->id, $b->id, $c->id],
        ])->assertRedirect()->assertSessionHas('success', '2 numbers blocked.');

        $this->assertTrue(BlockedPhone::blocks('01712345678'));
        $this->assertTrue(BlockedPhone::blocks('01912345678'));
        $this->assertSame(2, BlockedPhone::count());
        $this->assertSame('Abandoned cart', BlockedPhone::first()->reason);
        // The leads stay, so the owner still sees what was left.
        $this->assertSame(3, AbandonedCart::count());
    }

    public function test_the_lead_page_blocks_and_unblocks(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->admin())->get(route('admin.abandoned.show', $lead))
            ->assertOk()->assertSee('Block this number');

        BlockedPhone::block('01712345678', 'Abandoned cart');

        $this->get(route('admin.abandoned.show', $lead))
            ->assertOk()->assertSee('This number is blocked from ordering')->assertSee('Unblock');
    }

    public function test_a_blocked_lead_is_never_texted(): void
    {
        $this->enableSms();
        Queue::fake();
        $lead = $this->lead();
        BlockedPhone::block('01712345678');

        // By hand…
        $this->actingAs($this->admin())->post(route('admin.abandoned.sms', $lead))
            ->assertSessionHas('warning');
        // …in bulk…
        $this->post(route('admin.abandoned.bulk'), ['bulk_action' => 'sms', 'ids' => [$lead->id]]);
        Queue::assertNothingPushed();

        // …or by the half-hourly run.
        $lead->forceFill(['updated_at' => now()->subHours(3)])->saveQuietly();
        $this->assertSame(0, RunAbandonedCartSms::dueQuery(60, 48)->count());
    }

    public function test_a_job_queued_before_the_block_does_not_send(): void
    {
        $this->enableSms();
        $lead = $this->lead();
        BlockedPhone::block('01712345678');

        $sms = $this->mock(\App\Services\SmsService::class);
        $sms->shouldNotReceive('sendTemplate');

        (new SendAbandonedCartSms($lead))->handle($sms);
        $this->assertTrue(true);
    }
}
