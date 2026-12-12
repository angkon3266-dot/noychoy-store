<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Jobs\SendWhatsAppOrderUpdate;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * WhatsApp Cloud API (Dec 2026): order messages from the shop's WhatsApp
 * Business number, Meta's delivery receipts and customers' replies.
 */
class WhatsAppCloudApiTest extends TestCase
{
    use RefreshDatabase;

    protected function connect(array $extra = []): void
    {
        Setting::put('whatsapp', array_merge([
            'enabled' => true,
            'phone_number_id' => '111222333444555',
            'waba_id' => '999888777666555',
            'access_token' => 'EAAG-test-token',
            'verify_token' => 'verify-me',
            'app_secret' => 'shh-secret',
            'send_order_received' => true,
            'send_order_shipped' => true,
        ], $extra));
        Setting::flushMemo();
    }

    protected function order(array $attrs = []): Order
    {
        return Order::create(array_merge([
            'order_number' => '50001', 'customer_name' => 'Farida Bari', 'customer_phone' => '01712345678',
            'shipping_address' => 'Lalmatia', 'subtotal' => 1850, 'shipping_cost' => 70, 'discount' => 0,
            'total' => 1920, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'pending', 'source' => 'web',
        ], $attrs));
    }

    protected function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'wa-api@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    /** Meta accepts every send; $approved are the template names it reports as approved. */
    protected function fakeAccepted(string $wamid = 'wamid.ABC123', array $approved = ['noychoy_order_received_v2', 'noychoy_order_shipped_v2']): void
    {
        Http::fake([
            'graph.facebook.com/*/message_templates*' => Http::response(['data' => array_map(
                fn ($n) => ['name' => $n, 'status' => 'APPROVED'], $approved,
            )]),
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '8801712345678', 'wa_id' => '8801712345678']],
                'messages' => [['id' => $wamid, 'message_status' => 'accepted']],
            ]),
        ]);
    }

    /** The one /messages POST the test made. */
    protected function sentMessage(): HttpRequest
    {
        $sent = Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/messages'));
        $this->assertCount(1, $sent);

        return $sent->first()[0];
    }

    protected function postWebhook(array $payload, ?string $secret = 'shh-secret')
    {
        $body = json_encode($payload);
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $headers['HTTP_X_HUB_SIGNATURE_256'] = 'sha256='.hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], $headers, $body);
    }

    protected function statusPayload(string $wamid, string $status, array $extra = []): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '999', 'changes' => [[
            'field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'statuses' => [array_merge([
                'id' => $wamid, 'status' => $status, 'timestamp' => '1765500000', 'recipient_id' => '8801712345678',
            ], $extra)]],
        ]]]]];
    }

    public function test_order_received_goes_out_as_the_approved_template_with_the_order_filled_in(): void
    {
        $this->connect();
        $this->fakeAccepted();

        $row = app(WhatsAppService::class)->sendOrderTemplate('order_received', $this->order());

        $this->assertSame('accepted', $row->status);
        $this->assertSame('wamid.ABC123', $row->wamid);
        $this->assertSame('8801712345678', $row->phone);
        $this->assertStringContainsString('Hi Farida, thank you for your', $row->body);
        $this->assertStringContainsString('order 50001', $row->body);

        $r = $this->sentMessage();
        $t = $r['template'];
        $this->assertStringEndsWith('/111222333444555/messages', $r->url());
        $this->assertTrue($r->hasHeader('Authorization', 'Bearer EAAG-test-token'));
        $this->assertSame('8801712345678', $r['to']);
        $this->assertSame('noychoy_order_received_v2', $t['name']);
        $this->assertSame('en', $t['language']['code']);
        $this->assertSame(['Farida', '50001', '0', '1,920'], array_column($t['components'][0]['parameters'], 'text'));

        // The Track order button carries this order's signed link.
        $button = $t['components'][1];
        $this->assertSame(['button', 'url', '0'], [$button['type'], $button['sub_type'], $button['index']]);
        $this->assertSame(WhatsAppService::trackRef('50001'), $button['parameters'][0]['text']);
    }

    public function test_until_the_new_version_is_approved_the_earlier_one_goes_out_without_the_button(): void
    {
        $this->connect();
        $this->fakeAccepted(approved: ['noychoy_order_received']);

        app(WhatsAppService::class)->sendOrderTemplate('order_received', $this->order());

        $t = $this->sentMessage()['template'];
        $this->assertSame('noychoy_order_received', $t['name']);
        $this->assertCount(1, $t['components']); // body only
        $this->assertStringNotContainsString('Track order', WhatsAppMessage::sole()->body);
    }

    public function test_the_track_order_link_opens_that_order_and_cannot_be_guessed(): void
    {
        $order = $this->order();
        $ref = WhatsAppService::trackRef('50001');

        $this->get('/t/'.$ref)->assertRedirect(route('track', ['order_number' => '50001', 'phone' => $order->customer_phone]));

        $this->get('/t/50001-0000000000000000')->assertRedirect(route('track'));
        $this->get('/t/50002-'.substr($ref, -16))->assertRedirect(route('track'));
    }

    public function test_an_order_is_messaged_once_per_kind_but_a_failure_can_be_retried(): void
    {
        $this->connect();
        $order = $this->order();

        Http::fake([
            'graph.facebook.com/*/message_templates*' => Http::response(['data' => []]),
            'graph.facebook.com/*/messages' => Http::sequence()
                ->push(['error' => ['message' => 'Template name does not exist in the translation', 'code' => 132001]], 404)
                ->push(['messages' => [['id' => 'wamid.RETRY', 'message_status' => 'accepted']]]),
        ]);
        $failed = app(WhatsAppService::class)->sendOrderTemplate('order_received', $order);
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('not approved yet', $failed->error);

        $this->assertSame('accepted', app(WhatsAppService::class)->sendOrderTemplate('order_received', $order)->status);
        $this->assertNull(app(WhatsAppService::class)->sendOrderTemplate('order_received', $order));

        $this->assertSame(1, WhatsAppMessage::where('status', 'accepted')->count());
    }

    public function test_nothing_is_sent_while_switched_off(): void
    {
        $this->connect(['enabled' => false]);
        $this->assertFalse(app(WhatsAppService::class)->wants('order_received'));

        $this->connect(['send_order_received' => false]);
        $this->assertFalse(app(WhatsAppService::class)->wants('order_received'));
        $this->assertTrue(app(WhatsAppService::class)->wants('order_shipped'));
    }

    public function test_marking_an_order_shipped_queues_the_whatsapp_message_only_when_switched_on(): void
    {
        Queue::fake();
        $order = $this->order(['status' => 'booked']);

        $this->connect(['send_order_shipped' => false]);
        app(TransitionOrderStatus::class)->handle($order, 'shipped');
        Queue::assertNotPushed(SendWhatsAppOrderUpdate::class);

        $this->connect();
        app(TransitionOrderStatus::class)->handle($order->fresh(), 'booked');
        app(TransitionOrderStatus::class)->handle($order->fresh(), 'shipped');
        Queue::assertPushed(SendWhatsAppOrderUpdate::class, fn ($job) => $job->key === 'order_shipped' && $job->order->is($order));
    }

    public function test_webhook_handshake_needs_the_verify_token(): void
    {
        $this->connect();

        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')
            ->assertOk()->assertSee('12345');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')
            ->assertForbidden();
    }

    public function test_webhook_moves_status_forward_only_and_records_failures_and_pricing(): void
    {
        $this->connect();
        $row = WhatsAppMessage::create([
            'direction' => 'out', 'phone' => '8801712345678', 'kind' => 'order_received',
            'wamid' => 'wamid.X', 'status' => 'accepted',
        ]);

        $this->postWebhook($this->statusPayload('wamid.X', 'delivered', [
            'pricing' => ['billable' => true, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular'],
        ]))->assertOk();
        $this->postWebhook($this->statusPayload('wamid.X', 'read'))->assertOk();
        $this->postWebhook($this->statusPayload('wamid.X', 'sent'))->assertOk(); // late, out of order

        $row->refresh();
        $this->assertSame('read', $row->status);
        $this->assertSame('utility', $row->pricing_category);
        $this->assertTrue($row->billable);

        $other = WhatsAppMessage::create([
            'direction' => 'out', 'phone' => '8801812345678', 'kind' => 'order_shipped',
            'wamid' => 'wamid.Y', 'status' => 'accepted',
        ]);
        $this->postWebhook($this->statusPayload('wamid.Y', 'failed', ['errors' => [[
            'code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'Not on WhatsApp'],
        ]]]))->assertOk();

        $this->assertSame('failed', $other->fresh()->status);
        $this->assertSame('Message undeliverable — Not on WhatsApp (#131026)', $other->fresh()->error);
    }

    public function test_a_customer_reply_is_stored_once_linked_to_her_order_and_rings_the_bell(): void
    {
        $this->connect();
        $order = $this->order();

        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => '999', 'changes' => [[
            'field' => 'messages',
            'value' => [
                'messaging_product' => 'whatsapp',
                'contacts' => [['profile' => ['name' => 'Farida'], 'wa_id' => '8801712345678']],
                'messages' => [['from' => '8801712345678', 'id' => 'wamid.IN1', 'timestamp' => '1765500000',
                    'type' => 'text', 'text' => ['body' => 'Is my ring coming today?']]],
            ],
        ]]]]];

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk(); // Meta redelivers

        $reply = WhatsAppMessage::where('direction', 'in')->sole();
        $this->assertSame('Is my ring coming today?', $reply->body);
        $this->assertSame('Farida', $reply->contact_name);
        $this->assertSame($order->id, $reply->order_id);
        $this->assertNull($reply->read_at);

        $admin = $this->admin();
        $keys = app(\App\Services\AdminAlerts::class)->for($admin)->pluck('key');
        $this->assertContains('whatsapp.reply.'.$reply->id, $keys);

        // Opening the page reads it.
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => []])]);
        $this->actingAs($admin)->get(route('admin.system-config.whatsapp'))
            ->assertOk()->assertSee('Is my ring coming today?');
        $this->assertNotNull($reply->fresh()->read_at);
    }

    public function test_webhook_with_a_bad_signature_is_refused(): void
    {
        $this->connect();

        $this->postWebhook($this->statusPayload('wamid.X', 'read'), 'not-the-secret')->assertForbidden();
        $this->postWebhook($this->statusPayload('wamid.X', 'read'), null)->assertForbidden();
    }

    public function test_admin_saves_settings_and_a_blank_token_keeps_the_saved_one(): void
    {
        $this->connect();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [
            ['name' => 'noychoy_order_received_v2', 'status' => 'APPROVED'],
        ]])]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.system-config.whatsapp'))
            ->assertOk()->assertSee('APPROVED')->assertSee('verify-me')->assertDontSee('EAAG-test-token');

        $this->actingAs($admin)->from(route('admin.system-config.whatsapp'))
            ->post(route('admin.system-config.whatsapp.update'), [
                'enabled' => '1',
                'phone_number_id' => '111222333444555',
                'waba_id' => '999888777666555',
                'access_token' => '',
                'send_order_shipped' => '1',
            ])->assertSessionHasNoErrors();

        Setting::flushMemo();
        $s = Setting::get('whatsapp');
        $this->assertSame('EAAG-test-token', $s['access_token']);
        $this->assertFalse($s['send_order_received']);
        $this->assertTrue($s['send_order_shipped']);
        $this->assertSame('verify-me', $s['verify_token']);

        $this->actingAs($admin)->from(route('admin.system-config.whatsapp'))
            ->post(route('admin.system-config.whatsapp.update'), ['phone_number_id' => '+880 1712-345678'])
            ->assertSessionHasErrors('phone_number_id');
    }

    public function test_the_test_button_sends_the_first_approved_template_not_hello_world(): void
    {
        $this->connect();
        Http::fake([
            'graph.facebook.com/*/message_templates*' => Http::response(['data' => [
                ['name' => 'noychoy_order_received_v2', 'status' => 'PENDING'],
                ['name' => 'noychoy_order_shipped_v2', 'status' => 'APPROVED'],
            ]]),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.TEST']]]),
        ]);

        $this->actingAs($this->admin())->post(route('admin.system-config.whatsapp.test'), ['phone' => '01712345678'])
            ->assertSessionHas('success');

        $row = WhatsAppMessage::sole();
        $this->assertSame(['test', 'noychoy_order_shipped_v2', 'accepted'], [$row->kind, $row->template, $row->status]);
        $this->assertNull($row->order_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/messages')
            && array_column($r['template']['components'][0]['parameters'], 'text') === ['Rahima', 'NC-10245', 'SFR1234567890']);
        Http::assertNotSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'hello_world');
    }

    public function test_the_test_button_says_so_when_nothing_is_approved_yet(): void
    {
        $this->connect();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [
            ['name' => 'noychoy_order_received_v2', 'status' => 'PENDING'],
        ]])]);

        $this->actingAs($this->admin())->post(route('admin.system-config.whatsapp.test'), ['phone' => '01712345678'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'approved yet'));

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/messages'));
    }

    public function test_templates_are_submitted_to_the_business_account(): void
    {
        $this->connect();
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '123', 'status' => 'PENDING', 'category' => 'UTILITY'])]);

        $this->actingAs($this->admin())->post(route('admin.system-config.whatsapp.templates'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'noychoy_order_shipped_v2: submitted'));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/999888777666555/message_templates')
            && $r['name'] === 'noychoy_order_shipped_v2'
            && str_ends_with($r['components'][1]['buttons'][0]['url'], '/t/{{1}}')
            && $r['category'] === 'UTILITY'
            && ! str_contains($r['components'][0]['text'], '{store}')
            && count($r['components'][0]['example']['body_text'][0]) === 3);
    }
}
