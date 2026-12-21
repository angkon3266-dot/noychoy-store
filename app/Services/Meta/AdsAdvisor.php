<?php

namespace App\Services\Meta;

use App\Models\AdSpendDay;
use App\Models\Order;
use App\Services\GrowthInsights;
use App\Support\AdVat;
use App\Support\DateRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Everything the Ads → Manage tab shows (owner, 2026-12-18; rebuilt
 * 2026-12-22): Meta's campaigns, ad sets and ads with their numbers, rolled
 * up, each judged, plus how today's budgets are being spent. Meta's side can
 * fail (token, network) without taking the page down: each part that failed
 * is named in `errors` and the rest still shows from the hourly spend sync
 * and our own orders.
 *
 * Meta's purchase count is the number of orders an ad brought (it also
 * credits the orders staff type in, matched on the buyer's number). Beside
 * it sits the same after cancellations — see AdOutcomes. Every judgement is
 * against the break-even cost per purchase: what a delivered order earns,
 * times the share of orders that get delivered.
 *
 * The older keys (`orders`, `cost_per_order`, `roas`, `profit_after_ads`)
 * are the orders here that carry the ad's own tag; the store connector's
 * ads_report still reads them.
 */
class AdsAdvisor
{
    public const SEVERITY = ['high' => 0, 'medium' => 1, 'good' => 2, 'info' => 3];

    /** Summed up a level: ad → ad set → campaign → account. */
    protected const SUMS = ['spend', 'meta_spend', 'impressions', 'clicks', 'meta_purchases', 'meta_value', 'orders', 'delivered',
        'refused', 'open', 'revenue', 'expected_revenue', 'gross_profit'];

    public function __construct(
        protected MetaAdsManager $ads,
        protected GrowthInsights $growth,
        protected AdOutcomes $outcomes,
    ) {}

    public function report(DateRange $range): array
    {
        $errors = [];
        $try = function (string $part, callable $fn, $fallback) use (&$errors) {
            try {
                return $fn();
            } catch (\Throwable $e) {
                $errors[$part] = $e->getMessage();
                Log::error('[ads] '.$part.' failed', ['error' => $e->getMessage()]);

                return $fallback;
            }
        };

        $account = $try('account', fn () => $this->ads->account(), null);
        $tree = $try('structure', fn () => $this->ads->structure(), ['campaigns' => [], 'adsets' => [], 'ads' => []]);
        $live = $try('insights', fn () => $this->ads->insights($range), []);
        $breakdowns = $try('breakdowns', fn () => $this->ads->breakdowns($range), ['audience' => [], 'placements' => []]);
        // Breakdowns are Meta's spend too: put the VAT on, as everywhere else here.
        $breakdowns = array_map(fn ($rows) => array_map(function ($r) {
            $gross = AdVat::gross((float) $r['spend']);

            return ['spend' => $gross, 'cost_per_purchase' => $r['meta_purchases'] > 0 ? round($gross / $r['meta_purchases']) : null] + $r;
        }, (array) $rows), $breakdowns);
        $ours = $this->growth->adReport($range);
        $econ = $ours['economics'];

        // What became of the orders: the kept share, for the account and per ad.
        $out = $this->outcomes->for($range);
        $share = $this->outcomes->scope($out)['share'];

        $byAd = [];
        foreach ($ours['rows'] as $r) {
            $byAd[(string) $r['ad_id']] = $r;
        }

        // Every ad worth a line: listed by Meta, or with money or orders here.
        $adIds = array_unique([...array_keys($tree['ads']), ...array_keys($live), ...array_keys($byAd)]);
        $ads = [];
        foreach ($adIds as $id) {
            $id = (string) $id;
            $meta = $tree['ads'][$id] ?? null;
            $row = $this->adRow($id, $meta, $live[$id] ?? null, $byAd[$id] ?? null);
            if ($meta === null && $row['spend'] <= 0 && $row['orders'] === 0) {
                continue;
            }
            $ads[$id] = $row;
        }

        $totals = self::blank();
        foreach ($ads as $a) {
            $totals = self::add($totals, $a);
        }
        $totals = self::finish(['m' => $totals], $share);
        $limits = AdsAnalysis::thresholds($econ, $totals);

        // Each ad after its own cancellations, and judged.
        foreach ($ads as $id => $a) {
            $ads[$id] = self::judge(AdOutcomes::net($a, AdOutcomes::forAds($out, [$id], $share)), $limits);
        }

        // Roll up: ad set → campaign. Ads Meta no longer lists (archived or
        // deleted) go under "Older ads".
        $adsets = [];
        foreach ($tree['adsets'] as $id => $s) {
            $adsets[$id] = $s + ['ads' => [], 'm' => self::blank()];
        }
        $campaigns = [];
        foreach ($tree['campaigns'] as $id => $c) {
            $campaigns[$id] = $c + ['adsets' => [], 'm' => self::blank()];
        }
        $older = [];
        foreach ($ads as $id => $a) {
            if ($a['adset_id'] !== null && isset($adsets[$a['adset_id']])) {
                $adsets[$a['adset_id']]['ads'][] = $a;
                $adsets[$a['adset_id']]['m'] = self::add($adsets[$a['adset_id']]['m'], $a);
            } else {
                $older[] = $a;
            }
        }
        $campaignAds = [];
        foreach ($adsets as $id => $s) {
            if ($s['campaign_id'] !== null && isset($campaigns[$s['campaign_id']])) {
                usort($s['ads'], fn ($x, $y) => [$y['running'], $y['spend']] <=> [$x['running'], $x['spend']]);
                $own = array_column($s['ads'], 'id');
                $campaignAds[$s['campaign_id']] = [...($campaignAds[$s['campaign_id']] ?? []), ...$own];
                $campaigns[$s['campaign_id']]['adsets'][] = self::judge(self::finish($s, AdOutcomes::forAds($out, $own, $share)), $limits);
                $campaigns[$s['campaign_id']]['m'] = self::merge($campaigns[$s['campaign_id']]['m'], $s['m']);
            }
        }
        $campaigns = array_map(fn ($c) => self::judge(self::finish($c, AdOutcomes::forAds($out, $campaignAds[$c['id']] ?? [], $share)), $limits), array_values($campaigns));
        foreach ($campaigns as &$c) {
            usort($c['adsets'], fn ($x, $y) => [$y['effective_status'] === 'ACTIVE', $y['spend']] <=> [$x['effective_status'] === 'ACTIVE', $x['spend']]);
            // Advantage campaign budget: the campaign holds it, not the sets.
            $c['cbo'] = ($c['daily_budget'] ?? 0) > 0 || ($c['lifetime_budget'] ?? 0) > 0;
        }
        unset($c);
        usort($campaigns, fn ($x, $y) => [$y['effective_status'] === 'ACTIVE', $y['spend'], $y['purchases']] <=> [$x['effective_status'] === 'ACTIVE', $x['spend'], $x['purchases']]);
        usort($older, fn ($x, $y) => [$y['spend'], $y['purchases']] <=> [$x['spend'], $x['purchases']]);

        // Busy: running or did something in the window. Quiet: paused and idle.
        $isBusy = fn ($c) => $c['effective_status'] === 'ACTIVE' || $c['spend'] > 0 || $c['purchases'] > 0 || $c['orders'] > 0;
        $busy = array_values(array_filter($campaigns, $isBusy));
        $quiet = array_values(array_filter($campaigns, fn ($c) => ! $isBusy($c)));

        return [
            'account' => $account,
            'account_id' => $this->ads->accountId(),
            'errors' => $errors,
            'live' => $live !== [],
            'economics' => $econ,
            'limits' => $limits,
            'kept' => $share + ['rate_pct' => $out['rate'] === null ? null : round($out['rate'] * 100, 1)],
            'totals' => $totals,
            'campaigns' => $busy,
            'quiet' => $quiet,
            'older' => array_slice($older, 0, 20),
            'pacing' => $this->pacing($tree),
            'suggestions' => $this->suggest($range, $ads, $adsets, $tree, $totals, $econ, $account),
            'trend' => $this->trend($range),
            'hours' => $this->hours(),
            'breakdowns' => $breakdowns,
            'sync' => MetaAdSpendSync::lastState(),
            'unmatched_orders' => $ours['unmatched_orders'] ?? 0,
            'vat_rate' => AdVat::rate(),
            'untagged_orders' => $ours['untagged_orders'] ?? 0,
            'deleted_ad_orders' => $ours['deleted_ad_orders'] ?? 0,
        ];
    }

    protected function adRow(string $id, ?array $meta, ?array $live, ?array $ours): array
    {
        // Live spend is Meta's pre-VAT figure; ours already carries the VAT.
        $metaSpend = (float) ($live['spend'] ?? $ours['meta_spend'] ?? 0.0);
        $spend = isset($live['spend']) ? AdVat::gross((float) $live['spend']) : (float) ($ours['spend'] ?? 0.0);
        $impressions = $live['impressions'] ?? $ours['impressions'] ?? 0;
        $clicks = $live['clicks'] ?? $ours['clicks'] ?? 0;
        $purchases = (int) ($live['meta_purchases'] ?? $ours['meta_purchases'] ?? 0);
        $value = (float) ($live['meta_value'] ?? $ours['meta_value'] ?? 0.0);

        return [
            'id' => $id,
            'name' => $meta['name'] ?? $ours['name'] ?? 'Ad '.$id,
            'campaign_name' => $ours['campaign'] ?? null,
            'adset_id' => $meta['adset_id'] ?? null,
            'campaign_id' => $meta['campaign_id'] ?? null,
            'status' => $meta['status'] ?? null,
            'effective_status' => $meta['effective_status'] ?? null,
            'running' => ($meta['effective_status'] ?? null) === 'ACTIVE',
            'thumb' => $meta['thumb'] ?? null,
            'spend' => (float) $spend,
            'meta_spend' => round($metaSpend, 2),
            'impressions' => (int) $impressions,
            'reach' => $live['reach'] ?? null,
            'frequency' => $live['frequency'] ?? null,
            'clicks' => (int) $clicks,
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null,
            'cpm' => $live['cpm'] ?? null,
            'add_to_cart' => $live['add_to_cart'] ?? null,
            'checkouts' => $live['checkouts'] ?? null,
            // Meta's count: the orders this ad brought.
            'meta_purchases' => $purchases,
            'meta_value' => round($value, 2),
            'purchases' => $purchases,
            'value' => round($value, 2),
            'cost_per_purchase' => $purchases > 0 && $spend > 0 ? round($spend / $purchases) : null,
            'meta_roas' => $spend > 0 && $value > 0 ? round($value / $spend, 2) : null,
            // Orders here carrying this ad's own tag.
            'orders' => (int) ($ours['orders'] ?? 0),
            'delivered' => (int) ($ours['delivered'] ?? 0),
            'refused' => (int) ($ours['refused'] ?? 0),
            'open' => (int) ($ours['open'] ?? 0),
            'revenue' => (float) ($ours['revenue'] ?? 0),
            'expected_revenue' => (float) ($ours['expected_revenue'] ?? 0),
            'gross_profit' => (float) ($ours['gross_profit'] ?? 0),
            'refused_pct' => $ours['refused_pct'] ?? null,
            'cost_per_order' => ($ours['orders'] ?? 0) > 0 && $spend > 0 ? round($spend / $ours['orders']) : null,
            'roas' => $spend > 0 ? round(($ours['expected_revenue'] ?? 0) / $spend, 2) : null,
            'profit_after_ads' => round((float) ($ours['gross_profit'] ?? 0) - $spend, 2),
        ];
    }

    protected static function blank(): array
    {
        return array_fill_keys(self::SUMS, 0) + ['running_ads' => 0, 'ads' => 0];
    }

    protected static function add(array $m, array $a): array
    {
        foreach (self::SUMS as $k) {
            $m[$k] += $a[$k];
        }
        $m['running_ads'] += $a['running'] ? 1 : 0;
        $m['ads']++;

        return $m;
    }

    protected static function merge(array $m, array $n): array
    {
        foreach ($m as $k => $v) {
            $m[$k] = $v + $n[$k];
        }

        return $m;
    }

    /**
     * Flatten a node's sums into it, with the ratios worked out and the same
     * after cancellations.
     */
    protected static function finish(array $node, array $share): array
    {
        $m = $node['m'];
        unset($node['m']);
        $spend = round($m['spend'], 2);
        $settled = $m['delivered'] + $m['refused'];

        return AdOutcomes::net($node + [
            'spend' => $spend,
            'meta_spend' => round($m['meta_spend'], 2),
            'impressions' => $m['impressions'],
            'clicks' => $m['clicks'],
            'ctr' => $m['impressions'] > 0 ? round($m['clicks'] / $m['impressions'] * 100, 2) : null,
            'meta_purchases' => $m['meta_purchases'],
            'meta_value' => round($m['meta_value'], 2),
            'purchases' => $m['meta_purchases'],
            'value' => round($m['meta_value'], 2),
            'cost_per_purchase' => $m['meta_purchases'] > 0 && $spend > 0 ? round($spend / $m['meta_purchases']) : null,
            'meta_roas' => $spend > 0 && $m['meta_value'] > 0 ? round($m['meta_value'] / $spend, 2) : null,
            'orders' => $m['orders'],
            'delivered' => $m['delivered'],
            'refused' => $m['refused'],
            'open' => $m['open'],
            'refused_pct' => $settled >= AdOutcomes::MIN_GROUP ? round($m['refused'] / $settled * 100, 1) : null,
            'revenue' => round($m['revenue'], 2),
            'expected_revenue' => round($m['expected_revenue'], 2),
            'gross_profit' => round($m['gross_profit'], 2),
            'cost_per_order' => $m['orders'] > 0 && $spend > 0 ? round($spend / $m['orders']) : null,
            'roas' => $spend > 0 ? round($m['expected_revenue'] / $spend, 2) : null,
            'profit_after_ads' => round($m['gross_profit'] - $spend, 2),
            'running_ads' => $m['running_ads'],
            'ad_count' => $m['ads'],
        ], $share);
    }

    /** Scale · Keep · Watch · Pause · Too early, as on the Analysis tab. */
    protected static function judge(array $row, array $limits): array
    {
        return $row + ['verdict' => AdsAnalysis::verdict($row, $limits)];
    }

    /**
     * How today's budgets are being spent: the daily budgets that are live
     * right now against what the hourly sync says has gone today, and how
     * much of the day has passed. Meta's figures, before VAT, like a budget.
     */
    protected function pacing(array $tree): ?array
    {
        $budget = 0.0;
        foreach ($tree['campaigns'] as $c) {
            if (($c['effective_status'] ?? null) === 'ACTIVE' && ($c['daily_budget'] ?? 0) > 0) {
                $budget += $c['daily_budget'];
            }
        }
        foreach ($tree['adsets'] as $s) {
            if (($s['effective_status'] ?? null) === 'ACTIVE' && ($s['daily_budget'] ?? 0) > 0) {
                $budget += $s['daily_budget'];
            }
        }
        if ($budget <= 0) {
            return null;
        }
        $now = now(DateRange::timezone());
        $spent = (float) AdSpendDay::query()->whereDate('date', $now->toDateString())->sum('spend');

        return [
            'budget' => round($budget),
            'spent' => round($spent),
            'pct' => (int) round($spent / $budget * 100),
            'day_pct' => (int) round(($now->hour * 60 + $now->minute) / 1440 * 100),
        ];
    }
    /**
     * The rules, for the store connector's report. Each suggestion says what
     * to do, why in numbers, and — when it is a pause, a switch-on or a
     * budget — carries the action. Judged on Meta's purchases.
     */
    protected function suggest(DateRange $range, array $ads, array $adsets, array $tree, array $totals, array $econ, ?array $account): array
    {
        $out = [];
        $breakeven = $econ['breakeven_cpo'];
        $target = $econ['target_cpo'];
        $days = $range->days() ?? 90;
        $per = $breakeven ? ' A purchase can cost up to '.money($breakeven).' before it loses money.' : '';

        if ($account && $account['status'] !== 1) {
            $out[] = ['severity' => 'high', 'title' => 'The ad account is not active',
                'why' => 'Meta reports the account as '.self::accountStatus($account['status']).'. No ad delivers until it is fixed in Ads Manager → Billing / Account quality.', 'action' => null];
        }
        if ($tree['campaigns'] !== [] && ! collect($tree['campaigns'])->contains('effective_status', 'ACTIVE')) {
            $out[] = ['severity' => 'info', 'title' => 'Nothing is running', 'why' => 'Every campaign is paused, so no new ad orders are coming.', 'action' => null];
        }

        $budgetDone = [];
        foreach ($ads as $a) {
            $pause = ['kind' => 'status', 'type' => 'ad', 'id' => $a['id'], 'name' => $a['name'], 'status' => 'PAUSED', 'label' => 'Pause ad'];
            $bought = $a['purchases'];
            $cost = $a['cost_per_purchase'];

            if ($a['running'] && $bought === 0 && $a['spend'] >= max(($breakeven ?? 600) * 1.5, 800)) {
                $out[] = ['severity' => 'high', 'title' => 'Pause “'.$a['name'].'”',
                    'why' => 'Spent '.money($a['spend']).' in this period without a single purchase.'.$per, 'action' => $pause, 'spend' => $a['spend']];

                continue;
            }
            if ($a['running'] && $breakeven && $bought >= 3 && $cost > $breakeven * 1.25) {
                $out[] = ['severity' => 'medium', 'title' => '“'.$a['name'].'” costs more than a purchase earns',
                    'why' => $bought.' purchases at '.money($cost).' each.'.$per.' Pause it, or give it a new creative.', 'action' => $pause, 'spend' => $a['spend']];

                continue;
            }
            if ($a['running'] && $a['refused_pct'] !== null && $a['refused_pct'] >= 40) {
                $out[] = ['severity' => 'medium', 'title' => '“'.$a['name'].'” brings orders that get cancelled',
                    'why' => $a['refused_pct'].'% of its settled orders were cancelled or returned ('.$a['refused'].' of '.($a['refused'] + $a['delivered']).'). Its buyers say yes and then don\'t take the parcel — check the audience and whether the ad over-promises.',
                    'action' => $pause, 'spend' => $a['spend']];

                continue;
            }
            if ($a['running'] && $a['frequency'] !== null && $a['frequency'] >= 3 && $days >= 7) {
                $out[] = ['severity' => 'medium', 'title' => '“'.$a['name'].'” is wearing out',
                    'why' => 'The same people have seen it '.number_format($a['frequency'], 1).' times on average. Results drop once an audience is tired of an ad: refresh the creative or widen the audience.', 'action' => null, 'spend' => $a['spend']];
            }
            if ($a['running'] && $a['impressions'] >= 4000 && $a['ctr'] !== null && $a['ctr'] < 0.8) {
                $out[] = ['severity' => 'info', 'title' => '“'.$a['name'].'” isn\'t getting clicks',
                    'why' => 'Only '.$a['ctr'].'% of '.number_format($a['impressions']).' views clicked through (around 1–2% is healthy). The first second of the video or the photo needs a stronger hook.', 'action' => null, 'spend' => $a['spend']];
            }

            // Winners: give their budget room, or switch them back on.
            $winner = $target && $bought >= 5 && $cost !== null && $cost <= $target
                && ($a['refused_pct'] === null || $a['refused_pct'] < 30);
            if ($winner && $a['running']) {
                $holder = $this->budgetHolder($a, $tree);
                if ($holder && ! isset($budgetDone[$holder['id']])) {
                    $budgetDone[$holder['id']] = true;
                    $new = (float) (ceil($holder['daily_budget'] * 1.2 / 50) * 50);
                    $out[] = ['severity' => 'good', 'title' => 'Give “'.$a['name'].'” more budget',
                        'why' => $bought.' purchases at '.money($cost).' each — well under the '.money($breakeven).' a purchase can cost. Raising its '.($holder['type'] === 'campaign' ? 'campaign' : 'ad set').' budget 20% ('.money($holder['daily_budget']).' → '.money($new).' a day) is a safe step.',
                        'action' => ['kind' => 'budget', 'type' => $holder['type'], 'id' => $holder['id'], 'name' => $holder['name'], 'amount' => $new, 'from' => $holder['daily_budget'], 'label' => 'Set '.money($new).'/day'],
                        'spend' => $a['spend']];
                }
            } elseif ($winner && $a['status'] === 'PAUSED') {
                $out[] = ['severity' => 'good', 'title' => 'Switch “'.$a['name'].'” back on',
                    'why' => 'It is paused, but brought '.$bought.' purchases at '.money($cost).' each in this period.',
                    'action' => ['kind' => 'status', 'type' => 'ad', 'id' => $a['id'], 'name' => $a['name'], 'status' => 'ACTIVE', 'label' => 'Switch on'], 'spend' => $a['spend']];
            }
        }

        if ($account && ($account['spend_cap'] ?? null) && ($account['amount_spent'] ?? 0) >= $account['spend_cap'] * 0.9) {
            $out[] = ['severity' => 'high', 'title' => 'The account spending limit is nearly reached',
                'why' => money($account['amount_spent']).' of the '.money($account['spend_cap']).' limit is spent. Ads stop at the limit — raise it in Ads Manager → Billing.', 'action' => null];
        }

        usort($out, fn ($x, $y) => [self::SEVERITY[$x['severity']], -($x['spend'] ?? 0)] <=> [self::SEVERITY[$y['severity']], -($y['spend'] ?? 0)]);

        return array_slice($out, 0, 12);
    }
    /** Whoever holds the ad's daily budget: its ad set, or the campaign (CBO). */
    protected function budgetHolder(array $ad, array $tree): ?array
    {
        $set = $tree['adsets'][$ad['adset_id']] ?? null;
        if ($set && ($set['daily_budget'] ?? 0) > 0) {
            return ['type' => 'adset', 'id' => $set['id'], 'name' => $set['name'], 'daily_budget' => $set['daily_budget']];
        }
        $campaign = $tree['campaigns'][$ad['campaign_id']] ?? null;
        if ($campaign && ($campaign['daily_budget'] ?? 0) > 0) {
            return ['type' => 'campaign', 'id' => $campaign['id'], 'name' => $campaign['name'], 'daily_budget' => $campaign['daily_budget']];
        }

        return null;
    }

    /** Day by day: what the ads cost and the orders that carried an ad's tag. */
    protected function trend(DateRange $range): array
    {
        $tz = 'Asia/Dhaka';
        $end = $range->isAllTime() ? now($tz) : $range->end->copy()->setTimezone($tz);
        $start = $range->isAllTime() ? $end->copy()->subDays(59) : $range->start->copy()->setTimezone($tz);
        if ($start->diffInDays($end) > 89) {
            $start = $end->copy()->subDays(89);
        }
        $start = $start->startOfDay();

        $spend = AdSpendDay::query()
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())
            ->selectRaw('date, SUM(spend) as spend')->groupBy('date')->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->date)->toDateString() => AdVat::gross((float) $r->spend)]);

        $orders = Order::query()
            ->whereNotNull('source_content')->where('source_content', '!=', '')
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->endOfDay()->utc()])
            ->get(['created_at', 'status']);
        $byDay = [];
        foreach ($orders as $o) {
            $d = $o->created_at->copy()->setTimezone($tz)->toDateString();
            $byDay[$d] = ($byDay[$d] ?? 0) + 1;
        }

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $days[] = ['date' => $key, 'spend' => round($spend[$key] ?? 0, 2), 'orders' => $byDay[$key] ?? 0];
        }

        return $days;
    }

    /** Ad orders by hour of the day (Dhaka), last 30 days: when buyers act. */
    protected function hours(): array
    {
        $hours = array_fill(0, 24, 0);
        Order::query()
            ->whereNotNull('source_content')->where('source_content', '!=', '')
            ->where('created_at', '>=', now()->subDays(30))
            ->get(['created_at'])
            ->each(function ($o) use (&$hours) {
                $hours[(int) $o->created_at->copy()->setTimezone('Asia/Dhaka')->format('G')]++;
            });

        return $hours;
    }

    public static function accountStatus(int $status): string
    {
        return match ($status) {
            1 => 'active',
            2 => 'disabled',
            3 => 'unsettled (a payment failed)',
            7 => 'pending risk review',
            8 => 'pending settlement',
            9 => 'in a grace period',
            100 => 'pending closure',
            101 => 'closed',
            default => 'status '.$status,
        };
    }
}
