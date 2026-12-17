<?php

namespace App\Mcp\Tools\Ads;

use App\Mcp\ToolError;
use App\Mcp\Tools\StoreTool;
use App\Services\Ai\AdsAnalyst;
use App\Services\Meta\AdsAdvisor;
use App\Support\DateRange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * The Ads page's numbers for Claude (owner, 2026-12-17: "ask you to read the
 * data and put recommendations there"). The same report the page and its
 * OpenAI read use, so all three agree. Read-only: nothing here touches Meta.
 */
#[IsReadOnly]
class AdsReport extends StoreTool
{
    public const PERIODS = ['today', 'yesterday', '7d', '30d', 'month', 'last_month'];

    protected ?string $section = 'ads';

    protected string $name = 'ads_report';

    protected string $description = 'Meta (Facebook/Instagram) ads for a period, joined to the real orders each ad brought to this cash-on-delivery shop: '
        .'campaigns → ad sets → ads with id, status, daily budget, spend, CTR, frequency, Meta\'s own purchase count, and the shop\'s orders, delivered, refused, open, cost per order, expected return (roas) and profit after ads. '
        .'Also: economics.breakeven_cpo (the most an order can cost before it loses money), totals, day-by-day spend vs ad orders, ad orders by hour (Dhaka), age/gender and placement breakdowns, the page\'s own rule-based suggestions, and the last saved recommendation. '
        .'spend includes the VAT Meta bills on top (vat_rate, 15%); meta_spend is the pre-VAT figure Ads Manager shows. '
        .'Judge ads on orders/delivered/refused, not meta_purchases (Meta also counts untagged_orders and deleted_ad_orders). Use the ids with post_ads_recommendations.';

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
        $last = AdsAnalyst::last();

        return $this->json([
            'period' => $range->label,
            'currency' => 'BDT',
            'ads_page' => route('admin.ads.index', ['period' => $period]),
            'meta_read_errors' => $report['errors'] ?: null,
            'data' => app(AdsAnalyst::class)->context($report),
            'rule_based_suggestions' => collect($report['suggestions'])->map(fn ($s) => [
                'severity' => $s['severity'], 'title' => $s['title'], 'why' => $s['why'],
            ])->values()->all(),
            'last_recommendation' => $last ? [
                'from' => ($last['source'] ?? 'openai') === 'claude' ? 'Claude' : 'OpenAI',
                'at' => $last['at'], 'period' => $last['period'] ?? null, 'summary' => $last['summary'],
            ] : null,
            'how_to_recommend' => 'Call post_ads_recommendations with a summary and 3–7 actions. For pause/resume give target_type + target_id from this data; for a budget change give an ad set or campaign that has a daily_budget, and the new daily budget in taka (at most 3× the current one; 20–30% steps are safest). The owner confirms every change on the Ads page.',
        ]);
    }
}
