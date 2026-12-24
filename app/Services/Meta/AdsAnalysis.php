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
 * possible analysis here for me to review and adjust"; 2026-12-22: narrow it
 * to one campaign, ad set or ad, count Meta's purchases as the real ones, and
 * show return and cost per purchase both as Meta has them and after
 * cancellations). Everything Meta will tell us over a window, for the whole
 * account or one object in it:
 *
 *   the totals against the period before · the funnel from view to kept
 *   order · day by day and by weekday · age × gender, region, device,
 *   placement and hour of day · every ad's creative numbers (hook, hold,
 *   rankings) with a verdict · which ads are tiring (last 7 days against the
 *   7 before) · each ad set's learning state and budget · what ad buyers buy
 *   and where they live.
 *
 * Meta is read in one or two Graph batch calls (one HTTP round trip carries up
 * to eight reads) and cached like the Ads page. Any read Meta refuses only
 * blanks its own section, named in `errors`.
 *
 * Money is VAT-inclusive throughout, as on the Ads page: Meta reports spend
 * before the 15% VAT that the card is charged. "After cancellations" is
 * AdOutcomes: Meta's purchases times the share of this shop's orders that are
 * kept.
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
        // The account's own clock (Asia/Dhaka). The viewer's-time version of
        // this split never carries website purchases, and files every click
        // under an "unknown" hour.
        'hour' => 'hourly_stats_aggregated_by_advertiser_time_zone',
    ];

    public const LEVELS = ['campaign', 'adset', 'ad'];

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
        protected AdOutcomes $outcomes,
    ) {}

    public function forget(): void
    {
        Cache::forever('ads.an.gen', (int) Cache::get('ads.an.gen', 0) + 1);
    }

    /**
     * @param  string|null  $level  campaign | adset | ad, to narrow the whole report to one object
     */
    public function report(DateRange $range, ?string $level = null, ?string $id = null): array
    {
        $act = $this->ads->accountId();
        $econ = $this->growth->adReport($range)['economics'] ?? [];
        if ($act === null) {
            return ['account_id' => null, 'errors' => [], 'economics' => $econ, 'scope' => null, 'picker' => ['campaigns' => [], 'adsets' => [], 'ads' => []]];
        }

        $picker = $this->ads->picker($range);
        $scope = $this->scope($picker, $level, $id);

        $key = 'ads.an.v2.'.(int) Cache::get('ads.an.gen', 0).'.'.$act.'.'.$range->cacheKey().($scope ? '.'.$scope['type'].$scope['id'] : '');
        $raw = Cache::get($key);
        if ($raw === null) {
            $raw = $this->read($act, $range, $scope);
            // A read that failed outright is not kept: the next visit retries.
            if (count($raw['errors']) < count($raw['parts'])) {
                Cache::put($key, $raw, $this->ads->ttl($range));
            }
        }

        return $this->build($range, $raw, $econ, $scope, $picker);
    }

    /**
     * The object the report is narrowed to, if it is one of this account's:
     * anything else (a stale link, another business's id) reads the whole
     * account instead.
     *
     * @return array{type: string, id: string, name: string, campaign_id: ?string, adset_id: ?string, ad_ids: list<string>, trail: list<array>}|null
     */
    protected function scope(array $picker, ?string $level, ?string $id): ?array
    {
        if (! in_array($level, self::LEVELS, true) || $id === null || ! ctype_digit($id)) {
            return null;
        }
        $list = ['campaign' => 'campaigns', 'adset' => 'adsets', 'ad' => 'ads'][$level];
        $node = collect($picker[$list])->firstWhere('id', $id);
        if ($node === null) {
            return null;
        }
        $campaignId = $level === 'campaign' ? $id : (($node['campaign_id'] ?? '') ?: null);
        $adsetId = $level === 'adset' ? $id : ($level === 'ad' ? (($node['adset_id'] ?? '') ?: null) : null);
        $adIds = match ($level) {
            'campaign' => collect($picker['ads'])->where('campaign_id', $id)->pluck('id')->all(),
            'adset' => collect($picker['ads'])->where('adset_id', $id)->pluck('id')->all(),
            default => [$id],
        };

        $trail = [];
        if ($campaignId && ($c = collect($picker['campaigns'])->firstWhere('id', $campaignId))) {
            $trail[] = ['type' => 'campaign', 'id' => $campaignId, 'name' => $c['name']];
        }
        if ($adsetId && ($s = collect($picker['adsets'])->firstWhere('id', $adsetId))) {
            $trail[] = ['type' => 'adset', 'id' => $adsetId, 'name' => $s['name']];
        }
        if ($level === 'ad') {
            $trail[] = ['type' => 'ad', 'id' => $id, 'name' => $node['name']];
        }

        return ['type' => $level, 'id' => $id, 'name' => (string) $node['name'], 'campaign_id' => $campaignId, 'adset_id' => $adsetId,
            'ad_ids' => array_values(array_map('strval', $adIds)), 'trail' => $trail];
    }

    // ── Reading Meta ────────────────────────────────────────────────────────

    /**
     * Every read the page needs, as one set of Graph batch calls. Narrowed to
     * one object, the same reads go to that object's own insights instead of
     * the account's.
     *
     * @return array{parts: array<string, array>, errors: array<string, string>, at: string}
     */
    protected function read(string $act, DateRange $range, ?array $scope = null): array
    {
        $tz = 'Asia/Dhaka';
        $win = $this->ads->window($range);
        $prev = $range->previous();
        $today = now($tz)->startOfDay();
        $base = $scope['id'] ?? $act;
        // An ad has no ad-set level of its own: its ad set's numbers are read.
        $setBase = ($scope['type'] ?? null) === 'ad' ? ($scope['adset_id'] ?? $base) : $base;

        // Day by day: the window, at most the last 90 days of it.
        $dailyEnd = $range->isAllTime() ? $today->copy() : $range->end->copy()->setTimezone($tz);
        $dailyStart = $range->isAllTime() ? $dailyEnd->copy()->subDays(89) : $range->start->copy()->setTimezone($tz);
        if ($dailyStart->diffInDays($dailyEnd) > 89) {
            $dailyStart = $dailyEnd->copy()->subDays(89);
        }
        $span = fn (Carbon $a, Carbon $b) => ['time_range' => json_encode(['since' => $a->toDateString(), 'until' => $b->toDateString()])];

        $reads = [
            'summary' => [$base.'/insights', $win + ['fields' => self::BASE.',reach,frequency']],
            'daily' => [$base.'/insights', $span($dailyStart, $dailyEnd) + ['fields' => self::BASE.',reach', 'time_increment' => 1, 'limit' => 100]],
            'ads' => [$base.'/insights', $win + ['level' => 'ad', 'fields' => self::AD_BASIC.','.self::AD_EXTRA, 'limit' => 200]],
            'adsets' => [$act.'/adsets', [
                'fields' => 'id,name,campaign_id,status,effective_status,daily_budget,lifetime_budget,optimization_goal,bid_strategy,learning_stage_info,targeting{age_min,age_max,genders,targeting_automation}',
                'effective_status' => json_encode(['ACTIVE', 'PAUSED', 'CAMPAIGN_PAUSED', 'WITH_ISSUES', 'IN_PROCESS']),
                'limit' => 100,
            ]],
            'adset_ins' => [$setBase.'/insights', $win + ['level' => 'adset', 'fields' => 'adset_id,'.self::BASE.',frequency', 'limit' => 200]],
            // Fatigue is always the last 7 full days against the 7 before them.
            'week_now' => [$base.'/insights', $span($today->copy()->subDays(7), $today->copy()->subDay()) + ['level' => 'ad', 'fields' => 'ad_id,ad_name,'.self::BASE.',frequency', 'limit' => 200]],
            'week_before' => [$base.'/insights', $span($today->copy()->subDays(14), $today->copy()->subDays(8)) + ['level' => 'ad', 'fields' => 'ad_id,'.self::BASE.',frequency', 'limit' => 200]],
        ];
        if ($prev !== null) {
            $reads['previous'] = [$base.'/insights', $this->ads->window($prev) + ['fields' => self::BASE.',reach,frequency']];
            // Sixteen reads with this one, which is still two batch calls.
            $reads['age_gender_before'] = [$base.'/insights', $this->ads->window($prev) + ['fields' => self::BASE, 'breakdowns' => 'age,gender', 'limit' => 200]];
        }
        foreach (self::BREAKDOWNS as $k => $b) {
            $reads['by_'.$k] = [$base.'/insights', $win + ['fields' => self::BASE, 'breakdowns' => $b, 'limit' => 200]];
        }

        [$parts, $errors] = $this->batch($reads);

        // The creative fields are the likeliest to be refused (an older Graph
        // version, an app without them): ask again without them.
        if (isset($errors['ads'])) {
            try {
                $parts['ads'] = $this->ads->pages($base.'/insights', $win + ['level' => 'ad', 'fields' => self::AD_BASIC], 3);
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

    protected function build(DateRange $range, array $raw, array $econ, ?array $scope, array $picker): array
    {
        $p = $raw['parts'];
        $adIds = $scope['ad_ids'] ?? null;

        // What became of the orders, for this window and the one before.
        $out = $this->outcomes->for($range);
        $kept = $this->outcomes->scope($out, $adIds);
        $share = $kept['share'];
        $prev = $range->previous();
        $prevShare = $prev ? $this->outcomes->scope($this->outcomes->for($prev), $adIds)['share'] : null;

        $now = isset($p['summary']) ? AdOutcomes::net(self::metrics($p['summary'][0] ?? []), $share) : null;
        $before = isset($p['previous']) && $prevShare ? AdOutcomes::net(self::metrics($p['previous'][0] ?? []), $prevShare) : null;
        $t = self::thresholds($econ, $now);

        $breakdowns = [];
        foreach (array_keys(self::BREAKDOWNS) as $k) {
            $breakdowns[$k] = isset($p['by_'.$k]) ? $this->breakdown($k, $p['by_'.$k], $share, $t) : null;
        }

        // A cut with no purchases at all while the account has them is one Meta
        // doesn't split purchases by (region): unknown, not zero.
        $unsplit = array_keys(array_filter($breakdowns, fn ($rows) => $rows && ($now['purchases'] ?? 0) > 0 && array_sum(array_column($rows, 'purchases')) === 0));

        $ads = isset($p['ads']) ? $this->scoreboard($p['ads'], $out, $share, $t) : null;
        $daily = isset($p['daily']) ? $this->daily($p['daily'], $raw['daily_from'], $raw['daily_to'], $kept) : null;
        $compare = $this->compare($now, $before);

        return [
            'account_id' => $this->ads->accountId(),
            'errors' => array_filter($raw['errors'], fn ($k) => ! str_ends_with($k, '_more'), ARRAY_FILTER_USE_KEY),
            'read_at' => $raw['at'],
            'scope' => $scope,
            'picker' => $picker,
            'economics' => $econ,
            'thresholds' => $t,
            'kept' => $share + ['rate_pct' => $kept['rate'] === null ? null : round($kept['rate'] * 100, 1)],
            'totals' => $now,
            'headline' => $this->headline($range, $scope, $now, $compare),
            'tiles' => $this->tiles($now, $before),
            'compare' => $compare,
            'funnel' => $now ? $this->funnel($now) : null,
            'daily' => $daily,
            'weekdays' => $daily ? $this->weekdays($daily) : null,
            'breakdowns' => $breakdowns,
            'unsplit' => $unsplit,
            'breakdown_totals' => array_map(fn ($rows) => $rows ? $this->groupTotal($rows, $share, $t) : null, $breakdowns),
            'dayparts' => $breakdowns['hour'] ? $this->dayparts($breakdowns['hour'], $share, $t) : null,
            'matrix' => $breakdowns['age_gender'] ? $this->matrix($breakdowns['age_gender'], $p['age_gender_before'] ?? null, $share, $prevShare, $t) : null,
            'ads' => $ads,
            'concentration' => $ads ? $this->concentration($ads) : null,
            'fatigue' => isset($p['week_now'], $p['week_before']) ? $this->fatigue($p['week_now'], $p['week_before']) : null,
            'adsets' => isset($p['adsets']) ? $this->adsets($p['adsets'], $p['adset_ins'] ?? [], $scope, $picker, $out, $share) : null,
            'buyers' => $this->buyers($range, $scope, $picker),
        ];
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

        return self::rates([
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
        ]);
    }

    /** Every rate a set of counts gives. Works on one row or on several added up. */
    protected static function rates(array $m): array
    {
        ['spend' => $spend, 'impressions' => $impressions, 'clicks' => $clicks, 'landing_views' => $lpv, 'add_to_cart' => $atc,
            'checkouts' => $checkouts, 'purchases' => $purchases, 'value' => $value, 'video_3s' => $views3s, 'thruplay' => $thruplay] = $m;
        $div = fn ($a, $b, $x = 1, $dp = 2) => $b > 0 ? round($a / $b * $x, $dp) : null;

        return $m + [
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
     * The thresholds every verdict on the page uses. A purchase as Meta counts
     * it may cost up to the shop's break-even (what a delivered order earns ×
     * the share that get delivered); a purchase that is kept may cost up to
     * the whole of what a delivered order earns. Without a break-even yet,
     * the account's own average stands in (so "good" means better than usual,
     * not profitable).
     */
    public static function thresholds(array $econ, ?array $now): array
    {
        $aov = $now && $now['purchases'] > 0 ? $now['value'] / $now['purchases'] : null;
        $netAov = $now && $now['net_purchases'] > 0 ? $now['net_value'] / $now['net_purchases'] : null;
        // The return an ad needs to pay for itself, from what its sales are worth.
        $roas = fn (?float $worth, ?float $limit) => $worth !== null && $limit > 0 ? round($worth / $limit, 2) : null;

        if (! empty($econ['breakeven_cpo'])) {
            $limit = (float) $econ['breakeven_cpo'];
            $netLimit = (float) ($econ['profit_per_delivered'] ?? $limit);

            return ['basis' => 'breakeven', 'good' => (float) $econ['target_cpo'], 'limit' => $limit,
                'net_good' => round($netLimit * 0.7), 'net_limit' => $netLimit,
                'roas' => $roas($aov, $limit), 'net_roas' => $roas($netAov, $netLimit)];
        }
        $avg = $now['cost_per_purchase'] ?? null;
        $netAvg = $now['net_cpp'] ?? null;

        return $avg === null
            ? ['basis' => 'none', 'good' => null, 'limit' => null, 'net_good' => null, 'net_limit' => null, 'roas' => null, 'net_roas' => null]
            : ['basis' => 'average', 'good' => round($avg * 0.8), 'limit' => round($avg * 1.3),
                'net_good' => $netAvg === null ? null : round($netAvg * 0.8), 'net_limit' => $netAvg === null ? null : round($netAvg * 1.3),
                'roas' => null, 'net_roas' => null];
    }

    /**
     * This period against the one before. Rows that have a second version
     * after cancellations carry it in `net`.
     */
    protected function compare(?array $now, ?array $before): ?array
    {
        if ($now === null) {
            return null;
        }
        // [key, label, metric, format, higher is better?, the after-cancellations metric]
        $rows = [
            ['spend', 'Spent (with VAT)', 'spend', 'money', null, null],
            ['purchases', 'Purchases', 'purchases', 'int', true, 'net_purchases'],
            ['cpp', 'Cost per purchase', 'cost_per_purchase', 'money', false, 'net_cpp'],
            ['roas', 'Return on ad spend', 'roas', 'x', true, 'net_roas'],
            ['value', 'Sales from ads', 'value', 'money', true, 'net_value'],
            ['reach', 'People reached', 'reach', 'int', true, null],
            ['impressions', 'Views', 'impressions', 'int', true, null],
            ['frequency', 'Seen per person', 'frequency', 'x', false, null],
            ['cpm', 'Cost per 1,000 views', 'cpm', 'money', false, null],
            ['clicks', 'Link clicks', 'clicks', 'int', true, null],
            ['ctr', 'Click-through rate', 'ctr', 'pct', true, null],
            ['cpc', 'Cost per click', 'cpc', 'money1', false, null],
            ['add_to_cart', 'Added to cart', 'add_to_cart', 'int', true, null],
            ['checkouts', 'Started checkout', 'checkouts', 'int', true, null],
        ];
        $side = function ($a, $b, ?bool $up) {
            $change = $a !== null && $b !== null && (float) $b != 0.0 ? (int) round(((float) $a - (float) $b) / abs((float) $b) * 100) : null;
            $tone = $change === null || $up === null || abs($change) < 5 ? 'flat' : ((($change > 0) === $up) ? 'good' : 'bad');

            return compact('a', 'b', 'change', 'tone');
        };

        return array_map(function ($r) use ($now, $before, $side) {
            [$key, $label, $metric, $fmt, $up, $net] = $r;

            return compact('key', 'label', 'fmt') + $side($now[$metric], $before[$metric] ?? null, $up)
                + ['net' => $net === null ? null : $side($now[$net], $before[$net] ?? null, $up)];
        }, $rows);
    }

    /** The headline figures, each with its change on the period before. */
    protected function tiles(?array $now, ?array $before): ?array
    {
        $rows = collect($this->compare($now, $before) ?? [])->keyBy('key');
        if ($rows->isEmpty()) {
            return null;
        }
        $spark = ['spend' => 'spend', 'purchases' => 'purchases', 'cpp' => 'cost_per_purchase', 'roas' => 'roas', 'value' => 'value', 'ctr' => 'ctr', 'cpm' => 'cpm', 'frequency' => null];

        return collect(['spend', 'purchases', 'cpp', 'roas', 'value', 'ctr', 'cpm', 'frequency'])
            ->map(fn ($k) => $rows[$k] + ['metric' => $spark[$k]])->all();
    }

    /**
     * The one line at the top of the page: what was spent, what it bought as
     * Meta counts it, and what is left after cancellations.
     */
    protected function headline(DateRange $range, ?array $scope, ?array $now, ?array $compare): ?string
    {
        if ($now === null) {
            return null;
        }
        $who = $scope ? '“'.$scope['name'].'”' : 'All ads';
        if ($now['spend'] <= 0) {
            return $who.' spent nothing in '.lcfirst($range->label).'.';
        }
        $line = $who.', '.lcfirst($range->label).': '.money($now['spend']).' spent';
        if ($now['purchases'] === 0) {
            return $line.' and no purchase yet.';
        }
        $line .= ' → '.$now['purchases'].' '.($now['purchases'] === 1 ? 'purchase' : 'purchases').' at '.money($now['cost_per_purchase']).' each, '.number_format((float) $now['roas'], 2).'× return.';
        if ($now['kept_pct'] !== null && $now['net_cpp'] !== null) {
            $line .= ' After cancellations: about '.rtrim(rtrim(number_format($now['net_purchases'], 1), '0'), '.').' kept at '.money($now['net_cpp']).' each, '.number_format((float) $now['net_roas'], 2).'×.';
        }
        $cpp = collect($compare ?? [])->firstWhere('key', 'cpp');
        if ($cpp && $cpp['change'] !== null && abs($cpp['change']) >= 5) {
            $line .= ' A purchase costs '.abs($cpp['change']).'% '.($cpp['change'] > 0 ? 'more' : 'less').' than in the period before.';
        }

        return $line;
    }

    /**
     * From a view to an order that is kept. Each step says how many made it
     * from the step before, against a rough healthy range for a small shop.
     */
    protected function funnel(array $m): array
    {
        $steps = [
            ['Views', $m['impressions'], null, null],
            ['Link clicks', $m['clicks'], [1.0, 2.0], 'Of views. Under 1%: the photo or first second isn\'t stopping thumbs.'],
            ['Landed on the site', $m['landing_views'], [60.0, 85.0], 'Of clicks. Low: the page loads slowly or clicks are accidental.'],
            ['Added to cart', $m['add_to_cart'], [5.0, 12.0], 'Of visits. Low: price, photos or the product page aren\'t convincing.'],
            ['Started checkout', $m['checkouts'], [40.0, 70.0], 'Of carts. Low: delivery charge or surprise costs.'],
            ['Purchased', $m['purchases'], [40.0, 70.0], 'Of checkouts. Low: the checkout form loses people — call them back. Orders typed in by staff are counted here too, so this can pass 100%.'],
        ];
        if ($m['kept_pct'] !== null) {
            $steps[] = ['Kept after cancellations', $m['net_purchases'], [70.0, 85.0], 'Of purchases: not cancelled, returned or partly delivered. Orders still on the way count at the shop\'s usual delivery rate.'];
        }

        $out = [];
        $prev = null;
        foreach ($steps as $i => [$label, $count, $healthy, $note]) {
            $rate = $prev !== null && $prev > 0 ? round($count / $prev * 100, $count / $prev < 0.1 ? 2 : 1) : null;
            $out[] = [
                'label' => $label,
                'count' => $count,
                'rate' => $i === 0 ? null : $rate,
                'cost' => $count > 0 && $i > 0 ? round($m['spend'] / $count, $count > 1000 ? 1 : 0) : null,
                'healthy' => $healthy,
                'tone' => $healthy === null || $rate === null ? 'flat' : ($rate < $healthy[0] ? 'bad' : ($rate >= $healthy[1] ? 'good' : 'flat')),
                'note' => $note,
                'kept' => $label === 'Kept after cancellations',
                'width' => $m['impressions'] > 0 ? max(0.6, round(log10(max(1, $count)) / log10(max(10, $m['impressions'])) * 100, 1)) : 0,
            ];
            $prev = $count;
        }

        return $out;
    }

    /**
     * One row a day: Meta's numbers, and the same after that day's
     * cancellations (the orders placed that day here, however they end).
     */
    protected function daily(array $rows, string $from, string $to, array $kept): array
    {
        $byDate = [];
        foreach ($rows as $r) {
            $byDate[(string) ($r['date_start'] ?? '')] = self::metrics($r);
        }

        $out = [];
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $k = $d->toDateString();
            $day = $kept['days'][$k] ?? null;
            $out[] = ['date' => $k, 'orders' => (int) ($day['orders'] ?? 0), 'refused' => (int) ($day['refused'] ?? 0), 'open' => (int) ($day['open'] ?? 0)]
                + AdOutcomes::net($byDate[$k] ?? self::metrics([]), $day ?? $kept['share']);
        }

        return $out;
    }

    protected function weekdays(array $daily): array
    {
        $w = [];
        foreach ($daily as $d) {
            $k = (int) Carbon::parse($d['date'])->format('N');
            $w[$k] ??= ['spend' => 0.0, 'impressions' => 0, 'clicks' => 0, 'purchases' => 0, 'value' => 0.0, 'net_purchases' => 0.0, 'net_value' => 0.0, 'days' => 0];
            foreach (['spend', 'impressions', 'clicks', 'purchases', 'value', 'net_purchases', 'net_value'] as $f) {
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
                'net_cpp' => $s['net_purchases'] > 0 ? round($s['spend'] / $s['net_purchases']) : null,
                'roas' => $s['spend'] > 0 ? round($s['value'] / $s['spend'], 2) : null,
                'net_roas' => $s['spend'] > 0 ? round($s['net_value'] / $s['spend'], 2) : null,
            ];
        }

        return $out;
    }
    /**
     * One breakdown's rows with their share of the money and of the sales (a
     * row taking 30% of the spend for 10% of the sales is overfed), the same
     * after cancellations, and a verdict.
     *
     * Meta can't say which group's orders were cancelled, so "after
     * cancellations" here is the one kept share for the whole report, applied
     * to every row alike: it lowers each figure, it can't reorder them.
     */
    protected function breakdown(string $kind, array $rows, array $share, array $t): array
    {
        $out = [];
        foreach ($rows as $r) {
            $m = self::metrics($r);
            if (($m['spend'] <= 0 && $m['impressions'] === 0) || ($kind === 'hour' && self::rowKey($kind, $r) === '')) {
                continue;
            }
            $out[] = ['label' => self::label($kind, $r), 'key' => self::rowKey($kind, $r)] + $m;
        }
        $out = $this->group($out, $share, $t);

        if ($kind === 'hour') {
            usort($out, fn ($a, $b) => (int) $a['key'] <=> (int) $b['key']);
        } elseif ($kind === 'age') {
            usort($out, fn ($a, $b) => array_search($a['key'], self::AGES) <=> array_search($b['key'], self::AGES));
        } else {
            usort($out, fn ($a, $b) => $b['spend'] <=> $a['spend']);
        }

        return $out;
    }

    /** Rows measured against each other: shares, the net twins, tones, verdict. */
    protected function group(array $rows, array $share, array $t, ?float $average = null): array
    {
        $spend = array_sum(array_column($rows, 'spend'));
        $purchases = array_sum(array_column($rows, 'purchases'));
        $value = array_sum(array_column($rows, 'value'));
        $bar = self::bar($t, $share, $average ?? ($spend > 0 ? $value / $spend : null));

        return array_map(function (array $row) use ($spend, $purchases, $value, $bar, $share) {
            $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;
            $row = AdOutcomes::net($row, $share) + [
                'spend_share' => $pct($row['spend'], $spend),
                'purchase_share' => $pct($row['purchases'], $purchases),
                'value_share' => $pct($row['value'], $value),
            ];

            $tone = self::tones($row, $bar);

            return $row + ['tone' => $tone, 'verdict' => self::groupVerdict($row, $tone)];
        }, $rows);
    }

    /** Several rows as one: counts added up, rates worked out from the sums. */
    protected static function combine(array $rows): array
    {
        $sum = [];
        foreach (['spend', 'meta_spend', 'impressions', 'clicks', 'landing_views', 'add_to_cart', 'checkouts', 'purchases', 'value', 'video_3s'] as $k) {
            $sum[$k] = array_sum(array_column($rows, $k));
        }

        return self::rates($sum + ['thruplay' => null]);
    }

    protected function groupTotal(array $rows, array $share, array $t): array
    {
        return $this->group([['label' => 'Total', 'key' => 'total'] + self::combine($rows)], $share, $t)[0];
    }

    /**
     * What a group's cost per purchase and return are held against: the
     * break-even (after cancellations when the report is narrowed to ads with
     * enough orders of their own, as their verdicts are), or without one the
     * average of the rows beside it.
     *
     * @return array{net: bool, breakeven: bool, good: ?float, limit: ?float, roas: ?float, roas_good: ?float}
     */
    protected static function bar(array $t, array $share, ?float $average): array
    {
        $net = ($share['basis'] ?? null) === 'own' && ($t['net_limit'] ?? null) !== null;
        $good = $t[$net ? 'net_good' : 'good'] ?? null;
        $limit = $t[$net ? 'net_limit' : 'limit'] ?? null;
        $roas = $t[$net ? 'net_roas' : 'roas'] ?? null;
        if ($net && $average !== null) {
            $average *= $share['kept_value'] ?? 1.0;
        }

        return ['net' => $net, 'breakeven' => $roas !== null, 'good' => $good, 'limit' => $limit,
            'roas' => $roas ?? ($average ? round($average * 0.8, 2) : null),
            'roas_good' => $roas !== null && $good > 0 ? round($roas * $limit / $good, 2) : ($average ? round($average * 1.2, 2) : null)];
    }

    /**
     * How a row's cost per purchase and return stand: good · ok · bad, or
     * `early` when it has too few purchases and too little spend to say.
     *
     * @return array{cpp: string, roas: string}
     */
    protected static function tones(array $r, array $bar): array
    {
        $limit = $bar['limit'];
        if ($r['spend'] <= 0) {
            return ['cpp' => 'none', 'roas' => 'none'];
        }
        if ($r['purchases'] === 0) {
            $tone = $r['spend'] >= max(($limit ?? 0) * 1.5, 800) ? 'bad' : 'early';

            return ['cpp' => $tone, 'roas' => $tone];
        }
        // One or two purchases on little money: next week it could be the best row.
        if ($r['purchases'] < 3 && $r['spend'] < ($limit ? $limit * 2 : 1600)) {
            return ['cpp' => 'early', 'roas' => 'early'];
        }
        $cost = $bar['net'] ? $r['net_cpp'] : $r['cost_per_purchase'];
        $return = $bar['net'] ? $r['net_roas'] : $r['roas'];
        $cpp = $limit === null || $cost === null ? 'ok' : ($cost <= $bar['good'] ? 'good' : ($cost <= $limit ? 'ok' : 'bad'));
        $roas = $return === null || $bar['roas'] === null ? $cpp : ($return >= $bar['roas_good'] ? 'good' : ($return >= $bar['roas'] ? 'ok' : 'bad'));

        return ['cpp' => $cpp, 'roas' => $roas];
    }

    /**
     * A group's verdict follows its return, not its cost per purchase: a
     * dearer purchase is fine when the orders are bigger.
     */
    protected static function groupVerdict(array $r, array $tone): array
    {
        $why = $r['purchases'] > 0
            ? number_format((float) $r['roas'], 2).'× return at '.money($r['cost_per_purchase']).' a purchase'
            : money($r['spend']).' spent, no purchase';

        return [['good' => 'Scale', 'ok' => 'Keep', 'bad' => 'Pause'][$tone['roas']] ?? 'Too early', $why];
    }

    /** The hours gathered into four parts of the day. */
    protected function dayparts(array $hours, array $share, array $t): array
    {
        $parts = [];
        foreach (['Night · 12am–6am', 'Morning · 6am–12pm', 'Afternoon · 12pm–6pm', 'Evening · 6pm–12am'] as $i => $label) {
            $rows = array_filter($hours, fn ($h) => intdiv((int) $h['key'], 6) === $i);
            if ($rows) {
                $parts[] = ['label' => $label, 'key' => (string) $i] + self::combine($rows);
            }
        }

        return $this->group($parts, $share, $t);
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
            'hour' => Carbon::createFromTime((int) self::rowKey('hour', $r))->format('g a'),
            default => '?',
        };
    }

    protected static function rowKey(string $kind, array $r): string
    {
        return match ($kind) {
            'age' => (string) ($r['age'] ?? ''),
            'gender' => (string) ($r['gender'] ?? ''),
            'age_gender' => ($r['gender'] ?? '').'|'.($r['age'] ?? ''),
            'hour' => preg_match('/^\d{2}:/', (string) ($r[self::BREAKDOWNS['hour']] ?? '')) ? (string) (int) substr($r[self::BREAKDOWNS['hour']], 0, 2) : '',
            default => self::label($kind, $r),
        };
    }

    protected static function gender(?string $g): string
    {
        return match ($g) {
            'female' => 'Women', 'male' => 'Men', default => 'Unknown',
        };
    }

    /**
     * Age × gender as a grid: each group with the period before it, a total
     * for each age, each gender and everyone, and what stands out. Money Meta
     * can't place (no gender or age known) is named in `other` rather than
     * dropped in silence.
     */
    protected function matrix(array $rows, ?array $beforeRows, array $share, ?array $prevShare, array $t): array
    {
        $genders = ['female' => 'Women', 'male' => 'Men'];
        $split = function (array $r) use ($genders) {
            [$g, $age] = array_pad(explode('|', $r['key']), 2, '');

            return in_array($age, self::AGES, true) && isset($genders[$g]) ? [$g, $age] : null;
        };

        $before = [];
        foreach ($beforeRows ?? [] as $r) {
            $before[self::rowKey('age_gender', $r)] = self::metrics($r);
        }
        $earlier = fn (array $keys) => ($found = array_values(array_intersect_key($before, array_flip($keys)))) && $prevShare
            ? AdOutcomes::net(self::combine($found), $prevShare) : null;

        $cells = [];
        $flat = [];
        $other = [];
        foreach ($rows as $r) {
            if (($at = $split($r)) === null) {
                $other[] = $r;

                continue;
            }
            $flat[] = $cells[$at[0]][$at[1]] = $r + ['before' => $earlier([$r['key']]), 'weak' => null];
        }
        if ($flat === []) {
            return ['ages' => self::AGES, 'genders' => $genders, 'cells' => [], 'by_age' => [], 'by_gender' => [], 'all' => null, 'other' => null, 'notes' => [], 'bar' => null];
        }

        $sum = fn (array $of, string $label, string $key) => ['label' => $label, 'key' => $key,
            'before' => $earlier(array_column($of, 'key'))] + self::combine($of);
        $all = $this->group([$sum($flat, 'Everyone', 'all')], $share, $t)[0];
        foreach ($cells as $g => $byAge) {
            foreach ($byAge as $age => $c) {
                $cells[$g][$age]['weak'] = self::weakStep($c, $all);
            }
        }

        $ages = [];
        foreach (self::AGES as $age) {
            if ($of = array_values(array_filter($flat, fn ($r) => str_ends_with($r['key'], '|'.$age)))) {
                $ages[] = $sum($of, $age, $age);
            }
        }
        $sexes = [];
        foreach ($genders as $g => $label) {
            if (! empty($cells[$g])) {
                $sexes[] = $sum(array_values($cells[$g]), $label, $g);
            }
        }
        $weigh = fn (array $of) => collect($this->group($of, $share, $t, $all['roas']))
            ->map(fn ($r) => $r + ['weak' => self::weakStep($r, $all)])->keyBy('key')->all();

        return [
            'ages' => self::AGES,
            'genders' => $genders,
            'cells' => $cells,
            'by_age' => $weigh($ages),
            'by_gender' => $weigh($sexes),
            'all' => $all + ['weak' => null],
            'other' => $other ? ['spend' => array_sum(array_column($other, 'spend')), 'purchases' => array_sum(array_column($other, 'purchases'))] : null,
            'notes' => $this->groupNotes($flat),
            'bar' => self::bar($t, $share, $all['roas']),
        ];
    }

    /**
     * The step from view to purchase where a group falls furthest behind
     * everyone, when enough people reached that step to tell.
     *
     * @return array{label: string, own: float, all: float}|null
     */
    protected static function weakStep(array $r, array $all): ?array
    {
        $worst = null;
        foreach ([
            ['clicking the ad', 'ctr', 'impressions', 2000],
            ['adding to the cart', 'atc_rate', 'clicks', 50],
            ['starting checkout', 'checkout_rate', 'add_to_cart', 10],
            ['finishing the order', 'purchase_rate', 'checkouts', 10],
        ] as [$label, $rate, $base, $min]) {
            if ($r[$base] < $min || ! $all[$rate] || $r[$rate] === null) {
                continue;
            }
            $gap = $r[$rate] / $all[$rate];
            if ($gap <= 0.75 && ($worst === null || $gap < $worst['gap'])) {
                $worst = ['label' => $label, 'own' => $r[$rate], 'all' => $all[$rate], 'gap' => $gap];
            }
        }

        return $worst;
    }

    /**
     * What stands out in the grid: the best group, the good groups that sell
     * more than their share of the money, and the ones over the limit.
     */
    protected function groupNotes(array $cells): array
    {
        $c = collect($cells);
        $sums = fn ($of) => [
            'groups' => $of->sortByDesc('spend')->pluck('label')->values()->all(),
            'spend' => $of->sum('spend'), 'value' => $of->sum('value'), 'purchases' => $of->sum('purchases'),
            'spend_share' => round($of->sum('spend_share'), 1), 'value_share' => round($of->sum('value_share'), 1),
            'cost_per_purchase' => $of->sum('purchases') > 0 ? round($of->sum('spend') / $of->sum('purchases')) : null,
            'roas' => $of->sum('spend') > 0 ? round($of->sum('value') / $of->sum('spend'), 2) : null,
        ];
        $best = $c->filter(fn ($r) => $r['purchases'] >= 3 && $r['roas'] !== null)->sortByDesc('roas')->first();
        $grow = $c->filter(fn ($r) => $r['purchases'] >= 3 && $r['tone']['roas'] === 'good' && $r['value_share'] > $r['spend_share']);
        $dear = $c->filter(fn ($r) => $r['tone']['roas'] === 'bad');

        return array_filter([
            'best' => $best ? $sums(collect([$best])) : null,
            'grow' => $grow->isNotEmpty() ? $sums($grow) : null,
            'dear' => $dear->isNotEmpty() ? $sums($dear) : null,
        ]);
    }

    /**
     * Every ad with spend in the window: Meta's creative numbers, the same
     * after cancellations (the ad's own tagged orders when it has enough of
     * them, else the share above it), and a verdict against the thresholds.
     */
    protected function scoreboard(array $rows, array $out, array $share, array $t): array
    {
        $tree = [];
        try {
            $tree = $this->ads->structure()['ads'];
        } catch (\Throwable) {
            // Names come with the insights anyway; only status and thumbnails go.
        }

        $list = [];
        foreach ($rows as $r) {
            $id = (string) ($r['ad_id'] ?? '');
            $m = self::metrics($r);
            if ($id === '' || ($m['spend'] <= 0 && $m['impressions'] === 0)) {
                continue;
            }
            $own = AdOutcomes::forAds($out, [$id], $share);
            $meta = $tree[$id] ?? null;
            $row = [
                'id' => $id,
                'name' => (string) ($r['ad_name'] ?? $meta['name'] ?? $id),
                'adset' => (string) ($r['adset_name'] ?? ''),
                'adset_id' => (string) ($r['adset_id'] ?? $meta['adset_id'] ?? ''),
                'campaign' => (string) ($r['campaign_name'] ?? ''),
                'status' => $meta['status'] ?? null,
                'effective_status' => $meta['effective_status'] ?? null,
                'running' => ($meta['effective_status'] ?? null) === 'ACTIVE',
                'thumb' => $meta['thumb'] ?? null,
                'is_video' => $m['video_3s'] > 0,
                'quality' => self::ranking($r['quality_ranking'] ?? null),
                'engagement' => self::ranking($r['engagement_rate_ranking'] ?? null),
                'conversion' => self::ranking($r['conversion_rate_ranking'] ?? null),
                // Orders here that carry this ad's tag, and how they ended.
                'orders' => $own['orders'],
                'delivered' => $own['delivered'],
                'refused' => $own['refused'],
                'refused_pct' => $own['delivered'] + $own['refused'] >= AdOutcomes::MIN_GROUP ? $own['refused_pct'] : null,
            ] + AdOutcomes::net($m, $own);
            $row['verdict'] = self::verdict($row, $t);
            $list[] = $row;
        }
        usort($list, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        return $list;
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
     * Scale · Keep · Watch · Pause · Too early, on Meta's purchases. An ad
     * with enough tagged orders of its own is judged on what a kept purchase
     * costs (its own cancellations counted); the rest on Meta's cost per
     * purchase against the break-even, which already allows for the usual
     * cancellations.
     *
     * @return array{0: string, 1: string} [verdict, reason]
     */
    public static function verdict(array $a, array $t): array
    {
        $own = ($a['kept_basis'] ?? null) === 'own' && ($t['net_limit'] ?? null) !== null && ($a['net_cpp'] ?? null) !== null;
        $good = $own ? $t['net_good'] : $t['good'];
        $limit = $own ? $t['net_limit'] : $t['limit'];
        $cost = $own ? $a['net_cpp'] : $a['cost_per_purchase'];
        $what = $own ? 'a kept purchase' : 'a purchase';
        $results = (int) $a['purchases'];

        if ($results > 0 && $cost === null) {
            return ['Keep', $results.' sold'];
        }
        if ($limit === null) {
            return $results > 0 ? ['Keep', money($cost).' '.$what] : ['Too early', 'no purchase yet to judge by'];
        }
        if ($results === 0) {
            return $a['spend'] >= max($limit * 1.5, 800)
                ? ['Pause', money($a['spend']).' spent, no purchase']
                : ['Too early', money($a['spend']).' spent so far'];
        }
        if (($a['refused_pct'] ?? null) !== null && $a['refused_pct'] >= 40) {
            return ['Watch', round($a['refused_pct']).'% of its orders cancelled'];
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
            'no_sale_spend' => round(array_sum(array_map(fn ($a) => $a['purchases'] === 0 ? $a['spend'] : 0, $ads))),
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

    /**
     * The ad sets of the account, or of whatever the page is narrowed to, with
     * their learning state, audience, budget and numbers both ways.
     */
    protected function adsets(array $sets, array $insights, ?array $scope, array $picker, array $out, array $share): array
    {
        $ins = [];
        foreach ($insights as $r) {
            $ins[(string) ($r['adset_id'] ?? '')] = self::metrics($r);
        }
        $adsBySet = collect($picker['ads'])->groupBy('adset_id')->map(fn ($g) => $g->pluck('id')->all());
        $sets = array_values(array_filter($sets, fn (array $s) => match ($scope['type'] ?? null) {
            'campaign' => (string) ($s['campaign_id'] ?? '') === $scope['id'],
            'adset' => (string) ($s['id'] ?? '') === $scope['id'],
            'ad' => (string) ($s['id'] ?? '') === (string) $scope['adset_id'],
            default => true,
        }));
        $total = array_sum(array_map(fn ($s) => $ins[(string) ($s['id'] ?? '')]['spend'] ?? 0, $sets));

        $list = [];
        foreach ($sets as $s) {
            $id = (string) ($s['id'] ?? '');
            $m = $ins[$id] ?? self::metrics([]);
            if (($s['effective_status'] ?? '') !== 'ACTIVE' && $m['spend'] <= 0) {
                continue;
            }
            $learning = $s['learning_stage_info']['status'] ?? null;
            $tg = $s['targeting'] ?? [];
            $genders = (array) ($tg['genders'] ?? []);
            $list[] = [
                'id' => $id,
                'name' => (string) ($s['name'] ?? $id),
                'campaign_id' => (string) ($s['campaign_id'] ?? ''),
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
            ] + AdOutcomes::net($m, AdOutcomes::forAds($out, $adsBySet[$id] ?? [], $share));
        }
        usort($list, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        return $list;
    }

    /**
     * Our side: what the orders carrying an ad's tag bought, where they ship
     * to, and whether the buyer had ordered before. Narrowed with the page.
     */
    protected function buyers(DateRange $range, ?array $scope, array $picker): array
    {
        $query = $range->constrain(Order::query())->whereNotNull('source_content')->where('source_content', '!=', '');
        if ($scope) {
            // A link names its ad by id, older ones by the ad's name.
            $names = collect($picker['ads'])->whereIn('id', $scope['ad_ids'])->pluck('name')->filter()->all();
            $query->whereIn('source_content', [...$scope['ad_ids'], ...$names]);
        }
        $orders = $query->get(['id', 'status', 'total', 'district', 'customer_phone', 'created_at']);
        if ($orders->isEmpty()) {
            return ['orders' => 0, 'products' => [], 'districts' => [], 'returning' => 0];
        }

        $products = OrderItem::query()->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('product_id, name, SUM(quantity) as units, COUNT(DISTINCT order_id) as orders, COALESCE(SUM(subtotal), 0) as revenue')
            ->groupBy('product_id', 'name')->orderByDesc('orders')->orderByDesc('revenue')->limit(15)->get()
            ->map(fn ($p) => ['product_id' => $p->product_id, 'name' => (string) $p->name, 'units' => (int) $p->units, 'orders' => (int) $p->orders, 'revenue' => round((float) $p->revenue)])
            ->all();

        $districts = $orders->groupBy(fn ($o) => trim((string) $o->district) ?: 'Not given')
            ->map(function ($g, $name) {
                $delivered = $g->where('status', 'delivered')->count();
                $ref = $g->whereIn('status', AdOutcomes::REFUSED)->count();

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
}
