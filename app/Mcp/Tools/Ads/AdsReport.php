<?php

namespace App\Mcp\Tools\Ads;

use App\Mcp\ToolError;
use App\Mcp\Tools\StoreTool;
use App\Services\Meta\AdsAdvisor;
use App\Support\DateRange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * The Meta ads page's numbers for Claude (owner, 2026-12-17). The same
 * report the Manage tab shows, so both agree. Read-only: nothing here touches
 * Meta — switches and budgets are the owner's, on the page.
 *
 * Since 2026-12-22 Meta's purchase count is the order count (it credits the
 * orders staff type in too, matched on the buyer's number), and every figure
 * comes with the same after cancellations.
 */
#[IsReadOnly]
class AdsReport extends StoreTool
{
    public const PERIODS = ['today', 'yesterday', '7d', '30d', 'month', 'last_month'];

    /** What each campaign, ad set and ad carries. */
    protected const FIGURES = ['spend', 'meta_spend', 'impressions', 'reach', 'frequency', 'ctr', 'cpm', 'add_to_cart', 'checkouts',
        'purchases', 'value', 'cost_per_purchase', 'meta_roas', 'net_purchases', 'net_value', 'net_cpp', 'net_roas', 'kept_pct', 'kept_basis',
        'orders', 'delivered', 'refused', 'open', 'refused_pct'];

    protected ?string $section = 'ads';

    protected string $name = 'ads_report';

    protected string $description = 'Meta (Facebook/Instagram) ads for a period, for this cash-on-delivery shop: campaigns → ad sets → ads with id, status, daily budget, spend, CTR, frequency and results. '
        .'purchases, value, cost_per_purchase and meta_roas are Meta\'s own count, which the shop treats as the real orders an ad brought (Meta also credits orders staff type in, matched on the buyer\'s phone). '
        .'net_purchases, net_value, net_cpp and net_roas are the same after cancellations, returns and partial deliveries: kept_pct of orders are kept, and kept_basis says whether that share is the object\'s own tagged orders ("own") or the shop\'s ("shop"/"borrowed"). '
        .'verdict is the page\'s judgement (Scale, Keep, Watch, Pause, Too early) with its reason; limits is what a purchase may cost (good / limit, and net_good / net_limit for a kept one). '
        .'orders, delivered, refused and open are the orders here that carry the ad\'s own tag. '
        .'Also: economics.breakeven_cpo, totals, pacing of today\'s budgets, day-by-day spend, ad orders by hour (Dhaka), age/gender and placement breakdowns, and rule-based suggestions. '
        .'spend includes the VAT Meta bills on top (vat_rate, 15%); meta_spend is the pre-VAT figure Ads Manager shows. '
        .'Read-only: the owner makes every change on the Meta ads page.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum(self::PERIODS)->description('Default 7d. Days are Bangladesh time.'),
        ];
    }

    protected function run(Request $request): Response
    {
        $period = (string) ($request->get('period') ?? '7d');
        if (! in_array($period, self::PERIODS, true)) {
            throw new ToolError('period must be one of '.implode(', ', self::PERIODS).'.');
        }
        $range = DateRange::preset($period);
        $report = app(AdsAdvisor::class)->report($range);
        if ($report['account_id'] === null) {
            throw new ToolError('No Meta ad account is linked to this store yet: the hourly ad-spend sync finds it once an order arrives through an ad link.');
        }

        return $this->json([
            'period' => $range->label,
            'currency' => 'BDT',
            'ads_page' => route('admin.ads.index', ['period' => $period]),
            'analysis_page' => route('admin.ads.analysis', ['period' => $period]),
            'meta_read_errors' => $report['errors'] ?: null,
            'data' => $this->data($report),
            'rule_based_suggestions' => collect($report['suggestions'])->map(fn ($s) => [
                'severity' => $s['severity'], 'title' => $s['title'], 'why' => $s['why'],
            ])->values()->all(),
        ]);
    }

    /** The page's numbers, trimmed to what an ads strategist needs. No customers. */
    protected function data(array $r): array
    {
        $num = fn (array $a) => collect($a)->only(self::FIGURES)->reject(fn ($v) => $v === null)->all()
            + (isset($a['verdict']) ? ['verdict' => $a['verdict'][0], 'verdict_why' => $a['verdict'][1]] : []);

        $campaigns = [];
        foreach ($r['campaigns'] as $c) {
            $campaigns[] = ['id' => $c['id'], 'name' => $c['name'], 'status' => $c['effective_status'], 'daily_budget' => $c['daily_budget'] ?? null]
                + $num($c)
                + ['adsets' => collect($c['adsets'])->map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'status' => $s['effective_status'], 'daily_budget' => $s['daily_budget'] ?? null]
                    + $num($s)
                    + ['ads' => collect($s['ads'])->take(12)->map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'status' => $a['effective_status']] + $num($a))->values()->all()])
                    ->values()->all()];
        }

        return [
            'account' => $r['account'] ? collect($r['account'])->only(['name', 'currency', 'status', 'owed', 'spend_cap'])->all() : null,
            'economics' => $r['economics'],
            'limits' => $r['limits'],
            'kept' => $r['kept'],
            'totals' => $num($r['totals']),
            'todays_budgets' => $r['pacing'],
            'campaigns' => $campaigns,
            'older_ads' => collect($r['older'])->take(8)->map(fn ($a) => ['name' => $a['name']] + $num($a))->values()->all(),
            'daily' => collect($r['trend'])->take(-30)->values()->all(),
            'ad_orders_by_hour_last_30_days' => $r['hours'],
            'audience_age_gender' => collect($r['breakdowns']['audience'] ?? [])->take(14)->values()->all(),
            'placements' => collect($r['breakdowns']['placements'] ?? [])->take(10)->values()->all(),
        ];
    }
}
