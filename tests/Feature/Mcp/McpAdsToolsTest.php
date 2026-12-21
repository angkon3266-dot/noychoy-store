<?php

namespace Tests\Feature\Mcp;

use App\Models\Order;
use App\Models\Setting;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * ads_report (2026-12-17; 2026-12-22): Claude reads the Meta ads page's
 * numbers — Meta's purchases and the same after cancellations — and never
 * touches Meta. The tool that posted advice to the page went with the page's
 * AI card.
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
                    ['ad_id' => '401', 'spend' => '2000', 'impressions' => '10000', 'inline_link_clicks' => '150',
                        'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '8']],
                        'action_values' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '16000']]],
                    ['ad_id' => '402', 'spend' => '3000', 'impressions' => '8000', 'inline_link_clicks' => '40'],
                ],
                default => null,
            };
            if ($data !== null) {
                return Http::response(['data' => $data]);
            }

            return Http::response(['name' => 'Noychoy.com', 'currency' => 'BDT', 'account_status' => 1, 'balance' => '0']);
        });

        // Six orders through the reel: three delivered, three cancelled.
        foreach (range(1, 6) as $i) {
            $order = Order::create([
                'order_number' => (string) (90000 + $i), 'customer_name' => 'Buyer '.$i, 'customer_phone' => '0171000000'.$i,
                'shipping_address' => 'House 4', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
                'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $i <= 3 ? 'delivered' : 'cancelled',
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

    public function test_ads_report_gives_metas_purchases_and_what_is_left_after_cancellations(): void
    {
        $r = $this->ok('ads_report', ['period' => '7d']);

        $this->assertSame('Last 7 days', $r['period']);
        $ads = collect($r['data']['campaigns'][0]['adsets'][0]['ads'])->keyBy('name');
        $reel = $ads['Winner reel'];
        $this->assertSame('401', $reel['id']);
        // Meta's eight purchases at 2,000 + 15% VAT; half its own orders were kept.
        $this->assertEquals([8, 288, 4.0, 575, 'own'], [$reel['purchases'], $reel['cost_per_purchase'], $reel['net_purchases'], $reel['net_cpp'], $reel['kept_basis']]);
        $this->assertEquals(50.0, $reel['kept_pct']);
        $this->assertSame(6, $reel['orders']);
        $this->assertSame('Pause', $ads['Burner photo']['verdict']);
        $this->assertStringContainsString('no purchase', $ads['Burner photo']['verdict_why']);
        $this->assertSame(1500.0, (float) $r['data']['campaigns'][0]['adsets'][0]['daily_budget']);
        $this->assertEquals(8, $r['data']['totals']['purchases']);
        $this->assertArrayHasKey('limit', $r['data']['limits']);
        $this->assertSame('Pause “Burner photo”', $r['rule_based_suggestions'][0]['title']);
        $this->assertArrayNotHasKey('last_recommendation', $r);
        // Numbers, not customers.
        $this->assertStringNotContainsString('Buyer', json_encode($r));
        $this->assertStringNotContainsString('01710000001', json_encode($r));
        $this->assertSame([], $this->metaWrites());
    }

    public function test_the_only_ads_tool_reads(): void
    {
        $names = collect($this->rpc('tools/list')->json('result.tools'))->pluck('name')->all();

        $this->assertContains('ads_report', $names);
        $this->assertNotContains('post_ads_recommendations', $names);
    }

    public function test_managers_do_not_get_the_ads_tools(): void
    {
        $this->actAs('manager');
        $names = collect($this->rpc('tools/list')->json('result.tools'))->pluck('name')->all();

        $this->assertNotContains('ads_report', $names);
    }
}
