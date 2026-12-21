<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdAction;
use App\Models\AdSpendDay;
use App\Services\Meta\AdGuards;
use App\Services\Meta\AdsAdvisor;
use App\Services\Meta\AdsAnalysis;
use App\Services\Meta\MetaAdsManager;
use App\Support\AdVat;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Admin → Meta ads (owner, 2026-12-18; rebuilt 2026-12-22). Two tabs:
 *
 *   Manage    every campaign, ad set and ad in one table, with the switches,
 *             budgets, renames, copies, bulk changes, guards and the log.
 *   Analysis  the numbers every way, for the account or one object in it.
 *
 * Admins only (the `ads` section is in no other role's list): these buttons
 * spend money. Every change goes through MetaAdsManager, which checks the
 * object is in this store's ad account and logs it.
 */
class AdsController extends Controller
{
    public function index(Request $request, AdsAdvisor $advisor, MetaAdsManager $ads, AdGuards $guards): View|JsonResponse
    {
        $range = DateRange::fromRequest($request, '7d');
        if ($request->boolean('refresh')) {
            $ads->forget();
            Cache::forget('ads.ins.'.$ads->accountId().'.'.$range->cacheKey());
        }

        $report = $advisor->report($range);
        $rows = $this->rows($report);
        // The table asks for fresh rows after a change, without the page.
        if ($request->boolean('rows') && $request->expectsJson()) {
            return response()->json(['rows' => $rows, 'pacing' => $report['pacing'], 'log' => $this->logRows()]);
        }

        $due = null;
        if ($report['account_id']) {
            try {
                $due = $guards->due();
            } catch (\Throwable) {
                // Meta is unreachable: the guards card says so instead of guessing.
            }
        }

        return view('admin.ads.index', [
            'range' => $range,
            'report' => $report,
            'rows' => $rows,
            'timeline' => $this->timeline(),
            'guards' => ['settings' => $guards->settings(), 'limits' => $report['account_id'] ? $guards->limits() : null, 'due' => $due],
            'log' => $this->logRows(),
        ]);
    }

    /**
     * Ads → Analysis (owner, 2026-12-21): every cut Meta will give, for the
     * whole account or narrowed to one campaign, ad set or ad (?level=&id=).
     */
    public function analysis(Request $request, AdsAnalysis $analysis, MetaAdsManager $ads): View
    {
        $range = DateRange::fromRequest($request, '30d');
        if ($request->boolean('refresh')) {
            $ads->forget();
            $analysis->forget();
        }

        return view('admin.ads.analysis', [
            'range' => $range,
            'a' => $analysis->report($range, $request->query('level'), $request->query('id')),
            'timeline' => $this->timeline(),
        ]);
    }

    public function status(Request $request, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:campaign,adset,ad',
            'id' => 'required|string|regex:/^\d{5,25}$/',
            'status' => 'required|in:ACTIVE,PAUSED',
            'source' => 'nullable|in:manual,suggestion,ai,claude',
        ]);

        return $this->done($request, fn () => $ads->setStatus($data['type'], $data['id'], $data['status'], $request->user(), $data['source'] ?? 'manual'));
    }

    public function budget(Request $request, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:campaign,adset',
            'id' => 'required|string|regex:/^\d{5,25}$/',
            'amount' => 'required|numeric|min:1|max:10000000',
            'source' => 'nullable|in:manual,suggestion,ai,claude',
        ]);

        return $this->done($request, fn () => $ads->setDailyBudget($data['type'], $data['id'], (float) $data['amount'], $request->user(), $data['source'] ?? 'manual'));
    }

    public function rename(Request $request, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:campaign,adset,ad',
            'id' => 'required|string|regex:/^\d{5,25}$/',
            'name' => 'required|string|max:200',
        ]);

        return $this->done($request, fn () => $ads->rename($data['type'], $data['id'], $data['name'], $request->user()));
    }

    public function copy(Request $request, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:adset,ad',
            'id' => 'required|string|regex:/^\d{5,25}$/',
        ]);

        return $this->done($request, fn () => $ads->duplicate($data['type'], $data['id'], $request->user()));
    }

    /**
     * The same change to several rows at once: switch them on or off, or give
     * each the new daily budget the page showed before it was confirmed. Each
     * one is checked, sent and logged on its own, so one refusal never stops
     * the rest.
     */
    public function bulk(Request $request, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'op' => 'required|in:status,budget',
            'status' => 'required_if:op,status|in:ACTIVE,PAUSED',
            'items' => 'required|array|min:1|max:50',
            'items.*.type' => 'required|in:campaign,adset,ad',
            'items.*.id' => 'required|string|regex:/^\d{5,25}$/',
            'items.*.amount' => 'required_if:op,budget|numeric|min:1|max:10000000',
        ]);

        $done = 0;
        $failed = [];
        foreach ($data['items'] as $item) {
            try {
                $action = $data['op'] === 'status'
                    ? $ads->setStatus($item['type'], $item['id'], $data['status'], $request->user(), 'bulk')
                    : $ads->setDailyBudget($item['type'], $item['id'], (float) $item['amount'], $request->user(), 'bulk');
                if ($action->ok) {
                    $done++;
                } else {
                    $failed[] = '“'.$action->object_name.'”: '.$action->error;
                }
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                $failed[] = $e->getMessage();
            }
        }

        $what = $data['op'] === 'budget' ? 'budget'.($done === 1 ? '' : 's').' changed' : ($data['status'] === 'PAUSED' ? 'paused' : 'switched on');
        $message = $done.' '.$what.'.'.($failed ? ' '.count($failed).' not changed: '.implode(' · ', array_slice($failed, 0, 3)) : '');
        if ($request->expectsJson()) {
            return response()->json(['ok' => $done > 0, 'message' => $message, 'done' => $done, 'failed' => $failed]);
        }

        return back()->with($done > 0 ? 'success' : 'error', $message);
    }

    /** Put one change from the log back: switch it back, or restore the budget. */
    public function undo(Request $request, AdAction $action, MetaAdsManager $ads): RedirectResponse|JsonResponse
    {
        $reverse = $action->reverse();
        if ($reverse === null) {
            return $this->fail($request, 'That change has nothing to put back.');
        }

        return $this->done($request, fn () => $reverse['kind'] === 'status'
            ? $ads->setStatus($action->object_type, $action->object_id, $reverse['status'], $request->user(), 'undo')
            : $ads->setDailyBudget($action->object_type, $action->object_id, $reverse['amount'], $request->user(), 'undo'));
    }

    public function guards(Request $request, AdGuards $guards): RedirectResponse
    {
        $data = $request->validate([
            'stop_loss.on' => 'nullable|boolean',
            'stop_loss.spend' => 'nullable|numeric|min:100|max:1000000',
            'stop_loss.days' => 'nullable|integer|min:1|max:14',
            'too_dear.on' => 'nullable|boolean',
            'too_dear.cost' => 'nullable|numeric|min:100|max:1000000',
            'too_dear.purchases' => 'nullable|integer|min:1|max:50',
            'too_dear.days' => 'nullable|integer|min:1|max:14',
        ]);
        $saved = $guards->save($data);
        $on = array_keys(array_filter($saved, fn ($g) => $g['on']));

        return back()->withFragment('guards')->with('success', $on === []
            ? 'Guards saved. Both are off: nothing is paused automatically.'
            : 'Guards saved. '.implode(' and ', array_map(fn ($g) => $g === 'stop_loss' ? 'Stop-loss' : 'Too dear', $on)).' '.(count($on) === 1 ? 'is' : 'are').' on, checked every hour.');
    }

    /** Run a change; say plainly what happened, Meta's own words on failure. */
    protected function done(Request $request, callable $change): RedirectResponse|JsonResponse
    {
        try {
            $action = $change();
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return $this->fail($request, $e->getMessage());
        }
        if (! $action->ok) {
            return $this->fail($request, 'Meta refused the change: '.$action->error);
        }

        $message = $action->describe().' — “'.$action->object_name.'”. Meta can take a minute to show it.';

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'action' => $action->id, 'undo' => $action->reverse() !== null])
            : back()->with('success', $message);
    }

    protected function fail(Request $request, string $message): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['ok' => false, 'message' => $message], 422)
            : back()->with('error', $message);
    }

    /**
     * The report's campaigns → ad sets → ads as three flat lists for the
     * Manage table, each row carrying its parents so the table can narrow one
     * level by what is ticked on the level above.
     *
     * @return array{campaigns: list<array>, adsets: list<array>, ads: list<array>}
     */
    protected function rows(array $report): array
    {
        $row = fn (array $n, string $type, array $extra = []) => [
            'type' => $type,
            'id' => (string) $n['id'],
            'name' => (string) $n['name'],
            'status' => $n['status'] ?? null,
            'effective' => $n['effective_status'] ?? null,
            'daily_budget' => $n['daily_budget'] ?? null,
            'lifetime_budget' => $n['lifetime_budget'] ?? null,
            'spend' => round((float) $n['spend']),
            'impressions' => (int) $n['impressions'],
            'ctr' => $n['ctr'],
            'frequency' => $n['frequency'] ?? null,
            'purchases' => (int) $n['purchases'],
            'value' => round((float) $n['value']),
            'net_value' => round((float) $n['net_value']),
            'cpp' => $n['cost_per_purchase'],
            'roas' => $n['meta_roas'],
            'net_purchases' => $n['net_purchases'],
            'net_cpp' => $n['net_cpp'],
            'net_roas' => $n['net_roas'],
            'kept_pct' => $n['kept_pct'],
            'own' => ($n['kept_basis'] ?? null) === 'own',
            'orders' => (int) $n['orders'],
            'refused' => (int) $n['refused'],
            'verdict' => $n['verdict'][0],
            'why' => $n['verdict'][1],
        ] + $extra;

        $out = ['campaigns' => [], 'adsets' => [], 'ads' => []];
        foreach ([...$report['campaigns'], ...$report['quiet']] as $c) {
            $out['campaigns'][] = $row($c, 'campaign', ['cbo' => $c['cbo'], 'ad_count' => $c['ad_count'], 'running_ads' => $c['running_ads']]);
            foreach ($c['adsets'] as $s) {
                $out['adsets'][] = $row($s, 'adset', ['campaign_id' => (string) $c['id'], 'campaign' => $c['name'], 'ad_count' => $s['ad_count'], 'running_ads' => $s['running_ads']]);
                foreach ($s['ads'] as $a) {
                    $out['ads'][] = $row($a, 'ad', ['campaign_id' => (string) $c['id'], 'campaign' => $c['name'], 'adset_id' => (string) $s['id'], 'adset' => $s['name'], 'thumb' => $a['thumb']]);
                }
            }
        }
        // Archived or deleted on Meta, but they spent or sold in the window.
        foreach ($report['older'] as $a) {
            $out['ads'][] = $row($a, 'ad', ['campaign_id' => '', 'campaign' => (string) ($a['campaign_name'] ?? ''), 'adset_id' => '', 'adset' => '', 'thumb' => null, 'older' => true]);
        }

        return $out;
    }

    /**
     * The last changes sent to Meta, for the log under the table. Only the
     * newest change to each object can be put back: undoing an older one
     * would fight whatever came after it.
     *
     * @return list<array<string, mixed>>
     */
    protected function logRows(): array
    {
        $seen = [];

        return AdAction::query()->with('user:id,name')->latest('id')->limit(25)->get()->map(function (AdAction $a) use (&$seen) {
            $newest = ! isset($seen[$a->object_id]);
            $seen[$a->object_id] = true;

            return [
                'id' => $a->id,
                'ok' => (bool) $a->ok,
                'what' => $a->describe(),
                'type' => $a->object_type === 'adset' ? 'ad set' : $a->object_type,
                'name' => (string) $a->object_name,
                'who' => $a->user?->name ?? ($a->source === 'guard' ? 'A guard' : 'The store'),
                'via' => $a->sourceLabel(),
                'note' => $a->note,
                'error' => $a->ok ? null : $a->error,
                'when' => $a->created_at?->diffForHumans(),
                'at' => $a->created_at?->timezone(DateRange::timezone())->format('j M, g:i a'),
                'undo' => $newest && $a->reverse() !== null,
            ];
        })->all();
    }

    /**
     * The account's spend day by day for the date slider, VAT on: from the
     * first synced day (at most a year back) to today.
     *
     * @return list<array{d: string, s: float}>
     */
    protected function timeline(): array
    {
        $today = now(DateRange::timezone())->startOfDay();
        $from = $today->copy()->subDays(364);
        $spend = AdSpendDay::query()->whereDate('date', '>=', $from->toDateString())
            ->selectRaw('date, SUM(spend) as spend')->groupBy('date')->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->date)->toDateString() => (float) $r->spend]);
        if ($spend->isNotEmpty()) {
            $from = Carbon::parse($spend->keys()->min(), DateRange::timezone());
        } else {
            $from = $today->copy()->subDays(89);
        }
        // Never a slider shorter than 30 days, even on a young account.
        if ($from->gt($today->copy()->subDays(29))) {
            $from = $today->copy()->subDays(29);
        }

        $days = [];
        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $days[] = ['d' => $d->toDateString(), 's' => round(AdVat::gross($spend[$d->toDateString()] ?? 0.0))];
        }

        return $days;
    }
}
