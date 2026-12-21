<?php

namespace App\Services\Meta;

use App\Models\AdAction;
use App\Models\User;
use App\Services\Meta\Exceptions\MetaApiException;
use App\Support\DateRange;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

/**
 * The Ads page's line to Meta (owner, 2026-12-18). Reads this store's ad
 * account — campaigns, ad sets and ads with their live numbers — and makes the
 * two changes the page offers: switch something on or off, and set a daily
 * budget. The token also reaches the owner's other businesses, so every change
 * is checked against this store's account first, and every change is written
 * to ad_actions whether Meta took it or not.
 *
 * Meta keeps money in the currency's minor unit (poisha for BDT): a
 * daily_budget of "150000" is ৳1,500. Everything here leaves in taka.
 */
class MetaAdsManager
{
    public const TYPES = ['campaign', 'adset', 'ad'];

    /** A budget may at most triple in one change, and never drop under this. */
    public const MAX_STEP = 3;

    public const MIN_DAILY = 100;

    /** Who asked for a change, as ad_actions records it. */
    public const SOURCES = ['manual', 'suggestion', 'ai', 'claude', 'bulk', 'undo', 'guard'];

    /** Delivery states worth listing; old archived ads stay out. */
    protected const LISTED = ['ACTIVE', 'PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED', 'PENDING_REVIEW', 'DISAPPROVED', 'WITH_ISSUES', 'IN_PROCESS', 'PREAPPROVED', 'PENDING_BILLING_INFO'];

    public function __construct(
        protected MetaGraphClient $graph,
        protected MetaSettings $settings,
    ) {}

    /**
     * This store's ad account, "act_…": the owner's own list first, else the
     * account the spend sync proved is ours (its ads brought orders here).
     */
    public function accountId(): ?string
    {
        $saved = array_filter(array_map('trim', explode(',', (string) $this->settings->get('ad_spend_accounts', ''))));
        if ($saved !== []) {
            return MetaAdSpendSync::normalise((string) reset($saved));
        }
        $ours = MetaAdSpendSync::ours();
        if ($ours !== []) {
            return (string) reset($ours);
        }
        foreach ((array) (MetaAdSpendSync::lastState()['accounts'] ?? []) as $account => $rows) {
            if ((int) $rows > 0) {
                return (string) $account;
            }
        }

        return null;
    }

    public function account(): ?array
    {
        $act = $this->accountId();
        if ($act === null) {
            return null;
        }

        return Cache::remember('ads.acct.'.$act, 300, function () use ($act) {
            $a = $this->graph->request('GET', $act, ['fields' => 'name,currency,account_status,disable_reason,amount_spent,spend_cap,balance,timezone_name']);

            return [
                'id' => $act,
                'name' => (string) ($a['name'] ?? $act),
                'currency' => (string) ($a['currency'] ?? 'BDT'),
                // 1 active · 2 disabled · 3 unsettled · 7 pending review · 9 grace period · 101 closed
                'status' => (int) ($a['account_status'] ?? 0),
                // Spent but not yet charged to the card.
                'owed' => isset($a['balance']) ? self::taka($a['balance']) : null,
                'spend_cap' => ! empty($a['spend_cap']) ? self::taka($a['spend_cap']) : null,
                'amount_spent' => isset($a['amount_spent']) ? self::taka($a['amount_spent']) : null,
            ];
        });
    }

    /**
     * Campaigns, ad sets and ads that are running or paused, with budgets in
     * taka. Archived and deleted ones are left to Ads Manager.
     */
    public function structure(): array
    {
        $act = $this->accountId();
        if ($act === null) {
            return ['campaigns' => [], 'adsets' => [], 'ads' => []];
        }

        return Cache::remember('ads.tree.'.$act, 120, function () use ($act) {
            $listed = json_encode(self::LISTED);
            $budget = fn (array $r) => [
                'daily_budget' => ! empty($r['daily_budget']) ? self::taka($r['daily_budget']) : null,
                'lifetime_budget' => ! empty($r['lifetime_budget']) ? self::taka($r['lifetime_budget']) : null,
            ];

            $campaigns = [];
            foreach ($this->pages($act.'/campaigns', ['fields' => 'id,name,status,effective_status,objective,daily_budget,lifetime_budget', 'effective_status' => json_encode(['ACTIVE', 'PAUSED', 'WITH_ISSUES', 'IN_PROCESS'])], 2) as $r) {
                $campaigns[$r['id']] = ['id' => $r['id'], 'name' => $r['name'] ?? $r['id'], 'status' => $r['status'] ?? null,
                    'effective_status' => $r['effective_status'] ?? null, 'objective' => $r['objective'] ?? null] + $budget($r);
            }
            $adsets = [];
            foreach ($this->pages($act.'/adsets', ['fields' => 'id,name,campaign_id,status,effective_status,daily_budget,lifetime_budget,optimization_goal', 'effective_status' => $listed], 3) as $r) {
                $adsets[$r['id']] = ['id' => $r['id'], 'name' => $r['name'] ?? $r['id'], 'campaign_id' => $r['campaign_id'] ?? null,
                    'status' => $r['status'] ?? null, 'effective_status' => $r['effective_status'] ?? null] + $budget($r);
            }
            $ads = [];
            foreach ($this->pages($act.'/ads', ['fields' => 'id,name,adset_id,campaign_id,status,effective_status,creative{thumbnail_url}', 'effective_status' => $listed], 3) as $r) {
                $ads[$r['id']] = ['id' => $r['id'], 'name' => $r['name'] ?? $r['id'], 'adset_id' => $r['adset_id'] ?? null,
                    'campaign_id' => $r['campaign_id'] ?? null, 'status' => $r['status'] ?? null,
                    'effective_status' => $r['effective_status'] ?? null, 'thumb' => $r['creative']['thumbnail_url'] ?? null];
            }

            return compact('campaigns', 'adsets', 'ads');
        });
    }

    /**
     * Each ad's numbers over the window, straight from Meta: reach and
     * frequency can't be added up from the daily sync, so they come from here.
     *
     * @return array<string, array> keyed by ad id
     */
    public function insights(DateRange $range): array
    {
        $act = $this->accountId();
        if ($act === null) {
            return [];
        }

        return Cache::remember('ads.ins.'.$act.'.'.$range->cacheKey(), $this->ttl($range), function () use ($act, $range) {
            $out = [];
            foreach ($this->pages($act.'/insights', $this->window($range) + [
                'level' => 'ad',
                'fields' => 'ad_id,spend,impressions,reach,frequency,inline_link_clicks,inline_link_click_ctr,cpm,actions,action_values',
            ], 3) as $r) {
                $actions = collect($r['actions'] ?? [])->pluck('value', 'action_type');
                $pick = fn (array $types) => (int) round((float) (collect($types)->map(fn ($t) => $actions[$t] ?? null)->first(fn ($v) => $v !== null) ?? 0));
                $out[(string) $r['ad_id']] = [
                    'spend' => round((float) ($r['spend'] ?? 0), 2),
                    'impressions' => (int) ($r['impressions'] ?? 0),
                    'reach' => (int) ($r['reach'] ?? 0),
                    'frequency' => isset($r['frequency']) ? round((float) $r['frequency'], 2) : null,
                    'clicks' => (int) ($r['inline_link_clicks'] ?? 0),
                    'ctr' => isset($r['inline_link_click_ctr']) ? round((float) $r['inline_link_click_ctr'], 2) : null,
                    'cpm' => isset($r['cpm']) ? round((float) $r['cpm'], 2) : null,
                    'landing_views' => $pick(['landing_page_view', 'omni_landing_page_view']),
                    'add_to_cart' => $pick(['offsite_conversion.fb_pixel_add_to_cart', 'omni_add_to_cart', 'add_to_cart']),
                    'checkouts' => $pick(['offsite_conversion.fb_pixel_initiate_checkout', 'omni_initiated_checkout', 'initiate_checkout']),
                    'meta_purchases' => MetaAdSpendSync::purchases($r['actions'] ?? []),
                    // What those purchases were worth, as the pixel reported it.
                    'meta_value' => AdsAnalysis::metrics(['action_values' => $r['action_values'] ?? []])['value'],
                ];
            }

            return $out;
        });
    }

    /**
     * Who the money reached: by age and gender, and by placement. Meta can't
     * tell us which of our orders came from which age group, so these use
     * Meta's own purchase count.
     */
    public function breakdowns(DateRange $range): array
    {
        $act = $this->accountId();
        if ($act === null) {
            return ['audience' => [], 'placements' => []];
        }

        return Cache::remember('ads.brk.'.$act.'.'.$range->cacheKey(), max(900, $this->ttl($range)), function () use ($act, $range) {
            $read = function (string $breakdowns, callable $label) use ($act, $range) {
                $rows = [];
                foreach ($this->pages($act.'/insights', $this->window($range) + [
                    'level' => 'account', 'breakdowns' => $breakdowns,
                    'fields' => 'spend,impressions,inline_link_clicks,actions',
                ], 2) as $r) {
                    $spend = (float) ($r['spend'] ?? 0);
                    if ($spend <= 0) {
                        continue;
                    }
                    $purchases = MetaAdSpendSync::purchases($r['actions'] ?? []);
                    $impressions = (int) ($r['impressions'] ?? 0);
                    $clicks = (int) ($r['inline_link_clicks'] ?? 0);
                    $rows[] = [
                        'label' => $label($r),
                        'spend' => round($spend, 2),
                        'impressions' => $impressions,
                        'clicks' => $clicks,
                        'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null,
                        'meta_purchases' => $purchases,
                        'cost_per_purchase' => $purchases > 0 ? round($spend / $purchases) : null,
                    ];
                }
                usort($rows, fn ($a, $b) => $b['spend'] <=> $a['spend']);

                return $rows;
            };

            return [
                'audience' => $read('age,gender', fn ($r) => ucfirst((string) ($r['gender'] ?? '')).' '.($r['age'] ?? '')),
                'placements' => $read('publisher_platform,platform_position', fn ($r) => ucfirst((string) ($r['publisher_platform'] ?? '')).' · '.str_replace('_', ' ', (string) ($r['platform_position'] ?? ''))),
            ];
        });
    }

    /**
     * Switch a campaign, ad set or ad on (ACTIVE) or off (PAUSED).
     *
     * @throws InvalidArgumentException|RuntimeException when it isn't ours or the input is wrong
     */
    public function setStatus(string $type, string $id, string $status, ?User $user, string $source = 'manual'): AdAction
    {
        $status = strtoupper($status);
        if (! in_array($status, ['ACTIVE', 'PAUSED'], true)) {
            throw new InvalidArgumentException('Status must be ACTIVE or PAUSED.');
        }
        $obj = $this->owned($type, $id, 'name,status');

        return $this->send($user, $source, [
            'object_type' => $type, 'object_id' => $id, 'object_name' => $obj['name'] ?? null,
            'action' => $status === 'ACTIVE' ? 'resume' : 'pause',
            'before' => $obj['status'] ?? null, 'after' => $status,
        ], ['status' => $status]);
    }

    /**
     * Set the daily budget of a campaign (Advantage campaign budget) or an ad
     * set, in taka. Lifetime budgets are left to Ads Manager.
     */
    public function setDailyBudget(string $type, string $id, float $taka, ?User $user, string $source = 'manual'): AdAction
    {
        if (! in_array($type, ['campaign', 'adset'], true)) {
            throw new InvalidArgumentException('Only a campaign or an ad set has a budget.');
        }
        $obj = $this->owned($type, $id, 'name,daily_budget,lifetime_budget');
        $old = ! empty($obj['daily_budget']) ? self::taka($obj['daily_budget']) : 0.0;
        if ($old <= 0) {
            throw new RuntimeException(! empty($obj['lifetime_budget'])
                ? 'This one runs on a lifetime budget — change it in Ads Manager.'
                : 'This one has no daily budget of its own: '.($type === 'adset' ? 'its campaign holds' : 'its ad sets hold').' the budget.');
        }
        $taka = round($taka);
        if ($taka < self::MIN_DAILY) {
            throw new InvalidArgumentException('A daily budget under '.money(self::MIN_DAILY).' is too small for Meta to spend well.');
        }
        if ($taka > $old * self::MAX_STEP) {
            throw new InvalidArgumentException('That is more than '.self::MAX_STEP.'× today\'s '.money($old).' in one step — raise it gradually (20–30% at a time keeps Meta out of the learning phase).');
        }

        return $this->send($user, $source, [
            'object_type' => $type, 'object_id' => $id, 'object_name' => $obj['name'] ?? null,
            'action' => 'budget', 'before' => (string) $old, 'after' => (string) $taka,
        ], ['daily_budget' => (string) (int) round($taka * 100)]);
    }

    /** Give a campaign, ad set or ad a new name. */
    public function rename(string $type, string $id, string $name, ?User $user, string $source = 'manual'): AdAction
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '' || mb_strlen($name) > 200) {
            throw new InvalidArgumentException('A name needs 1 to 200 characters.');
        }
        $obj = $this->owned($type, $id, 'name');

        return $this->send($user, $source, [
            'object_type' => $type, 'object_id' => $id, 'object_name' => $name,
            'action' => 'rename', 'before' => mb_substr((string) ($obj['name'] ?? ''), 0, 40), 'after' => mb_substr($name, 0, 40),
        ], ['name' => $name]);
    }

    /**
     * Copy an ad set (with its ads) or an ad, next to the original. The copy
     * always starts PAUSED, so nothing spends until it is looked at and
     * switched on; Meta names it "… - Copy". Meta copies at most three ads
     * along with an ad set in one go, so bigger ad sets and whole campaigns
     * are left to Ads Manager.
     */
    public function duplicate(string $type, string $id, ?User $user, string $source = 'manual'): AdAction
    {
        if (! in_array($type, ['adset', 'ad'], true)) {
            throw new InvalidArgumentException('Only an ad set or an ad can be copied from here.');
        }
        $obj = $this->owned($type, $id, 'name');
        if ($type === 'adset') {
            $ads = count(array_filter($this->structure()['ads'], fn ($a) => (string) $a['adset_id'] === $id));
            if ($ads > 3) {
                throw new RuntimeException('This ad set has '.$ads.' ads, and Meta copies at most 3 along with an ad set from outside Ads Manager. Copy it there, or copy the ads you want one by one.');
            }
        }

        $action = new AdAction([
            'user_id' => $user?->id, 'source' => in_array($source, self::SOURCES, true) ? $source : 'manual',
            'object_type' => $type, 'object_id' => $id, 'object_name' => $obj['name'] ?? null, 'action' => 'copy',
        ]);
        try {
            $r = $this->graph->request('POST', $id.'/copies', ['status_option' => 'PAUSED'] + ($type === 'adset' ? ['deep_copy' => 'true'] : []));
            $action->ok = true;
            $action->after = (string) ($r['copied_'.$type.'_id'] ?? '');
        } catch (MetaApiException $e) {
            $action->ok = false;
            $action->error = mb_substr($e->getMessage(), 0, 500);
        }
        $action->save();
        $this->forget();

        return $action;
    }

    /**
     * Every campaign, ad set and ad the pages can be narrowed to: what Meta
     * lists now, plus anything older the spend sync saw in the window. With
     * each one's spend (before VAT) in the window, biggest first.
     *
     * @return array{campaigns: list<array>, adsets: list<array>, ads: list<array>}
     */
    public function picker(DateRange $range): array
    {
        try {
            $tree = $this->structure();
        } catch (\Throwable) {
            $tree = ['campaigns' => [], 'adsets' => [], 'ads' => []];
        }

        $q = \App\Models\AdSpendDay::query();
        if (! $range->isAllTime()) {
            $q->whereDate('date', '>=', $range->start->toDateString())->whereDate('date', '<=', $range->end->toDateString());
        }
        $rows = $q->selectRaw('ad_id, MAX(ad_name) as ad_name, MAX(adset_id) as adset_id, MAX(adset_name) as adset_name, MAX(campaign_id) as campaign_id, MAX(campaign_name) as campaign_name, SUM(spend) as spend')
            ->groupBy('ad_id')->get();

        $campaigns = [];
        $adsets = [];
        $ads = [];
        foreach ($tree['campaigns'] as $id => $c) {
            $campaigns[(string) $id] = ['id' => (string) $id, 'name' => $c['name'], 'status' => $c['effective_status'], 'spend' => 0.0];
        }
        foreach ($tree['adsets'] as $id => $s) {
            $adsets[(string) $id] = ['id' => (string) $id, 'name' => $s['name'], 'campaign_id' => (string) $s['campaign_id'], 'status' => $s['effective_status'], 'spend' => 0.0];
        }
        foreach ($tree['ads'] as $id => $a) {
            $ads[(string) $id] = ['id' => (string) $id, 'name' => $a['name'], 'adset_id' => (string) $a['adset_id'], 'campaign_id' => (string) $a['campaign_id'],
                'status' => $a['effective_status'], 'thumb' => $a['thumb'] ?? null, 'spend' => 0.0];
        }
        foreach ($rows as $r) {
            $spend = (float) $r->spend;
            $ad = (string) $r->ad_id;
            $set = (string) ($ads[$ad]['adset_id'] ?? $r->adset_id);
            $camp = (string) ($ads[$ad]['campaign_id'] ?? $r->campaign_id);
            $ads[$ad] ??= ['id' => $ad, 'name' => (string) ($r->ad_name ?: 'Ad '.$ad), 'adset_id' => $set, 'campaign_id' => $camp, 'status' => null, 'thumb' => null, 'spend' => 0.0];
            $ads[$ad]['spend'] += $spend;
            if ($set !== '') {
                $adsets[$set] ??= ['id' => $set, 'name' => (string) ($r->adset_name ?: 'Ad set '.$set), 'campaign_id' => $camp, 'status' => null, 'spend' => 0.0];
                $adsets[$set]['spend'] += $spend;
            }
            if ($camp !== '') {
                $campaigns[$camp] ??= ['id' => $camp, 'name' => (string) ($r->campaign_name ?: 'Campaign '.$camp), 'status' => null, 'spend' => 0.0];
                $campaigns[$camp]['spend'] += $spend;
            }
        }

        $sort = function (array $list) {
            $list = array_values(array_map(fn ($x) => ['spend' => round($x['spend'])] + $x, $list));
            usort($list, fn ($a, $b) => [$b['status'] === 'ACTIVE', $b['spend']] <=> [$a['status'] === 'ACTIVE', $a['spend']]);

            return $list;
        };

        return ['campaigns' => $sort($campaigns), 'adsets' => $sort($adsets), 'ads' => $sort($ads)];
    }

    /** Forget what was read from Meta, after a change or on "Refresh". */
    public function forget(): void
    {
        $act = $this->accountId();
        if ($act !== null) {
            Cache::forget('ads.tree.'.$act);
            Cache::forget('ads.acct.'.$act);
        }
    }

    protected function send(?User $user, string $source, array $log, array $params): AdAction
    {
        $action = new AdAction($log + [
            'user_id' => $user?->id,
            'source' => in_array($source, self::SOURCES, true) ? $source : 'manual',
        ]);
        try {
            $this->graph->request('POST', $log['object_id'], $params);
            $action->ok = true;
        } catch (MetaApiException $e) {
            $action->ok = false;
            $action->error = mb_substr($e->getMessage(), 0, 500);
        }
        $action->save();
        $this->forget();

        return $action;
    }

    /**
     * Read the object and make sure it lives in this store's ad account.
     */
    protected function owned(string $type, string $id, string $fields): array
    {
        if (! in_array($type, self::TYPES, true) || ! ctype_digit($id)) {
            throw new InvalidArgumentException('Not a Meta campaign, ad set or ad.');
        }
        $act = $this->accountId();
        if ($act === null) {
            throw new RuntimeException('No ad account is connected for this store.');
        }
        $obj = $this->graph->request('GET', $id, ['fields' => 'account_id,'.$fields]);
        if (MetaAdSpendSync::normalise((string) ($obj['account_id'] ?? '')) !== $act) {
            throw new RuntimeException('That isn\'t in this store\'s ad account.');
        }

        return $obj;
    }

    public function pages(string $path, array $params, int $max): array
    {
        $out = [];
        $params['limit'] ??= 200;
        for ($i = 0; $i < $max; $i++) {
            $r = $this->graph->request('GET', $path, $params);
            $out = [...$out, ...($r['data'] ?? [])];
            $after = $r['paging']['cursors']['after'] ?? null;
            if (empty($r['paging']['next']) || ! $after) {
                break;
            }
            $params['after'] = $after;
        }

        return $out;
    }

    /** The window as Meta reads it — dates in the ad account's own day. */
    public function window(DateRange $range): array
    {
        if ($range->isAllTime()) {
            return ['date_preset' => 'maximum'];
        }
        $tz = 'Asia/Dhaka';

        return ['time_range' => json_encode([
            'since' => $range->start->copy()->setTimezone($tz)->toDateString(),
            'until' => $range->end->copy()->setTimezone($tz)->toDateString(),
        ])];
    }

    public function ttl(DateRange $range): int
    {
        return $range->isAllTime() || $range->end->isFuture() || $range->end->isToday() ? 600 : 3600;
    }

    public static function taka(mixed $minor): float
    {
        return round(((float) $minor) / 100, 2);
    }
}
