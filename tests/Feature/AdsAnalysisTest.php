<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Meta\AdOutcomes;
use App\Services\Meta\AdsAnalysis;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ads → Analysis (2026-12-21; rebuilt 2026-12-22): the ad account read in
 * Graph batch calls and cut every way. Meta's purchases are the count; each
 * figure has its twin after cancellations; the page narrows to one campaign,
 * ad set or ad.
 */
class AdsAnalysisTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, Request> */
    protected array $sent = [];

    /** relative_url fragments Meta refuses, with the message. */
    protected array $refuse = [];

    /** Age × gender rows to answer with instead: [age, gender, spend, purchases, clicks, carts]. */
    protected ?array $groups = null;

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
        if (str_contains($url, 'act_111/campaigns')) {
            return Http::response(['data' => [['id' => '201', 'name' => 'Sales', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE']]]);
        }
        if (str_contains($url, 'act_111/adsets')) {
            return Http::response(['data' => [['id' => '301', 'name' => 'Set A', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '300000']]]);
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
            ($q['breakdowns'] ?? '') === 'age,gender' && $this->groups !== null => array_map(fn ($g) => [
                'age' => $g[0], 'gender' => $g[1], 'spend' => (string) $g[2], 'impressions' => '10000', 'inline_link_clicks' => (string) $g[4],
                'actions' => [['action_type' => 'offsite_conversion.fb_pixel_add_to_cart', 'value' => (string) $g[5]], ['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => (string) $g[3]]],
                'action_values' => $value($g[3]),
            ], $this->groups),
            ($q['breakdowns'] ?? '') === 'age,gender' => [
                ['age' => '25-34', 'gender' => 'male', 'spend' => '1000', 'impressions' => '5000', 'inline_link_clicks' => '90', 'actions' => $purchase(9), 'action_values' => $value(9)],
                ['age' => '55-64', 'gender' => 'female', 'spend' => '3000', 'impressions' => '15000', 'inline_link_clicks' => '100', 'actions' => $purchase(3), 'action_values' => $value(3)],
                ['age' => '35-44', 'gender' => 'female', 'spend' => '1000', 'impressions' => '6000', 'inline_link_clicks' => '60', 'actions' => $purchase(4), 'action_values' => $value(4)],
            ],
            ($q['breakdowns'] ?? '') === 'hourly_stats_aggregated_by_advertiser_time_zone' => [
                ['hourly_stats_aggregated_by_advertiser_time_zone' => '21:00:00 - 21:59:59', 'spend' => '900', 'impressions' => '3000', 'inline_link_clicks' => '40', 'actions' => $purchase(6), 'action_values' => $value(6)],
                ['hourly_stats_aggregated_by_advertiser_time_zone' => '03:00:00 - 03:59:59', 'spend' => '100', 'impressions' => '900', 'inline_link_clicks' => '4', 'actions' => [], 'action_values' => []],
            ],
            // As Meta really answers: the viewer's clock has no purchases, only an "unknown" hour of clicks.
            ($q['breakdowns'] ?? '') === 'hourly_stats_aggregated_by_audience_time_zone' => [
                ['hourly_stats_aggregated_by_audience_time_zone' => '21:00:00 - 21:59:59', 'spend' => '1000', 'impressions' => '3900', 'inline_link_clicks' => '0'],
                ['hourly_stats_aggregated_by_audience_time_zone' => 'unknown', 'spend' => '0', 'impressions' => '0', 'inline_link_clicks' => '44'],
            ],
            // Regions come with clicks but never with website purchases.
            ($q['breakdowns'] ?? '') === 'region' => [
                ['region' => 'Dhaka Division', 'spend' => '4000', 'impressions' => '20000', 'inline_link_clicks' => '200', 'actions' => [['action_type' => 'link_click', 'value' => '200']]],
                ['region' => 'Sylhet Division', 'spend' => '1000', 'impressions' => '6000', 'inline_link_clicks' => '50', 'actions' => [['action_type' => 'link_click', 'value' => '50']]],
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

        // Asked of one ad, Meta answers for that ad alone.
        if (preg_match('#^(40\d)/#', $rel, $m)) {
            $data = array_values(array_filter($data, fn ($row) => ! isset($row['ad_id']) || $row['ad_id'] === $m[1]));
        }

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

    public function test_the_whole_account_is_read_in_batch_calls_and_every_section_shows(): void
    {
        $this->adOrder('401', 'delivered', 2400, 'Dhaka', '01711000001');
        $this->adOrder('401', 'returned', 2000, 'Sylhet', '01711000002');
        $this->adOrder('401', 'pending', 1800, 'Dhaka', '01711000003');

        $res = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']));

        $res->assertOk()
            ->assertSee('All ads, last 7 days')          // the one top line
            ->assertDontSee('What the numbers say')      // the detailed read is gone
            ->assertDontSee('AI read')
            ->assertSee('After cancellations')
            ->assertSee('Against the period before')
            ->assertSee('From a view to an order that is kept')
            ->assertSee('Day by day')
            ->assertSee('Who, where and when')
            ->assertSee('Every ad, side by side')
            ->assertSee('Which ads are tiring')
            ->assertSee('Learning limited')
            ->assertSee('Women 25–65+', false)
            ->assertSee('Where those orders ship to')
            ->assertSee('Winner reel')
            ->assertSee('Above average')
            ->assertSee('Bottom 20%')
            ->assertSee('hook 28%') // 2,800 of 10,000 views watched 3 seconds
            ->assertSee('hold 25%') // 700 of 2,800 stayed to a ThruPlay
            ->assertSee('Tiring')
            ->assertSee('Sylhet')
            // The floating bar: the picker and the date slider.
            ->assertSee('Custom range')
            ->assertSee('Show this range');

        $batches = collect($this->sent)->filter(fn ($r) => $r->method() === 'POST' && isset($r['batch']));
        $this->assertCount(2, $batches, 'the reads go out as two Graph batch calls of up to eight');
        $this->assertSame(16, $batches->sum(fn ($r) => count(json_decode($r['batch'], true))));
        $this->assertFalse(collect($this->sent)->contains(fn ($r) => $r->method() === 'POST' && ! isset($r['batch'])), 'reading never changes anything on Meta');

        // A second visit is served from the cache.
        $before = count($this->sent);
        $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk();
        $this->assertSame(0, collect(array_slice($this->sent, $before))->filter(fn ($r) => isset($r['batch']))->count());
    }

    public function test_metas_purchases_are_the_count_and_every_figure_has_its_twin_after_cancellations(): void
    {
        // Eight orders in the window, four through staff with no ad tag:
        // four delivered, three cancelled or returned, one partly delivered.
        foreach (['delivered', 'delivered', 'delivered', 'delivered', 'cancelled', 'cancelled', 'returned', 'partially_delivered'] as $i => $status) {
            $o = $this->adOrder($i < 4 ? '401' : '', $status, 2000, 'Dhaka', '0171100010'.$i);
            if ($i >= 4) {
                $o->forceFill(['source' => 'manual', 'source_content' => null])->save();
            }
        }

        $a = app(AdsAnalysis::class)->report(DateRange::preset('7d'));
        $t = $a['totals'];

        // Meta's 16 purchases stand, whatever carried a tag here.
        $this->assertSame(16, $t['purchases']);
        $this->assertEquals(5750, $t['spend']);                       // 5,000 + 15% VAT
        $this->assertEquals(round(5750 / 16), $t['cost_per_purchase']);
        $this->assertEquals(round(32000 / 5750, 2), $t['roas']);
        // Half of the shop's orders were kept, so half of Meta's are.
        $this->assertSame(50.0, $t['kept_pct']);
        $this->assertSame(8.0, $t['net_purchases']);
        $this->assertEquals(round(5750 / 8), $t['net_cpp']);
        $this->assertEquals(round(16000 / 5750, 2), $t['net_roas']);
        $this->assertSame(['orders' => 8, 'delivered' => 4, 'refused' => 4, 'open' => 0], collect($a['kept'])->only(['orders', 'delivered', 'refused', 'open'])->all());

        $this->assertStringContainsString('16 purchases at ৳359 each', $a['headline']);
        $this->assertStringContainsString('After cancellations: about 8 kept at ৳719 each', $a['headline']);

        // Tiles and the comparison carry both versions.
        $cpp = collect($a['tiles'])->firstWhere('key', 'cpp');
        $this->assertEquals([359, 719], [$cpp['a'], $cpp['net']['a']]);
        $roas = collect($a['compare'])->firstWhere('key', 'roas');
        $this->assertEquals([5.57, 2.78], [$roas['a'], $roas['net']['a']]);

        // Every day of the chart has both, and the funnel ends on what is kept.
        $day = collect($a['daily'])->firstWhere('date', '2026-12-20');
        $this->assertSame([10, 5.0], [$day['purchases'], $day['net_purchases']]);
        $funnel = collect($a['funnel'])->keyBy('label');
        $this->assertSame(250, $funnel['Link clicks']['count']);
        $this->assertSame(16, $funnel['Purchased']['count']);
        $this->assertEquals(8, $funnel['Kept after cancellations']['count']);

        // The reel has too few tagged orders of its own, so it borrows the shop's share.
        $reel = collect($a['ads'])->firstWhere('id', '401');
        $this->assertSame([9, 4.5, 'borrowed'], [$reel['purchases'], $reel['net_purchases'], $reel['kept_basis']]);
        $this->assertSame('Pause', collect($a['ads'])->firstWhere('id', '402')['verdict'][0], '৳3,450 spent and no purchase');

        $this->assertArrayNotHasKey('findings', $a);
    }

    public function test_an_ad_with_enough_orders_of_its_own_is_judged_on_its_own_cancellations(): void
    {
        // The reel: six tagged orders, five of them cancelled. The shop as a
        // whole keeps far more.
        foreach (['delivered', 'cancelled', 'cancelled', 'cancelled', 'returned', 'cancelled'] as $i => $status) {
            $this->adOrder('401', $status, 2000, 'Dhaka', '0171100020'.$i);
        }
        foreach (range(1, 14) as $i) {
            $this->adOrder('', 'delivered', 2000, 'Dhaka', '017110003'.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->forceFill(['source_content' => null])->save();
        }

        $a = app(AdsAnalysis::class)->report(DateRange::preset('7d'));
        $reel = collect($a['ads'])->firstWhere('id', '401');

        $this->assertSame('own', $reel['kept_basis']);
        $this->assertSame(16.7, $reel['kept_pct']);
        $this->assertSame(75.0, $a['totals']['kept_pct'], '15 of the shop\'s 20 orders were kept');
        $this->assertSame('Watch', $reel['verdict'][0]);
        $this->assertStringContainsString('cancelled', $reel['verdict'][1]);
    }

    public function test_the_page_narrows_to_one_campaign_ad_set_or_ad(): void
    {
        $admin = $this->admin();

        $a = app(AdsAnalysis::class)->report(DateRange::preset('7d'), 'ad', '401');
        $this->assertSame(['ad', '401', 'Winner reel'], [$a['scope']['type'], $a['scope']['id'], $a['scope']['name']]);
        $this->assertSame(['Sales', 'Set A', 'Winner reel'], array_column($a['scope']['trail'], 'name'));
        $this->assertSame(['401'], array_column($a['ads'], 'id'), 'only the ad itself is listed');
        $this->assertStringStartsWith('“Winner reel”, last 7 days', $a['headline']);
        // The picker still offers everything, so the view can be changed from anywhere.
        $this->assertSame(['401', '402'], collect($a['picker']['ads'])->pluck('id')->sort()->values()->all());
        $this->assertSame(['201'], array_column($a['picker']['campaigns'], 'id'));

        // Its numbers are read from the ad itself, not the account.
        $rels = collect($this->sent)->filter(fn ($r) => isset($r['batch']))->flatMap(fn ($r) => array_column(json_decode($r['batch'], true), 'relative_url'));
        $this->assertTrue($rels->contains(fn ($u) => str_starts_with($u, '401/insights')));

        $this->actingAs($admin)->get(route('admin.ads.analysis', ['period' => '7d', 'level' => 'adset', 'id' => '301']))
            ->assertOk()->assertSee('“Set A”, last 7 days', false)->assertSee('All ads');

        // Something that isn't in this account falls back to the whole account.
        $b = app(AdsAnalysis::class)->report(DateRange::preset('7d'), 'ad', '99999');
        $this->assertNull($b['scope']);
    }

    public function test_a_custom_range_from_the_slider_is_read_as_its_own_period(): void
    {
        $res = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-18']));

        $res->assertOk()->assertSee('All ads,');
        $range = $res->viewData('range');
        $this->assertSame(['2026-12-10', '2026-12-18'], [$range->start->toDateString(), $range->end->toDateString()]);
        // The slider spans at least 30 days and ends today.
        $timeline = $res->viewData('timeline');
        $this->assertGreaterThanOrEqual(30, count($timeline));
        $this->assertSame('2026-12-21', end($timeline)['d']);
        $rels = collect($this->sent)->filter(fn ($r) => isset($r['batch']))->flatMap(fn ($r) => array_column(json_decode($r['batch'], true), 'relative_url'));
        $this->assertTrue($rels->contains(fn ($u) => str_contains(urldecode($u), '"since":"2026-12-10","until":"2026-12-18"')));
    }

    public function test_a_refused_part_blanks_only_its_section_and_the_creative_fields_are_retried_without_extras(): void
    {
        $this->refuse = ['hourly_stats' => 'Unsupported breakdown', 'video_thruplay_watched_actions' => '(#100) Tried accessing nonexisting field'];

        $res = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']));

        $res->assertOk()
            ->assertSee('return the hourly split')
            ->assertSee('Unsupported breakdown')
            ->assertSee('Winner reel')       // the ads came back on the retry
            ->assertSee('Who, where and when');
        $this->assertTrue(collect($this->sent)->contains(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), 'act_111/insights') && ! str_contains(urldecode($r->url()), 'quality_ranking')));
    }

    public function test_verdicts_are_on_metas_purchases(): void
    {
        $t = ['good' => 300.0, 'limit' => 500.0, 'net_good' => 700.0, 'net_limit' => 1000.0];
        $ad = fn (array $x) => $x + ['purchases' => 0, 'cost_per_purchase' => null, 'spend' => 0, 'refused_pct' => null, 'net_cpp' => null, 'kept_basis' => 'borrowed'];

        $this->assertSame('Scale', AdsAnalysis::verdict($ad(['purchases' => 5, 'cost_per_purchase' => 250, 'spend' => 1250]), $t)[0]);
        $this->assertSame('Keep', AdsAnalysis::verdict($ad(['purchases' => 2, 'cost_per_purchase' => 250, 'spend' => 500]), $t)[0]);
        $this->assertSame('Watch', AdsAnalysis::verdict($ad(['purchases' => 2, 'cost_per_purchase' => 550, 'spend' => 1100]), $t)[0]);
        $this->assertSame('Pause', AdsAnalysis::verdict($ad(['purchases' => 2, 'cost_per_purchase' => 700, 'spend' => 1400]), $t)[0]);
        $this->assertSame('Pause', AdsAnalysis::verdict($ad(['spend' => 900]), $t)[0]);
        $this->assertSame('Too early', AdsAnalysis::verdict($ad(['spend' => 400]), $t)[0]);
        $this->assertSame('Watch', AdsAnalysis::verdict($ad(['purchases' => 6, 'cost_per_purchase' => 200, 'spend' => 1200, 'refused_pct' => 50]), $t)[0]);

        // With enough orders of its own, a cheap purchase that is mostly
        // cancelled is dear: ৳200 a purchase, ৳1,300 a kept one.
        [$verdict, $why] = AdsAnalysis::verdict($ad(['purchases' => 13, 'cost_per_purchase' => 200, 'spend' => 2600, 'net_cpp' => 1300, 'kept_basis' => 'own']), $t);
        $this->assertSame('Pause', $verdict);
        $this->assertStringContainsString('a kept purchase', $why);
    }

    public function test_the_kept_share_counts_orders_on_the_way_at_the_usual_delivery_rate(): void
    {
        $counts = ['orders' => 10, 'delivered' => 4, 'refused' => 2, 'open' => 4, 'revenue' => 10000.0, 'delivered_revenue' => 4000.0, 'open_revenue' => 4000.0];

        $share = AdOutcomes::share($counts, 0.75);
        $this->assertSame(70.0, $share['kept_pct']);       // 4 + 4 × 0.75 of 10
        $this->assertSame(33.3, $share['refused_pct']);    // 2 of the 6 that have settled

        $net = AdOutcomes::net(['spend' => 7000.0, 'purchases' => 20, 'value' => 40000.0], $share);
        $this->assertSame([14.0, 28000.0, 500.0, 4.0], [$net['net_purchases'], $net['net_value'], $net['net_cpp'], $net['net_roas']]);

        // Nothing to go by: both versions match rather than inventing a loss.
        $none = AdOutcomes::net(['spend' => 1000.0, 'purchases' => 4, 'value' => 8000.0], AdOutcomes::share(AdOutcomes::blank(), null, 'shop'));
        $this->assertSame([4.0, null], [$none['net_purchases'], $none['kept_pct']]);
    }

    public function test_the_age_and_gender_grid_shows_money_sales_and_return_for_every_group(): void
    {
        foreach (['delivered', 'cancelled'] as $i => $status) {
            $this->adOrder('', $status, 2000, 'Dhaka', '0171100020'.$i);
        }

        $a = app(AdsAnalysis::class)->report(DateRange::preset('7d'));
        $m = $a['matrix'];
        $men = $m['cells']['male']['25-34'];

        $this->assertEquals(1150, $men['spend']); // 1,000 + 15% VAT
        $this->assertEquals(18000, $men['value']);
        $this->assertEquals(round(18000 / 1150, 2), $men['roas']);
        // Half the shop's orders were kept, so every group is halved alike.
        $this->assertEquals(9000, $men['net_value']);
        $this->assertEquals(round(9000 / 1150, 2), $men['net_roas']);
        $this->assertSame([20.0, 56.3], [$men['spend_share'], $men['value_share']]);
        $this->assertSame(9, $men['before']['purchases'], 'the period before is read for each group');

        // Totals add the counts up and work the rates out from the sums.
        $this->assertEquals(4600, $m['by_gender']['female']['spend']);
        $this->assertEquals(round(14000 / 4600, 2), $m['by_gender']['female']['roas']);
        $this->assertSame(3, $m['by_age']['55-64']['purchases']);
        $this->assertEquals([5750, 32000, 16], [$m['all']['spend'], $m['all']['value'], $m['all']['purchases']]);
        $this->assertNull($m['other']);
        $this->assertSame(['Men 25-34'], $m['notes']['best']['groups']);

        // Every other cut has the same figures and a row for everything.
        $this->assertEquals(5750, $a['breakdown_totals']['placement']['spend']);
        $this->assertSame(['Night · 12am–6am', 'Evening · 6pm–12am'], array_column($a['dayparts'], 'label'));
        $this->assertEquals([115, 1035], array_column($a['dayparts'], 'spend'));

        $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk()
            ->assertSeeInOrder(['Colour by', 'Return', 'Per purchase', 'Spent', 'Sales', 'Purchases'])
            ->assertSee('Men 25-34: 15.65× return, ৳128 per purchase, ৳1,150 spent, ৳18,000 sales, 9 purchases')
            ->assertSee('Money vs sales')
            ->assertSee('Part of the day');
    }

    public function test_hours_carry_their_purchases_and_a_split_meta_leaves_out_is_not_shown_as_zero(): void
    {
        $a = app(AdsAnalysis::class)->report(DateRange::preset('7d'));

        $evening = collect($a['breakdowns']['hour'])->firstWhere('key', '21');
        $this->assertSame([6, 40], [$evening['purchases'], $evening['clicks']]);
        $this->assertEquals(12000, $evening['value']);
        $this->assertCount(2, $a['breakdowns']['hour']);

        // Meta counted 16 purchases but gives none by region: unknown, not zero.
        $this->assertSame(['region'], $a['unsplit']);
        $html = $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk()
            ->assertSee('(Bangladesh time)')->getContent();
        $this->assertSame(1, substr_count($html, 'which of these its purchases came from'));
        $region = strstr(strstr($html, 'which of these its purchases came from'), '</table>', true);
        $this->assertStringContainsString('Sylhet', $region);
        $this->assertStringNotContainsString('Too dear', $region);
        $this->assertStringNotContainsString('Return', $region);
    }

    public function test_a_group_too_small_to_judge_is_not_coloured_and_unknown_people_are_named(): void
    {
        $this->groups = [
            ['25-34', 'female', 2000, 10, 100, 40],
            ['35-44', 'female', 2000, 9, 100, 10],  // clicks as well, adds to cart far less
            ['45-54', 'male', 300, 1, 20, 2],       // one purchase on little money
            ['65+', 'male', 200, 0, 10, 0],         // no purchase, but hardly any money either
            ['55-64', 'male', 3000, 0, 100, 5],     // no purchase on real money
            ['25-34', 'unknown', 100, 1, 5, 1],
        ];

        $m = app(AdsAnalysis::class)->report(DateRange::preset('7d'))['matrix'];

        $this->assertSame('early', $m['cells']['male']['45-54']['tone']['roas']);
        $this->assertSame('Too early', $m['cells']['male']['45-54']['verdict'][0]);
        $this->assertSame('early', $m['cells']['male']['65+']['tone']['roas']);
        $this->assertSame('bad', $m['cells']['male']['55-64']['tone']['roas']);
        $this->assertSame('good', $m['cells']['female']['25-34']['tone']['roas']);
        $this->assertSame(['Men 55-64'], $m['notes']['dear']['groups']);
        $this->assertSame('adding to the cart', $m['cells']['female']['35-44']['weak']['label']);
        $this->assertNull($m['cells']['female']['25-34']['weak']);

        $this->assertEquals(115, $m['other']['spend']);
        $this->assertSame(1, $m['other']['purchases']);
        $this->assertSame(20, $m['all']['purchases'], 'people Meta could not place are not in the grid');
        $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk()
            ->assertSee('৳115 and 1 purchase are not here')
            ->assertSee('Falls behind most at adding to the cart', false);
    }

    public function test_the_grid_still_shows_when_the_period_before_is_refused(): void
    {
        $this->refuse = ['breakdowns=age,gender' => 'Too much data'];
        $this->actingAs($this->admin())->get(route('admin.ads.analysis', ['period' => '7d']))->assertOk()
            ->assertSee('return the age and gender split just now', false);

        app(AdsAnalysis::class)->forget();
        $range = DateRange::preset('7d');
        $this->refuse = [$range->previous()->start->copy()->timezone(DateRange::timezone())->toDateString() => 'Too much data'];
        $m = app(AdsAnalysis::class)->report(DateRange::preset('7d'))['matrix'];
        $this->assertSame(9, $m['cells']['male']['25-34']['purchases']);
        $this->assertNull($m['cells']['male']['25-34']['before']);
    }

    public function test_staff_without_the_ads_section_cannot_open_it(): void
    {
        $this->actingAs($this->admin('manager'))->get(route('admin.ads.analysis'))->assertForbidden();
    }
}
