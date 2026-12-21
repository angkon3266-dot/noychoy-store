<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdAction;
use App\Services\Ai\AdsAnalyst;
use App\Services\Meta\AdsAdvisor;
use App\Services\Meta\AdsAnalysis;
use App\Services\Meta\MetaAdsManager;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Admin → Ads (owner, 2026-12-18): Meta ads with the orders they really
 * brought, suggestions, an AI read, and on/off + budget controls. Admins only
 * (the `ads` section is in no other role's list): these buttons spend money.
 */
class AdsController extends Controller
{
    public function index(Request $request, AdsAdvisor $advisor, MetaAdsManager $ads): View
    {
        $range = DateRange::fromRequest($request, '7d');
        if ($request->boolean('refresh')) {
            $ads->forget();
            Cache::forget('ads.ins.'.$ads->accountId().'.'.$range->cacheKey());
        }

        return view('admin.ads.index', [
            'range' => $range,
            'report' => $advisor->report($range),
            'ai' => AdsAnalyst::last(),
            'aiEnabled' => app(AdsAnalyst::class)->enabled(),
            'log' => AdAction::query()->with('user:id,name')->latest()->limit(12)->get(),
        ]);
    }

    /**
     * Ads → Analysis (owner, 2026-12-21): every cut of the account Meta will
     * give, next to the real orders, to review before adjusting.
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
            'a' => $analysis->report($range),
        ]);
    }

    public function status(Request $request, MetaAdsManager $ads): RedirectResponse
    {
        $data = $request->validate([
            'type' => 'required|in:campaign,adset,ad',
            'id' => 'required|string|regex:/^\d{5,25}$/',
            'status' => 'required|in:ACTIVE,PAUSED',
            'source' => 'nullable|in:manual,suggestion,ai,claude',
        ]);

        return $this->done(fn () => $ads->setStatus($data['type'], $data['id'], $data['status'], $request->user(), $data['source'] ?? 'manual'));
    }

    public function budget(Request $request, MetaAdsManager $ads): RedirectResponse
    {
        $data = $request->validate([
            'type' => 'required|in:campaign,adset',
            'id' => 'required|string|regex:/^\d{5,25}$/',
            'amount' => 'required|numeric|min:1|max:10000000',
            'source' => 'nullable|in:manual,suggestion,ai,claude',
        ]);

        return $this->done(fn () => $ads->setDailyBudget($data['type'], $data['id'], (float) $data['amount'], $request->user(), $data['source'] ?? 'manual'));
    }

    public function ai(Request $request, AdsAdvisor $advisor, AdsAnalyst $analyst): RedirectResponse
    {
        $data = $request->validate(['question' => 'nullable|string|max:500']);
        $key = 'ads-ai:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 12)) {
            return back()->with('error', 'That\'s a lot of AI reads in an hour — try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.');
        }
        RateLimiter::hit($key, 3600);

        $range = DateRange::fromRequest($request, '7d');
        $result = $analyst->analyse($advisor->report($range), $range->label, $data['question'] ?? null);

        return redirect()->route('admin.ads.index', $request->only(['period', 'from', 'to']))
            ->withFragment('ai')
            ->with($result['ok'] ? 'success' : 'error', $result['ok'] ? 'AI read is ready.' : $result['error']);
    }

    /** Run a change; say plainly what happened, Meta's own words on failure. */
    protected function done(callable $change): RedirectResponse
    {
        try {
            $action = $change();
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $action->ok
            ? back()->with('success', $action->describe().' — “'.$action->object_name.'”. Meta can take a minute to show it.')
            : back()->with('error', 'Meta refused the change: '.$action->error);
    }
}
