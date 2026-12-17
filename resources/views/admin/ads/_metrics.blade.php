{{-- One line of numbers for a campaign, ad set or ad. The cost per order is
     coloured against what an order can cost: green comfortable, amber near
     break-even, red losing money. --}}
@php
    $be = $econ['breakeven_cpo'] ?? null;
    $tg = $econ['target_cpo'] ?? null;
    $cpo = $n['cost_per_order'] ?? null;
    $cpoCls = $cpo === null || $be === null ? 'text-ink-800' : ($cpo <= $tg ? 'text-green-700' : ($cpo <= $be ? 'text-amber-700' : 'text-red-700'));
@endphp
<div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] sm:text-xs text-ink-700/70 tabular-nums">
    <span><b class="font-semibold text-ink-800">{{ money($n['spend']) }}</b> spent</span>
    <span><b class="font-semibold text-ink-800">{{ $n['orders'] }}</b> {{ \Illuminate\Support\Str::plural('order', $n['orders']) }}@if($n['delivered'] || $n['refused']) <span class="text-ink-700/50">({{ $n['delivered'] }} delivered{{ $n['refused'] ? ', '.$n['refused'].' refused' : '' }})</span>@endif</span>
    @if($cpo !== null)<span><b class="font-semibold {{ $cpoCls }}">{{ money($cpo) }}</b>/order</span>@endif
    @if(($n['roas'] ?? null) !== null)<span title="Expected revenue per ৳1 spent (delivered + open orders likely to be delivered)"><b class="font-semibold text-ink-800">{{ number_format($n['roas'], 2) }}×</b> return</span>@endif
    @if(($n['ctr'] ?? null) !== null)<span title="Link clicks per view">CTR {{ $n['ctr'] }}%</span>@endif
    @if(($n['frequency'] ?? null) !== null)<span title="Times the average person saw it" class="{{ $n['frequency'] >= 3 ? 'text-amber-700' : '' }}">seen {{ number_format($n['frequency'], 1) }}×</span>@endif
    @if(($n['meta_purchases'] ?? 0) > 0)<span title="Purchases Meta credits itself with" class="text-ink-700/50">Meta says {{ $n['meta_purchases'] }}</span>@endif
</div>
