@extends('layouts.admin')
@section('title', 'Meta ads')
@section('heading', 'Meta ads')

@section('flash')
    @if($errors->any())<div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">{{ $errors->first() }}</div>@endif
@endsection

@section('content')
@php
    $r = $report;
    $t = $r['totals'];
    $acct = $r['account'];
    $lim = ($r['limits'] ?? []) + ['basis' => 'none', 'good' => null, 'limit' => null, 'net_good' => null, 'net_limit' => null, 'roas' => null, 'net_roas' => null];
    $kept = $r['kept'] ?? null;
    $pace = $r['pacing'];
    $rangeQ = $range->queryParams();
    $syncAt = isset($r['sync']['at']) ? \Illuminate\Support\Carbon::parse($r['sync']['at']) : null;
    $actNum = $r['account_id'] ? \Illuminate\Support\Str::after($r['account_id'], 'act_') : null;
    $managerUrl = $actNum ? 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act='.$actNum : 'https://adsmanager.facebook.com/';
    $running = collect($rows['ads'])->where('effective', 'ACTIVE')->count();
    $costCls = fn ($v, $good, $limit) => $v === null || $limit === null ? '' : ($v <= $good ? 'text-green-700' : ($v <= $limit ? 'text-amber-700' : 'text-red-700'));
    $x = fn ($v) => $v === null ? '—' : number_format((float) $v, 2).'×';
    $m = fn ($v) => $v === null ? '—' : money($v);
    $g = $guards['settings'];
    $gl = $guards['limits'];
    $due = $guards['due'];
    $guardsOn = array_filter($g, fn ($x) => $x['on']);
@endphp

<style>
    .ads-switch { position: relative; flex: none; width: 2.5rem; height: 1.5rem; border-radius: 9999px; background: #cfd3da; transition: background-color 200ms; }
    .ads-switch span { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgb(0 0 0 / .25); transition: transform 220ms cubic-bezier(.2, 1.4, .3, 1); }
    .ads-switch.is-on { background: var(--app-accent, #0866ff); }
    .ads-switch.is-on span { transform: translateX(1rem); }
    .ads-switch:disabled { opacity: .35; cursor: not-allowed; }
    .ads-pill { display: inline-flex; align-items: center; gap: .25rem; border-radius: 9999px; background: #f0f2f5; padding: .125rem .5rem; font-size: 11px; font-weight: 600; color: #1c1e21; font-variant-numeric: tabular-nums; white-space: nowrap; }
    button.ads-pill:hover { background: #e4e6eb; }
    .ads-chip { border-radius: .375rem; border: 1px solid #e4e6eb; background: #fff; padding: .125rem .375rem; font-size: 11px; color: #65676b; white-space: nowrap; }
    .ads-chip:hover { border-color: #bcc0c4; color: #1c1e21; }

    .dv { display: inline-flex; flex-direction: column; align-items: flex-end; line-height: 1.2; }
    .dv b { font-weight: 600; color: #1c1e21; }
    .dv i { font-style: normal; font-weight: 600; font-size: .92em; color: #0b3d91; white-space: nowrap; }
    .dv i::before, .key-net::before { content: ""; display: inline-block; width: .375rem; height: .375rem; margin-right: .25rem; border-radius: 9999px; background: #0b3d91; vertical-align: middle; }
    .key-meta::before { content: ""; display: inline-block; width: .375rem; height: .375rem; margin-right: .25rem; border-radius: 9999px; background: #7db0ff; vertical-align: middle; }
    .dv b.is-good, .dv i.is-good { color: #15803d; } .dv b.is-fine, .dv i.is-fine { color: #b45309; } .dv b.is-bad, .dv i.is-bad { color: #b91c1c; }

    .mg-tab { display: inline-flex; align-items: center; gap: .375rem; padding: .5rem .25rem; margin-right: 1rem; border-bottom: 2px solid transparent; font-size: .875rem; font-weight: 600; color: #65676b; white-space: nowrap; }
    .mg-tab:hover { color: #1c1e21; }
    .mg-tab.is-on { color: var(--app-accent, #0866ff); border-color: var(--app-accent, #0866ff); }
    .mg-tab small { border-radius: 9999px; background: #f0f2f5; padding: 0 .375rem; font-size: 11px; font-weight: 600; color: #65676b; }
    .mg-tab.is-on small { background: var(--app-accent-soft, #ebf5ff); color: #0a4fc2; }
    .mg-filter { border-radius: .5rem; border: 1px solid #e4e6eb; background: #fff; padding: .3125rem .625rem; font-size: .75rem; font-weight: 500; color: #4b4f56; white-space: nowrap; }
    .mg-filter:hover { border-color: #b8bcc4; }
    .mg-filter.is-on { background: #1c1e21; border-color: #1c1e21; color: #fff; }
    .mg-filter.is-warn { border-color: #f3c96b; background: #fff8e6; color: #8a5a00; }
    .mg-filter.is-warn.is-on { background: #8a5a00; border-color: #8a5a00; color: #fff; }
    .mg-scope { display: inline-flex; align-items: center; gap: .25rem; max-width: 100%; border-radius: 9999px; background: var(--app-accent-soft, #ebf5ff); padding: .125rem .25rem .125rem .625rem; font-size: 11px; font-weight: 600; color: #0a4fc2; }
    .mg-scope span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 14rem; }
    .mg-scope button { width: 1.125rem; height: 1.125rem; border-radius: 9999px; line-height: 1; }
    .mg-scope button:hover { background: rgb(8 102 255 / .18); }
    .mg-icon { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: .5rem; color: #65676b; }
    .mg-icon:hover { background: #f0f2f5; color: #1c1e21; }
    .mg-icon svg { width: 1rem; height: 1rem; }
    .mg-verdict { display: inline-block; border-radius: 9999px; padding: .0625rem .4375rem; font-size: 10px; font-weight: 600; white-space: nowrap; }
    .mg-name-btn { text-align: left; font-size: .8125rem; font-weight: 600; line-height: 1.3; color: #1c1e21; overflow-wrap: anywhere; }
    .mg-name-btn:hover { text-decoration: underline; }
    .mg-sort { cursor: pointer; user-select: none; white-space: nowrap; }
    .mg-sort:hover { color: #1c1e21; }
    tr.is-picked > td { background: #f5f9ff !important; }
    tr.is-busy { opacity: .55; pointer-events: none; }

    .mg-table { font-size: .75rem; font-variant-numeric: tabular-nums; }
    @media (min-width: 640px) {
        .mg-table { width: 100%; min-width: 60rem; border-collapse: collapse; }
        .mg-table th { padding: .5rem; text-align: left; font-weight: 500; color: #8a8d91; }
        .mg-table td { padding: .625rem .5rem; vertical-align: top; }
        .mg-table .num { text-align: right; }
        .mg-table tbody tr, .mg-table tfoot tr { border-top: 1px solid #eef0f3; }
        .mg-table tbody tr:hover > td { background: #fafbfc; }
        .mg-table .mg-first { position: sticky; left: 0; z-index: 1; background: #fff; width: 19rem; min-width: 19rem; max-width: 19rem; }
        .mg-table tfoot td { font-weight: 600; background: #fafbfc; }
        .mg-table tfoot .mg-first { background: #fafbfc; }
    }
    /* On a phone each row becomes a card: the name across the top, the
       figures in three columns under it, each with its own small label. */
    @media (max-width: 639px) {
        .mg-table, .mg-table tbody, .mg-table tfoot { display: block; }
        .mg-table thead { display: none; }
        .mg-table tr { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem .75rem; padding: .75rem 0; border-top: 1px solid #eef0f3; }
        .mg-table td { display: block; min-width: 0; }
        .mg-table td.mg-wide { grid-column: 1 / -1; }
        .mg-table td.mg-hide { display: none; }
        .mg-table td[data-label]::before { content: attr(data-label); display: block; font-size: 10px; color: #8a8d91; }
        .mg-table .dv { align-items: flex-start; }
        .mg-table tfoot tr { background: #fafbfc; margin: 0 -.75rem; padding: .75rem; }
    }

    .mg-bulk { position: sticky; bottom: .75rem; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .75rem; border-radius: .875rem; background: #1c1e21; color: #fff; padding: .5rem .75rem; box-shadow: 0 10px 30px rgb(0 0 0 / .3); font-size: .75rem; }
    .mg-bulk button { border-radius: .5rem; background: rgb(255 255 255 / .12); padding: .3125rem .625rem; font-weight: 600; white-space: nowrap; }
    .mg-bulk button:hover { background: rgb(255 255 255 / .24); }
    .mg-note { position: fixed; left: 50%; bottom: 1.25rem; z-index: 60; transform: translateX(-50%); display: flex; align-items: center; gap: .75rem; width: max-content; max-width: min(36rem, calc(100vw - 1.5rem)); border-radius: .875rem; padding: .625rem .875rem; font-size: .8125rem; color: #fff; background: #1c1e21; box-shadow: 0 10px 30px rgb(0 0 0 / .3); }
    .mg-note.is-bad { background: #b91c1c; }
    .mg-note button { flex: none; border-radius: .5rem; background: rgb(255 255 255 / .16); padding: .25rem .625rem; font-weight: 600; }
    .mg-sheet-back { position: fixed; inset: 0; z-index: 70; display: flex; align-items: flex-end; justify-content: center; background: rgb(0 0 0 / .45); padding: .75rem; }
    @media (min-width: 640px) { .mg-sheet-back { align-items: center; } }
    .mg-sheet { width: 100%; max-width: 32rem; max-height: min(34rem, 85vh); display: flex; flex-direction: column; border-radius: 1rem; background: #fff; box-shadow: 0 20px 50px rgb(0 0 0 / .35); }
    .mg-pace { position: relative; height: .5rem; border-radius: 9999px; background: #f0f2f5; }
    .mg-pace span { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 9999px; background: var(--app-accent, #0866ff); }
    .mg-pace em { position: absolute; top: -.1875rem; bottom: -.1875rem; width: 2px; background: #1c1e21; }
    @media (prefers-reduced-motion: reduce) { .ads-switch, .ads-switch span { transition: none; } }
</style>

@if(! $r['account_id'])
    <div class="card p-4 sm:p-6 text-sm text-ink-700/80">
        <h2 class="font-semibold text-base text-ink-900">No ad account yet</h2>
        <p class="mt-1">This page reads the ad account whose ads bring orders here. It is found by the hourly ad-spend sync once Meta is connected (Marketing → Meta) and an order arrives through an ad link.</p>
    </div>
@else

@include('admin.ads._bar')

@if($r['errors'])
    <div class="mb-4 rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-4 py-2.5 text-sm">
        Part of Meta's side couldn't be read just now ({{ implode(', ', array_keys($r['errors'])) }}): {{ \Illuminate\Support\Str::limit(reset($r['errors']), 160) }}
        The numbers below fall back to the hourly sync and this shop's own orders.
    </div>
@endif

{{-- The account, in one line. --}}
<p class="mb-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-700/60">
    <span class="font-medium text-ink-800">{{ $acct['name'] ?? $r['account_id'] }}</span>
    @if($acct)
        @if($acct['status'] === 1)<span class="rounded-full bg-green-50 px-1.5 py-0.5 text-[10px] font-medium text-green-700">Account active</span>
        @else<span class="rounded-full bg-red-50 px-1.5 py-0.5 text-[10px] font-medium text-red-700">Account {{ \App\Services\Meta\AdsAdvisor::accountStatus($acct['status']) }}</span>@endif
    @endif
    <span>· {{ $running }} {{ \Illuminate\Support\Str::plural('ad', $running) }} running</span>
    @if(($acct['owed'] ?? null) !== null)<span title="Spent but not yet charged to the card">· {{ money($acct['owed']) }} not yet billed</span>@endif
    @if($syncAt)<span>· spend synced {{ $syncAt->diffForHumans() }}</span>@endif
    <span>· {{ $r['live'] ? 'live from Meta' : 'from the hourly sync' }}</span>
    <a href="{{ $managerUrl }}" target="_blank" rel="noopener" class="font-medium text-[var(--app-accent,#0866ff)] hover:underline">Ads Manager ↗</a>
</p>

{{-- The figures: as Meta counts them, and after cancellations. --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3 mb-2">
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Spent</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ money($t['spend']) }}</div>
        <div class="text-[11px] text-ink-700/50 truncate" title="Meta {{ money($t['meta_spend']) }} + VAT">Meta {{ money($t['meta_spend']) }} + VAT</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Purchases</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ number_format($t['purchases']) }}</div>
        <div class="text-[11px] tabular-nums text-ink-700/70"><span class="key-net font-semibold" style="color: #0b3d91">{{ rtrim(rtrim(number_format((float) $t['net_purchases'], 1), '0'), '.') }}</span> kept</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Cost per purchase</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums {{ $costCls($t['cost_per_purchase'], $lim['good'], $lim['limit']) }}">{{ $m($t['cost_per_purchase']) }}</div>
        <div class="text-[11px] tabular-nums text-ink-700/70"><span class="key-net font-semibold {{ $costCls($t['net_cpp'], $lim['net_good'], $lim['net_limit']) }}" @if(! $costCls($t['net_cpp'], $lim['net_good'], $lim['net_limit'])) style="color: #0b3d91" @endif>{{ $m($t['net_cpp']) }}</span> per kept one</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Return</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ $x($t['meta_roas']) }}</div>
        <div class="text-[11px] tabular-nums text-ink-700/70"><span class="key-net font-semibold" style="color: #0b3d91">{{ $x($t['net_roas']) }}</span> after cancellations</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Sales from ads</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ money($t['value']) }}</div>
        <div class="text-[11px] tabular-nums text-ink-700/70"><span class="key-net font-semibold" style="color: #0b3d91">{{ money($t['net_value']) }}</span> kept</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4" title="The daily budgets that are live right now against what has gone today (Meta's figures, before VAT). The black mark is how far through the day it is.">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Today's budgets</div>
        @if($pace)
            <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ $pace['pct'] }}%<span class="ml-1 text-xs font-normal text-ink-700/50">spent</span></div>
            <div class="mg-pace mt-1.5"><span style="width: {{ min(100, $pace['pct']) }}%"></span><em style="left: {{ min(100, $pace['day_pct']) }}%"></em></div>
            <div class="mt-1 text-[11px] tabular-nums text-ink-700/50 truncate">{{ money($pace['spent']) }} of {{ money($pace['budget']) }}</div>
        @else
            <div class="text-lg sm:text-xl font-semibold text-ink-700/40">—</div>
            <div class="text-[11px] text-ink-700/50">no daily budget is live</div>
        @endif
    </div>
</div>
<p class="mb-4 text-[11px] text-ink-700/60">
    <span class="key-meta">Meta</span>: purchases as Meta counts them, staff-made orders included.
    <span class="key-net ml-1">After cancellations</span>:
    @if($kept && $kept['kept_pct'] !== null)
        {{ $kept['kept_pct'] }}% of this period's {{ number_format($kept['orders']) }} orders were kept ({{ $kept['delivered'] }} delivered, {{ $kept['refused'] }} cancelled, returned or partly delivered, {{ $kept['open'] }} on the way).
    @else
        no orders here in this period to go by yet.
    @endif
    @if($lim['basis'] === 'breakeven')A purchase is good under {{ money($lim['good']) }} and loses money over {{ money($lim['limit']) }}.@endif
</p>

<div x-data="adsManager(@js([
        'rows' => $rows,
        'log' => $log,
        'limits' => $lim,
        'act' => $actNum,
        'minDaily' => \App\Services\Meta\MetaAdsManager::MIN_DAILY,
        'maxStep' => \App\Services\Meta\MetaAdsManager::MAX_STEP,
        'cur' => config('store.currency_symbol'),
        'urls' => [
            'status' => route('admin.ads.status'),
            'budget' => route('admin.ads.budget'),
            'rename' => route('admin.ads.rename'),
            'copy' => route('admin.ads.copy'),
            'bulk' => route('admin.ads.bulk'),
            'undo' => route('admin.ads.undo', ['action' => '__ID__']),
            'rows' => route('admin.ads.index', $rangeQ + ['rows' => 1]),
            'analysis' => route('admin.ads.analysis', $rangeQ),
        ],
    ]))" @keydown.escape.window="sheet = null; edit = null; renaming = null">

{{-- Campaigns · Ad sets · Ads. --}}
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-label="Campaigns, ad sets and ads">
    <div class="flex items-end justify-between gap-2 border-b border-ink-100">
        <div class="flex min-w-0 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist">
            <template x-for="l in ['campaigns', 'adsets', 'ads']" :key="l">
                <button type="button" role="tab" class="mg-tab" :class="{ 'is-on': level === l }" :aria-selected="level === l" @click="level = l">
                    <span x-text="{ campaigns: 'Campaigns', adsets: 'Ad sets', ads: 'Ads' }[l]"></span>
                    <small x-text="scoped(l).length"></small>
                    <small x-show="ids(l).length" x-text="ids(l).length + ' ticked'" style="background: #1c1e21; color: #fff"></small>
                </button>
            </template>
        </div>
        <span class="mb-2 shrink-0 text-[11px] text-ink-700/50" x-show="loading" x-cloak>Reading Meta…</span>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-1.5">
        <label class="sr-only" for="mg-q">Search by name or ID</label>
        <input id="mg-q" type="search" x-model.debounce.150ms="q" class="input w-full py-1.5 text-sm sm:w-56" placeholder="Search by name or ID" autocomplete="off">
        <button type="button" class="mg-filter" :class="{ 'is-on': state === 'all' }" @click="state = 'all'">All</button>
        <button type="button" class="mg-filter" :class="{ 'is-on': state === 'on' }" @click="state = 'on'">Running</button>
        <button type="button" class="mg-filter" :class="{ 'is-on': state === 'off' }" @click="state = 'off'">Off</button>
        <button type="button" class="mg-filter is-warn" :class="{ 'is-on': only === 'attention' }" x-show="attention() > 0" x-cloak
                @click="only === 'attention' ? (only = 'all') : needs()" title="Running ads judged Pause or Watch">
            Needs attention <span x-text="attention()"></span>
        </button>
        <label class="sr-only" for="mg-only">Verdict</label>
        <select id="mg-only" x-model="only" class="input py-1.5 text-xs" style="width: auto">
            <option value="all">Any verdict</option><option value="attention">Needs attention</option>
            <option>Scale</option><option>Keep</option><option>Watch</option><option>Pause</option><option>Too early</option>
        </select>
        <label class="flex items-center gap-1.5 text-[11px] text-ink-700/60 sm:hidden">Sort
            <select class="input py-1.5 text-xs" style="width: auto" x-model="sortKey" @change="sortDir = ['name', 'cpp', 'net_cpp'].includes(sortKey) ? 'asc' : 'desc'">
                <option value="spend">Spent</option><option value="purchases">Purchases</option><option value="cpp">Cheapest purchase</option>
                <option value="roas">Return</option><option value="net_roas">Return after cancellations</option><option value="ctr">CTR</option><option value="name">Name</option>
            </select>
        </label>
    </div>

    {{-- What the list is narrowed to, by the ticks on the levels above. --}}
    <div class="mt-2 flex flex-wrap items-center gap-1.5" x-show="narrowed().length" x-cloak>
        <span class="text-[11px] text-ink-700/60">Showing only what is inside:</span>
        <template x-for="n in narrowed()" :key="n.level">
            <span class="mg-scope"><span x-text="n.label"></span><button type="button" @click="clear(n.level)" :aria-label="'Stop narrowing by ' + n.label">×</button></span>
        </template>
    </div>

    <div class="mt-2 overflow-x-auto">
        <table class="mg-table">
            <thead>
                <tr>
                    <th class="mg-first">
                        <span class="flex items-center gap-2.5">
                            <input type="checkbox" class="rounded border-ink-300" :checked="allTicked()" @change="tickAll($event.target.checked)" aria-label="Tick every row shown">
                            <span class="mg-sort" @click="sort('name')" x-text="{ campaigns: 'Campaign', adsets: 'Ad set', ads: 'Ad' }[level] + mark('name')"></span>
                        </span>
                    </th>
                    <th><span class="mg-sort" @click="sort('verdict')" x-text="'Verdict' + mark('verdict')"></span></th>
                    <th><span class="mg-sort" @click="sort('daily_budget')" x-text="'Budget' + mark('daily_budget')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('spend')" x-text="'Spent' + mark('spend')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('purchases')" x-text="'Purchases' + mark('purchases')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('cpp')" x-text="'Per purchase' + mark('cpp')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('roas')" x-text="'Return' + mark('roas')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('ctr')" x-text="'CTR' + mark('ctr')"></span></th>
                    <th class="num"><span class="mg-sort" @click="sort('frequency')" x-text="'Seen' + mark('frequency')" title="How many times the average person saw it"></span></th>
                    <th><span class="sr-only">More</span></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="r in shown()" :key="r.type + r.id">
                    <tr :class="{ 'is-picked': picked[level][r.id], 'is-busy': busy[r.id] }">
                        <td class="mg-first mg-wide">
                            <div class="flex items-start gap-2.5">
                                <input type="checkbox" class="mt-1 rounded border-ink-300" :checked="!! picked[level][r.id]" @change="tick(r, $event.target.checked)" :aria-label="'Tick ' + r.name">
                                <button type="button" role="switch" class="ads-switch" :class="{ 'is-on': r.status === 'ACTIVE' }" :aria-checked="r.status === 'ACTIVE' ? 'true' : 'false'"
                                        :disabled="! canSwitch(r)" @click="flip(r)"
                                        :aria-label="(r.status === 'ACTIVE' ? 'Pause ' : 'Switch on ') + r.name"
                                        :title="! canSwitch(r) ? 'No longer listed on Meta' : (r.status === 'ACTIVE' ? 'On — tap to pause' : 'Off — tap to switch on')"><span></span></button>
                                <template x-if="r.type === 'ad' && r.thumb">
                                    <img :src="r.thumb" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-9 w-9 shrink-0 rounded-md object-cover bg-ink-100">
                                </template>
                                <div class="min-w-0 flex-1">
                                    <template x-if="renaming !== r.id">
                                        <button type="button" class="mg-name-btn" @click="open(r)" x-text="r.name"
                                                :title="r.type === 'ad' ? 'Analyse this ad' : 'Show what is inside'"></button>
                                    </template>
                                    <template x-if="renaming === r.id">
                                        <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="saveName(r)">
                                            <label class="sr-only" :for="'n' + r.id">New name</label>
                                            <input :id="'n' + r.id" type="text" x-model="newName" maxlength="200" class="input w-full py-1 text-xs" x-init="$nextTick(() => { $el.focus(); $el.select(); })">
                                            <button class="btn-primary px-2.5 py-1 text-xs">Save</button>
                                            <button type="button" class="ads-chip" @click="renaming = null">Cancel</button>
                                        </form>
                                    </template>
                                    <p class="mt-0.5 truncate text-[10px] text-ink-700/50" x-show="r.type !== 'campaign' && trail(r)" x-text="trail(r)" :title="trail(r)"></p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[10px] font-medium" :class="chip(r)[1]">
                                            <span class="h-1.5 w-1.5 rounded-full bg-green-600" x-show="r.effective === 'ACTIVE'" aria-hidden="true"></span><span x-text="chip(r)[0]"></span>
                                        </span>
                                        <span class="text-[10px] text-ink-700/50" x-show="r.type !== 'ad'" x-text="r.running_ads + ' of ' + r.ad_count + (r.ad_count === 1 ? ' ad' : ' ads') + ' running'"></span>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="mg-wide">
                            <span class="mg-verdict" :class="verdictCls(r.verdict)" x-text="r.verdict"></span>
                            <p class="mt-0.5 text-[10px] leading-snug text-ink-700/60 sm:max-w-[11rem]" x-text="r.why"></p>
                        </td>
                        <td data-label="Budget">
                            <template x-if="r.daily_budget > 0 && edit !== r.id">
                                <button type="button" class="ads-pill" @click="edit = r.id; amount = r.daily_budget" title="Change the daily budget">
                                    <span x-text="money(r.daily_budget) + '/day'"></span>
                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                </button>
                            </template>
                            <template x-if="r.daily_budget > 0 && edit === r.id">
                                <form class="flex w-44 flex-wrap items-center gap-1" @submit.prevent="saveBudget(r)">
                                    <template x-for="f in [0.8, 1.2, 1.3]" :key="f">
                                        <button type="button" class="ads-chip" @click="amount = stepped(r.daily_budget, f)" x-text="(f < 1 ? '−' : '+') + Math.round(Math.abs(f - 1) * 100) + '%'"></button>
                                    </template>
                                    <label class="sr-only" :for="'b' + r.id">New daily budget</label>
                                    <input :id="'b' + r.id" type="number" x-model.number="amount" :min="cfg.minDaily" :max="r.daily_budget * cfg.maxStep" step="10" class="input w-20 py-1 text-xs tabular-nums" x-init="$nextTick(() => $el.focus())">
                                    <button class="btn-primary px-2 py-1 text-xs">Save</button>
                                    <button type="button" class="ads-chip" @click="edit = null">Cancel</button>
                                </form>
                            </template>
                            <template x-if="! (r.daily_budget > 0) && r.lifetime_budget > 0">
                                <span class="ads-pill" title="Lifetime budgets are changed in Ads Manager" x-text="money(r.lifetime_budget) + ' total'"></span>
                            </template>
                            <template x-if="! (r.daily_budget > 0) && ! (r.lifetime_budget > 0)">
                                <span class="text-[11px] text-ink-700/40" x-text="r.type === 'adset' ? 'in the campaign' : (r.type === 'campaign' ? 'on its ad sets' : '—')"></span>
                            </template>
                        </td>
                        <td class="num" data-label="Spent"><b class="font-semibold text-ink-900" x-text="money(r.spend)"></b></td>
                        <td class="num" data-label="Purchases">
                            <span class="dv"><b x-text="r.purchases"></b><i x-show="r.purchases > 0" x-text="num(r.net_purchases)" :title="keptTitle(r)"></i></span>
                        </td>
                        <td class="num" data-label="Per purchase">
                            <span class="dv"><b :class="cost(r.cpp, cfg.limits.good, cfg.limits.limit)" x-text="r.cpp === null ? '—' : money(r.cpp)"></b><i x-show="r.net_cpp !== null" :class="cost(r.net_cpp, cfg.limits.net_good, cfg.limits.net_limit)" x-text="money(r.net_cpp)" :title="keptTitle(r)"></i></span>
                        </td>
                        <td class="num" data-label="Return">
                            <span class="dv"><b x-text="times(r.roas)"></b><i x-show="r.roas !== null && r.net_roas !== null" x-text="times(r.net_roas)" :title="keptTitle(r)"></i></span>
                        </td>
                        <td class="num" data-label="CTR" x-text="r.ctr === null ? '—' : r.ctr + '%'"></td>
                        <td class="num mg-hide" x-text="r.frequency ? Number(r.frequency).toFixed(1) + '×' : '—'" :class="{ 'text-amber-700': r.frequency >= 3 }"></td>
                        <td class="mg-wide">
                            <span class="flex items-center gap-0.5 sm:justify-end">
                                <a class="mg-icon" :href="analyse(r)" title="Analyse this one alone" :aria-label="'Analyse ' + r.name">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/></svg>
                                </a>
                                <button type="button" class="mg-icon" x-show="canSwitch(r)" @click="renaming = r.id; newName = r.name" title="Rename" :aria-label="'Rename ' + r.name">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zM19.5 7.125L16.862 4.487"/></svg>
                                </button>
                                <button type="button" class="mg-icon" x-show="r.type !== 'campaign' && canSwitch(r)" @click="copy(r)" title="Make a paused copy" :aria-label="'Copy ' + r.name">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75"/></svg>
                                </button>
                                <a class="mg-icon" :href="manager(r)" target="_blank" rel="noopener" x-show="cfg.act && canSwitch(r)" title="Open in Ads Manager" :aria-label="'Open ' + r.name + ' in Ads Manager'">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                </a>
                            </span>
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot x-show="filtered().length > 0">
                <tr>
                    <td class="mg-first mg-wide" x-text="sums().label"></td>
                    <td class="mg-hide"></td>
                    <td class="mg-hide"></td>
                    <td class="num" data-label="Spent" x-text="money(sums().spend)"></td>
                    <td class="num" data-label="Purchases"><span class="dv"><b x-text="sums().purchases"></b><i x-show="sums().purchases > 0" x-text="num(sums().net_purchases)"></i></span></td>
                    <td class="num" data-label="Per purchase"><span class="dv"><b x-text="sums().cpp === null ? '—' : money(sums().cpp)"></b><i x-show="sums().net_cpp !== null" x-text="money(sums().net_cpp)"></i></span></td>
                    <td class="num" data-label="Return"><span class="dv"><b x-text="times(sums().roas)"></b><i x-show="sums().net_roas !== null" x-text="times(sums().net_roas)"></i></span></td>
                    <td class="mg-hide"></td><td class="mg-hide"></td><td class="mg-hide"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="py-6 text-center text-sm text-ink-700/60" x-show="filtered().length === 0" x-cloak>
        <span x-text="rows[level].length === 0 ? 'Nothing here yet.' : 'Nothing matches.'"></span>
        <button type="button" class="ml-1 font-medium text-[var(--app-accent,#0866ff)] hover:underline" x-show="rows[level].length > 0" @click="reset()">Clear the filters</button>
    </p>
    <p class="mt-2 text-center" x-show="filtered().length > cap" x-cloak>
        <button type="button" class="mg-filter" @click="cap += 100" x-text="'Show more (' + (filtered().length - cap) + ' hidden)'"></button>
    </p>

    {{-- Ticked rows: change them together. --}}
    <div class="mg-bulk" x-show="ids(level).length > 0" x-cloak role="region" aria-label="Change the ticked rows">
        <b x-text="ids(level).length + ' ' + (ids(level).length === 1 ? one[level] : many[level]) + ' ticked'"></b>
        <button type="button" @click="plan('status', 'PAUSED')">Pause</button>
        <button type="button" @click="plan('status', 'ACTIVE')">Switch on</button>
        <button type="button" x-show="level !== 'ads'" @click="plan('budget', 0.8)">Budget −20%</button>
        <button type="button" x-show="level !== 'ads'" @click="plan('budget', 1.2)">Budget +20%</button>
        <button type="button" x-show="level !== 'ads'" @click="plan('budget', 1.3)">+30%</button>
        <button type="button" x-show="level !== 'ads'" @click="level = level === 'campaigns' ? 'adsets' : 'ads'" x-text="level === 'campaigns' ? 'See their ad sets →' : 'See their ads →'"></button>
        <button type="button" class="ml-auto" style="background: none" @click="clear(level)">Clear</button>
    </div>

    <p class="mt-3 text-[11px] text-ink-700/40">Tick rows to change several together, or to narrow the next tab to what is inside them. Tap a name to open it. <span class="key-meta">Meta's count</span> <span class="key-net ml-1">after cancellations</span> — a row with {{ \App\Services\Meta\AdOutcomes::MIN_GROUP }}+ tagged orders of its own uses its own cancellations, the rest use the shop's share. Copies of whole campaigns, and of ad sets with more than 3 ads, are made in Ads Manager.</p>
</section>

{{-- Before a bulk change is sent: exactly what will change. --}}
<div class="mg-sheet-back" x-show="sheet" x-cloak x-transition.opacity.duration.150ms @click.self="sheet = null" role="dialog" aria-modal="true" aria-labelledby="mg-sheet-title">
    <div class="mg-sheet">
        <template x-if="sheet">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="border-b border-ink-100 p-4">
                    <h2 id="mg-sheet-title" class="text-base font-semibold text-ink-900" x-text="sh.title"></h2>
                    <p class="mt-0.5 text-xs text-ink-700/60" x-text="sh.items.length ? 'This is sent to Meta as soon as you confirm. Each one can be put back from the changes list.' : 'Nothing to change — see why below.'"></p>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <ul class="divide-y divide-ink-100 text-sm">
                        <template x-for="i in sh.items" :key="i.id">
                            <li class="flex items-baseline justify-between gap-3 py-1.5">
                                <span class="min-w-0 break-words" x-text="i.name"></span>
                                <span class="shrink-0 tabular-nums text-xs text-ink-700/70"><span x-text="i.before"></span> → <b class="font-semibold text-ink-900" x-text="i.after"></b></span>
                            </li>
                        </template>
                    </ul>
                    <template x-if="sh.skipped.length">
                        <div class="mt-3 rounded-lg bg-ink-100/60 p-3">
                            <p class="text-xs font-semibold text-ink-800" x-text="sh.skipped.length + ' left as ' + (sh.skipped.length === 1 ? 'it is' : 'they are')"></p>
                            <ul class="mt-1 space-y-0.5 text-xs text-ink-700/70">
                                <template x-for="s in sh.skipped" :key="s.name + s.why"><li><span class="break-words" x-text="s.name"></span> — <span x-text="s.why"></span></li></template>
                            </ul>
                        </div>
                    </template>
                    <p class="mt-3 text-xs text-red-700" x-show="sh.items.length > 50">At most 50 at a time — untick a few.</p>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-ink-100 p-3">
                    <button type="button" class="btn-outline px-3 py-1.5 text-sm" @click="sheet = null">Cancel</button>
                    <button type="button" class="btn-primary px-4 py-1.5 text-sm" x-show="sh.items.length > 0 && sh.items.length <= 50" :disabled="sending" @click="runBulk()" x-text="sending ? 'Sending…' : sh.confirm"></button>
                </div>
            </div>
        </template>
    </div>
</div>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2">
    {{-- Guards: pause-only rules, checked every hour. --}}
    <section id="guards" class="card p-3 sm:p-5 min-w-0 scroll-mt-40" aria-labelledby="mg-guards">
        <div class="flex items-center gap-2">
            <h2 id="mg-guards" class="font-semibold text-sm sm:text-base">Guards</h2>
            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $guardsOn ? 'bg-green-50 text-green-700' : 'bg-ink-100 text-ink-700/60' }}">{{ $guardsOn ? count($guardsOn).' on' : 'Off' }}</span>
        </div>
        <p class="mt-0.5 text-[11px] text-ink-700/60">Rules that pause an ad for you while nobody is looking, checked every hour. They only ever pause — they never switch anything on or touch a budget. An ad you switch back on is left alone for {{ \App\Services\Meta\AdGuards::HANDS_OFF_DAYS }} days. Every pause is listed under Changes and rings the bell.</p>

        <form method="POST" action="{{ route('admin.ads.guards', $rangeQ) }}" class="mt-3 space-y-3" data-no-ajax>
            @csrf
            @php
                $dueList = function (string $key) use ($due) {
                    if ($due === null) return ['Meta could not be asked just now.', []];
                    $n = count($due[$key]);
                    return [$n === 0 ? 'Right now it would pause nothing.' : 'Right now it would pause '.$n.' '.\Illuminate\Support\Str::plural('ad', $n).':', $due[$key]];
                };
            @endphp
            <fieldset class="rounded-lg border border-ink-100 p-3">
                <legend class="sr-only">Stop-loss</legend>
                <label class="flex items-center gap-2 text-sm font-semibold text-ink-900">
                    <input type="hidden" name="stop_loss[on]" value="0">
                    <input type="checkbox" name="stop_loss[on]" value="1" class="rounded border-ink-300" @checked(old('stop_loss.on', $g['stop_loss']['on']))>
                    Stop-loss
                </label>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-ink-700/80">
                    Pause an ad that has spent
                    <label class="sr-only" for="g-sl-spend">Spend limit (৳)</label>
                    <input id="g-sl-spend" type="number" name="stop_loss[spend]" value="{{ old('stop_loss.spend', $g['stop_loss']['spend']) }}" min="100" step="50" placeholder="{{ $gl && $gl['stop_loss'] && ! $g['stop_loss']['spend'] ? number_format($gl['stop_loss'], 0, '', '') : 'auto' }}" class="input w-24 py-1 text-xs tabular-nums">
                    ৳ in the last
                    <label class="sr-only" for="g-sl-days">Days</label>
                    <input id="g-sl-days" type="number" name="stop_loss[days]" value="{{ old('stop_loss.days', $g['stop_loss']['days']) }}" min="1" max="14" class="input w-14 py-1 text-xs tabular-nums">
                    days with no purchase.
                </p>
                @php [$line, $list] = $dueList('stop_loss'); @endphp
                <p class="mt-1.5 text-[11px] text-ink-700/60">@if(! $g['stop_loss']['spend'])Left blank, the limit follows your break-even{{ $gl && $gl['stop_loss'] ? ': '.money($gl['stop_loss']).' now' : ' (not known yet, so this guard waits)' }}. @endif{{ $line }}</p>
                @if($list)<ul class="mt-1 space-y-0.5 text-[11px] text-ink-700/80">@foreach($list as $d)<li class="break-words"><b class="font-semibold">{{ $d['name'] }}</b> — {{ \Illuminate\Support\Str::after($d['note'], ': ') }}</li>@endforeach</ul>@endif
            </fieldset>

            <fieldset class="rounded-lg border border-ink-100 p-3">
                <legend class="sr-only">Too dear</legend>
                <label class="flex items-center gap-2 text-sm font-semibold text-ink-900">
                    <input type="hidden" name="too_dear[on]" value="0">
                    <input type="checkbox" name="too_dear[on]" value="1" class="rounded border-ink-300" @checked(old('too_dear.on', $g['too_dear']['on']))>
                    Too dear
                </label>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-ink-700/80">
                    Pause an ad whose purchases cost more than
                    <label class="sr-only" for="g-td-cost">Cost limit (৳)</label>
                    <input id="g-td-cost" type="number" name="too_dear[cost]" value="{{ old('too_dear.cost', $g['too_dear']['cost']) }}" min="100" step="10" placeholder="{{ $gl && $gl['too_dear'] && ! $g['too_dear']['cost'] ? number_format($gl['too_dear'], 0, '', '') : 'auto' }}" class="input w-24 py-1 text-xs tabular-nums">
                    ৳ each, once it has
                    <label class="sr-only" for="g-td-n">Purchases</label>
                    <input id="g-td-n" type="number" name="too_dear[purchases]" value="{{ old('too_dear.purchases', $g['too_dear']['purchases']) }}" min="1" max="50" class="input w-14 py-1 text-xs tabular-nums">
                    purchases in the last
                    <label class="sr-only" for="g-td-days">Days</label>
                    <input id="g-td-days" type="number" name="too_dear[days]" value="{{ old('too_dear.days', $g['too_dear']['days']) }}" min="1" max="14" class="input w-14 py-1 text-xs tabular-nums">
                    days.
                </p>
                @php [$line, $list] = $dueList('too_dear'); @endphp
                <p class="mt-1.5 text-[11px] text-ink-700/60">@if(! $g['too_dear']['cost'])Left blank, the limit follows your break-even{{ $gl && $gl['too_dear'] ? ': '.money($gl['too_dear']).' now' : ' (not known yet, so this guard waits)' }}. @endif{{ $line }}</p>
                @if($list)<ul class="mt-1 space-y-0.5 text-[11px] text-ink-700/80">@foreach($list as $d)<li class="break-words"><b class="font-semibold">{{ $d['name'] }}</b> — {{ \Illuminate\Support\Str::after($d['note'], ': ') }}</li>@endforeach</ul>@endif
            </fieldset>

            <button class="btn-primary px-4 py-1.5 text-sm">Save guards</button>
        </form>
    </section>

    {{-- Every change sent to Meta from here, newest first. --}}
    <section id="log" class="card p-3 sm:p-5 min-w-0 scroll-mt-40" aria-labelledby="mg-log">
        <h2 id="mg-log" class="font-semibold text-sm sm:text-base">Changes</h2>
        <p class="text-[11px] text-ink-700/60">The last 25 sent to Meta from this page, by the guards or through the connector. The newest change to each one can be put back.</p>
        <p class="mt-3 text-sm text-ink-700/60" x-show="log.length === 0">Nothing has been changed from here yet.</p>
        <ul class="mt-2 divide-y divide-ink-100">
            <template x-for="a in log" :key="a.id">
                <li class="flex items-start gap-2 py-2">
                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full" :class="a.ok ? 'bg-green-600' : 'bg-red-600'" aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[13px] text-ink-900"><b class="font-semibold" x-text="a.ok ? a.what : 'Refused: ' + a.what"></b> · <span class="break-words" x-text="a.name"></span> <span class="text-ink-700/50" x-text="'(' + a.type + ')'"></span></p>
                        <p class="text-[11px] text-amber-800" x-show="a.note" x-text="a.note"></p>
                        <p class="text-[11px] text-red-700" x-show="a.error" x-text="a.error"></p>
                        <p class="text-[11px] text-ink-700/50" :title="a.at" x-text="a.who + (a.via ? ', through ' + a.via : '') + ' · ' + a.when"></p>
                    </div>
                    <button type="button" class="ads-chip shrink-0" x-show="a.undo" @click="undo(a.id, true)">Undo</button>
                </li>
            </template>
        </ul>
    </section>
</div>

{{-- What just happened, with a way back. --}}
<div class="mg-note" :class="{ 'is-bad': note && note.kind === 'bad' }" x-show="note" x-cloak x-transition.opacity.duration.200ms role="status" aria-live="polite">
    <span class="min-w-0 break-words" x-text="note && note.message"></span>
    <button type="button" x-show="note && note.undo" @click="undo(note.undo, false)">Undo</button>
    <button type="button" style="background: none; padding: .25rem" @click="note = null" aria-label="Dismiss">×</button>
</div>
</div>

<script>
    // Manage: campaigns, ad sets and ads as one table. Every change is sent to
    // the server as JSON, so the page never reloads or jumps to the top; the
    // server checks the object is in this store's ad account and logs it.
    window.adsManager = (cfg) => ({
        cfg,
        rows: cfg.rows, log: cfg.log,
        level: 'campaigns', q: '', state: 'all', only: 'all', sortKey: 'spend', sortDir: 'desc', cap: 60,
        picked: { campaigns: {}, adsets: {}, ads: {} },
        busy: {}, edit: null, amount: 0, renaming: null, newName: '',
        sheet: null, sending: false, loading: false, note: null, noteTimer: null,
        // What the sheet shows; never null, so a binding that runs once more as the sheet closes has something to read.
        get sh() { return this.sheet || { title: '', items: [], skipped: [], confirm: '' }; },
        one: { campaigns: 'campaign', adsets: 'ad set', ads: 'ad' },
        many: { campaigns: 'campaigns', adsets: 'ad sets', ads: 'ads' },

        init() {
            this.$watch('level', () => { this.cap = 60; this.edit = null; this.renaming = null; });
            // With one campaign there is nothing to choose between: start on its ad sets.
            if (this.rows.campaigns.length === 1 && this.rows.adsets.length > 1) this.level = 'adsets';
        },

        // ── What is on screen ──
        ids(level) { return Object.keys(this.picked[level]).filter((id) => this.picked[level][id]); },
        scoped(level) {
            const pc = this.ids('campaigns'), ps = this.ids('adsets');
            return this.rows[level].filter((r) => {
                if (level === 'adsets') return ! pc.length || pc.includes(r.campaign_id);
                if (level === 'ads') return ps.length ? ps.includes(r.adset_id) : (! pc.length || pc.includes(r.campaign_id));
                return true;
            });
        },
        filtered() {
            const q = this.q.trim().toLowerCase(), order = ['Scale', 'Keep', 'Watch', 'Too early', 'Pause'];
            const list = this.scoped(this.level).filter((r) => {
                if (q && ! (r.name.toLowerCase().includes(q) || r.id.includes(q))) return false;
                if (this.state === 'on' && r.effective !== 'ACTIVE') return false;
                if (this.state === 'off' && r.effective === 'ACTIVE') return false;
                if (this.only === 'attention') return r.effective === 'ACTIVE' && ['Pause', 'Watch'].includes(r.verdict);
                return this.only === 'all' || r.verdict === this.only;
            });
            const key = this.sortKey, dir = this.sortDir === 'asc' ? 1 : -1;
            const val = (r) => key === 'verdict' ? order.indexOf(r.verdict) : (key === 'name' ? r.name.toLowerCase() : r[key]);
            return list.sort((a, b) => {
                const x = val(a), y = val(b);
                if (x === null || x === undefined) return (y === null || y === undefined) ? 0 : 1;
                if (y === null || y === undefined) return -1;
                if (x === y) return (b.effective === 'ACTIVE') - (a.effective === 'ACTIVE');
                return (x < y ? -1 : 1) * dir;
            });
        },
        shown() { return this.filtered().slice(0, this.cap); },
        sort(key) {
            if (this.sortKey === key) this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            else { this.sortKey = key; this.sortDir = ['name', 'cpp', 'verdict'].includes(key) ? 'asc' : 'desc'; }
        },
        mark(key) { return this.sortKey === key ? (this.sortDir === 'asc' ? ' ▲' : ' ▼') : ''; },
        attention() { return this.rows.ads.filter((r) => r.effective === 'ACTIVE' && ['Pause', 'Watch'].includes(r.verdict)).length; },
        needs() { this.picked.campaigns = {}; this.picked.adsets = {}; this.q = ''; this.state = 'all'; this.only = 'attention'; this.level = 'ads'; },
        reset() { this.q = ''; this.state = 'all'; this.only = 'all'; },
        sums() {
            const ticked = this.rows[this.level].filter((r) => this.picked[this.level][r.id]);
            const set = ticked.length ? ticked : this.filtered();
            const t = { spend: 0, purchases: 0, net_purchases: 0, value: 0, net_value: 0 };
            set.forEach((r) => { Object.keys(t).forEach((k) => { t[k] += Number(r[k] || 0); }); });
            return {
                ...t,
                label: (ticked.length ? ticked.length + ' ticked' : set.length + ' shown') + ', together',
                cpp: t.purchases > 0 && t.spend > 0 ? t.spend / t.purchases : null,
                net_cpp: t.net_purchases > 0 && t.spend > 0 ? t.spend / t.net_purchases : null,
                roas: t.spend > 0 && t.value > 0 ? t.value / t.spend : null,
                net_roas: t.spend > 0 && t.net_value > 0 ? t.net_value / t.spend : null,
            };
        },

        // ── Ticks ──
        tick(r, on) {
            if (on) this.picked[this.level][r.id] = true; else delete this.picked[this.level][r.id];
            this.prune();
        },
        tickAll(on) {
            this.shown().forEach((r) => { if (on) this.picked[this.level][r.id] = true; else delete this.picked[this.level][r.id]; });
            this.prune();
        },
        allTicked() { const s = this.shown(); return s.length > 0 && s.every((r) => this.picked[this.level][r.id]); },
        clear(level) { this.picked[level] = {}; this.prune(); },
        // A tick on something no longer inside the ticked parents would narrow
        // the next tab by a row that cannot be seen: drop it.
        prune() {
            ['adsets', 'ads'].forEach((level) => {
                const inside = new Set(this.scoped(level).map((r) => r.id));
                Object.keys(this.picked[level]).forEach((id) => { if (! inside.has(id)) delete this.picked[level][id]; });
            });
        },
        narrowed() {
            const out = [];
            ['campaigns', 'adsets'].forEach((level, i) => {
                if (['campaigns', 'adsets', 'ads'].indexOf(this.level) <= i) return;
                const ids = this.ids(level);
                if (! ids.length) return;
                const first = this.rows[level].find((r) => r.id === ids[0]);
                out.push({ level, label: ids.length === 1 && first ? first.name : ids.length + ' ' + this.many[level] });
            });
            return out;
        },
        // A name: a campaign or ad set opens what is inside it; an ad opens its analysis.
        open(r) {
            if (r.type === 'ad') { window.location.href = this.analyse(r); return; }
            const level = r.type === 'campaign' ? 'campaigns' : 'adsets';
            this.picked[level] = { [r.id]: true };
            this.prune();
            this.q = '';
            this.level = r.type === 'campaign' ? 'adsets' : 'ads';
        },

        // ── Words and colours ──
        money(v) { return v === null || v === undefined ? '—' : cfg.cur + Math.round(v).toLocaleString('en-US'); },
        num(v) { return v === null || v === undefined ? '—' : (Math.round(v * 10) / 10).toLocaleString('en-US'); },
        times(v) { return v === null || v === undefined ? '—' : Number(v).toFixed(2) + '×'; },
        cost(v, good, limit) { return v === null || v === undefined || ! limit ? '' : (v <= good ? 'is-good' : (v <= limit ? 'is-fine' : 'is-bad')); },
        stepped(budget, f) { return Math.max(cfg.minDaily, Math.ceil(budget * f / 50) * 50); },
        canSwitch(r) { return ['ACTIVE', 'PAUSED'].includes(r.status); },
        trail(r) { return r.type === 'ad' ? [r.campaign, r.adset].filter(Boolean).join(' › ') : (r.campaign || ''); },
        keptTitle(r) {
            if (r.kept_pct === null || r.kept_pct === undefined) return 'After cancellations';
            return 'After cancellations: ' + r.kept_pct + '% kept — ' + (r.own ? 'from its own ' + r.orders + ' tagged orders (' + r.refused + ' cancelled)' : 'the shop\'s share; too few tagged orders of its own');
        },
        chip(r) {
            const grey = 'bg-ink-100 text-ink-700/70', red = 'bg-red-50 text-red-700', amber = 'bg-amber-50 text-amber-800';
            const map = {
                ACTIVE: ['Running', 'bg-green-50 text-green-700'], PAUSED: ['Paused', grey], CAMPAIGN_PAUSED: ['Campaign paused', grey], ADSET_PAUSED: ['Ad set paused', grey],
                DISAPPROVED: ['Rejected', red], WITH_ISSUES: ['Has issues', red], PENDING_BILLING_INFO: ['Billing needed', red],
                PENDING_REVIEW: ['In review', amber], IN_PROCESS: ['In review', amber], PREAPPROVED: ['In review', amber],
            };
            if (! r.effective) return ['Not listed', 'bg-ink-100 text-ink-700/60'];
            return map[r.effective] || [r.effective.charAt(0) + r.effective.slice(1).toLowerCase().replace(/_/g, ' '), grey];
        },
        verdictCls(v) {
            return { Scale: 'bg-green-50 text-green-700', Keep: 'bg-ink-100 text-ink-700/70', Watch: 'bg-amber-50 text-amber-800', Pause: 'bg-red-50 text-red-700' }[v] || 'bg-ink-100 text-ink-700/60';
        },
        analyse(r) {
            const u = new URL(cfg.urls.analysis, window.location.origin);
            u.searchParams.set('level', r.type); u.searchParams.set('id', r.id);
            return u.toString();
        },
        manager(r) {
            const tab = { campaign: 'campaigns', adset: 'adsets', ad: 'ads' }[r.type];
            return 'https://adsmanager.facebook.com/adsmanager/manage/' + tab + '?act=' + cfg.act + '&selected_' + r.type + '_ids=' + r.id;
        },

        // ── Changes ──
        async post(url, body) {
            try {
                const res = await fetch(url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify(body),
                });
                // Signed out, or the page sat open too long: start again.
                if (res.status === 401 || res.status === 419) { window.location.reload(); return null; }
                let data = {};
                try { data = await res.json(); } catch (e) { /* not JSON: an error page */ }
                return { ...data, ok: res.ok && data.ok !== false, message: data.message || (res.ok ? 'Done.' : 'That did not go through (' + res.status + ').') };
            } catch (e) {
                return { ok: false, message: 'Could not reach the server. Nothing was changed.' };
            }
        },
        say(message, kind = 'ok', undo = null) {
            clearTimeout(this.noteTimer);
            this.note = { message, kind, undo };
            this.noteTimer = setTimeout(() => { this.note = null; }, undo ? 12000 : (kind === 'bad' ? 9000 : 5000));
        },
        async act(r, url, body, apply) {
            this.busy[r.id] = true;
            const res = await this.post(url, body);
            delete this.busy[r.id];
            if (! res) return;
            this.say(res.message, res.ok ? 'ok' : 'bad', res.ok && res.undo ? res.action : null);
            if (! res.ok) return;
            if (apply) apply();
            this.edit = null; this.renaming = null;
            await this.refresh();
        },
        async refresh() {
            this.loading = true;
            try {
                const res = await fetch(cfg.urls.rows, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (res.ok) {
                    const data = await res.json();
                    this.rows = data.rows; this.log = data.log;
                    this.prune();
                }
            } catch (e) { /* the rows on screen stay; the next change tries again */ }
            this.loading = false;
        },
        flip(r) {
            const on = r.status === 'ACTIVE';
            if (! confirm((on ? 'Pause' : 'Switch on') + ' “' + r.name + '” on Meta?')) return;
            this.act(r, cfg.urls.status, { type: r.type, id: r.id, status: on ? 'PAUSED' : 'ACTIVE' }, () => { r.status = on ? 'PAUSED' : 'ACTIVE'; });
        },
        saveBudget(r) {
            const amount = Math.round(Number(this.amount));
            if (! amount || amount === r.daily_budget) { this.edit = null; return; }
            if (! confirm('Change the daily budget of “' + r.name + '” from ' + this.money(r.daily_budget) + ' to ' + this.money(amount) + '?')) return;
            this.act(r, cfg.urls.budget, { type: r.type, id: r.id, amount }, () => { r.daily_budget = amount; });
        },
        saveName(r) {
            const name = this.newName.trim();
            if (! name || name === r.name) { this.renaming = null; return; }
            this.act(r, cfg.urls.rename, { type: r.type, id: r.id, name }, () => { r.name = name; });
        },
        copy(r) {
            if (! confirm('Make a copy of “' + r.name + '”? The copy starts paused, so it spends nothing until you switch it on.')) return;
            this.act(r, cfg.urls.copy, { type: r.type, id: r.id });
        },
        async undo(id, ask) {
            if (ask && ! confirm('Put this change back on Meta?')) return;
            this.note = null;
            const res = await this.post(cfg.urls.undo.replace('__ID__', id), {});
            if (! res) return;
            this.say(res.message, res.ok ? 'ok' : 'bad');
            if (res.ok) await this.refresh();
        },

        // ── Several at once: show exactly what will change, then send ──
        plan(op, arg) {
            const rows = this.rows[this.level].filter((r) => this.picked[this.level][r.id]);
            const items = [], skipped = [];
            rows.forEach((r) => {
                if (op === 'status') {
                    if (! this.canSwitch(r)) skipped.push({ name: r.name, why: 'no longer listed on Meta' });
                    else if (r.status === arg) skipped.push({ name: r.name, why: arg === 'PAUSED' ? 'already off' : 'already on' });
                    else items.push({ type: r.type, id: r.id, name: r.name, before: r.status === 'ACTIVE' ? 'On' : 'Off', after: arg === 'ACTIVE' ? 'On' : 'Off' });
                    return;
                }
                if (! (r.daily_budget > 0)) {
                    skipped.push({ name: r.name, why: r.lifetime_budget > 0 ? 'has a lifetime budget — change it in Ads Manager' : (r.type === 'adset' ? 'its campaign holds the budget' : 'its ad sets hold the budgets') });
                    return;
                }
                const amount = Math.max(cfg.minDaily, Math.round(r.daily_budget * arg / 10) * 10);
                if (amount === r.daily_budget) skipped.push({ name: r.name, why: 'already at the smallest budget' });
                else items.push({ type: r.type, id: r.id, name: r.name, amount, before: this.money(r.daily_budget), after: this.money(amount) + '/day' });
            });
            const n = items.length, what = n === 1 ? this.one[this.level] : this.many[this.level];
            const pct = op === 'budget' ? (arg < 1 ? '−' : '+') + Math.round(Math.abs(arg - 1) * 100) + '%' : '';
            this.sheet = {
                op, arg, items, skipped,
                title: op === 'status' ? (arg === 'PAUSED' ? 'Pause ' : 'Switch on ') + n + ' ' + what + '?' : 'Change ' + n + ' daily ' + (n === 1 ? 'budget' : 'budgets') + ' by ' + pct + '?',
                confirm: op === 'status' ? (arg === 'PAUSED' ? 'Pause ' : 'Switch on ') + n : 'Change ' + n + (n === 1 ? ' budget' : ' budgets'),
            };
        },
        async runBulk() {
            const s = this.sheet;
            this.sending = true;
            const body = { op: s.op, items: s.items.map((i) => (s.op === 'budget' ? { type: i.type, id: i.id, amount: i.amount } : { type: i.type, id: i.id })) };
            if (s.op === 'status') body.status = s.arg;
            const res = await this.post(cfg.urls.bulk, body);
            this.sending = false;
            this.sheet = null;
            if (! res) return;
            this.say(res.message, res.ok ? 'ok' : 'bad');
            if (res.done > 0) { this.picked[this.level] = {}; await this.refresh(); }
        },
    });
</script>
@endif
@endsection
