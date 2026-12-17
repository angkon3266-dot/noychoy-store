<?php

namespace Tests\Feature\Mcp;

use App\Models\Order;
use App\Models\Setting;
use App\Services\Ai\AdsAnalyst;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * ads_report and post_ads_recommendations (2026-12-17): Claude reads the Ads
 * page's numbers and puts its advice on the page — and never touches Meta.
 */
class McpAdsToolsTest extends McpTestCase
{
    /** @var array<int, Request> */
    protected array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));
        Setting::flushMemo();
        app(MetaSettings::class)->setToken('test-token');
        Setting::put(MetaAdSpendSync::OURS_KEY, ['act_111']);

        Http::fake(function (Request $r) {
            $this->sent[] = $r;
            $url = $r->url();
            $data = match (true) {
                str_contains($url, 'act_111/campaigns') => [['id' => '201', 'name' => 'Sales', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE']],
                str_contains($url, 'act_111/adsets') => [['id' => '301', 'name' => 'Set A', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '150000']],
                str_contains($url, 'act_111/ads') => [
                    ['id' => '401', 'name' => 'Winner reel', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
                    ['id' => '402', 'name' => 'Burner photo', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
                ],
                str_contains($url, 'breakdowns') => [],
                str_contains($url, 'act_111/insights') => [
                    ['ad_id' => '401', 'spend' => '2000', 'impressions' => '10000', 'inline_link_clicks' => '150'],
                    ['ad_id' => '402', 'spend' => '3000', 'impressions' => '8000', 'inline_link_clicks' => '40'],
                ],
                default => null,
            };
            if ($data !== null) {
                return Http::response(['data' => $data]);
            }

            return Http::response(['name' => 'Noychoy.com', 'currency' => 'BDT', 'account_status' => 1, 'balance' => '0']);
        });

        foreach (range(1, 6) as $i) {
            $order = Order::create([
                'order_number' => (string) (90000 + $i), 'customer_name' => 'Buyer '.$i, 'customer_phone' => '0171000000'.$i,
                'shipping_address' => 'House 4', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
                'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $i < 6 ? 'delivered' : 'processing',
                'source' => 'web', 'source_content' => '401',
            ]);
            $order->items()->create(['name' => 'Ring', 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000, 'cost_price' => 300]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function metaWrites(): array
    {
        return array_filter($this->sent, fn (Request $r) => $r->method() !== 'GET');
    }

    public function test_ads_report_gives_claude_the_pages_numbers_with_ids(): void
    {
        $r = $this->ok('ads_report', ['period' => '7d']);

        $this->assertSame('Last 7 days', $r['period']);
        $this->assertEquals(700, $r['data']['economics']['breakeven_cpo']);
        $ads = collect($r['data']['campaigns'][0]['adsets'][0]['ads'])->keyBy('name');
        $this->assertSame('401', $ads['Winner reel']['id']);
        $this->assertSame(6, $ads['Winner reel']['orders']);
        $this->assertSame(1500.0, (float) $r['data']['campaigns'][0]['adsets'][0]['daily_budget']);
        $this->assertSame('Pause “Burner photo”', $r['rule_based_suggestions'][0]['title']);
        // Numbers, not customers.
        $this->assertStringNotContainsString('Buyer', json_encode($r));
        $this->assertStringNotContainsString('01710000001', json_encode($r));
        $this->assertSame([], $this->metaWrites());
    }

    public function test_claudes_recommendations_land_on_the_ads_page_with_buttons_only_for_real_ids(): void
    {
        $res = $this->ok('post_ads_recommendations', [
            'period' => '7d',
            'summary' => 'The Winner reel carries the account; the Burner photo has spent ৳3,000 with no order.',
            'question' => 'What should I cut?',
            'actions' => [
                ['title' => 'Pause the Burner photo', 'why' => '৳3,000, no orders.', 'priority' => 'high', 'kind' => 'pause', 'target_type' => 'ad', 'target_id' => '402'],
                ['title' => 'Raise Set A to ৳1,800', 'why' => '৳333 an order.', 'kind' => 'budget', 'target_type' => 'adset', 'target_id' => '301', 'daily_budget' => 1800],
                ['title' => 'Pause a made-up ad', 'why' => 'x', 'kind' => 'pause', 'target_type' => 'ad', 'target_id' => '999'],
                ['title' => 'Film a new reel of the pearl set', 'why' => 'The photo ads tire fast.', 'kind' => 'creative'],
            ],
        ]);

        $this->assertTrue($res['saved']);
        $this->assertSame(['Pause — Burner photo', 'Set ৳1,800/day — Set A'], $res['buttons']);
        $this->assertStringContainsString('got no button', $res['note']);

        $last = AdsAnalyst::last();
        $this->assertSame(['claude', 'Admin User'], [$last['source'], $last['by']]);
        $this->assertSame([], $this->metaWrites(), 'posting advice changes nothing on Meta');

        $html = $this->actingAs($this->user)->get('/admin/ads')->assertOk()->getContent();
        $this->assertStringContainsString('From Claude', $html);
        $this->assertStringContainsString('The Winner reel carries the account', $html);
        $this->assertStringContainsString('You asked: “What should I cut?”', $html);
        $this->assertStringContainsString('Film a new reel of the pearl set', $html);
        $this->assertStringContainsString('name="source" value="claude"', $html);
    }

    public function test_advice_without_actions_is_refused(): void
    {
        $this->assertStringContainsString('at least one action', $this->fails('post_ads_recommendations', ['summary' => 'All good.', 'actions' => []]));
        $this->assertNull(AdsAnalyst::last());
    }

    public function test_managers_do_not_get_the_ads_tools(): void
    {
        $this->actAs('manager');
        $names = collect($this->rpc('tools/list')->json('result.tools'))->pluck('name')->all();

        $this->assertNotContains('ads_report', $names);
        $this->assertNotContains('post_ads_recommendations', $names);
    }
}
