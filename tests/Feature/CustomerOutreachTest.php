<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Customer;
use App\Models\OutreachMessage;
use App\Models\OutreachTemplate;
use App\Models\Product;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Promotional WhatsApp / SMS from the customer list (owner, 2026-12-12):
 * templates, attachable product / collection links, and a log of who was
 * messaged when.
 */
class CustomerOutreachTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'a@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    protected function customer(array $attrs = []): Customer
    {
        static $n = 0;
        $n++;

        return Customer::create($attrs + ['name' => 'Nusrat Jahan', 'phone' => '0171100000'.$n]);
    }

    public function test_starter_templates_exist_and_can_be_managed(): void
    {
        // Two starters, plus the Bangla wallet offer (2026-12-13).
        $this->assertSame(3, OutreachTemplate::count());

        $this->actingAs($this->admin())
            ->get(route('admin.customers.outreach.templates'))
            ->assertOk()->assertSee('New arrivals')->assertSee('{first_name}');

        $this->post(route('admin.customers.outreach.templates.store'), ['name' => 'Eid', 'body' => 'Hi {first_name} {link}'])
            ->assertRedirect();
        $t = OutreachTemplate::where('name', 'Eid')->firstOrFail();
        $this->assertSame(4, $t->position);

        $this->put(route('admin.customers.outreach.templates.update', $t), ['name' => 'Eid 2', 'body' => "Changed\r\n\r\n{link}"])->assertRedirect();
        $this->assertSame("Changed\n\n{link}", $t->fresh()->body);

        $this->delete(route('admin.customers.outreach.templates.destroy', $t))->assertRedirect();
        $this->assertNull($t->fresh());
    }

    public function test_existing_templates_got_the_wallet_line_in_their_language_once(): void
    {
        [$en, $bn] = OutreachTemplate::ordered()->take(2)->pluck('body')->all();
        // The wallet line opens each template, in its language, once.
        $this->assertStringStartsWith("{wallet}\n\nHi {first_name}!", $en);
        $this->assertStringStartsWith("{wallet_bn}\n\nআসসালামু আলাইকুম", $bn);
        $this->assertSame(1, substr_count($en, '{wallet'));
        $this->assertSame(1, substr_count($bn, '{wallet'));
        $this->assertStringContainsString("{link}\n\nReply here", $en);

        // Running them again changes nothing.
        (require database_path('migrations/2026_12_13_110000_add_wallet_line_to_outreach_templates.php'))->up();
        (require database_path('migrations/2026_12_13_140000_move_wallet_line_to_top_of_outreach_templates.php'))->up();
        $this->assertSame([$en, $bn], OutreachTemplate::ordered()->take(2)->pluck('body')->all());
    }

    public function test_product_search_returns_storefront_links(): void
    {
        Product::create(['name' => 'Pearl Drop Earrings', 'slug' => 'pearl-drop', 'status' => 'published', 'price' => 900]);
        Product::create(['name' => 'Pearl Draft', 'slug' => 'pearl-draft', 'status' => 'draft', 'price' => 900]);

        $res = $this->actingAs($this->admin())
            ->getJson(route('admin.customers.outreach.links', ['q' => 'pearl']))
            ->assertOk()->json('results');

        $this->assertCount(1, $res);
        $this->assertSame(route('product.show', 'pearl-drop'), $res[0]['url']);
        $this->assertSame('product', $res[0]['type']);
    }

    public function test_whatsapp_open_is_logged_and_shown_on_the_list(): void
    {
        $c = $this->customer();
        $tpl = OutreachTemplate::first();

        $this->actingAs($this->admin())
            ->postJson(route('admin.customers.outreach.whatsapp', $c), [
                'body' => 'Hi Nusrat https://example.test/collection/eid',
                'template_id' => $tpl->id,
                'links' => [['type' => 'collection', 'id' => 4, 'label' => 'Eid', 'url' => 'https://example.test/collection/eid']],
            ])
            ->assertOk()->assertJson(['ok' => true]);

        $m = OutreachMessage::sole();
        $this->assertSame('whatsapp', $m->channel);
        $this->assertSame('opened', $m->status);
        $this->assertSame($tpl->id, $m->outreach_template_id);
        $this->assertSame('Eid', $m->links[0]['label']);

        $this->get(route('admin.customers.index'))->assertOk()->assertSee('WhatsApp · ');
        $this->get(route('admin.customers.show', $c))->assertOk()->assertSee('Hi Nusrat');
    }

    public function test_sms_goes_through_the_gateway_and_failures_are_logged(): void
    {
        $c = $this->customer();
        $sms = $this->mock(SmsService::class);
        $sms->shouldReceive('send')->once()->with($c->phone, 'Sale today')->andReturn(false);

        $this->actingAs($this->admin())
            ->postJson(route('admin.customers.outreach.sms', $c), ['body' => 'Sale today'])
            ->assertStatus(422)->assertJson(['ok' => false]);

        $this->assertSame('failed', OutreachMessage::sole()->status);
    }

    public function test_not_messaged_filter_hides_recent_sends_but_not_failures(): void
    {
        $messaged = $this->customer(['name' => 'Messaged Mina']);
        $failed = $this->customer(['name' => 'Failed Farah']);
        $old = $this->customer(['name' => 'Long Ago Lima']);
        $fresh = $this->customer(['name' => 'Never Nadia']);

        $messaged->outreachMessages()->create(['channel' => 'whatsapp', 'phone' => $messaged->phone, 'body' => 'x', 'status' => 'opened']);
        $failed->outreachMessages()->create(['channel' => 'sms', 'phone' => $failed->phone, 'body' => 'x', 'status' => 'failed']);
        $m = $old->outreachMessages()->create(['channel' => 'whatsapp', 'phone' => $old->phone, 'body' => 'x', 'status' => 'opened']);
        $m->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->actingAs($this->admin())
            ->get(route('admin.customers.index', ['unmessaged' => 1]))
            ->assertOk()
            ->assertDontSee('Messaged Mina')
            ->assertSee('Failed Farah')
            ->assertSee('Long Ago Lima')
            ->assertSee('Never Nadia');
    }

    public function test_send_queue_gets_every_row_and_knows_who_was_messaged_this_week(): void
    {
        $recent = $this->customer(['name' => 'Recent Rumana']);
        $old = $this->customer(['name' => 'Old Osman']);
        $failed = $this->customer(['name' => 'Failed Fahim']);
        $recent->outreachMessages()->create(['channel' => 'whatsapp', 'phone' => $recent->phone, 'body' => 'x', 'status' => 'opened']);
        $failed->outreachMessages()->create(['channel' => 'sms', 'phone' => $failed->phone, 'body' => 'x', 'status' => 'failed']);
        $m = $old->outreachMessages()->create(['channel' => 'whatsapp', 'phone' => $old->phone, 'body' => 'x', 'status' => 'opened']);
        $m->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->actingAs($this->admin())
            ->get(route('admin.customers.index'))
            ->assertOk()->assertSee('Message one by one')->assertSee('outreach-queue');

        $detail = fn (Customer $c) => \App\Http\Controllers\Admin\OutreachController::customerDetail($c->fresh('lastOutreach'));
        $this->assertTrue($detail($recent)['recent']);
        $this->assertFalse($detail($old)['recent']);
        $this->assertFalse($detail($failed)['recent']);
        $this->assertSame('88'.$recent->phone, $detail($recent)['wa']);
    }

    public function test_wallet_credit_shows_on_the_row_and_fills_the_wallet_placeholders(): void
    {
        $rich = $this->customer(['name' => 'Rich Rina']);
        $none = $this->customer(['name' => 'None Nila']);
        app(\App\Services\WalletService::class)->adjust($rich->phone, 500, null, null, 2000);

        $this->actingAs($this->admin())
            ->get(route('admin.customers.index'))
            ->assertOk()->assertSee('Wallet ৳500')->assertSee('Add wallet credit');

        $detail = \App\Http\Controllers\Admin\OutreachController::customerDetail($rich->fresh());
        $this->assertSame('৳500', $detail['walletBalance']);
        $this->assertStringContainsString('comes off automatically', $detail['wallet']);
        $this->assertStringContainsString('৳2,000 or more', $detail['wallet']);

        // The Bangla line is the owner's short wording.
        $this->assertStringStartsWith('🎁 আপনি', $detail['walletBn']);
        $this->assertStringContainsString('ওয়ালেটে ৳500 পেয়েছেন। মেয়াদ ৩০ দিন।', $detail['walletBn']);
        $this->assertStringContainsString('নিজে থেকেই কেটে যাবে (৳2,000 বা তার বেশি অর্ডারে)।', $detail['walletBn']);

        $empty = \App\Http\Controllers\Admin\OutreachController::customerDetail($none->fresh());
        $this->assertSame('', $empty['wallet']);
        $this->assertSame('', $empty['walletBalance']);
    }

    public function test_a_bangla_wallet_offer_template_is_ready_to_use(): void
    {
        $t = OutreachTemplate::where('name', 'ওয়ালেট অফার (বাংলা)')->sole();
        $this->assertSame("{wallet_bn}\n\nএখনই আমাদের প্রোডাক্ট এক্সপ্লোর করুন 👇\n\n{link}", $t->body);
        $this->assertSame($t->id, OutreachTemplate::ordered()->last()->id);

        // Added once only.
        (require database_path('migrations/2026_12_13_150000_add_bangla_wallet_offer_outreach_template.php'))->up();
        $this->assertSame(1, OutreachTemplate::where('name', 'ওয়ালেট অফার (বাংলা)')->count());
    }

    public function test_composer_carries_active_collections_and_needs_a_phone(): void
    {
        Collection::create(['name' => 'Eid Edit', 'slug' => 'eid-edit', 'is_active' => true, 'type' => 'manual']);
        Collection::create(['name' => 'Hidden Old', 'slug' => 'hidden-old', 'is_active' => false, 'type' => 'manual']);
        $this->customer();

        $this->actingAs($this->admin())
            ->get(route('admin.customers.index'))
            ->assertOk()->assertSee('Eid Edit')->assertSee('outreachComposer');

        // The admin's own search index lists every collection, so check the composer's data itself.
        $labels = collect(\App\Http\Controllers\Admin\OutreachController::composerData()['collections'])->pluck('label')->all();
        $this->assertSame(['Eid Edit'], $labels);

        $nophone = Customer::create(['name' => 'No Phone']);
        $this->postJson(route('admin.customers.outreach.whatsapp', $nophone), ['body' => 'x'])->assertStatus(422);
        $this->assertSame(0, OutreachMessage::count());
    }
}
