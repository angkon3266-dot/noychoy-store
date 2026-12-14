@extends('layouts.admin')
@section('title', 'Waiting for approval')
@section('heading', 'Orders waiting for approval')

{{-- A settings form whose errors the layout would otherwise swallow. --}}
@section('flash')
    @if($errors->any())
        <div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
            {{ $errors->first() }}
        </div>
    @endif
@endsection

@section('content')
<div class="max-w-5xl">
    <p class="text-sm text-ink-700/70 mb-4">
        Every new order's phone number is checked with BDCourier as it is placed. A number with
        <strong>more than {{ $settings['min_parcels'] }} parcels</strong> and
        <strong>{{ rtrim(rtrim(number_format($settings['min_success'], 1), '0'), '.') }}% or better</strong> accepted
        becomes an order at once. Anything else waits here: it is in no order list or report, the customer has
        not been texted and Meta has not been told, until you approve it. The customer sees the usual
        thank-you page either way.
    </p>

    @unless($configured)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            BDCourier is not connected, so no order is being checked or held.
            <a href="{{ route('admin.system-config.integrations') }}" class="underline font-medium">Add the API key under Integrations</a>.
        </div>
    @elseif(! $settings['enabled'])
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            The check is switched off below: every order is recorded straight away.
        </div>
    @endunless

    <h2 class="font-semibold text-sm mb-2">Waiting now ({{ $waiting->count() }})</h2>

    @forelse($waiting as $order)
        @php
            $meta = (array) $order->hold_meta;
            $summary = (array) ($meta['summary'] ?? []);
            $known = $history->get($order->customer_phone);
            $wasRejected = (int) ($rejected[$order->customer_phone] ?? 0);
        @endphp
        <div class="card p-4 mb-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-semibold">
                        #{{ $order->order_number }} · {{ money($order->total) }}
                        <span class="ml-1 text-xs font-normal text-ink-700/60">{{ $order->held_at?->diffForHumans() }} · {{ $order->source }}</span>
                    </p>
                    <p class="text-sm mt-0.5">
                        {{ $order->customer_name }} ·
                        <a href="tel:{{ $order->customer_phone }}" class="text-gold-700 underline">{{ $order->customer_phone }}</a>
                    </p>
                    <p class="text-xs text-ink-700/70 mt-0.5">
                        {{ $order->shipping_address }}{{ $order->area ? ', '.$order->area : '' }}{{ $order->district ? ', '.$order->district : '' }}
                        · {{ $order->is_inside_dhaka ? 'Inside Dhaka' : 'Outside Dhaka' }}
                    </p>
                    @if(filled($order->notes))
                        <p class="text-xs text-ink-700/70 mt-0.5">Note: {{ $order->notes }}</p>
                    @endif
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <form action="{{ route('admin.orders.held.reject', $order->id) }}" method="POST"
                          onsubmit="return confirm('Reject order {{ $order->order_number }}? It is cancelled and its stock goes back. It will never appear among the orders.')">
                        @csrf
                        <button class="btn-outline text-sm">Reject</button>
                    </form>
                    <form action="{{ route('admin.orders.held.approve', $order->id) }}" method="POST">
                        @csrf
                        <button class="btn-primary text-sm">Approve as order</button>
                    </form>
                </div>
            </div>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm">
                    <p class="font-medium text-red-900">{{ $screening->describe($order->hold_reason, $meta) }}</p>
                    @if(($summary['total_parcel'] ?? 0) > 0)
                        <p class="text-xs text-red-900/80 mt-0.5">
                            BDCourier: {{ $summary['total_parcel'] }} parcels ·
                            {{ $summary['success_parcel'] ?? 0 }} accepted ·
                            {{ $summary['cancelled_parcel'] ?? 0 }} refused ·
                            {{ rtrim(rtrim(number_format((float) ($summary['success_ratio'] ?? 0), 1), '0'), '.') }}%
                        </p>
                    @endif
                    <p class="text-xs text-red-900/80 mt-0.5">
                        With this shop:
                        @if($known)
                            {{ $known->orders }} earlier order{{ $known->orders == 1 ? '' : 's' }}
                            ({{ (int) $known->delivered }} delivered, {{ (int) $known->cancelled }} cancelled)
                        @else
                            no earlier order
                        @endif
                        @if($wasRejected) · {{ $wasRejected }} rejected here before @endif
                    </p>
                </div>

                <ul class="text-sm space-y-1.5">
                    @foreach($order->items as $item)
                        <li class="flex items-center gap-2">
                            @if($thumb = $item->product?->thumbnail)
                                <img src="{{ image_variant($thumb) ?: $thumb }}" alt="" class="w-9 h-9 rounded object-cover bg-mist-100">
                            @endif
                            <span class="min-w-0 truncate">{{ $item->quantity }} × {{ $item->name }}</span>
                            <span class="ml-auto text-ink-700/70 shrink-0">{{ money($item->subtotal) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @empty
        <div class="card p-6 text-sm text-ink-700/70 mb-3">Nothing is waiting. Orders that fail the check will appear here.</div>
    @endforelse

    <form action="{{ route('admin.orders.held.settings') }}" method="POST" class="card p-5 mt-6" id="order-check">
        @csrf
        <h2 class="font-semibold text-sm mb-1">The check</h2>
        <p class="text-xs text-ink-700/60 mb-4">
            Each new number costs one BDCourier credit; a number checked in the last 48 hours is not paid for again.
            Orders you type in yourself (New order) are never checked.
        </p>

        <label class="flex items-center gap-2 text-sm mb-4">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings['enabled']))>
            Check every new order and hold the ones that fail
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm">
                Record at once when the number has more than
                <span class="flex items-center gap-2 mt-1">
                    <input type="number" name="min_parcels" min="0" value="{{ old('min_parcels', $settings['min_parcels']) }}" class="input w-28">
                    parcels on record
                </span>
            </label>
            <label class="block text-sm">
                and has accepted at least
                <span class="flex items-center gap-2 mt-1">
                    <input type="number" name="min_success" min="0" max="100" step="0.1" value="{{ old('min_success', $settings['min_success']) }}" class="input w-28">
                    % of them
                </span>
            </label>
        </div>

        <label class="block text-sm mt-4">
            When BDCourier does not answer (slow, down, or out of credit)
            <select name="on_error" class="input mt-1 max-w-md">
                <option value="hold" @selected(old('on_error', $settings['on_error']) === 'hold')>Hold the order, and try again in the background</option>
                <option value="pass" @selected(old('on_error', $settings['on_error']) === 'pass')>Record the order unchecked</option>
            </select>
        </label>

        <label class="flex items-start gap-2 text-sm mt-4">
            <input type="hidden" name="trust_delivered" value="0">
            <input type="checkbox" name="trust_delivered" value="1" class="mt-0.5" @checked(old('trust_delivered', $settings['trust_delivered']))>
            <span>Skip the check for a number that already has a delivered order with this shop</span>
        </label>

        <button class="btn-primary mt-5">Save</button>
    </form>

    @if($decided->isNotEmpty())
        <h2 class="font-semibold text-sm mt-8 mb-2">Decided lately</h2>
        <div class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-ink-700/60">
                    <tr><th class="px-3 py-2">Order</th><th class="px-3 py-2">Customer</th><th class="px-3 py-2">Why it was held</th><th class="px-3 py-2">Decision</th></tr>
                </thead>
                <tbody>
                    @foreach($decided as $order)
                        <tr class="border-t border-ink-900/5">
                            <td class="px-3 py-2 whitespace-nowrap">
                                @if($order->hold_outcome === 'approved')
                                    <a href="{{ route('admin.orders.show', $order->id) }}" class="text-gold-700 underline">#{{ $order->order_number }}</a>
                                @else
                                    #{{ $order->order_number }}
                                @endif
                                · {{ money($order->total) }}
                            </td>
                            <td class="px-3 py-2">{{ $order->customer_name }} · {{ $order->customer_phone }}</td>
                            <td class="px-3 py-2">{{ $screening->describe($order->hold_reason, (array) $order->hold_meta) }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span class="{{ $order->hold_outcome === 'approved' ? 'text-green-700' : 'text-red-700' }} font-medium">{{ ucfirst($order->hold_outcome) }}</span>
                                <span class="text-xs text-ink-700/60">by {{ $order->hold_resolved_by }} · {{ $order->hold_resolved_at?->diffForHumans() }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
