@extends('layouts.admin')
@section('title', 'Ads')
@section('heading', 'Ads')

@section('content')
@php
    $r = $report;
    $t = $r['totals'];
    $econ = $r['economics'];
    $acct = $r['account'];
    $q = request()->only('period', 'from', 'to');
    $signed = fn ($v) => ($v < 0 ? '−' : '').money(abs($v));
    $syncAt = isset($r['sync']['at']) ? \Illuminate\Support\Carbon::parse($r['sync']['at']) : null;
    $actNum = $r['account_id'] ? \Illuminate\Support\Str::after($r['account_id'], 'act_') : null;
    $managerUrl = $actNum ? 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act='.$actNum : 'https://adsmanager.facebook.com/';
    $running = collect($r['campaigns'])->sum('running_ads');
    $sev = [
        'high' => ['Fix now', 'border-l-red-500', 'text-red-700 bg-red-50'],
        'medium' => ['Worth a look', 'border-l-amber-500', 'text-amber-800 bg-amber-50'],
        'good' => ['Opportunity', 'border-l-green-600', 'text-green-700 bg-green-50'],
        'info' => ['Note', 'border-l-ink-300', 'text-ink-700/70 bg-ink-100'],
        'low' => ['Later', 'border-l-ink-300', 'text-ink-700/70 bg-ink-100'],
    ];
@endphp

<style>
    .ads-switch { position: relative; width: 2.5rem; height: 1.5rem; border-radius: 9999px; background: #cfd3da; transition: background-color 200ms; }
    .ads-switch span { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgb(0 0 0 / .25); transition: transform 220ms cubic-bezier(.2, 1.4, .3, 1); }
    .ads-switch.is-on { background: var(--app-accent, #0866ff); }
    .ads-switch.is-on span { transform: translateX(1rem); }
    .ads-switch:active span { width: 1.375rem; }
    .ads-pill { display: inline-flex; align-items: center; gap: .25rem; border-radius: 9999px; background: #f0f2f5; padding: .125rem .5rem; font-size: 11px; font-weight: 600; color: #1c1e21; font-variant-numeric: tabular-nums; }
    .ads-pill:hover { background: #e4e6eb; }
    .ads-chip { border-radius: .375rem; border: 1px solid #e4e6eb; padding: .125rem .375rem; font-size: 11px; color: #65676b; }
    .ads-chip:hover { border-color: #bcc0c4; color: #1c1e21; }
    @media (prefers-reduced-motion: reduce) { .ads-switch, .ads-switch span { transition: none; } }
</style>

@include('admin.ads._tabs')

@if($errors->any())<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 text-sm">{{ $errors->first() }}</div>@endif

@if(! $r['account_id'])
    <div class="card p-4 sm:p-6 text-sm text-ink-700/80">
        <h2 class="font-semibold text-base text-ink-900">No ad account yet</h2>
        <p class="mt-1">The Ads page reads the ad account whose ads bring orders here. It is found by the hourly ad-spend sync once Meta is connected (Marketing → Meta) and an order arrives through an ad link.</p>
    </div>
@else

@if($r['errors'])
    <div class="mb-4 rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-4 py-2.5 text-sm">
        Part of Meta's side couldn't be read just now ({{ implode(', ', array_keys($r['errors'])) }}): {{ \Illuminate\Support\Str::limit(reset($r['errors']), 160) }}
        The numbers below fall back to the hourly sync and this shop's own orders.
    </div>
@endif

{{-- Period, refresh, Ads Manager. --}}
<div class="mb-3 flex items-start gap-2">
    <div class="min-w-0 flex-1 flex gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:flex-wrap sm:gap-2 sm:overflow-visible">
        @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month'] as $key => $label)
            <a href="{{ route('admin.ads.index', ['period' => $key]) }}" @if($range->key === $key) aria-current="page" @endif
               class="shrink-0 whitespace-nowrap rounded-lg px-2.5 sm:px-3 py-1.5 text-xs font-medium border transition
                      {{ $range->key === $key ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700/70 border-ink-100 hover:border-ink-300' }}">{{ $label }}</a>
        @endforeach
    </div>
    <a href="{{ route('admin.ads.index', $q + ['refresh' => 1]) }}" class="btn-outline shrink-0 py-1.5 px-2.5 text-xs" title="Read Meta again now">Refresh</a>
    <a href="{{ $managerUrl }}" target="_blank" rel="noopener" class="btn-outline shrink-0 py-1.5 px-2.5 text-xs hidden sm:inline-flex">Ads Manager ↗</a>
</div>

{{-- The account. --}}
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
</p>

{{-- The six figures. --}}
@php
    $cpo = $t['cost_per_order'];
    $be = $econ['breakeven_cpo'];
    $cpoTone = $cpo === null || $be === null ? '' : ($cpo <= $econ['target_cpo'] ? 'text-green-700' : ($cpo <= $be ? 'text-amber-700' : 'text-red-700'));
    $tiles = [
        ['Spent', money($t['spend']), 'Meta '.money($t['meta_spend']).' + '.rtrim(rtrim(number_format($r['vat_rate'] ?? 15, 2), '0'), '.').'% VAT · '.number_format($t['impressions']).' views · CTR '.($t['ctr'] ?? '—').'%', ''],
        ['Orders from ads', $t['orders'], $t['delivered'].' delivered · '.$t['refused'].' refused · '.$t['open'].' on the way', ''],
        ['Cost per order', $cpo === null ? '—' : money($cpo), $be ? 'break-even '.money($be) : 'break-even not known yet', $cpoTone],
        ['Return', $t['roas'] === null ? '—' : number_format($t['roas'], 2).'×', 'expected revenue per ৳1', ''],
        ['Profit after ads', $signed($t['profit_after_ads']), 'delivered orders only', $t['profit_after_ads'] < 0 ? 'text-red-700' : 'text-green-700'],
        ['Meta says', $t['meta_purchases'], ($r['untagged_orders'] ?? 0) || ($r['deleted_ad_orders'] ?? 0)
            ? 'purchases · '.($r['untagged_orders'] ?? 0).' orders here had no ad tag'.(($r['deleted_ad_orders'] ?? 0) ? ', '.$r['deleted_ad_orders'].' deleted' : '')
            : 'purchases Meta counts', 'text-ink-700/70'],
    ];
@endphp
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3 mb-4 sm:mb-6">
    @foreach($tiles as [$label, $value, $sub, $tone])
        <div class="card min-w-0 p-3 sm:p-4">
            <div class="text-[11px] sm:text-xs text-ink-700/60">{{ $label }}</div>
            <div class="text-lg sm:text-xl font-semibold tabular-nums {{ $tone }}">{{ $value }}</div>
            <div class="text-[11px] text-ink-700/50 truncate" title="{{ $sub }}">{{ $sub }}</div>
        </div>
    @endforeach
</div>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    {{-- What to do now: the rules. --}}
    <section class="card p-3 sm:p-5" aria-labelledby="ads-todo">
        <div class="flex items-baseline justify-between gap-2">
            <h2 id="ads-todo" class="font-semibold text-sm sm:text-base">What to do now</h2>
            @if($be)<p class="text-[11px] text-ink-700/50" title="Profit on a delivered order ({{ money($econ['profit_per_delivered']) }}) × delivery rate ({{ $econ['delivery_rate'] ?? '—' }}%)">an order can cost up to {{ money($be) }}</p>@endif
        </div>
        @forelse($r['suggestions'] as $s)
            <div class="mt-3 rounded-lg border border-ink-100 border-l-4 {{ $sev[$s['severity']][1] }} p-3">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide {{ $sev[$s['severity']][2] }}">{{ $sev[$s['severity']][0] }}</span>
                        <p class="mt-1 text-sm font-medium text-ink-900 break-words">{{ $s['title'] }}</p>
                        <p class="mt-0.5 text-xs text-ink-700/70">{{ $s['why'] }}</p>
                    </div>
                    @if($s['action'])@include('admin.ads._action', ['a' => $s['action'], 'source' => 'suggestion'])@endif
                </div>
            </div>
        @empty
            <p class="mt-3 rounded-lg bg-ink-50 p-3 text-sm text-ink-700/70">Nothing needs changing on these numbers. Suggestions appear once an ad has spent enough to judge.</p>
        @endforelse
    </section>

    {{-- The AI read. --}}
    <section id="ai" class="card p-3 sm:p-5 scroll-mt-32" aria-labelledby="ads-ai"
             x-data="{ busy: false, ask: false }">
        <div class="flex items-baseline justify-between gap-2">
            <h2 id="ads-ai" class="font-semibold text-sm sm:text-base flex items-center gap-1.5">
                <svg class="h-4 w-4 text-[var(--app-accent,#0866ff)]" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z"/></svg>
                AI read
            </h2>
            @if($ai)<p class="text-[11px] text-ink-700/50">@if(($ai['source'] ?? null) === 'claude')<span class="mr-1 rounded-full bg-[#f5ede6] px-1.5 py-0.5 font-semibold text-[#a3542b]">From Claude</span>@endif{{ \Illuminate\Support\Carbon::parse($ai['at'])->diffForHumans() }} · {{ strtolower($ai['period'] ?? '') }}</p>@endif
        </div>

        @if(! $aiEnabled)
            <p class="mt-3 rounded-lg bg-ink-50 p-3 text-sm text-ink-700/70">The read here needs the OpenAI key the shop assistant uses (Settings → System config). Claude can still post one through the store connector.</p>
        @else
            <form method="POST" action="{{ route('admin.ads.ai', $q) }}" class="mt-3" @submit="busy = true">
                @csrf
                <div x-show="ask" x-cloak class="mb-2">
                    <label for="ads-q" class="sr-only">Your question</label>
                    <textarea id="ads-q" name="question" rows="2" maxlength="500" class="input w-full text-sm" placeholder="e.g. Which ad should get the money I'm saving? Why are orders down this week?"></textarea>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button class="btn-primary px-3 py-1.5 text-xs" :disabled="busy">
                        <span x-show="! busy">{{ $ai ? 'Read the ads again' : 'Read my ads' }}</span>
                        <span x-show="busy" x-cloak>Thinking… about 30 seconds</span>
                    </button>
                    <button type="button" class="text-xs text-[var(--app-accent,#0866ff)] hover:underline" x-show="! ask" @click="ask = true; $nextTick(() => $el.form.question.focus())">Ask a question</button>
                    <span class="text-[11px] text-ink-700/50">Sends ad names and figures to OpenAI — no customer details. Or ask Claude through the store connector: “read my ads and put your recommendations on the Ads page”.</span>
                </div>
            </form>
        @endif

            @if($ai)
                @if($ai['question'] ?? null)<p class="mt-3 text-xs text-ink-700/60">You asked: “{{ $ai['question'] }}”</p>@endif
                <p class="mt-3 text-sm text-ink-800 whitespace-pre-line">{{ $ai['summary'] }}</p>
                <ol class="mt-3 space-y-2">
                    @foreach($ai['actions'] as $a)
                        <li class="rounded-lg border border-ink-100 border-l-4 {{ $sev[$a['priority'] === 'low' ? 'low' : ($a['priority'] === 'high' ? 'high' : 'medium')][1] }} p-3">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-ink-900 break-words">{{ $a['title'] }}</p>
                                    <p class="mt-0.5 text-xs text-ink-700/70">{{ $a['why'] }}</p>
                                </div>
                                @if($a['action'])@include('admin.ads._action', ['a' => $a['action'], 'source' => ($ai['source'] ?? null) === 'claude' ? 'claude' : 'ai'])@endif
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-2 text-[11px] text-ink-700/40">AI can be wrong — every button still asks before it changes anything on Meta.</p>
            @endif
    </section>
</div>

{{-- Campaigns → ad sets → ads. --}}
<section class="card p-3 sm:p-5 mb-4 sm:mb-6" aria-labelledby="ads-camps">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="ads-camps" class="font-semibold text-sm sm:text-base">Campaigns</h2>
        <p class="text-[11px] text-ink-700/50">running, or spent / sold in this period · switches change Meta directly</p>
    </div>

    @forelse($r['campaigns'] as $c)
        <details class="mt-3 rounded-lg border border-ink-100 group" @if($c['effective_status'] === 'ACTIVE') open @endif>
            <summary class="flex cursor-pointer list-none items-start gap-2 p-3 [&::-webkit-details-marker]:hidden">
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-ink-700/40 transition group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-medium text-sm text-ink-900 break-words">{{ $c['name'] }}</span>
                        @include('admin.ads._status', ['s' => $c['effective_status']])
                        @if($c['cbo'])@include('admin.ads._budget', ['node' => $c, 'type' => 'campaign'])@endif
                    </div>
                    @include('admin.ads._metrics', ['n' => $c])
                </div>
                @include('admin.ads._toggle', ['node' => $c, 'type' => 'campaign'])
            </summary>

            <div class="border-t border-ink-100">
                @forelse($c['adsets'] as $s)
                    <div class="px-3 py-2.5 sm:pl-9 {{ ! $loop->last ? 'border-b border-ink-100' : '' }}">
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[10px] uppercase tracking-wide text-ink-700/40">Ad set</span>
                                    <span class="text-sm font-medium text-ink-800 break-words">{{ $s['name'] }}</span>
                                    @include('admin.ads._status', ['s' => $s['effective_status']])
                                    @unless($c['cbo'])@include('admin.ads._budget', ['node' => $s, 'type' => 'adset'])@endunless
                                </div>
                                @include('admin.ads._metrics', ['n' => $s])
                            </div>
                            @include('admin.ads._toggle', ['node' => $s, 'type' => 'adset'])
                        </div>

                        <ul class="mt-2 space-y-1.5">
                            @foreach($s['ads'] as $a)
                                <li class="flex items-start gap-2.5 rounded-lg bg-ink-50/60 p-2">
                                    @if($a['thumb'])
                                        <img src="{{ $a['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-10 w-10 shrink-0 rounded-md object-cover bg-ink-100">
                                    @else
                                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-md bg-ink-100 text-ink-700/40" aria-hidden="true">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5"/></svg>
                                        </span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-[13px] font-medium text-ink-800 break-words">{{ $a['name'] }}</span>
                                            @include('admin.ads._status', ['s' => $a['effective_status']])
                                            @if(($a['refused_pct'] ?? null) !== null && $a['refused_pct'] >= 40)<span class="rounded-full bg-red-50 px-1.5 py-0.5 text-[10px] font-medium text-red-700">{{ $a['refused_pct'] }}% refused</span>@endif
                                        </div>
                                        @include('admin.ads._metrics', ['n' => $a])
                                    </div>
                                    @include('admin.ads._toggle', ['node' => $a, 'type' => 'ad'])
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="p-3 text-xs text-ink-700/60">No ad sets listed.</p>
                @endforelse
            </div>
        </details>
    @empty
        <p class="mt-3 rounded-lg bg-ink-50 p-3 text-sm text-ink-700/70">No campaign ran or sold in this period.</p>
    @endforelse

    @if($r['quiet'])
        <details class="mt-3">
            <summary class="cursor-pointer text-xs text-ink-700/60 hover:text-ink-900">{{ count($r['quiet']) }} paused {{ \Illuminate\Support\Str::plural('campaign', count($r['quiet'])) }} with nothing in this period</summary>
            <ul class="mt-2 divide-y divide-ink-100 rounded-lg border border-ink-100">
                @foreach($r['quiet'] as $c)
                    <li class="flex items-center gap-2 p-2.5">
                        <span class="min-w-0 flex-1 text-sm text-ink-800 break-words">{{ $c['name'] }}</span>
                        @if($c['cbo'])@include('admin.ads._budget', ['node' => $c, 'type' => 'campaign'])@endif
                        @include('admin.ads._toggle', ['node' => $c, 'type' => 'campaign'])
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if($r['older'])
        <details class="mt-3">
            <summary class="cursor-pointer text-xs text-ink-700/60 hover:text-ink-900">{{ count($r['older']) }} older {{ \Illuminate\Support\Str::plural('ad', count($r['older'])) }} (archived or deleted on Meta) that spent or sold in this period</summary>
            <ul class="mt-2 space-y-1.5">
                @foreach($r['older'] as $a)
                    <li class="rounded-lg bg-ink-50/60 p-2">
                        <span class="text-[13px] font-medium text-ink-800 break-words">{{ $a['name'] }}</span>
                        @if($a['campaign_name'])<span class="text-[11px] text-ink-700/50"> · {{ $a['campaign_name'] }}</span>@endif
                        @include('admin.ads._metrics', ['n' => $a])
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</section>

<div class="grid gap-4 sm:gap-6 lg:grid-cols-3 mb-4 sm:mb-6">
    {{-- Day by day. --}}
    @php
        $trend = $r['trend'];
        $maxS = max(1, collect($trend)->max('spend'));
        $maxO = max(1, collect($trend)->max('orders'));
        $n = max(1, count($trend));
        $w = 600; $h = 150; $bw = $w / $n;
    @endphp
    <section class="card p-3 sm:p-5 lg:col-span-2" aria-labelledby="ads-trend">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="ads-trend" class="font-semibold text-sm sm:text-base">Spend and orders, day by day</h2>
            <p class="flex items-center gap-3 text-[11px] text-ink-700/60">
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-[#bcd4ff]"></span>spend</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-[var(--app-accent,#0866ff)]"></span>ad orders</span>
            </p>
        </div>
        @if(count($trend) > 1)
            <svg viewBox="0 0 {{ $w }} {{ $h + 22 }}" class="mt-3 w-full h-auto" role="img" aria-label="Daily ad spend and ad orders">
                @foreach($trend as $i => $d)
                    @php $bh = $d['spend'] / $maxS * ($h - 8); @endphp
                    <rect x="{{ round($i * $bw + $bw * .15, 1) }}" y="{{ round($h - $bh, 1) }}" width="{{ round(max(1, $bw * .7), 1) }}" height="{{ round(max(0, $bh), 1) }}" rx="2" fill="#bcd4ff">
                        <title>{{ \Illuminate\Support\Carbon::parse($d['date'])->format('D j M') }}: {{ money($d['spend']) }} spent, {{ $d['orders'] }} ad {{ \Illuminate\Support\Str::plural('order', $d['orders']) }}</title>
                    </rect>
                @endforeach
                <polyline fill="none" stroke="var(--app-accent, #0866ff)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"
                          points="{{ collect($trend)->map(fn ($d, $i) => round($i * $bw + $bw / 2, 1).','.round($h - $d['orders'] / $maxO * ($h - 8), 1))->implode(' ') }}"/>
                <text x="0" y="{{ $h + 18 }}" font-size="15" fill="#8a8d91">{{ \Illuminate\Support\Carbon::parse($trend[0]['date'])->format('j M') }}</text>
                <text x="{{ $w }}" y="{{ $h + 18 }}" font-size="15" fill="#8a8d91" text-anchor="end">{{ \Illuminate\Support\Carbon::parse(end($trend)['date'])->format('j M') }}</text>
            </svg>
            <p class="mt-1 text-[11px] text-ink-700/50">@if(collect($trend)->max('spend') > 0)Highest day: {{ money(collect($trend)->max('spend')) }} spent · @endif most ad orders in a day: {{ collect($trend)->max('orders') }}</p>
        @else
            <p class="mt-3 text-sm text-ink-700/60">Pick a longer period to see the days side by side.</p>
        @endif
    </section>

    {{-- Hour of day. --}}
    @php $hours = $r['hours']; $maxH = max(1, max($hours)); $best = array_keys($hours, max($hours)); @endphp
    <section class="card p-3 sm:p-5" aria-labelledby="ads-hours">
        <h2 id="ads-hours" class="font-semibold text-sm sm:text-base">When ad buyers order</h2>
        <p class="text-[11px] text-ink-700/50">last 30 days, Dhaka time</p>
        <div class="mt-3 flex h-28 items-end gap-[2px]" role="img" aria-label="Ad orders by hour of the day">
            @foreach($hours as $hr => $count)
                <div class="flex-1 rounded-t-sm {{ in_array($hr, $best, true) && $count > 0 ? 'bg-[var(--app-accent,#0866ff)]' : 'bg-[#bcd4ff]' }}"
                     style="height: {{ max(2, round($count / $maxH * 100)) }}%" title="{{ \Illuminate\Support\Carbon::createFromTime($hr)->format('g a') }}: {{ $count }} {{ \Illuminate\Support\Str::plural('order', $count) }}"></div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-[10px] text-ink-700/40"><span>12a</span><span>6a</span><span>12p</span><span>6p</span><span>11p</span></div>
        @if(max($hours) > 0)
            <p class="mt-2 text-xs text-ink-700/70">Busiest: {{ collect($best)->map(fn ($h) => \Illuminate\Support\Carbon::createFromTime($h)->format('g a'))->implode(', ') }}. Keep ads running through these hours — don't let the daily budget run out before them.</p>
        @endif
    </section>
</div>

{{-- Who and where: Meta's breakdowns. --}}
@php $bd = $r['breakdowns']; @endphp
@if($bd['audience'] || $bd['placements'])
<div class="grid gap-4 sm:gap-6 lg:grid-cols-2 mb-4 sm:mb-6">
    @foreach(['audience' => ['Who the money reached', 'Age and gender'], 'placements' => ['Where the ads showed', 'Placement']] as $key => [$title, $col])
        <section class="card p-3 sm:p-5 min-w-0" aria-label="{{ $title }}">
            <h2 class="font-semibold text-sm sm:text-base">{{ $title }}</h2>
            <p class="text-[11px] text-ink-700/50">Meta's own purchase count — orders can't be traced to an age group</p>
            @php $best = collect($bd[$key])->filter(fn ($x) => $x['cost_per_purchase'] !== null && $x['meta_purchases'] >= 2)->min('cost_per_purchase'); @endphp
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-xs tabular-nums">
                    <thead><tr class="text-left text-ink-700/50"><th class="py-1.5 pr-2 font-medium">{{ $col }}</th><th class="py-1.5 px-2 font-medium text-right">Spent</th><th class="py-1.5 px-2 font-medium text-right">CTR</th><th class="py-1.5 px-2 font-medium text-right">Bought</th><th class="py-1.5 pl-2 font-medium text-right">Per sale</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach(array_slice($bd[$key], 0, 10) as $row)
                            <tr>
                                <td class="py-1.5 pr-2 whitespace-nowrap">{{ $row['label'] }}</td>
                                <td class="py-1.5 px-2 text-right">{{ money($row['spend']) }}</td>
                                <td class="py-1.5 px-2 text-right">{{ $row['ctr'] ?? '—' }}%</td>
                                <td class="py-1.5 px-2 text-right">{{ $row['meta_purchases'] }}</td>
                                <td class="py-1.5 pl-2 text-right {{ $best !== null && $row['cost_per_purchase'] === $best ? 'font-semibold text-green-700' : '' }}">{{ $row['cost_per_purchase'] !== null ? money($row['cost_per_purchase']) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</div>
@endif

{{-- What was changed from here. --}}
<section class="card p-3 sm:p-5" aria-labelledby="ads-log">
    <h2 id="ads-log" class="font-semibold text-sm sm:text-base">Changes made from this page</h2>
    @forelse($log as $l)
        <div class="flex flex-wrap items-baseline gap-x-2 border-b border-ink-100 py-2 text-xs last:border-0">
            <span class="{{ $l->ok ? 'text-ink-900' : 'text-red-700' }} font-medium">{{ $l->describe() }}</span>
            <span class="text-ink-700/70 break-words">{{ $l->object_type === 'adset' ? 'ad set' : $l->object_type }} “{{ $l->object_name }}”</span>
            @unless($l->ok)<span class="text-red-700">— Meta refused: {{ \Illuminate\Support\Str::limit($l->error, 120) }}</span>@endunless
            <span class="ml-auto text-ink-700/50 whitespace-nowrap">{{ $l->user?->name ?? 'someone' }}{{ $l->source !== 'manual' ? ' · from '.match ($l->source) { 'ai' => 'AI', 'claude' => 'Claude', default => 'a suggestion' } : '' }} · {{ $l->created_at->diffForHumans() }}</span>
        </div>
    @empty
        <p class="mt-2 text-sm text-ink-700/60">Nothing yet. Every pause, switch-on and budget change made here is listed, with who made it.</p>
    @endforelse
</section>
@endif
@endsection
