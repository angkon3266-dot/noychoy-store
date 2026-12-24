@extends('layouts.admin')
@section('title', 'Ads analysis')
@section('heading', 'Meta ads')

@section('content')
@php
    $cur = config('store.currency_symbol');
    $scope = $a['scope'] ?? null;
    $rangeQ = $range->queryParams();
    $th = ($a['thresholds'] ?? []) + ['basis' => 'none', 'good' => null, 'limit' => null, 'net_good' => null, 'net_limit' => null, 'roas' => null, 'net_roas' => null];
    $show = fn (string $f) => match ($f) {
        'money' => fn ($v) => money($v),
        'money1' => fn ($v) => $cur.number_format((float) $v, 1),
        'pct' => fn ($v) => number_format((float) $v, 2).'%',
        'x' => fn ($v) => number_format((float) $v, 2).'×',
        default => fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.'),
    };
    $fmt = fn ($v, string $f) => $v === null ? '—' : $show($f)($v);
    $toneCls = ['good' => 'text-green-700', 'bad' => 'text-red-700', 'flat' => 'text-ink-700/60'];
    $verdictCls = [
        'Scale' => 'bg-green-50 text-green-700', 'Keep' => 'bg-ink-100 text-ink-700/70', 'Watch' => 'bg-amber-50 text-amber-800',
        'Pause' => 'bg-red-50 text-red-700', 'Too early' => 'bg-ink-100 text-ink-700/60',
    ];
    // A cost per purchase against what a purchase may cost.
    $costCls = fn ($v, $good, $limit) => $v === null || $limit === null ? '' : ($v <= $good ? 'text-green-700' : ($v <= $limit ? 'text-amber-700' : 'text-red-700'));
    // Meta's figure with the one after cancellations under it.
    $dual = fn (string $meta, ?string $net, string $metaCls = '', string $netCls = '') => new \Illuminate\Support\HtmlString(
        '<span class="dv"><b class="'.$metaCls.'">'.e($meta).'</b>'.($net !== null ? '<i class="'.$netCls.'" title="After cancellations">'.e($net).'</i>' : '').'</span>');
    $scopeUrl = fn (string $level, string $id) => route('admin.ads.analysis', $rangeQ + ['level' => $level, 'id' => $id]);
    $readAt = isset($a['read_at']) ? \Illuminate\Support\Carbon::parse($a['read_at']) : null;
    $kept = $a['kept'] ?? null;
@endphp

<style>
    .an-bar { display: block; height: .3125rem; border-radius: 9999px; background: #f0f2f5; overflow: hidden; }
    .an-fill { display: block; height: 100%; border-radius: 9999px; background: var(--app-accent, #0866ff); }
    .an-funnel { height: 1.5rem; border-radius: .375rem; background: #dbe7ff; }
    .an-funnel.is-kept { background: #0b3d91; }

    /* Age × gender: every figure in every group, the chosen one large. */
    .ag { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 3px; font-variant-numeric: tabular-nums; }
    .ag th { padding: .25rem 0; font-size: .75rem; font-weight: 500; color: #4b4f56; }
    .ag td { padding: 0; height: 1px; }
    .ag-c-age { width: 3.25rem; }
    .ag-cell { container-type: inline-size; display: block; width: 100%; height: 100%; padding: .5rem .625rem; border-radius: .5rem; text-align: left; box-shadow: inset 0 0 0 1px transparent; transition: box-shadow 120ms; }
    button.ag-cell:hover { box-shadow: inset 0 0 0 1px rgb(28 30 33 / .28); }
    .ag-cell.is-picked, .ag-cell:focus-visible { box-shadow: inset 0 0 0 2px #1c1e21; outline: none; }
    .ag-cell.is-plain { background: #f5f6f8; }
    .ag-cell.is-none { display: grid; place-items: center; background: #f7f8fa; font-size: .6875rem; color: #6b7078; }
    .ag[data-by="roas"] .ag-cell:not(.is-plain, .is-none) { background: var(--roas); }
    .ag[data-by="cpp"] .ag-cell:not(.is-plain, .is-none) { background: var(--cpp); }
    .ag[data-by="spend"] .ag-cell:not(.is-plain, .is-none) { background: var(--spend); }
    .ag[data-by="value"] .ag-cell:not(.is-plain, .is-none) { background: var(--value); }
    .ag[data-by="purchases"] .ag-cell:not(.is-plain, .is-none) { background: var(--purchases); }
    .ag-figs { display: grid; grid-template-columns: 1fr 1fr; gap: .375rem .5rem; }
    .ag-f { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; white-space: nowrap; }
    .ag-f small { font-size: .6875rem; color: #55595f; }
    .ag-f b { font-size: .8125rem; font-weight: 600; color: #1c1e21; }
    .ag-f u { font-size: .6875rem; text-decoration: none; color: #55595f; }
    .ag-f i { font-size: .6875rem; font-style: normal; font-weight: 600; color: #0b3d91; }
    .ag-f i::before { content: ""; display: inline-block; width: .3125rem; height: .3125rem; margin-right: .25rem; border-radius: 9999px; background: #0b3d91; vertical-align: middle; }
    .ag-f em { display: none; margin-left: .25rem; font-size: .6875rem; font-style: normal; font-weight: 600; }
    .ag[data-by="roas"] .f-roas b, .ag[data-by="cpp"] .f-cpp b, .ag[data-by="spend"] .f-spend b, .ag[data-by="value"] .f-value b, .ag[data-by="purchases"] .f-purchases b { font-size: 1rem; font-weight: 700; }
    @container (min-width: 17.5rem) { .ag-figs { grid-template-columns: 1fr 1.2fr 1fr 1fr .95fr; gap: .375rem; } }
    @container (min-width: 27rem) { .ag-figs { grid-template-columns: 1.25fr 1.35fr 1fr 1fr .9fr; } .ag-f em { display: inline; } }
    .ag-moves { display: none; }
    @media (min-width: 1700px) { .ag-moves { display: inline; } }
    @media (max-width: 639px) { .ag-c-age { width: 2.75rem; } .ag-cell { padding: .5rem .375rem; } .ag-figs { grid-template-columns: 1fr 1.3fr; gap: .375rem .25rem; } }
    .ag-both { display: none; }
    @media (min-width: 1024px) { .ag .ag-both { display: table-cell; } .ag col.ag-both { display: table-column; } }
    .ag-key { display: inline-block; width: .75rem; height: .75rem; margin-right: .3125rem; border-radius: .1875rem; box-shadow: inset 0 0 0 1px rgb(28 30 33 / .12); vertical-align: -.125rem; }
    .ag-notes { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); }
    .ag-note { border-left: 3px solid; border-radius: .25rem; background: #f7f8fa; padding: .5rem .75rem; min-width: 0; }
    .ag-full { border: 1px solid #dfe1e6; border-radius: .75rem; padding: .75rem; scroll-margin: 9rem; }
    .an-sort { cursor: pointer; user-select: none; white-space: nowrap; }
    .an-sort:hover { color: #1c1e21; }
    .an-sort[data-dir="asc"]::after { content: " ▲"; font-size: 9px; }
    .an-sort[data-dir="desc"]::after { content: " ▼"; font-size: 9px; }
    .an-sticky { position: sticky; left: 0; background: #fff; z-index: 1; }
    .ads-switch { position: relative; width: 2.5rem; height: 1.5rem; border-radius: 9999px; background: #cfd3da; transition: background-color 200ms; }
    .ads-switch span { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgb(0 0 0 / .25); transition: transform 220ms cubic-bezier(.2, 1.4, .3, 1); }
    .ads-switch.is-on { background: var(--app-accent, #0866ff); }
    .ads-switch.is-on span { transform: translateX(1rem); }
    .ads-pill { display: inline-flex; align-items: center; gap: .25rem; border-radius: 9999px; background: #f0f2f5; padding: .125rem .5rem; font-size: 11px; font-weight: 600; color: #1c1e21; font-variant-numeric: tabular-nums; }
    .ads-pill:hover { background: #e4e6eb; }
    .ads-chip { border-radius: .375rem; border: 1px solid #e4e6eb; padding: .125rem .375rem; font-size: 11px; color: #65676b; }

    /* Meta's number, and the same after cancellations under it. */
    .dv { display: inline-flex; flex-direction: column; align-items: flex-end; line-height: 1.2; }
    .dv b { font-weight: 600; color: #1c1e21; }
    .dv i { font-style: normal; font-weight: 600; font-size: .92em; color: #0b3d91; white-space: nowrap; }
    .dv i::before, .key-net::before { content: ""; display: inline-block; width: .375rem; height: .375rem; margin-right: .25rem; border-radius: 9999px; background: #0b3d91; vertical-align: middle; }
    .key-meta::before { content: ""; display: inline-block; width: .375rem; height: .375rem; margin-right: .25rem; border-radius: 9999px; background: #7db0ff; vertical-align: middle; }
    .dv .text-green-700, .dv .text-amber-700, .dv .text-red-700 { color: inherit; }
    .dv b.text-green-700, .dv i.text-green-700 { color: #15803d; } .dv b.text-amber-700, .dv i.text-amber-700 { color: #b45309; } .dv b.text-red-700, .dv i.text-red-700 { color: #b91c1c; }

    .an-tile { text-align: left; border: 1px solid transparent; transition: border-color 150ms, box-shadow 150ms; }
    button.an-tile:hover { border-color: #b8bcc4; }
    .an-tile.is-on { border-color: var(--app-accent, #0866ff); box-shadow: 0 0 0 3px rgb(8 102 255 / .12); }
    .an-tab { border-radius: .5rem; border: 1px solid #e4e6eb; background: #fff; padding: .3125rem .625rem; font-size: .75rem; font-weight: 500; color: #4b4f56; white-space: nowrap; }
    .an-tab:hover { border-color: #b8bcc4; }
    .an-tab.is-on { background: #1c1e21; border-color: #1c1e21; color: #fff; }
    .an-plot { position: relative; touch-action: pan-y; }
    .an-plot svg { display: block; width: 100%; }
    .an-tip { position: absolute; top: .25rem; z-index: 2; min-width: 11rem; max-width: 15rem; pointer-events: none; border-radius: .625rem; background: #1c1e21; color: #fff; padding: .5rem .625rem; font-size: .75rem; line-height: 1.35; box-shadow: 0 8px 24px rgb(0 0 0 / .25); }
    .an-cards { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(15.5rem, 1fr)); }
    .an-card { display: flex; flex-direction: column; gap: .5rem; border: 1px solid #e4e6eb; border-radius: .75rem; padding: .75rem; min-width: 0; background: #fff; }
    .an-bullet { position: relative; height: .5rem; border-radius: 9999px; background: #f0f2f5; }
    .an-bullet span { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 9999px; }
    .an-bullet .is-meta { background: #bcd4ff; }
    .an-bullet .is-net { background: #0b3d91; top: .125rem; bottom: .125rem; }
    .an-bullet em { position: absolute; top: -.1875rem; bottom: -.1875rem; width: 2px; background: #e41e3f; }
    @media (prefers-reduced-motion: reduce) { .ads-switch, .ads-switch span, .an-tile { transition: none; } }
</style>

@if(! $a['account_id'])
    <div class="card p-4 sm:p-6 text-sm text-ink-700/80">
        <h2 class="font-semibold text-base text-ink-900">No ad account yet</h2>
        <p class="mt-1">The analysis reads the ad account whose ads bring orders here. It appears once Meta is connected and the hourly ad-spend sync has found the account.</p>
        <p class="mt-3"><a href="{{ route('admin.ads.index') }}" class="app-link">Back to Manage</a></p>
    </div>
@else

@include('admin.ads._bar', ['picker' => $a['picker'], 'scope' => $scope])

@if($a['errors'])
    <div class="mb-4 rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-4 py-2.5 text-sm">
        Meta didn't return {{ count($a['errors']) }} {{ \Illuminate\Support\Str::plural('part', count($a['errors'])) }} of this page ({{ implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($a['errors']))) }}): {{ \Illuminate\Support\Str::limit(reset($a['errors']), 160) }}
        The other sections are complete. Refresh to try again.
    </div>
@endif

{{-- The top line. --}}
<section class="mb-4" aria-label="Summary">
    @if($scope)
        <p class="mb-1 flex flex-wrap items-center gap-x-1.5 text-xs text-ink-700/60">
            <a href="{{ route('admin.ads.analysis', $rangeQ) }}" class="hover:text-ink-900 hover:underline">All ads</a>
            @foreach($scope['trail'] as $crumb)
                <span aria-hidden="true">›</span>
                @if($loop->last)<span class="font-medium text-ink-900">{{ $crumb['name'] }}</span>
                @else<a href="{{ $scopeUrl($crumb['type'], $crumb['id']) }}" class="hover:text-ink-900 hover:underline">{{ $crumb['name'] }}</a>@endif
            @endforeach
        </p>
    @endif
    <p class="text-sm sm:text-base font-medium text-ink-900">{{ $a['headline'] ?? 'Meta\'s totals didn\'t come back just now.' }}</p>
    <p class="mt-1 text-[11px] text-ink-700/60">
        <span class="key-meta">Meta</span>: purchases as Meta counts them, staff-made orders included.
        <span class="key-net ml-1">After cancellations</span>:
        @if($kept && $kept['kept_pct'] !== null)
            {{ $kept['kept_pct'] }}% kept — of {{ number_format($kept['orders']) }} {{ ($kept['basis'] ?? 'shop') === 'own' && $scope ? 'orders carrying its ads\' tags' : 'orders placed here' }} in this period, {{ $kept['delivered'] }} delivered, {{ $kept['refused'] }} cancelled, returned or partly delivered, {{ $kept['open'] }} still on the way{{ $kept['open'] > 0 && $kept['rate_pct'] !== null ? ' (counted at the usual '.$kept['rate_pct'].'% delivery)' : '' }}.
            @if($scope && ($kept['basis'] ?? 'shop') !== 'own')Too few orders carry these ads' tags to judge them alone, so the shop's share is used.@endif
        @else
            no orders here in this period to go by yet, so both figures match.
        @endif
        Money includes {{ rtrim(rtrim(number_format(\App\Support\AdVat::rate(), 2), '0'), '.') }}% VAT.
        @if($th['basis'] === 'breakeven')A purchase is good under {{ money($th['good']) }} and loses money over {{ money($th['limit']) }}.@endif
        @if($readAt)Read from Meta {{ $readAt->diffForHumans() }}.@endif
    </p>
</section>

@php
    $d = $a['daily'] ?? [];
    $sparkOf = function (?string $metric) use ($d) {
        if ($metric === null || count($d) < 2) return null;
        $vals = array_map(fn ($x) => $x[$metric] === null ? null : (float) $x[$metric], $d);
        $real = array_filter($vals, fn ($v) => $v !== null);
        if (count($real) < 2) return null;
        $max = max($real) ?: 1; $n = count($vals); $pts = [];
        foreach ($vals as $i => $v) { if ($v !== null) $pts[] = round($i / max(1, $n - 1) * 100, 1).','.round(22 - $v / $max * 20, 1); }
        return implode(' ', $pts);
    };
    $chartKeys = ['spend' => 'spend', 'purchases' => 'purchases', 'cpp' => 'cpp', 'roas' => 'roas', 'value' => 'value', 'ctr' => 'ctr', 'cpm' => 'cpm'];
@endphp

<div x-data="{ metric: 'roas' }">
{{-- The figures. Tap one to chart it. --}}
@if($a['tiles'])
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 mb-4">
        @foreach($a['tiles'] as $t)
            @php
                $key = $chartKeys[$t['key']] ?? null;
                $net = $t['net'];
                $spark = $sparkOf($t['metric']);
                $isCost = $t['key'] === 'cpp';
            @endphp
            <{{ $key ? 'button type=button' : 'div' }} class="card an-tile min-w-0 p-3 sm:p-4" @if($key) :class="{ 'is-on': metric === '{{ $key }}' }" @click="metric = '{{ $key }}'; $nextTick(() => document.getElementById('an-chart')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))" title="Chart this day by day" @endif>
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[11px] sm:text-xs text-ink-700/60 truncate">{{ $t['label'] }}</span>
                    @if($t['change'] !== null)<span class="shrink-0 text-[11px] font-semibold tabular-nums {{ $toneCls[$t['tone']] }}" title="Against the period before">{{ $t['change'] > 0 ? '▲' : ($t['change'] < 0 ? '▼' : '') }} {{ abs($t['change']) }}%</span>@endif
                </div>
                <div class="mt-0.5 text-lg sm:text-xl font-semibold tabular-nums text-ink-900 {{ $isCost ? $costCls($t['a'], $th['good'], $th['limit']) : '' }}">{{ $fmt($t['a'], $t['fmt']) }}</div>
                @if($net)
                    <div class="text-[11px] sm:text-xs tabular-nums text-ink-700/70"><span class="key-net font-semibold {{ $isCost ? $costCls($net['a'], $th['net_good'], $th['net_limit']) : '' }}" style="{{ $isCost && $costCls($net['a'], $th['net_good'], $th['net_limit']) ? '' : 'color: #0b3d91' }}">{{ $fmt($net['a'], $t['fmt']) }}</span> after cancellations</div>
                @else
                    <div class="text-[11px] sm:text-xs text-ink-700/50">{{ $t['b'] !== null ? 'was '.$fmt($t['b'], $t['fmt']) : ' ' }}</div>
                @endif
                @if($spark)<svg viewBox="0 0 100 24" preserveAspectRatio="none" class="mt-1.5 h-5 w-full" aria-hidden="true"><polyline fill="none" stroke="#7db0ff" stroke-width="1.5" vector-effect="non-scaling-stroke" points="{{ $spark }}"/></svg>@endif
            </{{ $key ? 'button' : 'div' }}>
        @endforeach
    </div>
@endif

{{-- Day by day: one chart, the metric picked above it, both versions drawn. --}}
@if(count($d) > 1)
    <section id="an-chart" class="card p-3 sm:p-5 mb-4 sm:mb-6 scroll-mt-40" aria-labelledby="an-days"
             x-data="adsChart(@js(['days' => array_map(fn ($x) => collect($x)->only(['date', 'spend', 'impressions', 'clicks', 'purchases', 'net_purchases', 'value', 'net_value', 'orders', 'refused', 'kept_pct'])->all(), $d), 'limits' => $th, 'cur' => $cur]))"
             x-effect="pick(metric)" @resize.window.debounce.150ms="draw()">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="an-days" class="font-semibold text-sm sm:text-base">Day by day</h2>
            <div class="flex items-center gap-1.5">
                <button type="button" class="an-tab" :class="{ 'is-on': smooth === 1 }" @click="smooth = 1; draw()">Each day</button>
                <button type="button" class="an-tab" :class="{ 'is-on': smooth === 7 }" @click="smooth = 7; draw()" title="Each point is the 7 days up to it: steadier than single days">7-day average</button>
            </div>
        </div>
        <div class="mt-2 flex gap-1.5 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach(['roas' => 'Return', 'cpp' => 'Cost per purchase', 'purchases' => 'Purchases', 'value' => 'Sales', 'spend' => 'Spent', 'ctr' => 'CTR', 'cpm' => 'CPM', 'cpc' => 'Cost per click'] as $k => $l)
                <button type="button" class="an-tab" :class="{ 'is-on': metric === '{{ $k }}' }" @click="metric = '{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
        <div class="an-plot mt-2" x-ref="plot" @pointermove="hover($event)" @pointerleave="tip = null" @pointerdown="hover($event)">
            <div x-ref="svg" role="img" :aria-label="title + ', day by day'"></div>
            <div class="an-tip" x-show="tip" x-cloak :style="tip ? 'left:' + tip.left + 'px' : ''">
                <p class="font-semibold" x-text="tip && tip.date"></p>
                <template x-for="r in (tip ? tip.rows : [])" :key="r.label">
                    <p class="flex items-baseline justify-between gap-3 tabular-nums"><span><span class="mr-1 inline-block h-1.5 w-1.5 rounded-full align-middle" :style="'background:' + r.color"></span><span x-text="r.label"></span></span><b x-text="r.value"></b></p>
                </template>
                <p class="mt-1 text-[11px] text-white/70" x-text="tip && tip.note"></p>
            </div>
        </div>
        <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-ink-700/60">
            <span class="key-meta">As Meta counts it</span>
            <span class="key-net" x-show="dualNow">After cancellations — the shaded gap is what cancelled, returned and partly delivered orders took</span>
            <span x-show="refNow"><span class="mr-1 inline-block w-4 border-t-2 border-dashed align-middle" style="border-color: #e41e3f"></span>break-even</span>
        </p>

        @if($a['weekdays'] && count($a['weekdays']) >= 3)
            @php $bestDay = collect($a['weekdays'])->filter(fn ($w) => $w['purchases'] >= 2)->min('cost_per_purchase'); @endphp
            <details class="mt-3">
                <summary class="cursor-pointer text-xs font-medium text-ink-700/70 hover:text-ink-900">By day of the week</summary>
                <div class="mt-1 overflow-x-auto">
                    <table class="w-full text-xs tabular-nums">
                        <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">Day</th><th class="py-1.5 px-2 font-medium text-right">Days</th><th class="py-1.5 px-2 font-medium text-right">Spent</th><th class="py-1.5 px-2 font-medium text-right">CTR</th><th class="py-1.5 px-2 font-medium text-right">Purchases</th><th class="py-1.5 px-2 font-medium text-right">Per purchase</th><th class="py-1.5 pl-2 font-medium text-right">Return</th></tr></thead>
                        <tbody class="divide-y divide-ink-100">
                            @foreach($a['weekdays'] as $w)
                                <tr>
                                    <td class="py-1.5 pr-2">{{ $w['label'] }}</td>
                                    <td class="py-1.5 px-2 text-right text-ink-700/50">{{ $w['days'] }}</td>
                                    <td class="py-1.5 px-2 text-right">{{ money($w['spend']) }}</td>
                                    <td class="py-1.5 px-2 text-right">{{ $w['ctr'] !== null ? $w['ctr'].'%' : '—' }}</td>
                                    <td class="py-1.5 px-2 text-right">{{ $dual($fmt($w['purchases'], 'int'), $fmt($w['net_purchases'], 'int')) }}</td>
                                    <td class="py-1.5 px-2 text-right">{{ $dual($fmt($w['cost_per_purchase'], 'money'), $fmt($w['net_cpp'], 'money'), $bestDay !== null && $w['cost_per_purchase'] === $bestDay ? 'text-green-700' : '') }}</td>
                                    <td class="py-1.5 pl-2 text-right">{{ $dual($fmt($w['roas'], 'x'), $fmt($w['net_roas'], 'x')) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </section>
@endif
</div>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    {{-- Against the previous period. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-cmp">
        <h2 id="an-cmp" class="font-semibold text-sm sm:text-base">Against the period before</h2>
        <p class="text-[11px] text-ink-700/50">{{ $range->isAllTime() ? 'Maximum has nothing before it — pick a shorter period.' : 'Same length, just before this one. Green is better, red worse.' }}</p>
        @if($a['compare'])
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium"></th><th class="py-1.5 px-2 font-medium text-right">Now</th><th class="py-1.5 px-2 font-medium text-right">Before</th><th class="py-1.5 pl-2 font-medium text-right">Change</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach($a['compare'] as $c)
                            <tr>
                                <td class="py-1.5 pr-2">{{ $c['label'] }}</td>
                                <td class="py-1.5 px-2 text-right font-medium text-ink-900">{{ $fmt($c['a'], $c['fmt']) }}</td>
                                <td class="py-1.5 px-2 text-right text-ink-700/60">{{ $fmt($c['b'], $c['fmt']) }}</td>
                                <td class="py-1.5 pl-2 text-right {{ $toneCls[$c['tone']] }}">{{ $c['change'] === null ? '—' : ($c['change'] > 0 ? '+' : '').$c['change'].'%' }}</td>
                            </tr>
                            @if($c['net'])
                                <tr>
                                    <td class="py-1.5 pr-2 pl-3 text-ink-700/70"><span class="key-net">after cancellations</span></td>
                                    <td class="py-1.5 px-2 text-right font-semibold" style="color: #0b3d91">{{ $fmt($c['net']['a'], $c['fmt']) }}</td>
                                    <td class="py-1.5 px-2 text-right text-ink-700/60">{{ $fmt($c['net']['b'], $c['fmt']) }}</td>
                                    <td class="py-1.5 pl-2 text-right {{ $toneCls[$c['net']['tone']] }}">{{ $c['net']['change'] === null ? '—' : ($c['net']['change'] > 0 ? '+' : '').$c['net']['change'].'%' }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Meta's totals didn't come back just now.</p>
        @endif
    </section>

    {{-- Funnel. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-fun">
        <h2 id="an-fun" class="font-semibold text-sm sm:text-base">From a view to an order that is kept</h2>
        <p class="text-[11px] text-ink-700/50">Each % is of the step above. Red: under a healthy range for a small shop; green: at the top of it.</p>
        @if($a['funnel'])
            <ol class="mt-3 space-y-2">
                @foreach($a['funnel'] as $s)
                    <li title="{{ $s['note'] }}">
                        <div class="flex items-baseline justify-between gap-2 text-xs">
                            <span class="font-medium text-ink-800">{{ $s['label'] }}</span>
                            <span class="tabular-nums text-ink-700/70">
                                <b class="font-semibold text-ink-900">{{ $fmt($s['count'], 'int') }}</b>
                                @if($s['rate'] !== null)<span class="{{ $toneCls[$s['tone']] }}"> · {{ $s['rate'] }}%</span>@endif
                                @if($s['cost'] !== null)<span class="text-ink-700/50"> · {{ $s['cost'] < 10 ? $cur.number_format($s['cost'], 1) : money($s['cost']) }} each</span>@endif
                            </span>
                        </div>
                        <div class="mt-0.5 an-funnel {{ $s['kept'] ? 'is-kept' : '' }}" style="width: {{ $s['width'] }}%"></div>
                        @if($s['tone'] === 'bad')<p class="mt-0.5 text-[11px] text-red-700">{{ $s['note'] }}</p>@endif
                    </li>
                @endforeach
            </ol>
            <p class="mt-2 text-[11px] text-ink-700/40">Bars are on a log scale so the small steps stay visible.</p>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Meta's totals didn't come back just now.</p>
        @endif
    </section>
</div>

{{-- Every ad: as cards, as a table, or as a map of spend against return. --}}
@php
    $ads = $a['ads'];
    $maxRoas = $ads ? max(0.01, collect($ads)->max('roas') ?? 0, $th['roas'] ?? 0) : 1;
@endphp
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="an-ads"
         x-data="{ view: 'cards', only: 'all', by: 'spend',
            show(el) { const d = el.dataset; return this.only === 'all' || (this.only === 'running' && d.running === '1') || (this.only === 'video' && d.video === '1') || d.verdictName === this.only; },
            order(key, dir) {
                [this.$refs.cards, this.$refs.rows].forEach((box) => { if (! box) return;
                    const val = (r) => { const v = r.dataset[key]; return v === '' || v === undefined ? null : (isNaN(v) ? v : Number(v)); };
                    [...box.children].sort((x, y) => { const a = val(x), b = val(y); if (a === null) return 1; if (b === null) return -1; return (a < b ? -1 : a > b ? 1 : 0) * (dir === 'asc' ? 1 : -1); }).forEach((r) => box.appendChild(r)); });
            },
            sort(e) { const th = e.currentTarget, dir = th.dataset.dir === 'desc' ? 'asc' : 'desc';
                th.closest('tr').querySelectorAll('[data-key]').forEach((x) => x.removeAttribute('data-dir')); th.dataset.dir = dir; this.order(th.dataset.key, dir); } }">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="an-ads" class="font-semibold text-sm sm:text-base">{{ $scope && $scope['type'] === 'ad' ? 'This ad' : 'Every ad, side by side' }}</h2>
        <div class="flex gap-1">
            @foreach(['cards' => 'Cards', 'table' => 'Table', 'map' => 'Map'] as $k => $l)
                <button type="button" class="an-tab" :class="{ 'is-on': view === '{{ $k }}' }" @click="view = '{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
    </div>
    @if($ads === null)
        <p class="mt-3 text-sm text-ink-700/60">Meta didn't return the ads just now.</p>
    @elseif($ads === [])
        <p class="mt-3 text-sm text-ink-700/60">No ad spent in this period.</p>
    @else
        @php $counts = collect($ads)->countBy(fn ($x) => $x['verdict'][0]); @endphp
        <div class="mt-2 flex flex-wrap items-center gap-1.5" x-show="view !== 'map'">
            <button type="button" class="an-tab" :class="{ 'is-on': only === 'all' }" @click="only = 'all'">All {{ count($ads) }}</button>
            @foreach(['Scale', 'Keep', 'Watch', 'Pause', 'Too early'] as $v)
                @if($counts[$v] ?? 0)<button type="button" class="an-tab" :class="{ 'is-on': only === '{{ $v }}' }" @click="only = '{{ $v }}'">{{ $v }} {{ $counts[$v] }}</button>@endif
            @endforeach
            <button type="button" class="an-tab" :class="{ 'is-on': only === 'running' }" @click="only = 'running'">Running</button>
            <button type="button" class="an-tab" :class="{ 'is-on': only === 'video' }" @click="only = 'video'">Videos</button>
            <label class="ml-auto flex items-center gap-1.5 text-[11px] text-ink-700/60" x-show="view === 'cards'">Sort by
                <select class="input py-1 text-xs" style="width: auto" x-model="by" @change="order(by, ['cpp', 'netcpp'].includes(by) ? 'asc' : 'desc')">
                    <option value="spend">Spent</option><option value="roas">Return (Meta)</option><option value="netroas">Return after cancellations</option>
                    <option value="cpp">Cheapest purchase</option><option value="purchases">Purchases</option><option value="hook">Hook</option><option value="ctr">CTR</option>
                </select>
            </label>
        </div>

        @php $rowData = fn (array $ad) => 'data-name="'.e(mb_strtolower($ad['name'])).'" data-verdict="'.array_search($ad['verdict'][0], ['Scale', 'Keep', 'Watch', 'Too early', 'Pause']).'" data-verdict-name="'.$ad['verdict'][0].'" data-running="'.($ad['running'] ? 1 : 0).'" data-video="'.($ad['is_video'] ? 1 : 0).'"'
            .' data-spend="'.$ad['spend'].'" data-cpm="'.$ad['cpm'].'" data-ctr="'.$ad['ctr'].'" data-cpc="'.$ad['cpc'].'" data-hook="'.$ad['hook_rate'].'" data-hold="'.$ad['hold_rate'].'" data-atc="'.$ad['atc_rate'].'"'
            .' data-purchases="'.$ad['purchases'].'" data-cpp="'.$ad['cost_per_purchase'].'" data-netcpp="'.$ad['net_cpp'].'" data-roas="'.$ad['roas'].'" data-netroas="'.$ad['net_roas'].'" data-freq="'.$ad['frequency'].'"'; @endphp

        {{-- Cards. --}}
        <div class="an-cards mt-3" x-ref="cards" x-show="view === 'cards'">
            @foreach($ads as $ad)
                @php [$verdict, $why] = $ad['verdict']; @endphp
                <article class="an-card" {!! $rowData($ad) !!} x-show="show($el)">
                    <div class="flex items-start gap-2.5">
                        @if($ad['thumb'])<img src="{{ $ad['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-12 w-12 shrink-0 rounded-lg object-cover bg-ink-100">
                        @else<span class="h-12 w-12 shrink-0 rounded-lg bg-ink-100" aria-hidden="true"></span>@endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ $scopeUrl('ad', $ad['id']) }}" class="block text-[13px] font-semibold leading-snug text-ink-900 break-words hover:underline" title="Analyse this ad alone">{{ $ad['name'] }}</a>
                            <p class="truncate text-[11px] text-ink-700/50" title="{{ $ad['campaign'] }} › {{ $ad['adset'] }}">{{ $ad['adset'] }}</p>
                        </div>
                        @include('admin.ads._toggle', ['node' => $ad, 'type' => 'ad'])
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $verdictCls[$verdict] }}">{{ $verdict }}</span>
                        @include('admin.ads._status', ['s' => $ad['effective_status']])
                        <span class="text-[11px] text-ink-700/60">{{ $why }}</span>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-xs tabular-nums">
                        <div><p class="text-[10px] text-ink-700/50">Spent</p><p class="font-semibold text-ink-900">{{ money($ad['spend']) }}</p></div>
                        <div><p class="text-[10px] text-ink-700/50">Purchases</p><p>{{ $dual($fmt($ad['purchases'], 'int'), $ad['purchases'] > 0 ? $fmt($ad['net_purchases'], 'int') : null) }}</p></div>
                        <div><p class="text-[10px] text-ink-700/50">Per purchase</p><p>{{ $dual($fmt($ad['cost_per_purchase'], 'money'), $ad['net_cpp'] !== null ? money($ad['net_cpp']) : null, $costCls($ad['cost_per_purchase'], $th['good'], $th['limit']), $costCls($ad['net_cpp'], $th['net_good'], $th['net_limit'])) }}</p></div>
                    </div>
                    <div>
                        <div class="flex items-baseline justify-between text-[11px] text-ink-700/60"><span>Return</span><span class="tabular-nums"><b class="font-semibold text-ink-900">{{ $fmt($ad['roas'], 'x') }}</b> <span class="key-net font-semibold" style="color: #0b3d91">{{ $fmt($ad['net_roas'], 'x') }}</span></span></div>
                        <div class="an-bullet mt-1" title="Light: return as Meta counts it. Dark: after cancellations.{{ $th['roas'] ? ' Red line: break-even.' : '' }}">
                            <span class="is-meta" style="width: {{ min(100, round(($ad['roas'] ?? 0) / $maxRoas * 100, 1)) }}%"></span>
                            <span class="is-net" style="width: {{ min(100, round(($ad['net_roas'] ?? 0) / $maxRoas * 100, 1)) }}%"></span>
                            @if($th['roas'])<em style="left: {{ min(100, round($th['roas'] / $maxRoas * 100, 1)) }}%"></em>@endif
                        </div>
                    </div>
                    <p class="flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] tabular-nums text-ink-700/60">
                        <span class="{{ $ad['ctr'] !== null && $ad['ctr'] < 0.8 && $ad['impressions'] >= 3000 ? 'text-red-700' : '' }}">CTR {{ $ad['ctr'] !== null ? $ad['ctr'].'%' : '—' }}</span>
                        @if($ad['hook_rate'] !== null)<span title="Of the people shown it, how many watched 3 seconds">hook {{ $ad['hook_rate'] }}%</span>@endif
                        @if($ad['hold_rate'] !== null)<span title="Of those, how many stayed to 15 seconds">hold {{ $ad['hold_rate'] }}%</span>@endif
                        @if($ad['frequency'] !== null)<span class="{{ $ad['frequency'] >= 3 ? 'text-amber-700' : '' }}">seen {{ number_format($ad['frequency'], 1) }}×</span>@endif
                        @if($ad['orders'] > 0)<span title="Orders here that carry this ad's own tag">{{ $ad['orders'] }} tagged here{{ $ad['refused'] ? ', '.$ad['refused'].' cancelled' : '' }}</span>@endif
                    </p>
                </article>
            @endforeach
        </div>

        {{-- Table. relative: the screen-reader-only header is absolutely placed
             and would otherwise widen the whole page. --}}
        @php $cols = [
            'spend' => 'Spent', 'purchases' => 'Purchases', 'cpp' => 'Per purchase', 'roas' => 'Return', 'cpm' => 'CPM', 'ctr' => 'CTR', 'cpc' => 'Per click',
            'hook' => 'Hook', 'hold' => 'Hold', 'atc' => 'Cart rate', 'freq' => 'Seen',
        ]; @endphp
        <div class="relative mt-2 overflow-x-auto" x-show="view === 'table'" x-cloak>
            <table class="w-full text-xs tabular-nums">
                <thead><tr class="text-left text-ink-700/50">
                    <th class="an-sticky py-1.5 pr-2 font-medium an-sort" data-key="name" @click="sort($event)">Ad</th>
                    <th class="py-1.5 px-2 font-medium an-sort" data-key="verdict" @click="sort($event)">Verdict</th>
                    @foreach($cols as $k => $l)<th class="py-1.5 px-2 font-medium text-right an-sort" data-key="{{ $k }}" @click="sort($event)" @if($k === 'spend') data-dir="desc" @endif>{{ $l }}</th>@endforeach
                    <th class="py-1.5 px-2 font-medium" title="Quality · engagement · conversion ranking">Meta ranks</th>
                    <th class="py-1.5 pl-2 font-medium"><span class="sr-only">On/off</span></th>
                </tr></thead>
                <tbody x-ref="rows" class="divide-y divide-ink-100">
                    @foreach($ads as $ad)
                        @php [$verdict, $why] = $ad['verdict']; @endphp
                        <tr {!! $rowData($ad) !!} x-show="show($el)">
                            <td class="an-sticky py-1.5 pr-2" style="min-width: 12rem; max-width: 18rem">
                                <div class="flex items-start gap-2">
                                    @if($ad['thumb'])<img src="{{ $ad['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-9 w-9 shrink-0 rounded-md object-cover bg-ink-100">@endif
                                    <div class="min-w-0">
                                        <a href="{{ $scopeUrl('ad', $ad['id']) }}" class="font-medium text-ink-900 break-words hover:underline">{{ $ad['name'] }}</a>
                                        <p class="text-[10px] text-ink-700/50 truncate" title="{{ $ad['campaign'] }} › {{ $ad['adset'] }}">{{ $ad['adset'] }}</p>
                                        @include('admin.ads._status', ['s' => $ad['effective_status']])
                                    </div>
                                </div>
                            </td>
                            <td class="py-1.5 px-2"><span class="inline-block rounded-full px-1.5 py-0.5 text-[10px] font-semibold whitespace-nowrap {{ $verdictCls[$verdict] }}" title="{{ $why }}">{{ $verdict }}</span><p class="mt-0.5 text-[10px] text-ink-700/50" style="min-width: 7rem">{{ $why }}</p></td>
                            <td class="py-1.5 px-2 text-right font-medium text-ink-900">{{ money($ad['spend']) }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $dual($fmt($ad['purchases'], 'int'), $ad['purchases'] > 0 ? $fmt($ad['net_purchases'], 'int') : null) }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $dual($fmt($ad['cost_per_purchase'], 'money'), $ad['net_cpp'] !== null ? money($ad['net_cpp']) : null, $costCls($ad['cost_per_purchase'], $th['good'], $th['limit']), $costCls($ad['net_cpp'], $th['net_good'], $th['net_limit'])) }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $dual($fmt($ad['roas'], 'x'), $ad['roas'] !== null ? $fmt($ad['net_roas'], 'x') : null) }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cpm'], 'money') }}</td>
                            <td class="py-1.5 px-2 text-right {{ $ad['ctr'] !== null && $ad['ctr'] < 0.8 && $ad['impressions'] >= 3000 ? 'text-red-700' : '' }}">{{ $ad['ctr'] !== null ? $ad['ctr'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cpc'], 'money1') }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $ad['hook_rate'] !== null ? $ad['hook_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $ad['hold_rate'] !== null ? $ad['hold_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right" title="{{ $ad['add_to_cart'] }} added to cart from {{ $ad['landing_views'] ?: $ad['clicks'] }} visits">{{ $ad['atc_rate'] !== null ? $ad['atc_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right {{ ($ad['frequency'] ?? 0) >= 3 ? 'text-amber-700' : '' }}">{{ $ad['frequency'] !== null ? number_format($ad['frequency'], 1).'×' : '—' }}</td>
                            <td class="py-1.5 px-2 text-[10px] leading-tight" style="min-width: 6.5rem">
                                @foreach(['Q' => $ad['quality'], 'E' => $ad['engagement'], 'C' => $ad['conversion']] as $k => $rk)
                                    <div class="{{ $rk && str_starts_with($rk, 'Bottom') ? 'text-red-700' : ($rk === 'Above average' ? 'text-green-700' : 'text-ink-700/60') }}">{{ $k }}: {{ $rk ?? '—' }}</div>
                                @endforeach
                            </td>
                            <td class="py-1.5 pl-2">@include('admin.ads._toggle', ['node' => $ad, 'type' => 'ad'])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Map: each ad a pair of dots — return as Meta counts it, and under it
             the return after cancellations — placed by what it spent. --}}
        @php
            $pts = collect($ads)->filter(fn ($x) => $x['spend'] > 0)->values();
            $mw = 720; $mh = 300; $pl = 44; $pb = 28; $pt = 12; $pr = 14;
            $mxS = max(1, $pts->max('spend'));
            $mxR = max(1, ($pts->max('roas') ?? 0) * 1.1, ($th['roas'] ?? 0) * 1.3);
            $px = fn ($s) => round($pl + sqrt($s / $mxS) * ($mw - $pl - $pr), 1);
            $py = fn ($r) => round($pt + (1 - min(1, $r / $mxR)) * ($mh - $pt - $pb), 1);
        @endphp
        <div x-show="view === 'map'" x-cloak class="mt-3">
            <svg viewBox="0 0 {{ $mw }} {{ $mh }}" class="w-full h-auto" role="img" aria-label="Each ad's spend against its return">
                @for($i = 0; $i <= 4; $i++)
                    @php $rv = $mxR / 4 * $i; @endphp
                    <line x1="{{ $pl }}" x2="{{ $mw - $pr }}" y1="{{ $py($rv) }}" y2="{{ $py($rv) }}" stroke="#eef0f3"/>
                    <text x="{{ $pl - 6 }}" y="{{ $py($rv) + 4 }}" font-size="11" fill="#8a8d91" text-anchor="end">{{ number_format($rv, 1) }}×</text>
                @endfor
                @if($th['roas'])
                    <line x1="{{ $pl }}" x2="{{ $mw - $pr }}" y1="{{ $py($th['roas']) }}" y2="{{ $py($th['roas']) }}" stroke="#e41e3f" stroke-dasharray="5 4"/>
                    <text x="{{ $mw - $pr }}" y="{{ $py($th['roas']) - 5 }}" font-size="11" fill="#e41e3f" text-anchor="end">break-even {{ number_format($th['roas'], 2) }}×</text>
                @endif
                <text x="{{ $pl }}" y="{{ $mh - 6 }}" font-size="11" fill="#8a8d91">spent little</text>
                <text x="{{ $mw - $pr }}" y="{{ $mh - 6 }}" font-size="11" fill="#8a8d91" text-anchor="end">spent most ({{ money($mxS) }})</text>
                @foreach($pts as $i => $ad)
                    @php $x = $px($ad['spend']); $y1 = $py($ad['roas'] ?? 0); $y2 = $py($ad['net_roas'] ?? 0); @endphp
                    <a href="{{ $scopeUrl('ad', $ad['id']) }}">
                        <title>{{ $ad['name'] }}: {{ money($ad['spend']) }} spent, {{ $ad['purchases'] }} purchases, return {{ $fmt($ad['roas'], 'x') }} (Meta) → {{ $fmt($ad['net_roas'], 'x') }} after cancellations. {{ $ad['verdict'][0] }}.</title>
                        <line x1="{{ $x }}" x2="{{ $x }}" y1="{{ $y1 }}" y2="{{ $y2 }}" stroke="#7db0ff" stroke-width="3" stroke-linecap="round" opacity=".55"/>
                        <circle cx="{{ $x }}" cy="{{ $y1 }}" r="6" fill="#fff" stroke="#7db0ff" stroke-width="2.5"/>
                        <circle cx="{{ $x }}" cy="{{ $y2 }}" r="5" fill="#0b3d91"/>
                        @if($i < 6)<text x="{{ min($mw - $pr - 4, $x + 9) }}" y="{{ $y1 - 8 }}" font-size="11" fill="#1c1e21" @if($x + 9 > $mw - 120) text-anchor="end" @endif>{{ \Illuminate\Support\Str::limit($ad['name'], 22) }}</text>@endif
                    </a>
                @endforeach
            </svg>
            <p class="mt-1 text-[11px] text-ink-700/60"><span class="key-meta">Ring: return as Meta counts it</span> <span class="key-net ml-2">Dot: after cancellations</span>. Further right has spent more. High and right is a winner to give more; low and right is where the money leaks. Tap an ad to analyse it alone.</p>
        </div>

        @if($c = $a['concentration'])
            <p class="mt-3 text-[11px] text-ink-700/60">{{ $c['ads'] }} ads spent money. The top one took {{ $c['top1']['spend_share'] }}% of it{{ $c['top1']['purchase_share'] !== null ? ' for '.$c['top1']['purchase_share'].'% of the purchases' : '' }}; the top three {{ $c['top3_spend_share'] }}%{{ $c['top3_purchase_share'] !== null ? ' for '.$c['top3_purchase_share'].'%' : '' }}.@if($c['no_sale_spend'] > 0) {{ money($c['no_sale_spend']) }} went on ads with no purchase.@endif</p>
        @endif
        <p class="mt-1 text-[11px] text-ink-700/40">Verdicts: <b class="font-medium">Scale</b> 3+ purchases under {{ $th['good'] ? money($th['good']) : 'the good mark' }} · <b class="font-medium">Keep</b> under {{ $th['limit'] ? money($th['limit']) : 'the limit' }} · <b class="font-medium">Watch</b> over it, or 40%+ of its orders cancelled · <b class="font-medium">Pause</b> 25% over with twice the limit spent, or {{ $th['limit'] ? money(max($th['limit'] * 1.5, 800)) : '৳800' }}+ with no purchase. An ad with {{ \App\Services\Meta\AdOutcomes::MIN_GROUP }}+ tagged orders of its own is judged on its own cancellations{{ $th['net_limit'] ? ' (a kept purchase may cost up to '.money($th['net_limit']).')' : '' }}.</p>
    @endif
</section>

{{-- Who, where and when: one card, a tab for each cut. --}}
@php $bd = $a['breakdowns']; @endphp
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="an-bd" x-data="{ cut: 'who' }">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="an-bd" class="font-semibold text-sm sm:text-base">Who, where and when</h2>
        <p class="text-[11px] text-ink-700/60"><span class="key-net"></span>After cancellations: {{ ($kept['kept_pct'] ?? null) !== null ? 'the '.$kept['kept_pct'].'% of orders kept' : 'the share of orders kept' }}, the same for every row — Meta can't say whose were cancelled</p>
    </div>
    <div class="mt-2 flex gap-1.5 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach(['who' => 'Age × gender', 'age' => 'Age', 'gender' => 'Gender', 'placement' => 'Placement', 'region' => 'Region', 'device' => 'Device', 'hour' => 'Hour of day'] as $k => $l)
            <button type="button" class="an-tab" :class="{ 'is-on': cut === '{{ $k }}' }" @click="cut = '{{ $k }}'">{{ $l }}</button>
        @endforeach
    </div>

    <div x-show="cut === 'who'">
        @if($a['matrix'] && $a['matrix']['all'])
            @include('admin.ads._groups', ['m' => $a['matrix']])
        @else
            <p class="mt-3 text-sm text-ink-700/60">{{ $a['matrix'] || $bd['age_gender'] === [] ? 'Nothing spent in this period.' : 'Meta didn\'t return the age and gender split just now.' }}</p>
        @endif
    </div>
    @foreach(['age' => 'Age', 'gender' => 'Gender', 'placement' => 'Placement', 'region' => 'Region', 'device' => 'Device'] as $k => $col)
        <div x-show="cut === '{{ $k }}'" x-cloak>
            @include('admin.ads._breakdown', ['bare' => true, 'col' => $col, 'rows' => $bd[$k], 'total' => $a['breakdown_totals'][$k] ?? null, 'unsplit' => in_array($k, $a['unsplit'], true), 'sub' => $k === 'region' ? 'By Meta\'s division. Your own orders by district are further down.' : null])
        </div>
    @endforeach
    <div x-show="cut === 'hour'" x-cloak>
        @php $hrs = $bd['hour']; @endphp
        <p class="mt-2 text-[11px] text-ink-700/50">Bars: money spent in each hour (Bangladesh time). Dots: purchases Meta counted.</p>
        @if($hrs)
            @php
                $byH = collect($hrs)->keyBy('key');
                $maxSp = max(1, collect($hrs)->max('spend'));
                $maxPu = max(1, collect($hrs)->max('purchases'));
            @endphp
            <svg viewBox="0 0 480 130" class="mt-3 w-full h-auto" style="max-width: 44rem" role="img" aria-label="Spend and purchases by hour">
                @for($h = 0; $h < 24; $h++)
                    @php $r = $byH[(string) $h] ?? null; $bh = $r ? $r['spend'] / $maxSp * 100 : 0; @endphp
                    <rect x="{{ $h * 20 + 3 }}" y="{{ round(108 - $bh, 1) }}" width="14" height="{{ round($bh, 1) }}" rx="2" fill="#bcd4ff"><title>{{ \Illuminate\Support\Carbon::createFromTime($h)->format('g a') }}: {{ $r ? money($r['spend']).' spent, '.$r['purchases'].' purchases'.($r['cost_per_purchase'] ? ', '.money($r['cost_per_purchase']).' each, '.money($r['value']).' in sales, '.number_format($r['roas'], 2).'× return' : '') : 'nothing' }}</title></rect>
                    @if($r && $r['purchases'] > 0)<circle cx="{{ $h * 20 + 10 }}" cy="{{ round(108 - $r['purchases'] / $maxPu * 100, 1) }}" r="3.5" fill="var(--app-accent, #0866ff)"/>@endif
                @endfor
                @foreach([0 => '12a', 6 => '6a', 12 => '12p', 18 => '6p', 23 => '11p'] as $h => $l)<text x="{{ $h * 20 + 10 }}" y="125" font-size="11" fill="#8a8d91" text-anchor="middle">{{ $l }}</text>@endforeach
            </svg>
            @php $cheap = collect($hrs)->filter(fn ($x) => $x['purchases'] >= 2)->sortBy('cost_per_purchase')->take(3); @endphp
            @if($cheap->isNotEmpty())<p class="mt-1 text-xs text-ink-700/70">Cheapest hours to sell: {{ $cheap->map(fn ($x) => $x['label'].' ('.money($x['cost_per_purchase']).')')->implode(', ') }}.</p>@endif
            @include('admin.ads._breakdown', ['bare' => true, 'col' => 'Part of the day', 'rows' => $a['dayparts'], 'total' => $a['breakdown_totals']['hour'] ?? null, 'unsplit' => in_array('hour', $a['unsplit'], true), 'sub' => null])
        @else
            <p class="mt-3 text-sm text-ink-700/60">{{ $hrs === null ? 'Meta didn\'t return the hourly split just now.' : 'Nothing spent in this period.' }}</p>
        @endif
    </div>
</section>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    {{-- Fatigue. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-fat">
        <h2 id="an-fat" class="font-semibold text-sm sm:text-base">Which ads are tiring</h2>
        <p class="text-[11px] text-ink-700/50">Always the last 7 full days against the 7 before, whatever period is picked above. Only ads that spent {{ money(200) }}+ in both weeks.</p>
        @if($a['fatigue'] === null)
            <p class="mt-3 text-sm text-ink-700/60">Meta didn't return the two weeks just now.</p>
        @elseif($a['fatigue'] === [])
            <p class="mt-3 text-sm text-ink-700/60">No ad ran both weeks with enough spend to compare.</p>
        @else
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach($a['fatigue'] as $f)
                    <li class="py-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ ['Tiring' => 'bg-red-50 text-red-700', 'Watch' => 'bg-amber-50 text-amber-800', 'Fresh' => 'bg-green-50 text-green-700'][$f['state']] }}">{{ $f['state'] }}</span>
                            <a href="{{ $scopeUrl('ad', $f['id']) }}" class="text-sm font-medium text-ink-900 break-words hover:underline">{{ $f['name'] }}</a>
                        </div>
                        @if($f['signs'])<p class="mt-0.5 text-xs text-ink-700/80">{{ ucfirst(implode(' · ', $f['signs'])) }}</p>@endif
                        <p class="mt-0.5 flex flex-wrap gap-x-3 text-[11px] text-ink-700/60 tabular-nums">
                            <span>CTR {{ $f['before']['ctr'] ?? '—' }}% → <b class="font-semibold {{ ($f['ctr_change'] ?? 0) <= -20 ? 'text-red-700' : 'text-ink-800' }}">{{ $f['now']['ctr'] ?? '—' }}%</b></span>
                            <span>CPM {{ $fmt($f['before']['cpm'], 'money') }} → <b class="font-semibold text-ink-800">{{ $fmt($f['now']['cpm'], 'money') }}</b></span>
                            <span>seen {{ $f['before']['frequency'] !== null ? number_format($f['before']['frequency'], 1) : '—' }}× → <b class="font-semibold text-ink-800">{{ $f['now']['frequency'] !== null ? number_format($f['now']['frequency'], 1) : '—' }}×</b></span>
                            <span>per purchase {{ $fmt($f['before']['cost_per_purchase'], 'money') }} → <b class="font-semibold text-ink-800">{{ $fmt($f['now']['cost_per_purchase'], 'money') }}</b></span>
                            <span>{{ money($f['now']['spend']) }} this week</span>
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Ad sets. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-sets">
        <h2 id="an-sets" class="font-semibold text-sm sm:text-base">Ad sets: learning, audience and budget</h2>
        <p class="text-[11px] text-ink-700/50">“Learning limited” means fewer than about 50 purchases a week for Meta to learn from. Change a budget in 20–30% steps.</p>
        @if($a['adsets'] === null)
            <p class="mt-3 text-sm text-ink-700/60">Meta didn't return the ad sets just now.</p>
        @elseif($a['adsets'] === [])
            <p class="mt-3 text-sm text-ink-700/60">No ad set is running or spent in this period.</p>
        @else
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach($a['adsets'] as $s)
                    <li class="py-2.5">
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a href="{{ $scopeUrl('adset', $s['id']) }}" class="text-sm font-medium text-ink-900 break-words hover:underline" title="Analyse this ad set alone">{{ $s['name'] }}</a>
                                    @include('admin.ads._status', ['s' => $s['effective_status']])
                                    @if($s['learning'])<span class="rounded-full px-1.5 py-0.5 text-[10px] font-medium {{ $s['learning'] === 'Learning limited' ? 'bg-red-50 text-red-700' : ($s['learning'] === 'Learning' ? 'bg-amber-50 text-amber-800' : 'bg-green-50 text-green-700') }}">{{ $s['learning'] }}</span>@endif
                                    @include('admin.ads._budget', ['node' => $s, 'type' => 'adset'])
                                </div>
                                <p class="mt-0.5 text-[11px] text-ink-700/60">{{ $s['audience'] }}@if($s['goal']) · goal: {{ strtolower($s['goal']) }}@endif @if($s['bid'])· {{ $s['bid'] }}@endif</p>
                                <p class="mt-0.5 flex flex-wrap gap-x-3 text-[11px] text-ink-700/70 tabular-nums">
                                    <span><b class="font-semibold text-ink-800">{{ money($s['spend']) }}</b> spent{{ $s['spend_share'] !== null ? ' ('.$s['spend_share'].'%)' : '' }}</span>
                                    <span><b class="font-semibold text-ink-800">{{ $s['purchases'] }}</b> bought @if($s['purchases'] > 0)· <span class="key-net font-semibold" style="color: #0b3d91">{{ $fmt($s['net_purchases'], 'int') }}</span> kept @endif</span>
                                    @if($s['cost_per_purchase'])<span>{{ money($s['cost_per_purchase']) }} · <span class="key-net font-semibold" style="color: #0b3d91">{{ $fmt($s['net_cpp'], 'money') }}</span> a purchase</span>@endif
                                    @if($s['roas'])<span>{{ number_format($s['roas'], 2) }}× · <span class="key-net font-semibold" style="color: #0b3d91">{{ $fmt($s['net_roas'], 'x') }}</span> return</span>@endif
                                    @if($s['frequency'])<span class="{{ $s['frequency'] >= 3 ? 'text-amber-700' : '' }}">seen {{ number_format($s['frequency'], 1) }}×</span>@endif
                                </p>
                            </div>
                            @include('admin.ads._toggle', ['node' => $s, 'type' => 'adset'])
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

{{-- The buyers, from this shop's own orders. --}}
@php $b = $a['buyers']; @endphp
<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-prod">
        <h2 id="an-prod" class="font-semibold text-sm sm:text-base">What ad buyers ordered</h2>
        <p class="text-[11px] text-ink-700/50">Website orders here carrying {{ $scope ? 'these ads\' tags' : 'an ad\'s tag' }}: {{ $b['orders'] }}@if($b['orders'] > 0) · {{ round($b['returning'] / $b['orders'] * 100) }}% from people who had ordered before @endif</p>
        @if($b['products'])
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">Piece</th><th class="py-1.5 px-2 font-medium text-right">Orders</th><th class="py-1.5 px-2 font-medium text-right">Pieces</th><th class="py-1.5 pl-2 font-medium text-right">Sales</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach($b['products'] as $p)
                            <tr><td class="py-1.5 pr-2 break-words">{{ $p['name'] }}</td><td class="py-1.5 px-2 text-right">{{ $p['orders'] }}</td><td class="py-1.5 px-2 text-right">{{ $p['units'] }}</td><td class="py-1.5 pl-2 text-right">{{ money($p['revenue']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-3 text-sm text-ink-700/60">No tagged orders in this period.</p>
        @endif
    </section>

    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-dist">
        <h2 id="an-dist" class="font-semibold text-sm sm:text-base">Where those orders ship to</h2>
        <p class="text-[11px] text-ink-700/50">By district. Cancelled is shown once 3+ orders there are settled.</p>
        @if($b['districts'])
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">District</th><th class="py-1.5 px-2 font-medium text-right">Orders</th><th class="py-1.5 px-2 font-medium text-right">Delivered</th><th class="py-1.5 px-2 font-medium text-right">Cancelled</th><th class="py-1.5 pl-2 font-medium text-right">Sales</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach($b['districts'] as $dd)
                            <tr>
                                <td class="py-1.5 pr-2">{{ $dd['name'] }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $dd['orders'] }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $dd['delivered'] }}</td>
                                <td class="py-1.5 px-2 text-right {{ ($dd['refused_pct'] ?? 0) >= 40 ? 'font-semibold text-red-700' : '' }}">{{ $dd['refused'] }}{{ $dd['refused_pct'] !== null ? ' ('.$dd['refused_pct'].'%)' : '' }}</td>
                                <td class="py-1.5 pl-2 text-right">{{ money($dd['revenue']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-3 text-sm text-ink-700/60">No tagged orders in this period.</p>
        @endif
    </section>
</div>

<p class="text-[11px] text-ink-700/40">Changes made with the switches and budgets here are listed on the Manage tab, where each can be undone.</p>

<script>
    // The day-by-day chart: one metric at a time, as Meta counts it and — for
    // purchases, their value, cost per purchase and return — after
    // cancellations too, with the gap between the two shaded.
    window.adsChart = (cfg) => ({
        days: cfg.days, key: 'roas', smooth: 1, tip: null, title: '', dualNow: true, refNow: false, geo: null,
        defs: {
            roas: { label: 'Return on ad spend', fmt: 'x', kind: 'line', a: ['value', 'spend', 1], b: ['net_value', 'spend', 1], ref: ['roas', 'net_roas'] },
            cpp: { label: 'Cost per purchase', fmt: 'money', kind: 'line', a: ['spend', 'purchases', 1], b: ['spend', 'net_purchases', 1], ref: ['limit', 'net_limit'] },
            purchases: { label: 'Purchases', fmt: 'num', kind: 'bar', a: ['purchases'], b: ['net_purchases'] },
            value: { label: 'Sales from ads', fmt: 'money', kind: 'bar', a: ['value'], b: ['net_value'] },
            spend: { label: 'Spent', fmt: 'money', kind: 'bar', a: ['spend'] },
            ctr: { label: 'Click-through rate', fmt: 'pct', kind: 'line', a: ['clicks', 'impressions', 100] },
            cpm: { label: 'Cost per 1,000 views', fmt: 'money', kind: 'line', a: ['spend', 'impressions', 1000] },
            cpc: { label: 'Cost per click', fmt: 'money1', kind: 'line', a: ['spend', 'clicks', 1] },
        },
        pick(key) { if (this.defs[key]) { this.key = key; this.$nextTick(() => this.draw()); } },
        show(v, f) {
            if (v === null || v === undefined || ! isFinite(v)) return '—';
            if (f === 'x') return v.toFixed(2) + '×';
            if (f === 'pct') return v.toFixed(2) + '%';
            if (f === 'money1') return cfg.cur + v.toFixed(1);
            if (f === 'money') return cfg.cur + Math.round(v).toLocaleString();
            return (Math.round(v * 10) / 10).toLocaleString();
        },
        // One series: a plain sum per day, or a ratio of two sums, over the
        // last `smooth` days so an average is a true average, not a mean of ratios.
        series(spec) {
            const w = this.smooth, out = [];
            for (let i = 0; i < this.days.length; i++) {
                let n = 0, dn = 0, c = 0;
                for (let j = Math.max(0, i - w + 1); j <= i; j++) { n += Number(this.days[j][spec[0]] || 0); if (spec[1]) dn += Number(this.days[j][spec[1]] || 0); c++; }
                out.push(spec[1] ? (dn > 0 ? n / dn * spec[2] : null) : n / c);
            }
            return out;
        },
        draw() {
            const def = this.defs[this.key], box = this.$refs.plot;
            if (! box || ! box.clientWidth) return;
            const W = box.clientWidth, H = W < 520 ? 210 : 270, pl = 46, pr = 10, pt = 12, pb = 24;
            const A = this.series(def.a), B = def.b ? this.series(def.b) : null;
            const refs = (def.ref || []).map((k) => cfg.limits[k]).filter((v) => v);
            const vals = [...A, ...(B || [])].filter((v) => v !== null);
            let max = Math.max(0.0001, ...vals);
            refs.forEach((r) => { if (r < max * 2.5) max = Math.max(max, r); });
            max *= 1.08;
            const n = this.days.length, step = (W - pl - pr) / n;
            const x = (i) => pl + step * (i + .5), y = (v) => pt + (1 - v / max) * (H - pt - pb);
            let s = '';
            for (let g = 0; g <= 4; g++) {
                const v = max / 4 * g;
                s += `<line x1="${pl}" x2="${W - pr}" y1="${y(v).toFixed(1)}" y2="${y(v).toFixed(1)}" stroke="#eef0f3"/>`
                   + `<text x="${pl - 6}" y="${(y(v) + 4).toFixed(1)}" font-size="11" fill="#8a8d91" text-anchor="end">${this.show(v, def.fmt === 'money1' ? 'money1' : def.fmt).replace(/\.00×/, '×')}</text>`;
            }
            const ticks = Math.min(n, W < 520 ? 4 : 7);
            for (let t = 0; t < ticks; t++) {
                const i = Math.round(t * (n - 1) / Math.max(1, ticks - 1));
                s += `<text x="${x(i).toFixed(1)}" y="${H - 6}" font-size="11" fill="#8a8d91" text-anchor="${t === 0 ? 'start' : t === ticks - 1 ? 'end' : 'middle'}">${this.day(this.days[i].date)}</text>`;
            }
            if (def.kind === 'bar') {
                const bw = Math.max(1, step * .68);
                A.forEach((v, i) => {
                    if (v > 0) s += `<rect x="${(x(i) - bw / 2).toFixed(1)}" y="${y(v).toFixed(1)}" width="${bw.toFixed(1)}" height="${(y(0) - y(v)).toFixed(1)}" rx="2" fill="${B ? '#bcd4ff' : '#7db0ff'}"/>`;
                    if (B && B[i] > 0) s += `<rect x="${(x(i) - bw / 2).toFixed(1)}" y="${y(B[i]).toFixed(1)}" width="${bw.toFixed(1)}" height="${(y(0) - y(B[i])).toFixed(1)}" rx="2" fill="#0b3d91"/>`;
                });
            } else {
                // The gap between the two versions, wherever both exist.
                if (B) {
                    let run = [];
                    const flush = () => { if (run.length > 1) s += `<polygon fill="#0866ff" opacity=".12" points="${run.map((i) => x(i).toFixed(1) + ',' + y(A[i]).toFixed(1)).join(' ')} ${run.slice().reverse().map((i) => x(i).toFixed(1) + ',' + y(B[i]).toFixed(1)).join(' ')}"/>`; run = []; };
                    A.forEach((v, i) => { if (v !== null && B[i] !== null) run.push(i); else flush(); });
                    flush();
                }
                const line = (S, color, width) => {
                    let d = '', pen = false;
                    S.forEach((v, i) => { if (v === null) { pen = false; return; } d += (pen ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); pen = true; });
                    let out = `<path d="${d}" fill="none" stroke="${color}" stroke-width="${width}" stroke-linejoin="round" stroke-linecap="round"/>`;
                    // A lone day between two gaps would otherwise draw nothing.
                    S.forEach((v, i) => { if (v !== null && (S[i - 1] === null || S[i - 1] === undefined) && (S[i + 1] === null || S[i + 1] === undefined)) out += `<circle cx="${x(i).toFixed(1)}" cy="${y(v).toFixed(1)}" r="2.5" fill="${color}"/>`; });
                    return out;
                };
                s += line(A, '#7db0ff', 2.25);
                if (B) s += line(B, '#0b3d91', 2.25);
            }
            refs.slice(0, 1).forEach((r) => { if (r <= max) s += `<line x1="${pl}" x2="${W - pr}" y1="${y(r).toFixed(1)}" y2="${y(r).toFixed(1)}" stroke="#e41e3f" stroke-dasharray="5 4"/>`; });
            s += `<line data-guide x1="0" x2="0" y1="${pt}" y2="${H - pb}" stroke="#1c1e21" stroke-width="1" opacity="0"/>`;
            this.$refs.svg.innerHTML = `<svg viewBox="0 0 ${W} ${H}" height="${H}" xmlns="http://www.w3.org/2000/svg">${s}</svg>`;
            this.geo = { W, pl, pr, step, A, B, def };
            this.title = def.label; this.dualNow = !! B; this.refNow = refs.length > 0;
        },
        day(iso) { return new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }); },
        hover(e) {
            const g = this.geo; if (! g) return;
            const rect = this.$refs.plot.getBoundingClientRect();
            const i = Math.max(0, Math.min(this.days.length - 1, Math.floor((e.clientX - rect.left - g.pl) / g.step)));
            const d = this.days[i], cx = g.pl + g.step * (i + .5);
            const guide = this.$refs.svg.querySelector('[data-guide]');
            if (guide) { guide.setAttribute('x1', cx); guide.setAttribute('x2', cx); guide.setAttribute('opacity', '.25'); }
            const rows = [{ label: g.B ? 'Meta' : g.def.label, color: '#7db0ff', value: this.show(g.A[i], g.def.fmt) }];
            if (g.B) rows.push({ label: 'After cancellations', color: '#6f9bff', value: this.show(g.B[i], g.def.fmt) });
            const settled = d.orders > 0 ? d.orders + ' orders here that day' + (d.refused ? ', ' + d.refused + ' cancelled so far' : ', none cancelled so far') : 'no orders here that day';
            this.tip = {
                date: new Date(d.date + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + (this.smooth > 1 ? ' · 7 days to here' : ''),
                rows,
                note: cfg.cur + Math.round(d.spend).toLocaleString() + ' spent · ' + d.purchases + ' purchases · ' + settled,
                left: Math.max(4, Math.min(g.W - 190, cx + (cx > g.W / 2 ? -196 : 12))),
            };
        },
    });
</script>
@endif
@endsection
