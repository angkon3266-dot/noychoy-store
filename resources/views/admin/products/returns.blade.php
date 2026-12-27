@extends('layouts.admin')
@section('title', 'Returns')
@section('heading', 'Returns')

@section('content')
@php
    // The window and the sort each keep the other.
    $window = $range->isCustom()
        ? ['period' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]
        : ['period' => $range->key];
    $order = ['sort' => $sort, 'dir' => $dir];
    $pct = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
@endphp

<div class="mb-4" x-data="{ custom: @js($range->isCustom()) }">
    <div class="flex gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:flex-wrap sm:gap-2 sm:overflow-visible">
        @foreach(\App\Support\DateRange::PRESETS as $key => $label)
            <a href="{{ route('admin.products.returns', ['period' => $key] + $order) }}"
               @if($range->key === $key) aria-current="page" @endif
               class="shrink-0 whitespace-nowrap rounded-lg px-2.5 sm:px-3 py-1.5 text-xs font-medium border transition
                      {{ $range->key === $key ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700/70 border-ink-100 hover:border-ink-300' }}">{{ $label }}</a>
        @endforeach
        <button type="button" @click="custom = !custom" :aria-expanded="custom"
                class="shrink-0 whitespace-nowrap rounded-lg px-2.5 sm:px-3 py-1.5 text-xs font-medium border transition
                       {{ $range->isCustom() ? 'bg-ink-900 text-white border-ink-900' : 'bg-white text-ink-700/70 border-ink-100 hover:border-ink-300' }}">
            {{ $range->isCustom() ? $range->label : 'Custom…' }}
        </button>
    </div>
    <form x-show="custom" x-cloak method="GET" action="{{ route('admin.products.returns') }}" class="mt-2 flex flex-wrap items-center gap-2">
        <input type="hidden" name="period" value="custom">
        @foreach($order as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input type="date" name="from" aria-label="From" value="{{ $range->isCustom() ? $range->start->toDateString() : '' }}" class="input py-1 text-xs min-w-0 flex-1 sm:flex-none sm:w-auto" required>
        <span class="text-xs text-ink-700/40">to</span>
        <input type="date" name="to" aria-label="To" value="{{ $range->isCustom() ? $range->end->toDateString() : '' }}" class="input py-1 text-xs min-w-0 flex-1 sm:flex-none sm:w-auto" required>
        <button class="btn-primary py-1.5 px-3 text-xs">Apply</button>
    </form>
</div>

<div class="stats grid grid-cols-3 gap-3 mb-4">
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Return rate</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ $shop['rate'] === null ? '—' : $pct($shop['rate']) }}</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Orders that came back</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ $shop['came_back'] }}</div>
    </div>
    <div class="card min-w-0 p-3 sm:p-4">
        <div class="text-[11px] sm:text-xs text-ink-700/60">Orders delivered</div>
        <div class="text-lg sm:text-xl font-semibold tabular-nums">{{ $shop['delivered'] }}</div>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-xs sm:text-sm">
            <thead class="bg-ink-50 text-left text-ink-700/70">
                <tr>
                    <th scope="col" class="px-3 sm:px-4 py-2.5 font-medium">Product</th>
                    @foreach($sorts as $key => $label)
                        <th scope="col" class="px-2 sm:px-4 py-2.5 text-right font-medium"
                            @if($sort === $key) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            <a href="{{ route('admin.products.returns', $window + ['sort' => $key, 'dir' => $sort === $key && $dir === 'desc' ? 'asc' : 'desc']) }}"
                               class="hover:underline {{ $sort === $key ? 'font-semibold text-ink-900' : '' }}">{{ $label }}@if($sort === $key)<span aria-hidden="true"> {{ $dir === 'asc' ? '↑' : '↓' }}</span>@endif</a>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($rows as $r)
                    @php $p = $r['product']; @endphp
                    <tr>
                        <td class="px-3 sm:px-4 py-2 w-full max-w-0 min-w-[10rem]">
                            <div class="flex items-center gap-3">
                                <x-admin.thumb :src="$r['thumb']" />
                                <div class="min-w-0">
                                    @if($p->trashed())
                                        <span class="line-clamp-2 font-medium" title="{{ $p->name }}">{{ $p->name }}</span>
                                    @else
                                        <a href="{{ route('admin.products.edit', $p) }}" class="line-clamp-2 font-medium text-gold-700 hover:underline" title="{{ $p->name }}">{{ $p->name }}</a>
                                    @endif
                                    @if($p->trashed() || $p->status !== 'published')
                                        <span class="block text-xs text-ink-700/50">{{ $p->trashed() ? 'Deleted' : ucfirst($p->status) }}</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-2 sm:px-4 py-2 text-right tabular-nums">
                            <span class="font-medium">{{ $r['came_back'] }}</span>
                            @if($r['came_back'] > $r['alone'])
                                <span class="block whitespace-nowrap text-[11px] text-ink-700/50">{{ $r['came_back'] - $r['alone'] }} with other pieces</span>
                            @endif
                        </td>
                        <td class="px-2 sm:px-4 py-2 text-right tabular-nums">
                            @if($r['rate'] === null)
                                <span class="text-ink-700/40">—</span>
                            @elseif($r['few'])
                                <span class="text-ink-700/50">{{ $pct($r['rate']) }}</span>
                                <span class="block whitespace-nowrap text-[11px] text-ink-700/50">only {{ $r['parcels'] }} {{ \Illuminate\Support\Str::plural('parcel', $r['parcels']) }}</span>
                            @else
                                <span class="font-medium {{ $r['rate'] >= 30 ? 'text-red-600' : '' }}">{{ $pct($r['rate']) }}</span>
                            @endif
                        </td>
                        <td class="px-2 sm:px-4 py-2 text-right tabular-nums">{{ $r['delivered'] }}</td>
                        <td class="px-2 sm:px-4 py-2 text-right tabular-nums text-ink-700/60">{{ $r['cancelled'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-ink-700/60">No products yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3 max-w-3xl space-y-1 text-xs text-ink-700/60">
    <p><strong>Came back</strong>: the courier reported the parcel cancelled or partly delivered, or the order is marked Returned. An order with several pieces counts once for each of them.</p>
    <p><strong>Return rate</strong>: came back, out of came back and delivered. With fewer than 5 parcels it is too early to judge, so those products are listed after the others when you sort by rate.</p>
    <p><strong>Cancelled</strong>: called off with no return reported by the courier. Not part of the rate. Orders are counted by the day they were placed.</p>
</div>
@endsection
