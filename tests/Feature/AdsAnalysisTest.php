<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Meta\AdsAnalysis;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ads → Analysis (2026-12-21): the whole ad account read in Graph batch
 * calls and cut every way, next to the real orders.
 */
class AdsAnalysisTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, Request> */
    protected array $sent = [];

    /** relative_url fragments Meta refuses, with the message. */
    protected array $refuse = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'UTC'));
        Setting::flushMemo();
        app(MetaSettings::class)->setToken('test-token');
        Setting::put(MetaAdSpendSync::OURS_KEY, ['act_111']);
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

        if ($r->method() === 'POST' && isset($r['batch'])) {
            $out = [];
            foreach (json_decode($r['batch'], true) as $item) {
                $out[] = $this->one($item['relative_url']);
            }

            return Http::response($out);
        }
        if (str_contains($url, 'act_111/ads?') || str_contains($url, 'act_111/ads&') || preg_match('#act_111/ads$#', parse_url($url, PHP_URL_PATH))) {
            return Http::response(['data' => [
                ['id' => '401', 'name' => 'Winner reel', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
                ['id' => '402', 'name' => 'Burner photo', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
            ]]);
        }
        if (str_contains($url, 'act_111/campaigns') || str_contains($url, 'act_111/adsets')) {
            return Http::response(['data' => []]);
        }
        if (str_contains($url, 'act_111/insights')) {
            // The retry without the creative fields.
            return Http::response(['data' => $this->adRows(false)]);
        }

        return Http::response(['data' => []]);
    }

    /** One answer inside a batch, as Meta sends it: the body is a JSON string. */
    protected function one(string $rel): array
    {
        foreach ($this->refuse as $frag => $message) {
            if (str_contains(urldecode($rel), $frag)) {
                return ['code' => 400, 'body' => json_encode(['error' => ['message' => $message, 'code' => 100]])];
            }
        }
        parse_str((string) parse_url($rel, PHP_URL_QUERY), $q);
        $purchase = fn ($n) => [['action_type' => 'link_click', 'value' => '50'], ['action_type' => 'landing_page_view', 'value' => '40'],
            ['action_type' => 'offsite_conversion.fb_pixel_add_to_cart', 'value' => '8'], ['action_type' => 'offsite_conversion.fb_pixel_initiate_checkout', 'value' => '5'],
            ['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => (string) $n]];
        $value = fn ($n) => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => (string) ($n * 2000)]];

        $data = match (true) {
            str_starts_with($rel, 'act_111/adsets') => [
                ['id' => '301', 'name' => 'Set A', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '300000',
                    'optimization_goal' => 'OFFSITE_CONVERSIONS', 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', 'learning_stage_info' => ['status' => 'FAIL'],
                    'targeting' => ['age_min' => 25, 'age_max' => 65, 'genders' => [2]]],
            ],
            ($q['breakdowns'] ?? '') === 'age,gender' => [
                ['age' => '25-34', 'gender' => 'male', 'spend' => '1000', 'impressions' => '5000', 'inline_link_clicks' => '90', 'actions' => $purchase(9), 'action_values' => $value(9)],
                ['age' => '55-64', 'gender' => 'female', 'spend' => '3000', 'impressions' => '15000', 'inline_link_clicks' => '100', 'actions' => $purchase(3), 'action_values' => $value(3)],
                ['age' => '35-44', 'gender' => 'female', 'spend' => '1000', 'impressions' => '6000', 'inline_link_clicks' => '60', 'actions' => $purchase(4), 'action_values' => $value(4)],
            ],
            ($q['breakdowns'] ?? '') === 'hourly_stats_aggregated_by_audience_time_zone' => [
                ['hourly_stats_aggregated_by_audience_time_zone' => '21:00:00 - 21:59:59', 'spend' => '900', 'impressions' => '3000', 'inline_link_clicks' => '40', 'actions' => $purchase(6), 'action_values' => $value(6)],
                ['hourly_stats_aggregated_by_audience_time_zone' => '03:00:00 - 03:59:59', 'spend' => '100', 'impressions' => '900', 'inline_link_clicks' => '4', 'actions' => [], 'action_values' => []],
            ],
            ($q['breakdowns'] ?? '') === 'publisher_platform,platform_position' => [
                ['publisher_platform' => 'facebook', 'platform_position' => 'feed', 'spend' => '3500', 'impressions' => '15000', 'inline_link_clicks' => '200', 'actions' => $purchase(16), 'action_values' => $value(16)],
                ['publisher_platform' => 'audience_network', 'platform_position' => 'classic', 'spend' => '1500', 'impressions' => '11000', 'inline_link_clicks' => '50', 'actions' => [], 'action_values' => []],
            ],
            isset($q['breakdowns']) => [
                ['age' => '25-34', 'gender' => 'female', 'region' => 'Dhaka Division', 'device_platform' => 'mobile_app', 'spend' => '5000', 'impressions' => '26000', 'inline_link_clicks' => '250', 'actions' => $purchase(16), 'action_values' => $value(16)],
            ],
            isset($q['time_increment']) => [
                ['date_start' => '2026-12-19', 'spend' => '2000', 'impressions' => '10000', 'inline_link_clicks' => '100', 'actions' => $purchase(6), 'action_values' => $value(6)],
                ['date_start' => '2026-12-20', 'spend' => '3000', 'impressions' => '16000', 'inline_link_clicks' => '150', 'actions' => $purchase(10), 'action_values' => $value(10)],
            ],
            ($q['level'] ?? '') === 'adset' => [
                ['adset_id' => '301', 'spend' => '5000', 'impressions' => '26000', 'inline_link_clicks' => '250', 'frequency' => '2.1', 'actions' => $purchase(16), 'action_values' => $value(16)],
            ],
            ($q['level'] ?? '') === 'ad' && str_contains($q['time_range'] ?? '', '2026-12-07') => [
                // The week before: the reel clicked well and sold.
                ['ad_id' => '401', 'ad_name' => 'Winner reel', 'spend' => '2000', 'impressions' => '10000', 'inline_link_clicks' => '200', 'frequency' => '1.4', 'actions' => $purchase(10), 'action_values' => $value(10)],
            ],
            ($q['level'] ?? '') === 'ad' && str_contains($q['time_range'] ?? '', '2026-12-14') => [
                // This week: fewer clicks, seen more, dearer views.
                ['ad_id' => '401', 'ad_name' => 'Winner reel', 'spend' => '2000', 'impressions' => '7000', 'inline_link_clicks' => '70', 'frequency' => '3.2', 'actions' => $purchase(4), 'action_values' => $value(4)],
            ],
            ($q['level'] ?? '') === 'ad' => $this->adRows(true),
            default => [[
                'spend' => '5000', 'impressions' => '26000', 'reach' => '9000', 'frequency' => '2.9', 'inline_link_clicks' => '250',
                'actions' => $purchase(16), 'action_values' => $value(16),
            ]],
        };

        return ['code' => 200, 'body' => json_encode(['data' => $data])];
    }

    protected function adRows(bool $extra): array
    {
        $reel = ['ad_id' => '401', 'ad_name' => 'Winner reel', 'adset_id' => '301', 'adset_name' => 'Set A', 'campaign_name' => 'Sales',
            'spend' => '2000', 'impressions' => '10000', 'reach' => '6000', 'frequency' => '1.6', 'inline_link_clicks' => '150',
            'actions' => [['action_type' => 'video_view', 'value' => '2800'], ['action_type' => 'landing_page_view', 'value' => '120'],
                ['action_type' => 'offsite_conversion.fb_pixel_add_to_cart', 'value' => '12'], ['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '9']],
            'action_values' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '27000']]];
        $burner = ['ad_id' => '402', 'ad_name' => 'Burner photo', 'adset_id' => '301', 'adset_name' => 'Set A', 'campaign_name' => 'Sales',
            'spend' => '3000', 'impressions' => '8000', 'reach' => '2400', 'frequency' => '3.3', 'inline_link_clicks' => '40', 'actions' => [], 'action_values' => []];
        if ($extra) {
            $reel += ['video_thruplay_watched_actions' => [['action_type' => 'video_view', 'value' => '700']],
                'quality_ranking' => 'ABOVE_AVERAGE', 'engagement_rate_ranking' => 'AVERAGE', 'conversion_rate_ranking' => 'BELOW_AVERAGE_20'];
        }

        return [$reel, $burner];
    }

    protected int $seq = 0;

    protected function admin(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => $role.'@analysis.test'], ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => $role]);
    }

    protected function adOrder(string $adId, string $status, float $total, string $district = 'Dhaka', string $phone = '01711000001', string $at = '2026-12-19 08:00:00'): Order
    {
        $n = 90000 + (++$this->seq);
        $o = Order::create([
            'order_number' => (string) $n, 'customer_name' => 'Buyer', 'customer_phone' => $phone, 'district' => $district,
            'shipping_address' => 'House 4', 'subtotal' => $total, 'shipping_cost' => 0, 'discount' => 0, 'total' => $total,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web',
            'source_content' => $adId, 'source_campaign' => 'Sales',
        ]);
        $o->items()->create(['name' => 'Pearl ring', 'price' => $total, 'quantity' => 1, 'subtotal' => $total, 'cost_price' => 300]);
        $o->forceFill(['created_at' => Carbon::parse($at)])->save();

        return $o;
    }

    public function test_the_whole_account_is_read_in_two_batch_calls_and_every_section_shows(): void
    {
        $this->adOrder('401', 'delivered', 2400, 'Dhaka', '01711000001');
        $this->adOrder('401', 'returned', 2000, 'Sylhet', '01711000002');
        $this->adOrder('401', 'pending', 1800, 'Dhaka', '01711000003');

        $res = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']));

        $res->assertOk()
            ->assertSee('What the numbers say')
            ->assertSee('Against the period before')
            ->assertSee('From a view to a delivered parcel')
            ->assertSee('Day by day')
            ->assertSee('Who buys: age × gender')
            ->assertSee('Where the ads showed')
            ->assertSee('Hour of the day')
            ->assertSee('Every ad, side by side')
            ->assertSee('Which ads are tiring')
            ->assertSee('Learning limited')
            ->assertSee('Women 25–65+', false)
            ->assertSee('Where ad orders ship to')
            ->assertSee('Winner reel')
            ->assertSee('Above average')
            ->assertSee('Bottom 20%')
            ->assertSee('28%') // hook: 2,800 of 10,000 views watched 3 seconds
            ->assertSee('25%') // hold: 700 of 2,800 stayed to a ThruPlay
            ->assertSee('Tiring')
            ->assertSee('Sylhet');

        $batches = collect($this->sent)->filter(fn ($r) => $r->method() === 'POST' && isset($r['batch']));
        $this->assertCount(2, $batches, '15 reads go out as two Graph batch calls of up to eight');
        $this->assertSame(15, $batches->sum(fn ($r) => count(json_decode($r['batch'], true))));
        $this->assertFalse(collect($this->sent)->contains(fn ($r) => $r->method() === 'POST' && ! isset($r['batch'])), 'reading never changes anything on Meta');

        // A second visit is served from the cache.
        $before = count($this->sent);
        $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk();
        $this->assertSame(0, collect(array_slice($this->sent, $before))->filter(fn ($r) => isset($r['batch']))->count());
    }

    public function test_findings_name_the_cheap_and_overfed_groups_and_the_dead_placement(): void
    {
        $a = app(AdsAnalysis::class)->report(\App\Support\DateRange::preset('7d'));
        $text = collect($a['findings'])->pluck('text')->implode("\n");

        $this->assertStringContainsString('Men 25-34 buy cheapest', $text);
        $this->assertStringContainsString('Women 55-64 take 60% of the money for 18.8% of the purchases', $text);
        $this->assertStringContainsString('Audience_network', $text);
        $this->assertStringContainsString('without a purchase', $text);
        $this->assertStringContainsString('learning limited', $text);
        $this->assertStringContainsString('tiring this week', $text);

        // Funnel: clicks → landing → cart → checkout → purchase, VAT on the money.
        $funnel = collect($a['funnel'])->keyBy('label');
        $this->assertSame(250, $funnel['Link clicks']['count']);
        $this->assertSame(16, $funnel['Purchased (Meta)']['count']);
        $this->assertEquals(round(5750 / 16), $funnel['Purchased (Meta)']['cost']);
    }

    public function test_a_refused_part_blanks_only_its_section_and_the_creative_fields_are_retried_without_extras(): void
    {
        $this->refuse = ['hourly_stats' => 'Unsupported breakdown', 'video_thruplay_watched_actions' => '(#100) Tried accessing nonexisting field'];

        $res = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']));

        $res->assertOk()
            ->assertSee('return the hourly split')
            ->assertSee('Unsupported breakdown')
            ->assertSee('Winner reel')       // the ads came back on the retry
            ->assertSee('Who buys: age × gender');
        $this->assertTrue(collect($this->sent)->contains(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), 'act_111/insights') && ! str_contains(urldecode($r->url()), 'quality_ranking')));
    }

    public function test_verdicts(): void
    {
        $t = ['good' => 300.0, 'limit' => 500.0];
        $ad = fn (array $x) => $x + ['orders' => 0, 'purchases' => 0, 'cost_per_order' => null, 'cost_per_purchase' => null, 'spend' => 0, 'refused_pct' => null];

        $this->assertSame('Scale', AdsAnalysis::verdict($ad(['orders' => 5, 'cost_per_order' => 250, 'spend' => 1250]), $t)[0]);
        $this->assertSame('Keep', AdsAnalysis::verdict($ad(['orders' => 2, 'cost_per_order' => 250, 'spend' => 500]), $t)[0]);
        $this->assertSame('Watch', AdsAnalysis::verdict($ad(['orders' => 2, 'cost_per_order' => 550, 'spend' => 1100]), $t)[0]);
        $this->assertSame('Pause', AdsAnalysis::verdict($ad(['orders' => 2, 'cost_per_order' => 700, 'spend' => 1400]), $t)[0]);
        $this->assertSame('Pause', AdsAnalysis::verdict($ad(['spend' => 900]), $t)[0]);
        $this->assertSame('Too early', AdsAnalysis::verdict($ad(['spend' => 400]), $t)[0]);
        $this->assertSame('Watch', AdsAnalysis::verdict($ad(['orders' => 6, 'cost_per_order' => 200, 'spend' => 1200, 'refused_pct' => 50]), $t)[0]);
        // No order here yet: judged on Meta's purchases.
        $this->assertSame('Scale', AdsAnalysis::verdict($ad(['purchases' => 4, 'cost_per_purchase' => 200, 'spend' => 800]), $t)[0]);
    }

    public function test_staff_without_the_ads_section_cannot_open_it(): void
    {
        $this->actingAs($this->admin('manager'))->get(route('admin.ads.analysis'))->assertForbidden();
    }
}
