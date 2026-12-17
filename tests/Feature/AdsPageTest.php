<?php

namespace Tests\Feature;

use App\Models\AdAction;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AdsAnalyst;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin → Ads (2026-12-18): Meta's campaigns joined to real orders,
 * suggestions, the AI read, and the on/off + budget controls.
 */
class AdsPageTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    /** @var array<int, Request> Every request sent to Meta / OpenAI. */
    protected array $sent = [];

    /** What Meta answers for an object read, by id. */
    protected array $objects = [];

    protected bool $metaDown = false;

    protected bool $postFails = false;

    protected int $openAiBusy = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));
        Setting::flushMemo();
        app(MetaSettings::class)->setToken('test-token');
        Setting::put(MetaAdSpendSync::OURS_KEY, ['act_111']);

        $this->objects = [
            '401' => ['account_id' => '111', 'name' => 'Winner reel', 'status' => 'ACTIVE'],
            '402' => ['account_id' => '111', 'name' => 'Burner photo', 'status' => 'ACTIVE'],
            '301' => ['account_id' => '111', 'name' => 'Set A', 'daily_budget' => '150000'],
            '201' => ['account_id' => '111', 'name' => 'Sales', 'status' => 'ACTIVE'],
            '999' => ['account_id' => '555', 'name' => 'Another shop\'s ad', 'status' => 'ACTIVE'],
        ];
        Http::fake(fn (Request $r) => $this->answer($r));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function answer(Request $r)
    {
        $this->sent[] = $r;
        $url = $r->url();

        if (str_contains($url, 'api.openai.com') && $this->openAiBusy-- > 0) {
            return Http::response(['error' => ['code' => 'server_is_overloaded']], 503);
        }
        if (str_contains($url, 'api.openai.com') && $r['model'] === 'gpt-retired') {
            return Http::response(['error' => ['code' => 'model_not_found', 'message' => 'The model does not exist']], 404);
        }
        if (str_contains($url, 'api.openai.com')) {
            return Http::response(['choices' => [['message' => ['content' => json_encode([
                'summary' => 'The Winner reel carries the account. The Burner photo has spent ৳3,000 without an order.',
                'actions' => [
                    ['title' => 'Pause the Burner photo', 'why' => '৳3,000, no orders.', 'priority' => 'high', 'kind' => 'pause', 'target_type' => 'ad', 'target_id' => '402'],
                    ['title' => 'Raise Set A to ৳1,900', 'why' => 'Cheap orders.', 'priority' => 'medium', 'kind' => 'budget', 'target_type' => 'adset', 'target_id' => '301', 'daily_budget' => 1900],
                    ['title' => 'Pause an ad that is not here', 'why' => 'Made up.', 'priority' => 'low', 'kind' => 'pause', 'target_type' => 'ad', 'target_id' => '777'],
                ],
            ])]]]]);
        }
        if ($this->metaDown) {
            return Http::response(['error' => ['message' => 'Service temporarily unavailable', 'code' => 2]], 500);
        }
        if ($r->method() === 'POST') {
            return $this->postFails
                ? Http::response(['error' => ['message' => 'Ad account has an unsettled balance', 'code' => 100]], 400)
                : Http::response(['success' => true]);
        }
        if (str_contains($url, 'act_111/campaigns')) {
            return Http::response(['data' => [
                ['id' => '201', 'name' => 'Sales', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'objective' => 'OUTCOME_SALES'],
                ['id' => '202', 'name' => 'Old retarget', 'status' => 'PAUSED', 'effective_status' => 'PAUSED', 'daily_budget' => '50000'],
            ]]);
        }
        if (str_contains($url, 'act_111/adsets')) {
            return Http::response(['data' => [
                ['id' => '301', 'name' => 'Set A', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '150000'],
            ]]);
        }
        if (str_contains($url, 'act_111/ads')) {
            return Http::response(['data' => [
                ['id' => '401', 'name' => 'Winner reel', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
                ['id' => '402', 'name' => 'Burner photo', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
            ]]);
        }
        if (str_contains($url, 'act_111/insights') && str_contains($url, 'breakdowns')) {
            return Http::response(['data' => str_contains($url, 'age')
                ? [['age' => '25-34', 'gender' => 'female', 'spend' => '4000', 'impressions' => '12000', 'inline_link_clicks' => '150', 'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '6']]]]
                : [['publisher_platform' => 'facebook', 'platform_position' => 'feed', 'spend' => '5000', 'impressions' => '18000', 'inline_link_clicks' => '190', 'actions' => []]]]);
        }
        if (str_contains($url, 'act_111/insights')) {
            return Http::response(['data' => [
                ['ad_id' => '401', 'spend' => '2000', 'impressions' => '10000', 'reach' => '6000', 'frequency' => '1.6', 'inline_link_clicks' => '150', 'inline_link_click_ctr' => '1.5', 'cpm' => '200', 'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '9']]],
                ['ad_id' => '402', 'spend' => '3000', 'impressions' => '8000', 'reach' => '2400', 'frequency' => '3.3', 'inline_link_clicks' => '40', 'inline_link_click_ctr' => '0.5', 'cpm' => '375', 'actions' => []],
            ]]);
        }
        if (preg_match('#/act_111\?#', $url)) {
            return Http::response(['name' => 'Noychoy.com', 'currency' => 'BDT', 'account_status' => 1, 'balance' => '673507', 'amount_spent' => '54393940', 'spend_cap' => '0']);
        }
        if (preg_match('#/(\d+)\?#', $url, $m) && isset($this->objects[$m[1]])) {
            return Http::response($this->objects[$m[1]]);
        }

        return Http::response(['error' => ['message' => 'Unknown path '.$url]], 404);
    }

    protected function admin(string $role = 'admin'): User
    {
        return User::create(['name' => 'Owner', 'email' => $role.'@ads.test', 'password' => bcrypt('x'), 'role' => $role]);
    }

    /** Six orders through the Winner reel: five delivered at ৳700 profit each. */
    protected function winnerOrders(): void
    {
        foreach (['delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'processing'] as $i => $status) {
            $n = 80000 + (++$this->seq);
            $order = Order::create([
                'order_number' => (string) $n, 'customer_name' => 'Buyer', 'customer_phone' => '0171'.str_pad((string) $n, 7, '0', STR_PAD_LEFT),
                'shipping_address' => 'House 4', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
                'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web', 'source_content' => '401',
            ]);
            $order->items()->create(['name' => 'Ring', 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000, 'cost_price' => 300]);
            $order->forceFill(['created_at' => now()->subDays($i % 3)])->save();
        }
    }

    protected function posts(): array
    {
        return array_values(array_filter($this->sent, fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), 'graph.facebook.com')));
    }

    public function test_the_page_joins_meta_to_real_orders_and_suggests_what_to_do(): void
    {
        $this->winnerOrders();

        $res = $this->actingAs($this->admin())->get('/admin/ads')->assertOk();
        $html = $res->getContent();

        $report = $res->viewData('report');
        $this->assertSame('act_111', $report['account_id']);
        $winner = collect($report['campaigns'][0]['adsets'][0]['ads'])->firstWhere('name', 'Winner reel');
        $this->assertSame(6, $winner['orders']);
        $this->assertSame(5, $winner['delivered']);
        // 2,000 of spend + 15% VAT over 6 orders.
        $this->assertEquals(383, $winner['cost_per_order']);
        $this->assertSame(2000.0, $winner['meta_spend']);
        $this->assertSame(700.0, (float) $report['economics']['breakeven_cpo']);

        $titles = collect($report['suggestions'])->pluck('title')->all();
        $this->assertSame('Pause “Burner photo”', $titles[0], 'the money-burner comes first');
        $budget = collect($report['suggestions'])->firstWhere('action.kind', 'budget');
        $this->assertSame(['adset', '301', 1800.0], [$budget['action']['type'], $budget['action']['id'], $budget['action']['amount']]);

        // The quiet paused campaign is tucked away, and the breakdowns show.
        $this->assertSame('Old retarget', $report['quiet'][0]['name']);
        $this->assertStringContainsString('Female 25-34', $html);
        $this->assertStringContainsString('6,735', $html, 'what is owed to Meta');
        // Nothing is changed by looking.
        $this->assertSame([], $this->posts());
    }

    public function test_only_admins_may_open_it(): void
    {
        $manager = $this->admin('manager');
        $this->actingAs($manager)->get('/admin/ads')->assertForbidden();
        $this->actingAs($manager)->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED'])->assertForbidden();
    }

    public function test_pausing_an_ad_sends_it_to_meta_and_logs_who_did_it(): void
    {
        $this->objects['40100'] = ['account_id' => '111', 'name' => 'Winner reel', 'status' => 'ACTIVE'];
        $owner = $this->admin();

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED', 'source' => 'suggestion'])
            ->assertRedirect('/admin/ads')->assertSessionHas('success');

        $post = $this->posts()[0];
        $this->assertStringEndsWith('/40100', $post->url());
        $this->assertSame('PAUSED', $post['status']);

        $log = AdAction::sole();
        $this->assertTrue($log->ok);
        $this->assertSame(['ad', 'pause', 'ACTIVE', 'PAUSED', 'suggestion', $owner->id], [$log->object_type, $log->action, $log->before, $log->after, $log->source, $log->user_id]);
    }

    public function test_something_in_another_businesss_account_is_never_touched(): void
    {
        $this->objects['99900'] = ['account_id' => '555', 'name' => 'Another shop\'s ad', 'status' => 'ACTIVE'];

        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '99900', 'status' => 'PAUSED'])
            ->assertSessionHas('error', 'That isn\'t in this store\'s ad account.');

        $this->assertSame([], $this->posts());
        $this->assertSame(0, AdAction::count());
    }

    public function test_a_budget_is_sent_in_poisha_and_a_reckless_jump_is_refused(): void
    {
        $this->objects['30100'] = ['account_id' => '111', 'name' => 'Set A', 'daily_budget' => '150000'];
        $owner = $this->admin();

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30100', 'amount' => 6000])
            ->assertSessionHas('error');
        $this->assertSame([], $this->posts());

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30100', 'amount' => 1800])
            ->assertSessionHas('success');
        $this->assertSame('180000', $this->posts()[0]['daily_budget']);
        $this->assertSame(['1500', '1800'], [AdAction::sole()->before, AdAction::sole()->after]);
        $this->assertSame('Daily budget ৳1,500 → ৳1,800', AdAction::sole()->describe());
    }

    public function test_a_budget_held_by_the_campaign_is_explained_not_sent(): void
    {
        $this->objects['30200'] = ['account_id' => '111', 'name' => 'CBO set'];

        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30200', 'amount' => 1000])
            ->assertSessionHas('error', 'This one has no daily budget of its own: its campaign holds the budget.');
        $this->assertSame([], $this->posts());
    }

    public function test_metas_refusal_is_shown_and_logged(): void
    {
        $this->objects['40100'] = ['account_id' => '111', 'name' => 'Winner reel', 'status' => 'ACTIVE'];
        $this->postFails = true;

        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED'])
            ->assertSessionHas('error');

        $this->assertFalse(AdAction::sole()->ok);
        $this->assertStringContainsString('unsettled balance', AdAction::sole()->error);
    }

    public function test_the_ai_read_gets_numbers_not_customers_and_buttons_only_for_real_ads(): void
    {
        config(['services.openai.key' => 'sk-test']);
        $this->winnerOrders();

        $this->actingAs($this->admin())->post('/admin/ads/ai?period=7d', ['question' => 'What should I pause?'])
            ->assertRedirect()->assertSessionHas('success');

        $call = collect($this->sent)->first(fn (Request $r) => str_contains($r->url(), 'openai'));
        $body = json_encode($call->data());
        $this->assertStringContainsString('Burner photo', $body);
        $this->assertStringContainsString('What should I pause?', $body);
        $this->assertStringNotContainsString('0171', $body, 'no customer phone leaves the shop');
        $this->assertStringNotContainsString('Buyer', $body);

        $ai = AdsAnalyst::last();
        $this->assertSame(['status', 'budget', null], array_map(fn ($a) => $a['action']['kind'] ?? null, $ai['actions']));
        $this->assertEquals(1900, $ai['actions'][1]['action']['amount']);
        // The model changed nothing by itself.
        $this->assertSame([], $this->posts());

        $html = $this->get('/admin/ads')->assertOk()->getContent();
        $this->assertStringContainsString('The Winner reel carries the account.', $html);
        $this->assertStringContainsString('Pause the Burner photo', $html);
    }

    public function test_an_overloaded_openai_is_tried_once_more(): void
    {
        config(['services.openai.key' => 'sk-test']);
        $this->openAiBusy = 1;

        $this->actingAs($this->admin())->post('/admin/ads/ai?period=7d')->assertSessionHas('success');
    }

    public function test_a_retired_model_falls_through_to_the_next(): void
    {
        config(['services.openai.key' => 'sk-test', 'services.openai.ads_model' => 'gpt-retired']);

        $this->actingAs($this->admin())->post('/admin/ads/ai?period=7d')->assertSessionHas('success');

        $models = collect($this->sent)->filter(fn (Request $r) => str_contains($r->url(), 'openai'))->map(fn (Request $r) => $r['model'])->values()->all();
        $this->assertSame(['gpt-retired', 'gpt-5.4-mini'], $models);
        $this->assertSame('gpt-5.4-mini', AdsAnalyst::last()['model']);
    }

    public function test_the_page_still_shows_from_the_sync_when_meta_is_down(): void
    {
        $this->winnerOrders();
        $this->metaDown = true;

        $html = $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->getContent();

        $this->assertStringContainsString('couldn\'t be read just now', $html);
        $this->assertStringContainsString('Orders from ads', $html);
    }

    public function test_the_account_survives_a_cache_clear_like_a_deploys(): void
    {
        Cache::flush();
        Setting::flushMemo();

        $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->assertDontSee('No ad account yet');
    }

    public function test_no_account_yet_says_how_one_is_found(): void
    {
        Setting::put(MetaAdSpendSync::OURS_KEY, []);

        $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->assertSee('No ad account yet');
        $this->assertSame([], $this->sent);
    }
}
