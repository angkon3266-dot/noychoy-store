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
{{--
    Redesigned 2026-12-15 (owner: "boring and difficult", wants the courier
    history and a WhatsApp button here). One card per held order, read top to
    bottom on a phone: how risky the number is, who it is and how to reach
    them, the courier record behind the verdict, then the decision.

    Styles are in partials/held-styles (ho-*) rather than new Tailwind
    classes, so the page needs no rebuild of the committed asset bundle.
--}}
@include('admin.orders.partials.held-styles')

@php
    $waIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.18 8.18 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.83 2.42a8.19 8.19 0 0 1 2.41 5.83c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.13-.16.24-.64.8-.79.97-.14.16-.29.18-.54.06-.25-.13-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.15.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.11-.22-.17-.47-.29Z"/></svg>';
    $callIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.24.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2Z"/></svg>';
    $ringColour = ['red' => '#b4503a', 'amber' => '#c98a12', 'green' => '#5c8552', 'ink' => '#8f8f98'];
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
@endphp

<div class="ho">
    @include('admin.orders.partials.held-tabs', ['tab' => 'waiting', 'waitingCount' => $waiting->count(), 'rejectedCount' => $rejectedCount])

    <div class="ho-intro">
        <span class="ho-count"><b>{{ $waiting->count() }}</b> waiting for you</span>
        <span class="ho-rule">Auto-approve: {{ $settings['min_parcels'] }}+ parcels &amp; {{ $pct($settings['min_success']) }}%+ accepted</span>
        <details class="ho-help" style="flex-basis:100%">
            <summary>How this works</summary>
            <p>
                Every new order's phone number is checked with BDCourier as it is placed. A number with
                <strong>more than {{ $settings['min_parcels'] }} parcels</strong> and
                <strong>{{ $pct($settings['min_success']) }}% or better</strong> accepted
                becomes an order at once. Anything else waits here: it is in no order list or report, the customer has
                not been texted and Meta has not been told, until you approve it. The customer sees the usual
                thank-you page either way.
            </p>
        </details>
    </div>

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

    @forelse($waiting as $order)
        @php
            $meta = (array) $order->hold_meta;
            $record = $courier[$order->customer_phone] ?? null;
            // The stored lookup is the fuller picture; the summary kept on the
            // order is what it was judged by, used when the lookup is gone.
            $summary = (array) ($record['summary'] ?? $meta['summary'] ?? []);
            $hasSummary = ($summary['total_parcel'] ?? 0) > 0;
            $risk = $hasSummary ? $bdCourier->risk($summary) : ['label' => 'No history', 'tone' => $order->hold_reason === \App\Support\OrderScreening::UNCHECKED ? 'ink' : 'red'];
            $tone = $risk['tone'];
            $ratio = (float) ($summary['success_ratio'] ?? 0);
            $circ = 2 * M_PI * 15.5;
            $known = $history->get($order->customer_phone);
            $past = $pastOrders->get($order->customer_phone, collect());
            $wasRejected = (int) ($rejected[$order->customer_phone] ?? 0);
            $firstName = \Illuminate\Support\Str::before(trim((string) $order->customer_name), ' ') ?: 'customer';
            $waHref = wa_link($order->customer_phone, strtr($waTemplate, [
                '{name}' => trim((string) $order->customer_name),
                '{store}' => store_name(),
                '{order_number}' => (string) $order->order_number,
                '{total}' => money($order->total),
            ]));
            $telHref = tel_link($order->customer_phone);
        @endphp

        <article class="ho-card" id="held-{{ $order->id }}">
            {{-- 1 · The verdict --}}
            <div class="ho-head {{ $tone }}">
                <div class="ho-ring" title="Accepted across every courier">
                    <svg viewBox="0 0 36 36">
                        <circle cx="18" cy="18" r="15.5" fill="none" stroke="#ececef" stroke-width="3.5"/>
                        @if($hasSummary)
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="{{ $ringColour[$tone] ?? '#8f8f98' }}" stroke-width="3.5" stroke-linecap="round"
                                    stroke-dasharray="{{ round($circ * min(100, max(0, $ratio)) / 100, 2) }} {{ round($circ, 2) }}"/>
                        @endif
                    </svg>
                    <span>@if($hasSummary)<span>{{ $pct($ratio) }}%<small>accepted</small></span>@else — @endif</span>
                </div>
                <div class="ho-verdict">
                    <span class="ho-pill {{ $tone }}">{{ $risk['label'] }}</span>
                    <p class="ho-reason">{{ $screening->describe($order->hold_reason, $meta) }}</p>
                    <p class="ho-meta">#{{ $order->order_number }} · {{ $order->held_at?->diffForHumans() }} · {{ $order->source }}</p>
                </div>
                <div class="ho-total">
                    <b>{{ money($order->total) }}</b>
                    <span>COD</span>
                </div>
            </div>

            @if($hasSummary)
                <div class="ho-stats">
                    <div class="ho-stat"><b>{{ number_format($summary['total_parcel']) }}</b><span>Parcels</span></div>
                    <div class="ho-stat ok"><b>{{ number_format($summary['success_parcel'] ?? 0) }}</b><span>Accepted</span></div>
                    <div class="ho-stat bad"><b>{{ number_format($summary['cancelled_parcel'] ?? 0) }}</b><span>Refused</span></div>
                </div>
            @endif

            {{-- 2 · Who, and how to reach them --}}
            <div class="ho-sec">
                <p class="ho-who">{{ $order->customer_name }}</p>
                <p class="ho-addr">
                    {{ $order->customer_phone }} ·
                    {{ $order->shipping_address }}{{ $order->area ? ', '.$order->area : '' }}{{ $order->district ? ', '.$order->district : '' }}
                    <span class="ho-chip">{{ $order->is_inside_dhaka ? 'Inside Dhaka' : 'Outside Dhaka' }}</span>
                </p>
                @if(filled($order->notes))
                    <p class="ho-note"><x-admin.icon name="file" /> {{ $order->notes }}</p>
                @endif
                @if($telHref || $waHref)
                    <div class="ho-contact">
                        @if($telHref)
                            <a href="{{ $telHref }}" class="ho-btn ho-call">{!! $callIcon !!} Call</a>
                        @endif
                        @if($waHref)
                            <a href="{{ $waHref }}" target="_blank" rel="noopener" class="ho-btn ho-wa">{!! $waIcon !!} WhatsApp {{ $firstName }}</a>
                        @endif
                    </div>
                @endif
            </div>

            {{-- 3 · Courier history, courier by courier --}}
            <div class="ho-sec">
                <p class="ho-label">
                    Courier history
                    @if($record && ! empty($record['checked_at']))
                        <em>checked {{ \Illuminate\Support\Carbon::parse($record['checked_at'])->diffForHumans() }}</em>
                    @endif
                </p>
                @if($record && ($record['stale'] ?? false))
                    <p class="ho-stale">From {{ store_time(\Illuminate\Support\Carbon::parse($record['checked_at']))->format('d M Y') }} — it may have moved since.</p>
                @endif

                @if(! empty($record['couriers']))
                    <div class="ho-courier">
                        @foreach($record['couriers'] as $c)
                            <div class="ho-crow">
                                <div class="ho-cname">
                                    @if($c['logo'])<img src="{{ $c['logo'] }}" alt="" loading="lazy">@endif
                                    <span>{{ $c['name'] }}</span>
                                </div>
                                <div class="ho-cnum">
                                    <b>{{ $c['success_parcel'] }}</b>/{{ $c['total_parcel'] }} ·
                                    <b style="color:{{ $c['success_ratio'] >= $bdCourier->safeThreshold() ? '#3c5e36' : ($c['success_ratio'] >= $bdCourier->warningThreshold() ? '#7a4b06' : '#a04530') }}">{{ $pct($c['success_ratio']) }}%</b>
                                </div>
                                <div class="ho-bar"><i style="width:{{ min(100, max(0, (float) $c['success_ratio'])) }}%"></i></div>
                            </div>
                        @endforeach
                    </div>
                @elseif($hasSummary)
                    <p class="ho-empty">The courier-by-courier breakdown was not kept for this number — only the totals above.</p>
                @else
                    <p class="ho-empty">
                        @if($order->hold_reason === \App\Support\OrderScreening::UNCHECKED)
                            BDCourier could not be asked when the order came in.
                        @else
                            No courier has a parcel on record for this number — a first-time online buyer.
                        @endif
                    </p>
                @endif

                @if(! empty($record['reports']))
                    <div class="ho-reports" style="margin-top:.75rem">
                        <p class="t"><x-admin.icon name="alert" /> Fraud reports ({{ count($record['reports']) }})</p>
                        <ul>
                            @foreach($record['reports'] as $r)
                                <li>
                                    <strong>{{ $r['name'] ?? 'Reported' }}</strong>@if(! empty($r['courierName'])) · {{ $r['courierName'] }}@endif
                                    @if(! empty($r['created_at'])) · {{ \Illuminate\Support\Carbon::parse($r['created_at'])->format('d M Y') }}@endif
                                    @if(! empty($r['details']))<br>{{ $r['details'] }}@endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            {{-- 4 · With this shop --}}
            <div class="ho-sec">
                <p class="ho-label">
                    With {{ store_name() }}
                    <em>
                        @if($known)
                            {{ $known->orders }} order{{ $known->orders == 1 ? '' : 's' }} · {{ (int) $known->delivered }} delivered · {{ (int) $known->cancelled }} cancelled
                        @else
                            first order
                        @endif
                    </em>
                </p>
                @if($past->isNotEmpty())
                    <div class="ho-past">
                        @foreach($past as $p)
                            <div class="ho-prow">
                                <a href="{{ route('admin.orders.show', $p->id) }}">#{{ $p->order_number }}</a>
                                <time>{{ store_time($p->created_at)?->format('d M y') }}</time>
                                <span class="ho-st {{ $p->status }}">{{ \App\Models\Order::STATUSES[$p->status] ?? ucfirst((string) $p->status) }}</span>
                                <span class="amt">{{ money($p->total) }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="ho-empty">Never ordered here before.</p>
                @endif
                @if($wasRejected)
                    <p class="ho-flag"><x-admin.icon name="ban" /> {{ $wasRejected }} earlier order{{ $wasRejected === 1 ? '' : 's' }} from this number rejected here.</p>
                @endif
            </div>

            {{-- 5 · What they ordered --}}
            <div class="ho-sec">
                <p class="ho-label">Order <em>{{ $order->items->sum('quantity') }} item{{ $order->items->sum('quantity') == 1 ? '' : 's' }} · delivery {{ money($order->shipping_cost) }}</em></p>
                <div class="ho-items">
                    @foreach($order->items as $item)
                        <div class="ho-item">
                            @if($thumb = $item->product?->thumbnail)
                                <img src="{{ image_variant($thumb) ?: $thumb }}" alt="">
                            @endif
                            <span>{{ $item->quantity }} × {{ $item->name }}</span>
                            <b>{{ money($item->subtotal) }}</b>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- 6 · The decision --}}
            <div class="ho-actions">
                <form action="{{ route('admin.orders.held.reject', $order->id) }}" method="POST"
                      onsubmit="return confirm('Reject order {{ $order->order_number }}? It is cancelled and its stock goes back. You can make it live again later from the Rejected tab.')">
                    @csrf
                    <button class="ho-reject">✕ Reject</button>
                </form>
                <form action="{{ route('admin.orders.held.approve', $order->id) }}" method="POST">
                    @csrf
                    <button class="ho-approve">✓ Approve as order</button>
                </form>
            </div>
        </article>
    @empty
        <div class="ho-none">
            <span style="font-size:1.75rem">✅</span>
            <b>All clear</b>
            <p>Nothing is waiting. Orders that fail the check will appear here.</p>
        </div>
    @endforelse

    @if($decided->isNotEmpty())
        <details class="ho-fold">
            <summary>Decided lately <em>{{ $decided->count() }}</em></summary>
            <div class="ho-fold-body">
                @foreach($decided as $order)
                    <div class="ho-dec">
                        <div class="who">
                            @if($order->hold_outcome === 'approved')
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="text-gold-700 font-semibold">#{{ $order->order_number }}</a>
                            @else
                                <span class="font-semibold">#{{ $order->order_number }}</span>
                            @endif
                            · {{ $order->customer_name }} · {{ money($order->total) }}
                            <small>{{ $screening->describe($order->hold_reason, (array) $order->hold_meta) }}</small>
                        </div>
                        <div class="out">
                            <b class="{{ $order->hold_outcome }}">{{ ucfirst($order->hold_outcome) }}</b>
                            @if($order->isRejectedHold())
                                <a href="{{ route('admin.orders.held', ['tab' => 'rejected', 'q' => $order->order_number]) }}" class="text-gold-700 font-semibold underline">Bring back</a> ·
                            @endif
                            {{ $order->hold_resolved_by }} · {{ $order->hold_resolved_at?->diffForHumans(null, true) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    <details class="ho-fold" id="order-check" @if($errors->any()) open @endif>
        <summary><x-admin.icon name="sliders" /> Check settings <em>{{ $settings['enabled'] ? 'On' : 'Off' }}</em></summary>
        <form action="{{ route('admin.orders.held.settings') }}" method="POST" class="ho-fold-body">
            @csrf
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
    </details>
</div>
@endsection
