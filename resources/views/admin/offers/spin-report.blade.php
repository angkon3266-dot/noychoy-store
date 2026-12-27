@extends('layouts.admin')
@section('title', 'Spin wheel report')
@section('heading', 'Spin & win report')

@section('content')
@php
    $pctOf = fn ($n, $of) => $of > 0 ? round(100 * $n / $of) : 0;
    $statusTone = fn ($s) => match (true) {
        $s === 'delivered' => 'bg-green-100 text-green-700',
        in_array($s, \App\Models\Order::NOT_SALES, true) => 'bg-red-100 text-red-700',
        default => 'bg-amber-100 text-amber-700',
    };
@endphp

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <a href="{{ route('admin.offers.index') }}#spin-wheel" class="text-sm text-gold-700 hover:underline">← Wheel settings</a>
    <div class="flex flex-wrap gap-1.5">
        @foreach($ranges as $key => $label)
            <a href="{{ route('admin.offers.spin-report', ['days' => $key]) }}"
               class="rounded-full border px-3 py-1 text-sm {{ $range === (string) $key ? 'border-gold-600 bg-gold-600 text-white' : 'border-ink-200 bg-white text-ink-700 hover:border-gold-400' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

{{-- Headline figures --}}
<div class="stats grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
    <div class="card p-4">
        <div class="text-xs text-ink-700/55">Spins</div>
        <div class="text-2xl font-semibold mt-1">{{ number_format($totals['spins']) }}</div>
        <div class="text-xs text-ink-700/50 mt-0.5">
            {{ $totals['prize_spins'] }} won a prize · {{ $totals['spins'] - $totals['prize_spins'] }} “try again”
        </div>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-700/55">Prizes won</div>
        <div class="text-2xl font-semibold mt-1">{{ number_format($totals['prizes']) }}</div>
        <div class="text-xs text-ink-700/50 mt-0.5">
            @if($totals['use_rate'] !== null){{ $totals['use_rate'] }}% used on an order @else none yet @endif
        </div>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-700/55">Discount given</div>
        <div class="text-2xl font-semibold mt-1 text-green-700">{{ money($totals['discount']) }}</div>
        <div class="text-xs text-ink-700/50 mt-0.5">
            on {{ $totals['live_orders'] }} {{ Str::plural('order', $totals['live_orders']) }}
            @if($totals['free_delivery_orders']) · +{{ $totals['free_delivery_orders'] }} free {{ Str::plural('delivery', $totals['free_delivery_orders']) }} @endif
        </div>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-700/55">Sales with a wheel prize</div>
        <div class="text-2xl font-semibold mt-1">{{ money($totals['revenue']) }}</div>
        <div class="text-xs text-ink-700/50 mt-0.5">
            {{ $totals['delivered'] }} delivered
            @if($totals['cancelled']) · {{ $totals['cancelled'] }} cancelled/returned @endif
        </div>
    </div>
</div>

<p class="text-xs text-ink-700/50 mb-6 max-w-3xl">
    Discount and sales leave out cancelled and returned orders. A free-delivery prize waives the delivery fee, which
    isn't part of the discount, so it is counted separately.
    @if($logStarted)
        Spins, slices and spinner sources are recorded from {{ store_time($logStarted)->format('j M Y') }};
        prizes and orders go back to the wheel's launch.
    @else
        Spins are recorded from today; until someone spins, the spin figures stay at zero — prizes and orders
        already go back to the wheel's launch.
    @endif
</p>

<div class="grid lg:grid-cols-2 gap-6 mb-6">
    {{-- Where spinners came from --}}
    <div class="card overflow-hidden">
        <div class="px-5 py-4 border-b border-ink-100">
            <h2 class="font-semibold">Where spinners came from</h2>
            <p class="text-xs text-ink-700/50">The visitor's traffic source when they spun — same rule as an order's “Came from”.</p>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-5 py-2">Source</th><th class="px-3 py-2 text-right">Spins</th><th class="px-3 py-2 text-right">Prizes</th><th class="px-5 py-2 text-right">Ordered</th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($spinSources as $row)
                    <tr>
                        <td class="px-5 py-2"><span class="badge {{ \App\Support\TrafficSource::badgeClass($row['channel']) }} text-[10px]">{{ \App\Support\TrafficSource::label($row['channel']) }}</span></td>
                        <td class="px-3 py-2 text-right">{{ $row['spins'] }} <span class="text-xs text-ink-700/40">{{ $pctOf($row['spins'], $totals['spins']) }}%</span></td>
                        <td class="px-3 py-2 text-right">{{ $row['prizes'] }}</td>
                        <td class="px-5 py-2 text-right">{{ $row['orders'] }} <span class="text-xs text-ink-700/40">{{ $pctOf($row['orders'], max(1, $row['prizes'])) }}%</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-6 text-center text-ink-700/50">No spins recorded in this period yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Orders by source --}}
    <div class="card overflow-hidden">
        <div class="px-5 py-4 border-b border-ink-100">
            <h2 class="font-semibold">Orders with a wheel prize, by source</h2>
            <p class="text-xs text-ink-700/50">From each order's own “Came from”, so this goes back to launch.</p>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-5 py-2">Source</th><th class="px-3 py-2 text-right">Orders</th><th class="px-3 py-2 text-right">Sales</th><th class="px-5 py-2 text-right">Discount</th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($orderSources as $row)
                    <tr>
                        <td class="px-5 py-2"><span class="badge {{ \App\Support\TrafficSource::badgeClass($row['channel']) }} text-[10px]">{{ \App\Support\TrafficSource::label($row['channel']) }}</span></td>
                        <td class="px-3 py-2 text-right">{{ $row['orders'] }}</td>
                        <td class="px-3 py-2 text-right">{{ money($row['revenue']) }}</td>
                        <td class="px-5 py-2 text-right text-green-700">{{ money($row['discount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-6 text-center text-ink-700/50">No orders used a wheel prize in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Slices --}}
<div class="card overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-ink-100">
        <h2 class="font-semibold">What the wheel landed on</h2>
    </div>
    <div class="p-5 space-y-2.5">
        @forelse($bySlice as $row)
            <div class="flex items-center gap-3 text-sm">
                <span class="w-32 shrink-0 truncate">{{ $row['label'] }}</span>
                <span class="h-2.5 flex-1 rounded-full bg-ink-100 overflow-hidden">
                    <span class="block h-full rounded-full {{ $row['type'] === 'none' ? 'bg-ink-300' : 'bg-gold-500' }}"
                          style="width: {{ $pctOf($row['spins'], $totals['spins']) }}%"></span>
                </span>
                <span class="w-20 shrink-0 text-right">{{ $row['spins'] }} <span class="text-xs text-ink-700/40">{{ $pctOf($row['spins'], $totals['spins']) }}%</span></span>
            </div>
        @empty
            <p class="text-sm text-ink-700/50">No spins recorded in this period yet.</p>
        @endforelse
    </div>
</div>

{{-- Orders --}}
<div class="card overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-ink-100">
        <h2 class="font-semibold">Orders that used a wheel prize</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-5 py-2">Order</th><th class="px-3 py-2">Customer</th><th class="px-3 py-2">Code</th><th class="px-3 py-2">Source</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Discount</th><th class="px-5 py-2 text-right">Total</th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($orders->take(100) as $o)
                    <tr class="hover:bg-ink-50">
                        <td class="px-5 py-2"><a href="{{ route('admin.orders.show', $o) }}" class="font-medium text-gold-700 hover:underline">{{ $o->order_number }}</a>
                            <div class="text-[11px] text-ink-700/45">{{ store_time($o->created_at)->format('j M, g:i a') }}</div></td>
                        <td class="px-3 py-2">{{ $o->customer_name }}<div class="text-[11px] text-ink-700/45">{{ $o->customer_phone }}</div></td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $o->coupon_code }}</td>
                        <td class="px-3 py-2"><span class="badge {{ \App\Support\TrafficSource::badgeClass($o->source_channel ?: 'direct') }} text-[10px]">{{ \App\Support\TrafficSource::label($o->source_channel ?: 'direct') }}</span></td>
                        <td class="px-3 py-2"><span class="badge {{ $statusTone($o->status) }} text-[10px]">{{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}</span></td>
                        <td class="px-3 py-2 text-right text-green-700">{{ money($wheelDiscount($o)) }}</td>
                        <td class="px-5 py-2 text-right">{{ money($o->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-ink-700/50">No orders used a wheel prize in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Recent spins --}}
<div class="card overflow-hidden">
    <div class="px-5 py-4 border-b border-ink-100">
        <h2 class="font-semibold">Recent spins</h2>
        <p class="text-xs text-ink-700/50">The latest 50 in this period.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-5 py-2">When</th><th class="px-3 py-2">Landed on</th><th class="px-3 py-2">Source</th><th class="px-3 py-2">Device</th><th class="px-3 py-2 text-right">Bag</th><th class="px-5 py-2">Order</th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($recent as $s)
                    @php $o = $s->coupon_code ? ($recentOrders[$s->coupon_code] ?? null) : null; @endphp
                    <tr>
                        <td class="px-5 py-2 text-ink-700/70 whitespace-nowrap">{{ store_time($s->created_at)->format('j M, g:i a') }}</td>
                        <td class="px-3 py-2">{{ $s->segment_label }}@if($s->coupon_code)<div class="font-mono text-[11px] text-ink-700/45">{{ $s->coupon_code }}</div>@endif</td>
                        <td class="px-3 py-2">
                            <span class="badge {{ \App\Support\TrafficSource::badgeClass($s->source_channel ?: 'direct') }} text-[10px]">{{ \App\Support\TrafficSource::label($s->source_channel ?: 'direct') }}</span>
                            @if($s->source_campaign)<div class="text-[11px] text-ink-700/45 truncate max-w-[12rem]" title="{{ $s->source_campaign }}">{{ $s->source_campaign }}</div>@endif
                        </td>
                        <td class="px-3 py-2 text-ink-700/70 capitalize">{{ $s->device ?: '—' }}</td>
                        <td class="px-3 py-2 text-right">{{ $s->cart_value > 0 ? money($s->cart_value) : 'Empty' }}</td>
                        <td class="px-5 py-2">
                            @if($o)
                                <a href="{{ route('admin.orders.show', $o) }}" class="text-gold-700 hover:underline">{{ $o->order_number }}</a>
                                <span class="badge {{ $statusTone($o->status) }} text-[10px] ml-1">{{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}</span>
                            @elseif($s->segment_type === 'none')
                                <span class="text-ink-700/35">—</span>
                            @else
                                <span class="text-xs text-ink-700/45">Not used yet</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-ink-700/50">No spins recorded in this period yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
