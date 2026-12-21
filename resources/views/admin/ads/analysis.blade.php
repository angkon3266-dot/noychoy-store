@extends('layouts.admin')
@section('title', 'Ads analysis')
@section('heading', 'Ads')

@section('content')
@php
    $q = request()->only('period', 'from', 'to');
    $cur = config('store.currency_symbol');
    $th = $a['thresholds'] ?? ['basis' => 'none', 'good' => null, 'limit' => null];
    $show = fn (string $f) => match ($f) {
        'money' => fn ($v) => money($v),
        'money1' => fn ($v) => $cur.number_format((float) $v, 1),
        'pct' => fn ($v) => number_format((float) $v, 2).'%',
        'x' => fn ($v) => number_format((float) $v, 2).'×',
        default => fn ($v) => number_format((float) $v),
    };
    $fmt = fn ($v, string $f) => $v === null ? '—' : $show($f)($v);
    $toneCls = ['good' => 'text-green-700', 'bad' => 'text-red-700', 'flat' => 'text-ink-700/60'];
    $verdictCls = [
        'Scale' => 'bg-green-50 text-green-700', 'Keep' => 'bg-ink-100 text-ink-700/70', 'Watch' => 'bg-amber-50 text-amber-800',
        'Pause' => 'bg-red-50 text-red-700', 'Too early' => 'bg-ink-100 text-ink-700/60',
    ];
    // A cost per purchase as a heat-map colour, against the thresholds.
    $heat = function (?array $c) use ($th) {
        if (! $c || $c['spend'] <= 0) return '#f7f8fa';
        if ($c['cost_per_purchase'] === null) return '#fde2e2';
        if ($th['limit'] === null) return '#eef2f7';
        return $c['cost_per_purchase'] <= $th['good'] ? '#d3f0dc' : ($c['cost_per_purchase'] <= $th['limit'] ? '#fff1c7' : '#fbd3d3');
    };
    $readAt = isset($a['read_at']) ? \Illuminate\Support\Carbon::parse($a['read_at']) : null;
@endphp

<style>
    .an-bar { display: block; height: .3125rem; border-radius: 9999px; background: #f0f2f5; overflow: hidden; }
    .an-fill { display: block; height: 100%; border-radius: 9999px; background: var(--app-accent, #0866ff); }
    .an-funnel { height: 1.5rem; border-radius: .375rem; background: #dbe7ff; }
    .an-funnel.is-ours { background: #c9ecd4; }
    .an-heat td { border: 2px solid #fff; border-radius: .5rem; }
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
    @media (prefers-reduced-motion: reduce) { .ads-switch, .ads-switch span { transition: none; } }
</style>

@include('admin.ads._tabs')

{{-- Period and refresh. --}}
<div class="mb-3 flex items-start gap-2">
    <div class="min-w-0 flex-1 flex gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:flex-wrap sm:gap-2 sm:overflow-visible">
        @foreach(['7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'all' => 'All time'] as $key => $label)
            <a href="{{ route('admin.ads.analysis', ['period' => $key]) }}" @if($range->key === $key) aria-current="page" @endif
               class="shrink-0 whitespace-nowrap rounded-lg px-2.5 sm:px-3 py-1.5 text-xs font-medium border transition
                      {{ $range->key === $key ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700/70 border-ink-100 hover:border-ink-300' }}">{{ $label }}</a>
        @endforeach
    </div>
    <a href="{{ route('admin.ads.analysis', $q + ['refresh' => 1]) }}" class="btn-outline shrink-0 py-1.5 px-2.5 text-xs" title="Read Meta again now">Refresh</a>
</div>

@if(! $a['account_id'])
    <div class="card p-4 sm:p-6 text-sm text-ink-700/80">
        <h2 class="font-semibold text-base text-ink-900">No ad account yet</h2>
        <p class="mt-1">The analysis reads the ad account whose ads bring orders here. It appears once Meta is connected and the hourly ad-spend sync has found the account.</p>
    </div>
@else

<p class="mb-3 text-xs text-ink-700/60">
    {{ $range->label }} · money includes {{ rtrim(rtrim(number_format(\App\Support\AdVat::rate(), 2), '0'), '.') }}% VAT
    @if($readAt)· read from Meta {{ $readAt->diffForHumans() }}@endif
    @if($th['basis'] === 'breakeven')· a sale is good under {{ money($th['good']) }}, loses money over {{ money($th['limit']) }}
    @elseif($th['basis'] === 'average')· no break-even yet, so “good” is 20% under the account's average and “too dear” 30% over
    @endif
</p>

@if($a['errors'])
    <div class="mb-4 rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-4 py-2.5 text-sm">
        Meta didn't return {{ count($a['errors']) }} {{ \Illuminate\Support\Str::plural('part', count($a['errors'])) }} of this page ({{ implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($a['errors']))) }}): {{ \Illuminate\Support\Str::limit(reset($a['errors']), 160) }}
        The other sections are complete. Refresh to try again.
    </div>
@endif

{{-- 1. Findings. --}}
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="an-find">
    <h2 id="an-find" class="font-semibold text-sm sm:text-base">What the numbers say</h2>
    <p class="text-[11px] text-ink-700/50">Worked out from the sections below. Groups with fewer than 3 purchases are left out of comparisons.</p>
    @forelse($a['findings'] as $f)
        <div class="mt-2 flex gap-2 text-sm">
            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $f['tone'] === 'good' ? 'bg-green-600' : ($f['tone'] === 'bad' ? 'bg-red-500' : 'bg-ink-300') }}" aria-hidden="true"></span>
            <p class="text-ink-800">{{ $f['text'] }}</p>
        </div>
    @empty
        <p class="mt-2 text-sm text-ink-700/60">Not enough happened in this period to say anything with confidence. Try a longer period.</p>
    @endforelse
</section>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    {{-- 2. Against the previous period. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-cmp">
        <h2 id="an-cmp" class="font-semibold text-sm sm:text-base">Against the period before</h2>
        <p class="text-[11px] text-ink-700/50">{{ $range->isAllTime() ? 'All time has nothing before it — pick a shorter period.' : 'Same length, just before this one. Green is better, red worse.' }}</p>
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
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Meta's totals didn't come back just now.</p>
        @endif
    </section>

    {{-- 3. Funnel. --}}
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-fun">
        <h2 id="an-fun" class="font-semibold text-sm sm:text-base">From a view to a delivered parcel</h2>
        <p class="text-[11px] text-ink-700/50">Each % is of the step above. Red: under a healthy range for a small shop; green: at the top of it.</p>
        @if($a['funnel'])
            <ol class="mt-3 space-y-2">
                @foreach($a['funnel'] as $i => $s)
                    <li title="{{ $s['note'] }}">
                        <div class="flex items-baseline justify-between gap-2 text-xs">
                            <span class="font-medium text-ink-800">{{ $s['label'] }}</span>
                            <span class="tabular-nums text-ink-700/70">
                                <b class="font-semibold text-ink-900">{{ number_format($s['count']) }}</b>
                                @if($s['rate'] !== null)<span class="{{ $toneCls[$s['tone']] }}"> · {{ $s['rate'] }}%</span>@endif
                                @if($s['cost'] !== null)<span class="text-ink-700/50"> · {{ $s['cost'] < 10 ? $cur.number_format($s['cost'], 1) : money($s['cost']) }} each</span>@endif
                            </span>
                        </div>
                        <div class="mt-0.5 an-funnel {{ $i >= 6 ? 'is-ours' : '' }}" style="width: {{ $s['width'] }}%"></div>
                        @if($s['tone'] === 'bad')<p class="mt-0.5 text-[11px] text-red-700">{{ $s['note'] }}</p>@endif
                    </li>
                @endforeach
            </ol>
            <p class="mt-2 text-[11px] text-ink-700/40">Bars are on a log scale so the small steps stay visible. Blue is Meta's count, green this shop's orders.</p>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Meta's totals didn't come back just now.</p>
        @endif
    </section>
</div>

{{-- 4. Day by day. --}}
@if($a['daily'])
    @php
        $d = $a['daily'];
        $dates = array_column($d, 'date');
        $col = fn ($k) => array_map(fn ($x) => $x[$k], $d);
    @endphp
    <section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="an-days">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="an-days" class="font-semibold text-sm sm:text-base">Day by day</h2>
            <p class="text-[11px] text-ink-700/50">{{ \Illuminate\Support\Carbon::parse($dates[0])->format('j M') }} – {{ \Illuminate\Support\Carbon::parse(end($dates))->format('j M') }}{{ $range->isAllTime() ? ' (the last 90 days)' : '' }} · the big number is the latest day · dashed line is the average</p>
        </div>
        <div class="mt-3 grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
            @include('admin.ads._spark', ['title' => 'Spent', 'values' => $col('spend'), 'dates' => $dates, 'kind' => 'bar', 'show' => $show('money')])
            @include('admin.ads._spark', ['title' => 'Orders here from ads', 'values' => $col('orders'), 'dates' => $dates, 'kind' => 'bar', 'show' => $show('int'), 'color' => '#8fd3a6'])
            @include('admin.ads._spark', ['title' => 'Purchases (Meta)', 'values' => $col('purchases'), 'dates' => $dates, 'kind' => 'bar', 'show' => $show('int')])
            @include('admin.ads._spark', ['title' => 'Cost per purchase (Meta)', 'values' => $col('cost_per_purchase'), 'dates' => $dates, 'kind' => 'line', 'show' => $show('money')])
            @include('admin.ads._spark', ['title' => 'Cost per 1,000 views', 'values' => $col('cpm'), 'dates' => $dates, 'kind' => 'line', 'show' => $show('money')])
            @include('admin.ads._spark', ['title' => 'Click-through rate', 'values' => $col('ctr'), 'dates' => $dates, 'kind' => 'line', 'show' => $show('pct')])
            @include('admin.ads._spark', ['title' => 'Cost per click', 'values' => $col('cpc'), 'dates' => $dates, 'kind' => 'line', 'show' => $show('money1')])
            @include('admin.ads._spark', ['title' => 'Return (Meta)', 'values' => $col('roas'), 'dates' => $dates, 'kind' => 'line', 'show' => $show('x')])
        </div>

        @if($a['weekdays'] && count($a['weekdays']) >= 3)
            @php $bestDay = collect($a['weekdays'])->filter(fn ($w) => $w['purchases'] >= 2)->min('cost_per_purchase'); @endphp
            <h3 class="mt-4 text-xs font-semibold text-ink-800">By day of the week</h3>
            <div class="mt-1 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">Day</th><th class="py-1.5 px-2 font-medium text-right">Days</th><th class="py-1.5 px-2 font-medium text-right">Spent</th><th class="py-1.5 px-2 font-medium text-right">CTR</th><th class="py-1.5 px-2 font-medium text-right">Bought (Meta)</th><th class="py-1.5 px-2 font-medium text-right">Per sale</th><th class="py-1.5 px-2 font-medium text-right">Orders here</th><th class="py-1.5 pl-2 font-medium text-right">Per order</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach($a['weekdays'] as $w)
                            <tr>
                                <td class="py-1.5 pr-2">{{ $w['label'] }}</td>
                                <td class="py-1.5 px-2 text-right text-ink-700/50">{{ $w['days'] }}</td>
                                <td class="py-1.5 px-2 text-right">{{ money($w['spend']) }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $w['ctr'] !== null ? $w['ctr'].'%' : '—' }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $w['purchases'] }}</td>
                                <td class="py-1.5 px-2 text-right {{ $bestDay !== null && $w['cost_per_purchase'] === $bestDay ? 'font-semibold text-green-700' : '' }}">{{ $fmt($w['cost_per_purchase'], 'money') }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $w['orders'] }}</td>
                                <td class="py-1.5 pl-2 text-right">{{ $fmt($w['cost_per_order'], 'money') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endif

{{-- 5. Who: age × gender. --}}
<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-heat">
        <h2 id="an-heat" class="font-semibold text-sm sm:text-base">Who buys: age × gender</h2>
        <p class="text-[11px] text-ink-700/50">Cost per purchase in each group (Meta's count). Green: good · yellow: fine · red: too dear or no sale. Small grey: share of the money.</p>
        @if($a['matrix'])
            @php $m = $a['matrix']; @endphp
            <div class="mt-2 overflow-x-auto">
                <table class="an-heat w-full text-xs tabular-nums text-center">
                    <thead><tr class="text-ink-700/50"><th class="py-1 font-medium text-left">Age</th>@foreach($m['genders'] as $gl)<th class="py-1 font-medium">{{ $gl }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($m['ages'] as $age)
                            <tr>
                                <th class="py-1 pr-2 text-left font-medium text-ink-700/70">{{ $age }}</th>
                                @foreach($m['genders'] as $g => $gl)
                                    @php $c = $m['cells'][$g][$age] ?? null; @endphp
                                    <td class="px-1.5 py-1.5" style="background: {{ $heat($c) }}"
                                        @if($c) title="{{ $gl }} {{ $age }}: {{ money($c['spend']) }} spent ({{ $c['spend_share'] }}%), {{ $c['purchases'] }} purchases ({{ $c['purchase_share'] ?? 0 }}%), CTR {{ $c['ctr'] ?? '—' }}%, return {{ $c['roas'] !== null ? number_format($c['roas'], 2).'×' : '—' }}" @endif>
                                        @if($c && $c['spend'] > 0)
                                            <div class="font-semibold text-ink-900">{{ $c['cost_per_purchase'] !== null ? money($c['cost_per_purchase']) : 'no sale' }}</div>
                                            <div class="text-[10px] text-ink-700/60">{{ $c['purchases'] }} sold · {{ $c['spend_share'] }}%</div>
                                        @else
                                            <span class="text-ink-700/30">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-[11px] text-ink-700/50">To steer money between these groups: a value rule on the ad set (raise bids on the green, lower on the red), or a minimum age under Audience controls.</p>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Meta didn't return the age and gender split just now.</p>
        @endif
    </section>

    <div class="grid gap-4 sm:gap-6 min-w-0">
        @include('admin.ads._breakdown', ['title' => 'By gender', 'col' => 'Gender', 'rows' => $a['breakdowns']['gender']])
        @include('admin.ads._breakdown', ['title' => 'By age', 'col' => 'Age', 'rows' => $a['breakdowns']['age']])
    </div>
</div>

{{-- 6. Where and when. --}}
<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    @include('admin.ads._breakdown', ['title' => 'Where the ads showed', 'col' => 'Placement', 'rows' => $a['breakdowns']['placement'], 'sub' => 'Facebook / Instagram, feed / Reels / Stories…'])
    @include('admin.ads._breakdown', ['title' => 'Where buyers live', 'col' => 'Region', 'rows' => $a['breakdowns']['region'], 'sub' => 'By Meta\'s division. Your own orders by district are further down.'])
    @include('admin.ads._breakdown', ['title' => 'Phone or computer', 'col' => 'Device', 'rows' => $a['breakdowns']['device']])

    {{-- Hour of day, as Meta delivers. --}}
    @php $hrs = $a['breakdowns']['hour']; @endphp
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-hour">
        <h2 id="an-hour" class="font-semibold text-sm sm:text-base">Hour of the day</h2>
        <p class="text-[11px] text-ink-700/50">Bars: money spent in each hour (viewer's time). Dots: purchases Meta counted.</p>
        @if($hrs)
            @php
                $byH = collect($hrs)->keyBy('key');
                $maxSp = max(1, collect($hrs)->max('spend'));
                $maxPu = max(1, collect($hrs)->max('purchases'));
            @endphp
            <svg viewBox="0 0 480 130" class="mt-3 w-full h-auto" role="img" aria-label="Spend and purchases by hour">
                @for($h = 0; $h < 24; $h++)
                    @php $r = $byH[(string) $h] ?? null; $bh = $r ? $r['spend'] / $maxSp * 100 : 0; @endphp
                    <rect x="{{ $h * 20 + 3 }}" y="{{ round(108 - $bh, 1) }}" width="14" height="{{ round($bh, 1) }}" rx="2" fill="#bcd4ff"><title>{{ \Illuminate\Support\Carbon::createFromTime($h)->format('g a') }}: {{ $r ? money($r['spend']).' spent, '.$r['purchases'].' purchases'.($r['cost_per_purchase'] ? ', '.money($r['cost_per_purchase']).' each' : '') : 'nothing' }}</title></rect>
                    @if($r && $r['purchases'] > 0)<circle cx="{{ $h * 20 + 10 }}" cy="{{ round(108 - $r['purchases'] / $maxPu * 100, 1) }}" r="3.5" fill="var(--app-accent, #0866ff)"/>@endif
                @endfor
                @foreach([0 => '12a', 6 => '6a', 12 => '12p', 18 => '6p', 23 => '11p'] as $h => $l)<text x="{{ $h * 20 + 10 }}" y="125" font-size="11" fill="#8a8d91" text-anchor="middle">{{ $l }}</text>@endforeach
            </svg>
            @php $cheap = collect($hrs)->filter(fn ($x) => $x['purchases'] >= 2)->sortBy('cost_per_purchase')->take(3); @endphp
            @if($cheap->isNotEmpty())<p class="mt-1 text-xs text-ink-700/70">Cheapest hours to sell: {{ $cheap->map(fn ($x) => $x['label'].' ('.money($x['cost_per_purchase']).')')->implode(', ') }}.</p>@endif
        @else
            <p class="mt-3 text-sm text-ink-700/60">{{ $hrs === null ? 'Meta didn\'t return the hourly split just now.' : 'Nothing spent in this period.' }}</p>
        @endif
    </section>
</div>

{{-- 7. Every ad. --}}
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="an-ads"
         x-data="{ only: 'all', sort(e) {
             const th = e.currentTarget, key = th.dataset.key, tb = this.$refs.rows;
             const dir = th.dataset.dir === 'desc' ? 'asc' : 'desc';
             th.closest('tr').querySelectorAll('[data-key]').forEach(x => x.removeAttribute('data-dir'));
             th.dataset.dir = dir;
             const val = r => { const v = r.dataset[key]; return v === '' || v === undefined ? null : (isNaN(v) ? v : Number(v)); };
             [...tb.children].sort((x, y) => { const a = val(x), b = val(y); if (a === null) return 1; if (b === null) return -1; return (a < b ? -1 : a > b ? 1 : 0) * (dir === 'asc' ? 1 : -1); }).forEach(r => tb.appendChild(r));
         } }">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="an-ads" class="font-semibold text-sm sm:text-base">Every ad, side by side</h2>
        <div class="flex gap-1 text-xs">
            @foreach(['all' => 'All', 'running' => 'Running', 'video' => 'Videos'] as $k => $l)
                <button type="button" @click="only = '{{ $k }}'" class="rounded-lg border px-2.5 py-1 font-medium transition" :class="only === '{{ $k }}' ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700/70 border-ink-100 hover:border-ink-300'">{{ $l }}</button>
            @endforeach
        </div>
    </div>
    <p class="text-[11px] text-ink-700/50">Tap a column to sort. <b class="font-medium">Hook</b>: of the people shown a video, how many watched 3 seconds (25–30% is strong). <b class="font-medium">Hold</b>: of those, how many stayed to 15 seconds. Rankings compare the ad with others chasing the same people (Meta needs about 500 views to rank). The switch pauses or starts the ad on Meta.</p>
    @if($a['ads'] === null)
        <p class="mt-3 text-sm text-ink-700/60">Meta didn't return the ads just now.</p>
    @elseif($a['ads'] === [])
        <p class="mt-3 text-sm text-ink-700/60">No ad spent in this period.</p>
    @else
        @php $cols = [
            'spend' => 'Spent', 'cpm' => 'CPM', 'ctr' => 'CTR', 'cpc' => 'Per click', 'hook' => 'Hook', 'hold' => 'Hold',
            'atc' => 'Cart rate', 'purchases' => 'Bought', 'cpp' => 'Per sale', 'roas' => 'Return', 'orders' => 'Orders here',
            'cpo' => 'Per order', 'real' => 'Real return', 'freq' => 'Seen',
        ]; @endphp
        {{-- relative: the screen-reader-only header is absolutely placed and
             would otherwise widen the whole page. --}}
        <div class="relative mt-2 overflow-x-auto">
            <table class="w-full text-xs tabular-nums">
                <thead><tr class="text-left text-ink-700/50">
                    <th class="an-sticky py-1.5 pr-2 font-medium an-sort" data-key="name" @click="sort($event)">Ad</th>
                    <th class="py-1.5 px-2 font-medium an-sort" data-key="verdict" @click="sort($event)">Verdict</th>
                    @foreach($cols as $k => $l)<th class="py-1.5 px-2 font-medium text-right an-sort" data-key="{{ $k }}" @click="sort($event)" @if($k === 'spend') data-dir="desc" @endif>{{ $l }}</th>@endforeach
                    <th class="py-1.5 px-2 font-medium" title="Quality · engagement · conversion ranking">Meta ranks</th>
                    <th class="py-1.5 pl-2 font-medium"><span class="sr-only">On/off</span></th>
                </tr></thead>
                <tbody x-ref="rows" class="divide-y divide-ink-100">
                    @foreach($a['ads'] as $ad)
                        @php [$verdict, $why] = $ad['verdict']; @endphp
                        <tr data-name="{{ mb_strtolower($ad['name']) }}" data-verdict="{{ array_search($verdict, ['Scale', 'Keep', 'Watch', 'Too early', 'Pause']) }}"
                            data-spend="{{ $ad['spend'] }}" data-cpm="{{ $ad['cpm'] }}" data-ctr="{{ $ad['ctr'] }}" data-cpc="{{ $ad['cpc'] }}" data-hook="{{ $ad['hook_rate'] }}" data-hold="{{ $ad['hold_rate'] }}"
                            data-atc="{{ $ad['atc_rate'] }}" data-purchases="{{ $ad['purchases'] }}" data-cpp="{{ $ad['cost_per_purchase'] }}" data-roas="{{ $ad['roas'] }}"
                            data-orders="{{ $ad['orders'] }}" data-cpo="{{ $ad['cost_per_order'] }}" data-real="{{ $ad['real_roas'] }}" data-freq="{{ $ad['frequency'] }}"
                            x-show="only === 'all' || (only === 'running' && {{ $ad['running'] ? 'true' : 'false' }}) || (only === 'video' && {{ $ad['is_video'] ? 'true' : 'false' }})">
                            <td class="an-sticky py-1.5 pr-2" style="min-width: 12rem; max-width: 18rem">
                                <div class="flex items-start gap-2">
                                    @if($ad['thumb'])<img src="{{ $ad['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-9 w-9 shrink-0 rounded-md object-cover bg-ink-100">@endif
                                    <div class="min-w-0">
                                        <p class="font-medium text-ink-900 break-words">{{ $ad['name'] }}</p>
                                        <p class="text-[10px] text-ink-700/50 truncate" title="{{ $ad['campaign'] }} › {{ $ad['adset'] }}">{{ $ad['adset'] }}</p>
                                        @include('admin.ads._status', ['s' => $ad['effective_status']])
                                    </div>
                                </div>
                            </td>
                            <td class="py-1.5 px-2"><span class="inline-block rounded-full px-1.5 py-0.5 text-[10px] font-semibold whitespace-nowrap {{ $verdictCls[$verdict] }}" title="{{ $why }}">{{ $verdict }}</span><p class="mt-0.5 text-[10px] text-ink-700/50" style="min-width: 7rem">{{ $why }}</p></td>
                            <td class="py-1.5 px-2 text-right font-medium text-ink-900">{{ money($ad['spend']) }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cpm'], 'money') }}</td>
                            <td class="py-1.5 px-2 text-right {{ $ad['ctr'] !== null && $ad['ctr'] < 0.8 && $ad['impressions'] >= 3000 ? 'text-red-700' : '' }}">{{ $ad['ctr'] !== null ? $ad['ctr'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cpc'], 'money1') }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $ad['hook_rate'] !== null ? $ad['hook_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $ad['hold_rate'] !== null ? $ad['hold_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right" title="{{ $ad['add_to_cart'] }} added to cart from {{ $ad['landing_views'] ?: $ad['clicks'] }} visits">{{ $ad['atc_rate'] !== null ? $ad['atc_rate'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $ad['purchases'] }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cost_per_purchase'], 'money') }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['roas'], 'x') }}</td>
                            <td class="py-1.5 px-2 text-right font-medium text-ink-900">{{ $ad['orders'] }}@if($ad['refused'])<span class="text-[10px] text-red-700"> ({{ $ad['refused'] }} refused)</span>@endif</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['cost_per_order'], 'money') }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $fmt($ad['real_roas'], 'x') }}</td>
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
        @if($c = $a['concentration'])
            <p class="mt-2 text-[11px] text-ink-700/60">{{ $c['ads'] }} ads spent money. The top one took {{ $c['top1']['spend_share'] }}% of it{{ $c['top1']['purchase_share'] !== null ? ' for '.$c['top1']['purchase_share'].'% of the purchases' : '' }}; the top three {{ $c['top3_spend_share'] }}%{{ $c['top3_purchase_share'] !== null ? ' for '.$c['top3_purchase_share'].'%' : '' }}.@if($c['no_sale_spend'] > 0) {{ money($c['no_sale_spend']) }} went on ads with no sale.@endif</p>
        @endif
        <p class="mt-1 text-[11px] text-ink-700/40">Verdicts: <b class="font-medium">Scale</b> 3+ sales under {{ $th['good'] ? money($th['good']) : 'the good mark' }} · <b class="font-medium">Keep</b> under {{ $th['limit'] ? money($th['limit']) : 'the limit' }} · <b class="font-medium">Watch</b> over it, or 40%+ refused · <b class="font-medium">Pause</b> 25% over with twice the limit spent, or {{ $th['limit'] ? money(max($th['limit'] * 1.5, 800)) : '৳800' }}+ with no sale · real orders first, Meta's purchases when an ad has none here.</p>
    @endif
</section>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    {{-- 8. Fatigue. --}}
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
                            <span class="text-sm font-medium text-ink-900 break-words">{{ $f['name'] }}</span>
                        </div>
                        @if($f['signs'])<p class="mt-0.5 text-xs text-ink-700/80">{{ ucfirst(implode(' · ', $f['signs'])) }}</p>@endif
                        <p class="mt-0.5 flex flex-wrap gap-x-3 text-[11px] text-ink-700/60 tabular-nums">
                            <span>CTR {{ $f['before']['ctr'] ?? '—' }}% → <b class="font-semibold {{ ($f['ctr_change'] ?? 0) <= -20 ? 'text-red-700' : 'text-ink-800' }}">{{ $f['now']['ctr'] ?? '—' }}%</b></span>
                            <span>CPM {{ $fmt($f['before']['cpm'], 'money') }} → <b class="font-semibold text-ink-800">{{ $fmt($f['now']['cpm'], 'money') }}</b></span>
                            <span>seen {{ $f['before']['frequency'] !== null ? number_format($f['before']['frequency'], 1) : '—' }}× → <b class="font-semibold text-ink-800">{{ $f['now']['frequency'] !== null ? number_format($f['now']['frequency'], 1) : '—' }}×</b></span>
                            <span>per sale {{ $fmt($f['before']['cost_per_purchase'], 'money') }} → <b class="font-semibold text-ink-800">{{ $fmt($f['now']['cost_per_purchase'], 'money') }}</b></span>
                            <span>{{ money($f['now']['spend']) }} this week</span>
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- 9. Ad sets. --}}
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
                                    <span class="text-sm font-medium text-ink-900 break-words">{{ $s['name'] }}</span>
                                    @include('admin.ads._status', ['s' => $s['effective_status']])
                                    @if($s['learning'])<span class="rounded-full px-1.5 py-0.5 text-[10px] font-medium {{ $s['learning'] === 'Learning limited' ? 'bg-red-50 text-red-700' : ($s['learning'] === 'Learning' ? 'bg-amber-50 text-amber-800' : 'bg-green-50 text-green-700') }}">{{ $s['learning'] }}</span>@endif
                                    @include('admin.ads._budget', ['node' => $s, 'type' => 'adset'])
                                </div>
                                <p class="mt-0.5 text-[11px] text-ink-700/60">{{ $s['audience'] }}@if($s['goal']) · goal: {{ strtolower($s['goal']) }}@endif @if($s['bid'])· {{ $s['bid'] }}@endif</p>
                                <p class="mt-0.5 flex flex-wrap gap-x-3 text-[11px] text-ink-700/70 tabular-nums">
                                    <span><b class="font-semibold text-ink-800">{{ money($s['spend']) }}</b> spent{{ $s['spend_share'] !== null ? ' ('.$s['spend_share'].'%)' : '' }}</span>
                                    <span><b class="font-semibold text-ink-800">{{ $s['purchases'] }}</b> bought</span>
                                    @if($s['cost_per_purchase'])<span>{{ money($s['cost_per_purchase']) }}/sale</span>@endif
                                    @if($s['roas'])<span>{{ number_format($s['roas'], 2) }}× return</span>@endif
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

{{-- 10. The buyers, from this shop's own orders. --}}
@php $b = $a['buyers']; @endphp
<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-prod">
        <h2 id="an-prod" class="font-semibold text-sm sm:text-base">What ad buyers ordered</h2>
        <p class="text-[11px] text-ink-700/50">Orders here carrying an ad's tag: {{ $b['orders'] }}@if($b['orders'] > 0) · {{ round($b['returning'] / $b['orders'] * 100) }}% from people who had ordered before @endif</p>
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
            <p class="mt-2 text-[11px] text-ink-700/50">Put the top pieces first in carousels and on the first frame of videos.</p>
        @else
            <p class="mt-3 text-sm text-ink-700/60">No ad orders in this period.</p>
        @endif
    </section>

    <section class="card p-3 sm:p-5 min-w-0" aria-labelledby="an-dist">
        <h2 id="an-dist" class="font-semibold text-sm sm:text-base">Where ad orders ship to</h2>
        <p class="text-[11px] text-ink-700/50">By district, from this shop's orders. Refused is shown once 3+ orders there are settled.</p>
        @if($b['districts'])
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">District</th><th class="py-1.5 px-2 font-medium text-right">Orders</th><th class="py-1.5 px-2 font-medium text-right">Delivered</th><th class="py-1.5 px-2 font-medium text-right">Refused</th><th class="py-1.5 pl-2 font-medium text-right">Sales</th></tr></thead>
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
            <p class="mt-3 text-sm text-ink-700/60">No ad orders in this period.</p>
        @endif
    </section>
</div>

<p class="text-[11px] text-ink-700/40">Meta's purchases and “return” use the value Meta's pixel reported; “orders here” and “real return” use this shop's own orders and deliveries. Changes made with the switches and budgets are listed on the Manage tab.</p>
@endif
@endsection
