@extends('layouts.admin')
@section('title', 'Rejected orders')
@section('heading', 'Rejected orders')

@section('content')
{{--
    The Rejected tab of Waiting for approval (owner, 2026-12-23: "orders that
    are rejected - I will be able to make them live again"). The button is the
    approval, late: TransitionOrderStatus::restoreRejected().
--}}
@include('admin.orders.partials.held-styles')

<div class="ho">
    @include('admin.orders.partials.held-tabs', ['tab' => 'rejected', 'waitingCount' => $waitingCount, 'rejectedCount' => $rejectedCount])

    <p class="ho-empty" style="margin-bottom:1rem">
        Rejected one by mistake? <strong>Make live again</strong> turns it into a normal order, exactly as if you had
        approved it: it takes its stock again, the customer is told, and Meta gets the purchase.
    </p>

    <form action="{{ route('admin.orders.held') }}" method="GET" class="ho-search">
        <input type="hidden" name="tab" value="rejected">
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Order number, name or phone" aria-label="Search rejected orders">
        <button class="btn-outline">Search</button>
    </form>

    @forelse($orders as $order)
        @php
            $waHref = wa_link($order->customer_phone, strtr($waTemplate, [
                '{name}' => trim((string) $order->customer_name),
                '{store}' => store_name(),
                '{order_number}' => (string) $order->order_number,
                '{total}' => money($order->total),
            ]));
            $telHref = tel_link($order->customer_phone);
            $newer = $since->get($order->customer_phone, collect())->filter(fn ($o) => $o->created_at > $order->created_at);
            $confirm = 'Make order '.$order->order_number.' live again?'
                .($newer->isNotEmpty() ? ' This number has ordered again since, so check it is not the same order twice.' : '')
                .' It becomes a normal order, its stock is taken, and the customer is told.';
        @endphp
        <article class="ho-card" id="rejected-{{ $order->id }}">
            <div class="ho-head ink">
                <div class="ho-verdict">
                    <span class="ho-pill red">Rejected</span>
                    <p class="ho-reason">#{{ $order->order_number }} · {{ $order->customer_name }}</p>
                    <p class="ho-meta">
                        Placed {{ store_time($order->created_at)?->format('j M Y, g:i a') }} ·
                        rejected {{ store_time($order->hold_resolved_at)?->format('j M Y, g:i a') }}{{ $order->hold_resolved_by ? ' by '.$order->hold_resolved_by : '' }}
                    </p>
                    <p class="ho-meta">Was held because: {{ $screening->describe($order->hold_reason, (array) $order->hold_meta) }}</p>
                </div>
                <div class="ho-total"><b>{{ money($order->total) }}</b><span>COD</span></div>
            </div>

            <div class="ho-sec">
                <p class="ho-addr" style="margin-top:0">
                    {{ $order->customer_phone }} ·
                    {{ $order->shipping_address }}{{ $order->area ? ', '.$order->area : '' }}{{ $order->district ? ', '.$order->district : '' }}
                </p>
                <div class="ho-items" style="margin-top:.75rem">
                    @foreach($order->items as $item)
                        <div class="ho-item">
                            @if($thumb = $item->product?->thumbnail)
                                <img src="{{ image_variant($thumb) ?: $thumb }}" alt="" loading="lazy">
                            @endif
                            <span>{{ $item->quantity }} × {{ $item->name }}</span>
                            <b>{{ money($item->subtotal) }}</b>
                        </div>
                    @endforeach
                </div>
                @if($short[$order->id])
                    <p class="ho-warn">Can't come back yet: {{ implode('; ', $short[$order->id]) }}. If you do have it, correct the stock on the product page first.</p>
                @endif
                @if($newer->isNotEmpty())
                    <p class="ho-warn">
                        This number has ordered again since:
                        @foreach($newer->take(3) as $o)
                            <a href="{{ route('admin.orders.show', $o->id) }}">#{{ $o->order_number }}</a>
                            ({{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}){{ $loop->last ? '' : ',' }}
                        @endforeach
                    </p>
                @endif
                @if($telHref || $waHref)
                    <div class="ho-contact">
                        @if($telHref)<a href="{{ $telHref }}" class="ho-btn ho-call">Call</a>@endif
                        @if($waHref)<a href="{{ $waHref }}" target="_blank" rel="noopener" class="ho-btn ho-wa">WhatsApp</a>@endif
                    </div>
                @endif
            </div>

            <div class="ho-actions one">
                <form action="{{ route('admin.orders.held.restore', $order->id) }}" method="POST" onsubmit="return confirm(@js($confirm))">
                    @csrf
                    <button class="ho-approve">Make live again</button>
                </form>
            </div>
        </article>
    @empty
        <div class="ho-none">
            <b>{{ $q !== '' ? 'No rejected order matches "'.$q.'"' : 'No rejected orders' }}</b>
            <p>{{ $q !== '' ? 'Try the order number or the phone number.' : 'Orders you reject will be kept here.' }}</p>
        </div>
    @endforelse

    {{ $orders->links() }}
</div>
@endsection
