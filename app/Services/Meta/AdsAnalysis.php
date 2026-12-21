<?php

namespace App\Services\Meta;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\GrowthInsights;
use App\Services\Meta\Exceptions\MetaApiException;
use App\Support\AdVat;
use App\Support\DateRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Ads → Analysis (owner, 2026-12-21: "pull full data from Meta and make every
 * possible analysis here for me to review and adjust"). Everything Meta will
 * tell us about the ad account over a window, cut every useful way, next to
 * the orders the ads really brought here:
 *
 *   this period against the one before · the funnel from view to delivered
 *   order · day by day and by weekday · age × gender, region, device,
 *   placement and hour of day · every ad's creative numbers (hook, hold,
 *   rankings) with a verdict · which ads are tiring (last 7 days against the
 *   7 before) · each ad set's learning state and budget · what ad buyers buy,
 *   where they live, and whether they are new.
 *
 * Meta is read in one or two Graph batch calls (one HTTP round trip carries up
 * to eight reads) and cached like the Ads page. Any read Meta refuses only
 * blanks its own section, named in `errors`.
 *
 * Money is VAT-inclusive throughout, as on the Ads page: Meta reports spend
 * before the 15% VAT that the card is charged.
 */
class AdsAnalysis
{
    public const AGES = ['18-24', '25-34', '35-44', '45-54', '55-64', '65+'];

    /** Breakdown key → Meta's `breakdowns` value. */
    public const BREAKDOWNS = [
        'age' => 'age',
        'gender' => 'gender',
        'age_gender' => 'age,gender',
        'region' => 'region',
        'device' => 'device_platform',
        'placement' => 'publisher_platform,platform_position',
        'hour' => 'hourly_stats_aggregated_by_audience_time_zone',
    ];

    protected const BASE = 'spend,impressions,inline_link_clicks,actions,action_values';

    protected const AD_BASIC = 'ad_id,ad_name,adset_id,adset_name,campaign_name,spend,impressions,reach,frequency,inline_link_clicks,actions,action_values';

    /** Video depth and Meta's three rankings: dropped if Meta refuses them. */
    protected const AD_EXTRA = 'video_thruplay_watched_actions,video_p25_watched_actions,video_p50_watched_actions,video_p75_watched_actions,video_p100_watched_actions,quality_ranking,engagement_rate_ranking,conversion_rate_ranking';

    protected const PURCHASE = ['offsite_conversion.fb_pixel_purchase', 'omni_purchase', 'purchase'];

    protected const BATCH = 8;

    public function __construct(
        protected MetaGraphClient $graph,
        protected MetaAdsManager $ads,
        protected GrowthInsights $growth,
    ) {}

    public function forget(): void
    {
        Cache::forever('ads.an.gen', (int) Cache::get('ads.an.gen', 0) + 1);
    }

    public function report(DateRange $range): array
    {
        $act = $this->ads->accountId();
        $econ = $this->growth->adReport($range)['economics'] ?? [];
        if ($act === null) {
            return ['account_id' => null, 'errors' => [], 'economics' => $econ];
        }

        $key = 'ads.an.'.(int) Cache::get('ads.an.gen', 0).'.'.$act.'.'.$range->cacheKey();
        $raw = Cache::get($key);
        if ($raw === null) {
            $raw = $this->read($act, $range);
            // A read that failed outright is not kept: the next visit retries.
            if (count($raw['errors']) < count($raw['parts'])) {
                Cache::put($key, $raw, $this->ads->ttl($range));
            }
        }

        return $this->build($range, $raw, $econ);
    }

    // ── Reading Meta ────────────────────────────────────────────────────────

    /**
     * Every read the page needs, as one set of Graph batch calls.
     *
     * @return array{parts: array<string, array>, errors: array<string, string>, at: string}
     */
    protected function read(string $act, DateRange $range): array
    {
        $tz = 'Asia/Dhaka';
        $win = $this->ads->window($range);
        $prev = $range->previous();
        $today = now($tz)->startOfDay();

        // Day by day: the window, at most the last 90 days of it.
        $dailyEnd = $range->isAllTime() ? $today->copy() : $range->end->copy()->setTimezone($tz);
        $dailyStart = $range->isAllTime() ? $dailyEnd->copy()->subDays(89) : $range->start->copy()->setTimezone($tz);
        if ($dailyStart->diffInDays($dailyEnd) > 89) {
            $dailyStart = $dailyEnd->copy()->subDays(89);
        }
        $span = fn (Carbon $a, Carbon $b) => ['time_range' => json_encode(['since' => $a->toDateString(), 'until' => $b->toDateString()])];

        $reads = [
            'summary' => [$act.'/insights', $win + ['fields' => self::BASE.',reach,frequency']],
            'daily' => [$act.'/insights', $span($dailyStart, $dailyEnd) + ['fields' => self::BASE.',reach', 'time_increment' => 1, 'limit' => 100]],
            'ads' => [$act.'/insights', $win + ['level' => 'ad', 'fields' => self::AD_BASIC.','.self::AD_EXTRA, 'limit' => 200]],
            'adsets' => [$act.'/adsets', [
                'fields' => 'id,name,campaign_id,status,effective_status,daily_budget,lifetime_budget,optimization_goal,bid_strategy,learning_stage_info,targeting{age_min,age_max,genders,targeting_automation}',
                'effective_status' => json_encode(['ACTIVE', 'PAUSED', 'CAMPAIGN_PAUSED', 'WITH_ISSUES', 'IN_PROCESS']),
                'limit' => 100,
            ]],
            'adset_ins' => [$act.'/insights', $win + ['level' => 'adset', 'fields' => 'adset_id,'.self::BASE.',frequency', 'limit' => 200]],
            // Fatigue is always the last 7 full days against the 7 before them.
            'week_now' => [$act.'/insights', $span($today->copy()->subDays(7), $today->copy()->subDay()) + ['level' => 'ad', 'fields' => 'ad_id,ad_name,'.self::BASE.',frequency', 'limit' => 200]],
            'week_before' => [$act.'/insights', $span($today->copy()->subDays(14), $today->copy()->subDays(8)) + ['level' => 'ad', 'fields' => 'ad_id,'.self::BASE.',frequency', 'limit' => 200]],
        ];
        if ($prev !== null) {
            $reads['previous'] = [$act.'/insights', $this->ads->window($prev) + ['fields' => self::BASE.',reach,frequency']];
        }
        foreach (self::BREAKDOWNS as $k => $b) {
            $reads['by_'.$k] = [$act.'/insights', $win + ['fields' => self::BASE, 'breakdowns' => $b, 'limit' => 200]];
        }

        [$parts, $errors] = $this->batch($reads);

        // The creative fields are the likeliest to be refused (an older Graph
        // version, an app without them): ask again without them.
        if (isset($errors['ads'])) {
            try {
                $parts['ads'] = $this->ads->pages($act.'/insights', $win + ['level' => 'ad', 'fields' => self::AD_BASIC], 3);
                unset($errors['ads']);
            } catch (\Throwable $e) {
                $errors['ads'] = $e->getMessage();
            }
        }

        foreach ($errors as $part => $message) {
            Log::warning('[ads-analysis] '.$part.' failed', ['error' => $message]);
        }

        return ['parts' => $parts, 'errors' => $errors, 'at' => now()->toIso8601String(), 'daily_from' => $dailyStart->toDateString(), 'daily_to' => $dailyEnd->toDateString()];
    }

    /**
     * Send the reads as Graph batch requests. A read whose answer runs past
     * one page is finished with ordinary requests.
     *
     * @param  array<string, array{0: string, 1: array}>  $reads
     * @return array{0: array<string, array>, 1: array<string, string>}
     */
    protected function batch(array $reads): array
    {
        $parts = [];
        $errors = [];
        foreach (array_chunk($reads, self::BATCH, true) as $chunk) {
            $payload = [];
            foreach ($chunk as [$path, $params]) {
                $payload[] = ['method' => 'GET', 'relative_url' => $path.'?'.http_build_query($params)];
            }
            try {
                $answers = $this->graph->request('POST', '', ['batch' => json_encode($payload), 'include_headers' => 'false']);
            } catch (\Throwable $e) {
                foreach (array_keys($chunk) as $name) {
                    $errors[$name] = $e->getMessage();
                }

                continue;
            }

            foreach (array_keys($chunk) as $i => $name) {
                $answer = $answers[$i] ?? null;
                $body = is_array($answer) ? json_decode((string) ($answer['body'] ?? ''), true) : null;
                if (! is_array($answer) || (int) ($answer['code'] ?? 0) !== 200 || ! is_array($body) || isset($body['error'])) {
                    $errors[$name] = (string) ($body['error']['message'] ?? 'Meta gave no answer for this part.');

                    continue;
                }
                $rows = $body['data'] ?? [];
                $after = $body['paging']['cursors']['after'] ?? null;
                if (! empty($body['paging']['next']) && $after) {
                    try {
                        [$path, $params] = $chunk[$name];
                        $rows = [...$rows, ...$this->ads->pages($path, $params + ['after' => $after], 4)];
                    } catch (MetaApiException $e) {
                        // Keep the first page; say the rest is missing.
                        $errors[$name.'_more'] = $e->getMessage();
                    }
                }
                $parts[$name] = $rows;
            }
        }

        return [$parts, $errors];
    }

    // ── Working it out ──────────────────────────────────────────────────────

    protected function build(DateRange $range, array $raw, array $econ): array
    {
        $p = $raw['parts'];
        $ours = $this->growth->adReport($range);
        $oursPrev = ($prev = $range->previous()) ? $this->growth->adReport($prev) : null;

        $now = isset($p['summary'][0]) ? self::metrics($p['summary'][0]) : null;
        $before = isset($p['previous'][0]) ? self::metrics($p['previous'][0]) : null;

        $breakdowns = [];
        foreach (array_keys(self::BREAKDOWNS) as $k) {
            $breakdowns[$k] = isset($p['by_'.$k]) ? $this->breakdown($k, $p['by_'.$k]) : null;
        }

        $ads = isset($p['ads']) ? $this->scoreboard($p['ads'], $ours, $econ) : null;
        $daily = isset($p['daily']) ? $this->daily($p['daily'], $raw['daily_from'], $raw['daily_to']) : null;

        $out = [
            'account_id' => $this->ads->accountId(),
            'errors' => array_filter($raw['errors'], fn ($k) => ! str_ends_with($k, '_more'), ARRAY_FILTER_USE_KEY),
            'read_at' => $raw['at'],
            'economics' => $econ,
            'thresholds' => $this->thresholds($econ, $ours['totals'] ?? null),
            'compare' => $this->compare($now, $before, $ours['totals'] ?? null, $oursPrev['totals'] ?? null),
            'funnel' => $now ? $this->funnel($now, $ours['totals'] ?? null) : null,
            'daily' => $daily,
            'weekdays' => $daily ? $this->weekdays($daily) : null,
            'breakdowns' => $breakdowns,
            'matrix' => $breakdowns['age_gender'] ? $this->matrix($breakdowns['age_gender']) : null,
            'ads' => $ads,
            'concentration' => $ads ? $this->concentration($ads) : null,
            'fatigue' => isset($p['week_now'], $p['week_before']) ? $this->fatigue($p['week_now'], $p['week_before']) : null,
            'adsets' => isset($p['adsets']) ? $this->adsets($p['adsets'], $p['adset_ins'] ?? []) : null,
            'buyers' => $this->buyers($range),
        ];
        $out['findings'] = $this->findings($out, $now);

        return $out;
    }

    /**
     * One row of Meta's numbers made whole: VAT on, actions picked out, every
     * rate worked out. Null where the base is zero, never a divide-by-zero.
     */
    public static function metrics(array $r): array
    {
        $acts = collect($r['actions'] ?? [])->pluck('value', 'action_type');
        $vals = collect($r['action_values'] ?? [])->pluck('value', 'action_type');
        $pick = fn ($map, array $types) => (float) (collect($types)->map(fn ($t) => $map[$t] ?? null)->first(fn ($v) => $v !== null) ?? 0);
        $first = fn (string $field) => isset($r[$field][0]['value']) ? (float) $r[$field][0]['value'] : null;

        $metaSpend = (float) ($r['spend'] ?? 0);
        $spend = AdVat::gross($metaSpend);
        $impressions = (int) ($r['impressions'] ?? 0);
        $clicks = (int) ($r['inline_link_clicks'] ?? 0);
        $lpv = (int) $pick($acts, ['landing_page_view', 'omni_landing_page_view']);
        $atc = (int) $pick($acts, ['offsite_conversion.fb_pixel_add_to_cart', 'omni_add_to_cart', 'add_to_cart']);
        $checkouts = (int) $pick($acts, ['offsite_conversion.fb_pixel_initiate_checkout', 'omni_initiated_checkout', 'initiate_checkout']);
        $purchases = (int) round($pick($acts, self::PURCHASE));
        $value = round($pick($vals, self::PURCHASE), 2);
        $views3s = (int) ($acts['video_view'] ?? 0);
        $thruplay = $first('video_thruplay_watched_actions');
        $div = fn ($a, $b, $x = 1, $dp = 2) => $b > 0 ? round($a / $b * $x, $dp) : null;

        return [
            'spend' => $spend,
            'meta_spend' => round($metaSpend, 2),
            'impressions' => $impressions,
            'reach' => isset($r['reach']) ? (int) $r['reach'] : null,
            'frequency' => isset($r['frequency']) ? round((float) $r['frequency'], 2) : null,
            'clicks' => $clicks,
            'landing_views' => $lpv,
            'add_to_cart' => $atc,
            'checkouts' => $checkouts,
            'purchases' => $purchases,
            'value' => $value,
            'video_3s' => $views3s,
            'thruplay' => $thruplay === null ? null : (int) $thruplay,
            'p25' => $first('video_p25_watched_actions'),
            'p50' => $first('video_p50_watched_actions'),
            'p75' => $first('video_p75_watched_actions'),
            'p100' => $first('video_p100_watched_actions'),
            'ctr' => $div($clicks, $impressions, 100),
            'cpm' => $div($spend, $impressions, 1000, 0),
            'cpc' => $div($spend, $clicks, 1, 1),
            'cost_per_lpv' => $div($spend, $lpv, 1, 1),
            'cost_per_atc' => $div($spend, $atc, 1, 0),
            'cost_per_checkout' => $div($spend, $checkouts, 1, 0),
            'cost_per_purchase' => $div($spend, $purchases, 1, 0),
            'roas' => $div($value, $spend),
            'aov' => $div($value, $purchases, 1, 0),
            'lpv_rate' => $div($lpv, $clicks, 100, 1),
            'atc_rate' => $div($atc, $lpv ?: $clicks, 100, 1),
            'checkout_rate' => $div($checkouts, $atc, 100, 1),
            'purchase_rate' => $div($purchases, $checkouts, 100, 1),
            'conversion_rate' => $div($purchases, $clicks, 100, 2),
            // Hook: of everyone shown the ad, how many watched 3 seconds.
            // Hold: of those, how many stayed to a ThruPlay (15s or the end).
            'hook_rate' => $views3s > 0 ? $div($views3s, $impressions, 100, 1) : null,
            'hold_rate' => $views3s > 0 && $thruplay !== null ? $div($thruplay, $views3s, 100, 1) : null,
        ];
    }

    /**
     * The thresholds every verdict on the page uses: the shop's break-even
     * cost per order when the orders give one, else the account's own
     * average (so "good" means better than usual, not profitable).
     */
    protected function thresholds(array $econ, ?array $totals): array
    {
        if (! empty($econ['breakeven_cpo'])) {
            return ['basis' => 'breakeven', 'good' => (float) $econ['target_cpo'], 'limit' => (float) $econ['breakeven_cpo']];
        }
        $avg = ($totals['orders'] ?? 0) > 0 && ($totals['spend'] ?? 0) > 0 ? $totals['spend'] / $totals['orders'] : null;

        return $avg === null
            ? ['basis' => 'none', 'good' => null, 'limit' => null]
            : ['basis' => 'average', 'good' => round($avg * 0.8), 'limit' => round($avg * 1.3)];
    }

    /** This period against the one before, Meta's side and ours. */
    protected function compare(?array $now, ?array $before, ?array $ours, ?array $oursPrev): ?array
    {
        if ($now === null) {
            return null;
        }
        $o = fn (?array $t, string $k) => $t === null ? null : ($t[$k] ?? null);
        // Meta's live spend for the window when it came back, else the hourly sync's.
        $spent = fn (?array $t, ?array $m) => (float) ($m['spend'] ?? 0) > 0 ? (float) $m['spend'] : (float) ($t['spend'] ?? 0);
        $cpo = fn (?array $t, ?array $m) => $t && ($t['orders'] ?? 0) > 0 && $spent($t, $m) > 0 ? round($spent($t, $m) / $t['orders']) : null;
        $roas = fn (?array $t, ?array $m) => $t && $spent($t, $m) > 0 ? round(($t['expected_revenue'] ?? 0) / $spent($t, $m), 2) : null;

        // [label, now, before, format, higher is better?]
        $rows = [
            ['Spent (with VAT)', $now['spend'], $before['spend'] ?? null, 'money', null],
            ['People reached', $now['reach'], $before['reach'] ?? null, 'int', true],
            ['Views', $now['impressions'], $before['impressions'] ?? null, 'int', true],
            ['Seen per person', $now['frequency'], $before['frequency'] ?? null, 'x', false],
            ['Cost per 1,000 views', $now['cpm'], $before['cpm'] ?? null, 'money', false],
            ['Link clicks', $now['clicks'], $before['clicks'] ?? null, 'int', true],
            ['Click-through rate', $now['ctr'], $before['ctr'] ?? null, 'pct', true],
            ['Cost per click', $now['cpc'], $before['cpc'] ?? null, 'money1', false],
            ['Added to cart', $now['add_to_cart'], $before['add_to_cart'] ?? null, 'int', true],
            ['Started checkout', $now['checkouts'], $before['checkouts'] ?? null, 'int', true],
            ['Purchases (Meta)', $now['purchases'], $before['purchases'] ?? null, 'int', true],
            ['Cost per purchase (Meta)', $now['cost_per_purchase'], $before['cost_per_purchase'] ?? null, 'money', false],
            ['Return (Meta)', $now['roas'], $before['roas'] ?? null, 'x', true],
            ['Orders here from ads', $o($ours, 'orders'), $o($oursPrev, 'orders'), 'int', true],
            ['Cost per real order', $cpo($ours, $now), $cpo($oursPrev, $before), 'money', false],
            ['Real return', $roas($ours, $now), $roas($oursPrev, $before), 'x', true],
        ];

        return array_map(function ($r) {
            [$label, $a, $b, $fmt, $up] = $r;
            $change = $a !== null && $b !== null && (float) $b != 0.0 ? round(((float) $a - (float) $b) / abs((float) $b) * 100) : null;
            $tone = $change === null || $up === null || abs($change) < 5 ? 'flat' : ((($change > 0) === $up) ? 'good' : 'bad');

            return compact('label', 'a', 'b', 'fmt', 'change', 'tone');
        }, $rows);
    }

    /**
     * From a view to a delivered parcel. Each step says how many made it from
     * the step before, against a rough healthy range for a small shop.
     */
    protected function funnel(array $m, ?array $ours): array
    {
        $steps = [
            ['Views', $m['impressions'], null, null],
            ['Link clicks', $m['clicks'], [1.0, 2.0], 'Of views. Under 1%: the photo or first second isn\'t stopping thumbs.'],
            ['Landed on the site', $m['landing_views'], [60.0, 85.0], 'Of clicks. Low: the page loads slowly or clicks are accidental.'],
            ['Added to cart', $m['add_to_cart'], [5.0, 12.0], 'Of visits. Low: price, photos or the product page aren\'t convincing.'],
            ['Started checkout', $m['checkouts'], [40.0, 70.0], 'Of carts. Low: delivery charge or surprise costs.'],
            ['Purchased (Meta)', $m['purchases'], [40.0, 70.0], 'Of checkouts. Low: the checkout form loses people — call them back.'],
        ];
        if ($ours !== null) {
            $steps[] = ['Orders here', (int) ($ours['orders'] ?? 0), null, 'Orders carrying an ad\'s tag. Meta also counts buyers who saw an ad and came back another way.'];
            $steps[] = ['Delivered', (int) ($ours['delivered'] ?? 0), null, 'Settled so far; recent orders are still on the way.'];
        }

        $out = [];
        $prev = null;
        foreach ($steps as $i => [$label, $count, $healthy, $note]) {
            $rate = $prev !== null && $prev > 0 ? round($count / $prev * 100, $count / $prev < 0.1 ? 2 : 1) : null;
            $out[] = [
                'label' => $label,
                'count' => (int) $count,
                'rate' => $i === 0 ? null : $rate,
                'cost' => $count > 0 && $i > 0 ? round($m['spend'] / $count, $count > 1000 ? 1 : 0) : null,
                'healthy' => $healthy,
                'tone' => $healthy === null || $rate === null ? 'flat' : ($rate < $healthy[0] ? 'bad' : ($rate >= $healthy[1] ? 'good' : 'flat')),
                'note' => $note,
                'width' => $m['impressions'] > 0 ? max(0.6, round(log10(max(1, $count)) / log10(max(10, $m['impressions'])) * 100, 1)) : 0,
            ];
            $prev = $count;
        }

        return $out;
    }

    protected function daily(array $rows, string $from, string $to): array
    {
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[(string) ($r['date_start'] ?? '')] = self::metrics($r);
        }
        $orders = [];
        Order::query()->whereNotNull('source_content')->where('source_content', '!=', '')
            ->whereBetween('created_at', [Carbon::parse($from, 'Asia/Dhaka')->startOfDay()->utc(), Carbon::parse($to, 'Asia/Dhaka')->endOfDay()->utc()])
            ->get(['created_at'])
            ->each(function ($o) use (&$orders) {
                $d = $o->created_at->copy()->setTimezone('Asia/Dhaka')->toDateString();
                $orders[$d] = ($orders[$d] ?? 0) + 1;
            });

        $out = [];
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $k = $d->toDateString();
            $m = $byDate[$k] ?? self::metrics([]);
            $out[] = ['date' => $k, 'orders' => $orders[$k] ?? 0] + $m;
        }

        return $out;
    }

    protected function weekdays(array $daily): array
    {
        $w = [];
        foreach ($daily as $d) {
            $k = (int) Carbon::parse($d['date'])->format('N');
            $w[$k] ??= ['spend' => 0.0, 'impressions' => 0, 'clicks' => 0, 'purchases' => 0, 'value' => 0.0, 'orders' => 0, 'days' => 0];
            foreach (['spend', 'impressions', 'clicks', 'purchases', 'value', 'orders'] as $f) {
                $w[$k][$f] += $d[$f];
            }
            $w[$k]['days']++;
        }
        ksort($w);
        $out = [];
        foreach ($w as $k => $s) {
            $out[] = $s + [
                'label' => Carbon::create(2026, 12, 13 + $k)->format('l'), // 14 Dec 2026 is a Monday
                'ctr' => $s['impressions'] > 0 ? round($s['clicks'] / $s['impressions'] * 100, 2) : null,
                'cost_per_purchase' => $s['purchases'] > 0 ? round($s['spend'] / $s['purchases']) : null,
                'cost_per_order' => $s['orders'] > 0 ? round($s['spend'] / $s['orders']) : null,
                'roas' => $s['spend'] > 0 ? round($s['value'] / $s['spend'], 2) : null,
            ];
        }

        return $out;
    }

    /**
     * One breakdown's rows with their share of the money and of the sales:
     * a row taking 30% of the spend for 10% of the purchases is overfed.
     */
    protected function breakdown(string $kind, array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $m = self::metrics($r);
            if ($m['spend'] <= 0 && $m['impressions'] === 0) {
                continue;
            }
            $out[] = ['label' => self::label($kind, $r), 'key' => self::rowKey($kind, $r)] + $m;
        }
        $spend = array_sum(array_column($out, 'spend'));
        $purchases = array_sum(array_column($out, 'purchases'));
        foreach ($out as &$row) {
            $row['spend_share'] = $spend > 0 ? round($row['spend'] / $spend * 100, 1) : null;
            $row['purchase_share'] = $purchases > 0 ? round($row['purchases'] / $purchases * 100, 1) : null;
            // 1.0 = sells exactly its share; 2.0 = twice its share; 0.5 = half.
            $row['index'] = $row['spend_share'] > 0 && $row['purchase_share'] !== null ? round($row['purchase_share'] / $row['spend_share'], 2) : null;
        }
        unset($row);

        if ($kind === 'hour') {
            usort($out, fn ($a, $b) => (int) $a['key'] <=> (int) $b['key']);
        } elseif ($kind === 'age') {
            usort($out, fn ($a, $b) => array_search($a['key'], self::AGES) <=> array_search($b['key'], self::AGES));
        } else {
            usort($out, fn ($a, $b) => $b['spend'] <=> $a['spend']);
        }

        return $out;
    }

    protected static function label(string $kind, array $r): string
    {
        return match ($kind) {
            'age' => (string) ($r['age'] ?? '?'),
            'gender' => self::gender($r['gender'] ?? null),
            'age_gender' => self::gender($r['gender'] ?? null).' '.($r['age'] ?? ''),
            'region' => preg_replace('/ (Division|District)$/', '', (string) ($r['region'] ?? 'Unknown')),
            'device' => match ($r['device_platform'] ?? '') {
                'mobile_app' => 'Phone app', 'mobile_web' => 'Phone browser', 'desktop' => 'Computer',
                default => ucfirst(str_replace('_', ' ', (string) ($r['device_platform'] ?? 'Unknown'))),
            },
            'placement' => ucfirst((string) ($r['publisher_platform'] ?? '')).' · '.str_replace(['_', 'facebook ', 'instagram '], [' ', '', ''], (string) ($r['platform_position'] ?? '')),
            'hour' => Carbon::createFromTime((int) substr((string) ($r['hourly_stats_aggregated_by_audience_time_zone'] ?? '0'), 0, 2))->format('g a'),
            default => '?',
        };
    }

    protected static function rowKey(string $kind, array $r): string
    {
        return match ($kind) {
            'age' => (string) ($r['age'] ?? ''),
            'gender' => (string) ($r['gender'] ?? ''),
            'age_gender' => ($r['gender'] ?? '').'|'.($r['age'] ?? ''),
            'hour' => (string) (int) substr((string) ($r['hourly_stats_aggregated_by_audience_time_zone'] ?? '0'), 0, 2),
            default => self::label($kind, $r),
        };
    }

    protected static function gender(?string $g): string
    {
        return match ($g) {
            'female' => 'Women', 'male' => 'Men', default => 'Unknown',
        };
    }

    /** Age × gender as a grid, for the heat map. */
    protected function matrix(array $rows): array
    {
        $cells = [];
        foreach ($rows as $r) {
            [$g, $age] = array_pad(explode('|', $r['key']), 2, '');
            if (! in_array($age, self::AGES, true) || ! in_array($g, ['female', 'male'], true)) {
                continue;
            }
            $cells[$g][$age] = $r;
        }

        return ['ages' => self::AGES, 'genders' => ['female' => 'Women', 'male' => 'Men'], 'cells' => $cells];
    }

    /**
     * Every ad with spend in the window: Meta's creative numbers next to the
     * orders it really brought, and a verdict against the thresholds.
     */
    protected function scoreboard(array $rows, array $ours, array $econ): array
    {
        $tree = [];
        try {
            $tree = $this->ads->structure()['ads'];
        } catch (\Throwable) {
            // Names come with the insights anyway; only status and thumbnails go.
        }
        $byAd = collect($ours['rows'] ?? [])->keyBy(fn ($r) => (string) $r['ad_id']);
        $t = $this->thresholds($econ, $ours['totals'] ?? null);

        $out = [];
        foreach ($rows as $r) {
            $id = (string) ($r['ad_id'] ?? '');
            $m = self::metrics($r);
            if ($id === '' || ($m['spend'] <= 0 && $m['impressions'] === 0)) {
                continue;
            }
            $o = $byAd[$id] ?? [];
            $meta = $tree[$id] ?? null;
            $orders = (int) ($o['orders'] ?? 0);
            $row = [
                'id' => $id,
                'name' => (string) ($r['ad_name'] ?? $meta['name'] ?? $id),
                'adset' => (string) ($r['adset_name'] ?? ''),
                'campaign' => (string) ($r['campaign_name'] ?? ''),
                'status' => $meta['status'] ?? null,
                'effective_status' => $meta['effective_status'] ?? null,
                'running' => ($meta['effective_status'] ?? null) === 'ACTIVE',
                'thumb' => $meta['thumb'] ?? null,
                'is_video' => $m['video_3s'] > 0,
                'quality' => self::ranking($r['quality_ranking'] ?? null),
                'engagement' => self::ranking($r['engagement_rate_ranking'] ?? null),
                'conversion' => self::ranking($r['conversion_rate_ranking'] ?? null),
                'orders' => $orders,
                'delivered' => (int) ($o['delivered'] ?? 0),
                'refused' => (int) ($o['refused'] ?? 0),
                'refused_pct' => $o['refused_pct'] ?? null,
                'expected_revenue' => (float) ($o['expected_revenue'] ?? 0),
                'cost_per_order' => $orders > 0 && $m['spend'] > 0 ? round($m['spend'] / $orders) : null,
                'real_roas' => $m['spend'] > 0 ? round((float) ($o['expected_revenue'] ?? 0) / $m['spend'], 2) : null,
            ] + $m;
            $row['verdict'] = self::verdict($row, $t);
            $out[] = $row;
        }
        usort($out, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        return $out;
    }

    protected static function ranking(?string $r): ?string
    {
        return match ($r) {
            'ABOVE_AVERAGE' => 'Above average',
            'AVERAGE' => 'Average',
            'BELOW_AVERAGE_35' => 'Bottom 35%',
            'BELOW_AVERAGE_20' => 'Bottom 20%',
            'BELOW_AVERAGE_10' => 'Bottom 10%',
            default => null, // UNKNOWN: under ~500 views, Meta won't rank it
        };
    }

    /**
     * Scale · Keep · Watch · Pause · Too early, on real orders first and on
     * Meta's purchases when no order here carries the ad's tag yet.
     *
     * @return array{0: string, 1: string} [verdict, reason]
     */
    public static function verdict(array $a, array $t): array
    {
        $good = $t['good'];
        $limit = $t['limit'];
        $results = $a['orders'] > 0 ? $a['orders'] : $a['purchases'];
        $cost = $a['orders'] > 0 ? $a['cost_per_order'] : $a['cost_per_purchase'];
        $what = $a['orders'] > 0 ? 'per order' : 'per Meta purchase';

        if ($results > 0 && $cost === null) {
            return ['Keep', $results.' sold'];
        }
        if ($limit === null) {
            return $results > 0 ? ['Keep', money($cost).' '.$what] : ['Too early', 'no sales yet to judge by'];
        }
        if ($results === 0) {
            return $a['spend'] >= max($limit * 1.5, 800)
                ? ['Pause', money($a['spend']).' spent, no sale']
                : ['Too early', money($a['spend']).' spent so far'];
        }
        if ($a['refused_pct'] !== null && $a['refused_pct'] >= 40) {
            return ['Watch', $a['refused_pct'].'% of its orders refused'];
        }
        if ($cost <= $good && $results >= 3) {
            return ['Scale', money($cost).' '.$what.' (good under '.money($good).')'];
        }
        if ($cost <= $limit) {
            return ['Keep', money($cost).' '.$what];
        }
        if ($cost > $limit * 1.25 && $a['spend'] >= $limit * 2) {
            return ['Pause', money($cost).' '.$what.' — over '.money($limit)];
        }

        return ['Watch', money($cost).' '.$what.' — over '.money($limit)];
    }

    /** How much rides on the top ads. */
    protected function concentration(array $ads): ?array
    {
        $spend = array_sum(array_column($ads, 'spend'));
        $purchases = array_sum(array_column($ads, 'purchases'));
        if ($spend <= 0 || count($ads) < 2) {
            return null;
        }
        $top = fn (int $n) => array_slice($ads, 0, $n);

        return [
            'ads' => count($ads),
            'top1' => ['name' => $ads[0]['name'], 'spend_share' => round($ads[0]['spend'] / $spend * 100), 'purchase_share' => $purchases > 0 ? round($ads[0]['purchases'] / $purchases * 100) : null],
            'top3_spend_share' => round(array_sum(array_column($top(3), 'spend')) / $spend * 100),
            'top3_purchase_share' => $purchases > 0 ? round(array_sum(array_column($top(3), 'purchases')) / $purchases * 100) : null,
            'no_sale_spend' => round(array_sum(array_map(fn ($a) => $a['purchases'] === 0 && $a['orders'] === 0 ? $a['spend'] : 0, $ads))),
        ];
    }

    /**
     * Last 7 full days against the 7 before, per ad that spent in both: an
     * ad whose clicks fall while the same people see it more is tiring.
     */
    protected function fatigue(array $now, array $before): array
    {
        $prev = [];
        foreach ($before as $r) {
            $prev[(string) ($r['ad_id'] ?? '')] = self::metrics($r);
        }
        $pct = fn ($a, $b) => $a !== null && $b !== null && $b > 0 ? round(($a - $b) / $b * 100) : null;

        $out = [];
        foreach ($now as $r) {
            $id = (string) ($r['ad_id'] ?? '');
            $n = self::metrics($r);
            $b = $prev[$id] ?? null;
            if ($n['spend'] < 200 || $b === null || $b['spend'] < 200) {
                continue;
            }
            $ctr = $pct($n['ctr'], $b['ctr']);
            $cpm = $pct($n['cpm'], $b['cpm']);
            $cpp = $pct($n['cost_per_purchase'], $b['cost_per_purchase']);
            $signs = [];
            if ($ctr !== null && $ctr <= -20) {
                $signs[] = 'clicks down '.abs($ctr).'%';
            }
            if ($n['frequency'] !== null && $n['frequency'] >= 2.5 && ($b['frequency'] === null || $n['frequency'] > $b['frequency'])) {
                $signs[] = 'seen '.number_format($n['frequency'], 1).'× a week';
            }
            if ($cpm !== null && $cpm >= 25) {
                $signs[] = 'views '.$cpm.'% dearer';
            }
            if ($cpp !== null && $cpp >= 30) {
                $signs[] = 'each sale '.$cpp.'% dearer';
            } elseif ($b['purchases'] >= 3 && $n['purchases'] === 0) {
                $signs[] = 'sales stopped';
            }
            $out[] = [
                'id' => $id,
                'name' => (string) ($r['ad_name'] ?? $id),
                'now' => $n,
                'before' => $b,
                'ctr_change' => $ctr,
                'cpm_change' => $cpm,
                'cpp_change' => $cpp,
                'signs' => $signs,
                'state' => count($signs) >= 2 ? 'Tiring' : (count($signs) === 1 ? 'Watch' : 'Fresh'),
            ];
        }
        usort($out, fn ($a, $b) => [count($b['signs']), $b['now']['spend']] <=> [count($a['signs']), $a['now']['spend']]);

        return $out;
    }

    protected function adsets(array $sets, array $insights): array
    {
        $ins = [];
        foreach ($insights as $r) {
            $ins[(string) ($r['adset_id'] ?? '')] = self::metrics($r);
        }
        $total = array_sum(array_column($ins, 'spend'));
        $out = [];
        foreach ($sets as $s) {
            $id = (string) ($s['id'] ?? '');
            $m = $ins[$id] ?? self::metrics([]);
            if (($s['effective_status'] ?? '') !== 'ACTIVE' && $m['spend'] <= 0) {
                continue;
            }
            $learning = $s['learning_stage_info']['status'] ?? null;
            $tg = $s['targeting'] ?? [];
            $genders = (array) ($tg['genders'] ?? []);
            $out[] = [
                'id' => $id,
                'name' => (string) ($s['name'] ?? $id),
                'status' => $s['status'] ?? null,
                'effective_status' => $s['effective_status'] ?? null,
                'daily_budget' => ! empty($s['daily_budget']) ? MetaAdsManager::taka($s['daily_budget']) : null,
                'lifetime_budget' => ! empty($s['lifetime_budget']) ? MetaAdsManager::taka($s['lifetime_budget']) : null,
                'goal' => ucfirst(strtolower(str_replace('_', ' ', (string) ($s['optimization_goal'] ?? '')))),
                'bid' => match ($s['bid_strategy'] ?? null) {
                    'LOWEST_COST_WITHOUT_CAP' => 'Highest volume', 'LOWEST_COST_WITH_BID_CAP' => 'Bid cap',
                    'COST_CAP' => 'Cost per result goal', 'LOWEST_COST_WITH_MIN_ROAS' => 'ROAS goal', default => null,
                },
                'learning' => match ($learning) {
                    'LEARNING' => 'Learning', 'SUCCESS' => 'Out of learning', 'FAIL' => 'Learning limited', default => null,
                },
                'audience' => trim(match (true) {
                    $genders === [1] => 'Men', $genders === [2] => 'Women', default => 'All genders',
                }.' '.($tg['age_min'] ?? 18).'–'.(($tg['age_max'] ?? 65) >= 65 ? '65+' : $tg['age_max']).
                    (! empty($tg['targeting_automation']['advantage_audience']) ? ' · Advantage+ audience (ages and gender are suggestions)' : '')),
                'spend_share' => $total > 0 ? round($m['spend'] / $total * 100) : null,
            ] + $m;
        }
        usort($out, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        return $out;
    }

    /**
     * Our side: what the ad orders bought, where they ship to, and whether
     * the buyer had ordered before.
     */
    protected function buyers(DateRange $range): array
    {
        $orders = $range->constrain(Order::query())
            ->whereNotNull('source_content')->where('source_content', '!=', '')
            ->get(['id', 'status', 'total', 'district', 'customer_phone', 'created_at']);
        if ($orders->isEmpty()) {
            return ['orders' => 0, 'products' => [], 'districts' => [], 'returning' => 0];
        }

        $products = OrderItem::query()->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('product_id, name, SUM(quantity) as units, COUNT(DISTINCT order_id) as orders, COALESCE(SUM(subtotal), 0) as revenue')
            ->groupBy('product_id', 'name')->orderByDesc('orders')->orderByDesc('revenue')->limit(15)->get()
            ->map(fn ($p) => ['product_id' => $p->product_id, 'name' => (string) $p->name, 'units' => (int) $p->units, 'orders' => (int) $p->orders, 'revenue' => round((float) $p->revenue)])
            ->all();

        $refused = ['cancelled', 'returned', 'partially_delivered'];
        $districts = $orders->groupBy(fn ($o) => trim((string) $o->district) ?: 'Not given')
            ->map(function ($g, $name) use ($refused) {
                $delivered = $g->where('status', 'delivered')->count();
                $ref = $g->whereIn('status', $refused)->count();

                return [
                    'name' => $name, 'orders' => $g->count(), 'delivered' => $delivered, 'refused' => $ref,
                    'refused_pct' => $delivered + $ref >= 3 ? round($ref / ($delivered + $ref) * 100) : null,
                    'revenue' => round((float) $g->sum('total')),
                ];
            })->sortByDesc('orders')->values()->take(12)->all();

        // Returning: the phone had an order here before this one.
        $phones = $orders->pluck('customer_phone')->filter()->unique()->values();
        $first = $phones->isEmpty() ? collect() : Order::query()->whereIn('customer_phone', $phones)
            ->selectRaw('customer_phone, MIN(created_at) as first_at')->groupBy('customer_phone')->pluck('first_at', 'customer_phone');
        $returning = $orders->filter(fn ($o) => $o->customer_phone && isset($first[$o->customer_phone])
            && Carbon::parse($first[$o->customer_phone])->lt($o->created_at))->count();

        return ['orders' => $orders->count(), 'products' => $products, 'districts' => $districts, 'returning' => $returning];
    }

    /**
     * The headlines, each a plain sentence with its numbers. Only stated when
     * there is enough behind it (at least 3 purchases in a group compared).
     */
    protected function findings(array $r, ?array $now): array
    {
        $out = [];
        $say = function (string $tone, string $text) use (&$out) {
            $out[] = ['tone' => $tone, 'text' => $text];
        };

        // vs previous period.
        $cmp = collect($r['compare'] ?? [])->keyBy('label');
        $spent = $cmp['Spent (with VAT)'] ?? null;
        $cpp = $cmp['Cost per real order'] ?? null;
        if ($spent && $spent['change'] !== null && $cpp && $cpp['change'] !== null) {
            $say($cpp['tone'], 'Against the previous period: spend '.self::signed($spent['change']).', and each real order cost '.self::signed($cpp['change']).' ('.money($cpp['b']).' → '.money($cpp['a']).').');
        }

        // The weakest step of the funnel.
        foreach ($r['funnel'] ?? [] as $step) {
            if ($step['tone'] === 'bad' && $step['rate'] !== null) {
                $say('bad', '“'.$step['label'].'” is the leak: '.$step['rate'].'% made it to this step (healthy is about '.$step['healthy'][0].'–'.$step['healthy'][1].'%). '.$step['note']);
                break;
            }
        }

        // Who: best and worst age × gender, and overfed groups.
        $groups = collect($r['breakdowns']['age_gender'] ?? [])->filter(fn ($g) => $g['purchases'] >= 3);
        if ($groups->count() >= 2) {
            $best = $groups->sortBy('cost_per_purchase')->first();
            $worst = $groups->sortByDesc('cost_per_purchase')->first();
            $say('good', $best['label'].' buy cheapest: '.money($best['cost_per_purchase']).' a purchase, against '.money($worst['cost_per_purchase']).' for '.$worst['label'].'.');
        }
        $overfed = collect($r['breakdowns']['age_gender'] ?? [])->filter(fn ($g) => $g['spend_share'] >= 8 && $g['index'] !== null && $g['index'] < 0.6)->sortByDesc('spend_share')->first();
        if ($overfed) {
            $say('bad', $overfed['label'].' take '.$overfed['spend_share'].'% of the money for '.$overfed['purchase_share'].'% of the purchases. A value rule lowering bids on them, or a higher minimum age, moves that money to better buyers.');
        }
        $underfed = collect($r['breakdowns']['age_gender'] ?? [])->filter(fn ($g) => $g['purchases'] >= 3 && $g['index'] !== null && $g['index'] >= 1.5)->sortByDesc('index')->first();
        if ($underfed) {
            $say('good', $underfed['label'].' make '.$underfed['purchase_share'].'% of the purchases on '.$underfed['spend_share'].'% of the money. They could take more: a value rule raising bids on them, or an ad set made for them.');
        }

        // Where.
        foreach (['placement' => 'placement', 'device' => 'device', 'region' => 'region'] as $k => $word) {
            $rows = collect($r['breakdowns'][$k] ?? []);
            $dead = $rows->filter(fn ($p) => $p['purchases'] === 0 && $p['spend_share'] >= 10)->sortByDesc('spend')->first();
            if ($dead) {
                $say('bad', 'The '.$word.' “'.$dead['label'].'” took '.$dead['spend_share'].'% of the money ('.money($dead['spend']).') without a purchase.');
            }
        }
        $place = collect($r['breakdowns']['placement'] ?? [])->filter(fn ($p) => $p['purchases'] >= 3)->sortBy('cost_per_purchase')->first();
        if ($place) {
            $say('good', 'The cheapest place to sell is '.$place['label'].': '.money($place['cost_per_purchase']).' a purchase from '.$place['spend_share'].'% of the money.');
        }

        // When.
        $day = collect($r['weekdays'] ?? [])->filter(fn ($d) => $d['purchases'] >= 3);
        if ($day->count() >= 3) {
            $b = $day->sortBy('cost_per_purchase')->first();
            $w = $day->sortByDesc('cost_per_purchase')->first();
            if ($w['cost_per_purchase'] > $b['cost_per_purchase'] * 1.3) {
                $say('flat', $b['label'].'s sell cheapest ('.money($b['cost_per_purchase']).' a purchase), '.$w['label'].'s dearest ('.money($w['cost_per_purchase']).').');
            }
        }
        $hours = collect($r['breakdowns']['hour'] ?? [])->filter(fn ($h) => $h['purchases'] > 0);
        if ($hours->sum('purchases') >= 10) {
            $top = $hours->sortByDesc('purchases')->take(3)->pluck('label')->implode(', ');
            $say('flat', 'Most purchases come around '.$top.'. If the daily budget runs out earlier, those hours go unserved.');
        }

        // What.
        if ($c = $r['concentration']) {
            if ($c['top1']['spend_share'] >= 50) {
                $say('bad', '“'.$c['top1']['name'].'” takes '.$c['top1']['spend_share'].'% of the money'.($c['top1']['purchase_share'] !== null ? ' and brings '.$c['top1']['purchase_share'].'% of the purchases' : '').'. One tired creative would hit the whole account — keep a fresh one in testing.');
            }
            if ($c['no_sale_spend'] >= 500) {
                $say('bad', money($c['no_sale_spend']).' went on ads with no sale at all in this period.');
            }
        }
        $tiring = collect($r['fatigue'] ?? [])->where('state', 'Tiring');
        if ($tiring->isNotEmpty()) {
            $say('bad', $tiring->count().' '.($tiring->count() === 1 ? 'ad is' : 'ads are').' tiring this week: '.$tiring->pluck('name')->map(fn ($n) => '“'.$n.'”')->implode(', ').'. Refresh the first card or hook.');
        }
        $hooks = collect($r['ads'] ?? [])->filter(fn ($a) => $a['hook_rate'] !== null && $a['impressions'] >= 3000);
        if ($hooks->count() >= 2) {
            $h = $hooks->sortByDesc('hook_rate')->first();
            $say('good', 'Best video opening: “'.$h['name'].'” — '.$h['hook_rate'].'% of viewers watched 3 seconds (around 25–30% is strong). Reuse its first seconds.');
        }
        $limited = collect($r['adsets'] ?? [])->where('learning', 'Learning limited');
        if ($limited->isNotEmpty()) {
            $say('bad', $limited->pluck('name')->map(fn ($n) => '“'.$n.'”')->implode(', ').' '.($limited->count() === 1 ? 'is' : 'are').' “learning limited”: too few purchases a week for Meta to optimise. Merge small ad sets or give them more budget.');
        }

        // Who buys.
        $b = $r['buyers'];
        if ($b['orders'] >= 5) {
            $say('flat', round($b['returning'] / $b['orders'] * 100).'% of ad orders came from people who had ordered before'.($b['products'] ? '; the most-ordered piece was '.$b['products'][0]['name'].' ('.$b['products'][0]['orders'].' orders)' : '').'.');
        }
        $risky = collect($b['districts'])->filter(fn ($d) => $d['refused_pct'] !== null && $d['refused_pct'] >= 40)->first();
        if ($risky) {
            $say('bad', $risky['name'].' refuses '.$risky['refused_pct'].'% of ad orders ('.$risky['refused'].' of '.($risky['refused'] + $risky['delivered']).'). Ask for an advance delivery charge there, or exclude it in the ad set.');
        }

        // Meta vs real.
        $orders = (int) (collect($r['compare'] ?? [])->firstWhere('label', 'Orders here from ads')['a'] ?? 0);
        if ($now && $now['purchases'] >= 5 && $orders > 0 && $now['purchases'] > $orders * 1.3) {
            $say('flat', 'Meta counts '.$now['purchases'].' purchases; '.$orders.' orders here carry an ad\'s tag. Meta also credits people who saw an ad and came back another way — judge ads on real orders.');
        }

        return $out;
    }

    protected static function signed(int|float $pct): string
    {
        return ($pct > 0 ? 'up ' : ($pct < 0 ? 'down ' : 'flat ')).($pct != 0 ? abs($pct).'%' : '');
    }
}
