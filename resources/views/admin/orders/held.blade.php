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

    Styles are scoped here (ho-*) rather than new Tailwind classes, so the
    page needs no rebuild of the committed asset bundle.
--}}
<style>
    .ho { max-width: 46rem; }
    .ho-intro { display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem; }
    .ho-count { display:inline-flex; align-items:center; gap:.5rem; font-weight:600; font-size:.95rem; }
    .ho-count b { display:inline-grid; place-items:center; min-width:1.75rem; height:1.75rem; padding:0 .45rem; border-radius:999px; background:var(--color-gold-600); color:#fff; font-size:.8rem; }
    .ho-rule { font-size:.75rem; color:color-mix(in srgb, var(--color-ink-700) 70%, transparent); background:#fff; border:1px solid var(--color-ink-100); border-radius:999px; padding:.3rem .7rem; }
    .ho-help summary { cursor:pointer; font-size:.75rem; color:var(--color-gold-700); text-decoration:underline; text-underline-offset:2px; list-style:none; }
    .ho-help summary::-webkit-details-marker { display:none; }
    .ho-help p { margin-top:.5rem; font-size:.8rem; line-height:1.5; color:color-mix(in srgb, var(--color-ink-700) 75%, transparent); }

    .ho-card { background:#fff; border:1px solid var(--color-ink-100); border-radius:1.1rem; overflow:hidden; margin-bottom:1.25rem; box-shadow:0 1px 3px rgb(0 0 0 / .05); }
    .ho-head { display:flex; align-items:center; gap:1rem; padding:1rem 1.1rem; }
    .ho-head.red   { background:linear-gradient(135deg, #fdf1ee, #fff 70%); }
    .ho-head.amber { background:linear-gradient(135deg, #fdf6e7, #fff 70%); }
    .ho-head.green { background:linear-gradient(135deg, #eef5ec, #fff 70%); }
    .ho-head.ink   { background:linear-gradient(135deg, var(--color-ink-50), #fff 70%); }
    .ho-ring { position:relative; width:4.75rem; height:4.75rem; flex:none; }
    .ho-ring svg { width:100%; height:100%; transform:rotate(-90deg); }
    .ho-ring > span { position:absolute; inset:0; display:grid; place-items:center; font-weight:700; font-size:.82rem; text-align:center; line-height:1.1; }
    .ho-ring small { display:block; font-size:.5rem; font-weight:500; opacity:.6; }
    .ho-verdict { min-width:0; flex:1; }
    .ho-pill { display:inline-block; font-size:.68rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; padding:.15rem .55rem; border-radius:999px; }
    .ho-pill.red   { background:#f9e0d9; color:#853827; }
    .ho-pill.amber { background:#fbebc6; color:#7a4b06; }
    .ho-pill.green { background:#e0e9db; color:#2f4a2b; }
    .ho-pill.ink   { background:var(--color-ink-100); color:var(--color-ink-700); }
    .ho-reason { margin-top:.3rem; font-size:.85rem; font-weight:600; color:var(--color-ink-900); line-height:1.3; }
    .ho-meta { margin-top:.15rem; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-total { text-align:right; flex:none; }
    .ho-total b { display:block; font-size:1.15rem; }
    .ho-total span { font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }

    .ho-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:.5rem; padding:0 1.1rem 1rem; }
    .ho-stat { border-radius:.75rem; padding:.55rem .5rem; text-align:center; background:var(--color-ink-50); }
    .ho-stat b { display:block; font-size:1.05rem; }
    .ho-stat span { font-size:.68rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-stat.ok { background:#eef5ec; } .ho-stat.ok b { color:#3c5e36; }
    .ho-stat.bad { background:#fdf1ee; } .ho-stat.bad b { color:#a04530; }

    .ho-sec { border-top:1px solid var(--color-ink-100); padding:.9rem 1.1rem; }
    .ho-label { font-size:.68rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); margin-bottom:.55rem; display:flex; justify-content:space-between; gap:.5rem; }
    .ho-label em { font-style:normal; font-weight:500; letter-spacing:0; text-transform:none; }
    .ho-who { font-weight:600; font-size:1rem; }
    .ho-addr { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 75%, transparent); margin-top:.15rem; line-height:1.4; }
    .ho-chip { display:inline-block; font-size:.68rem; font-weight:600; padding:.1rem .5rem; border-radius:999px; background:var(--color-gold-100); color:var(--color-gold-800); margin-left:.25rem; white-space:nowrap; }
    .ho-note { margin-top:.5rem; font-size:.8rem; background:var(--color-gold-50); border:1px solid var(--color-gold-200); border-radius:.6rem; padding:.45rem .65rem; }
    .ho-contact { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; margin-top:.75rem; }
    .ho-btn { display:inline-flex; align-items:center; justify-content:center; gap:.45rem; border-radius:.7rem; padding:.7rem .75rem; font-size:.9rem; font-weight:600; color:#fff; text-decoration:none; transition:filter .15s; }
    .ho-btn:hover { filter:brightness(.93); }
    .ho-btn svg { width:1.1rem; height:1.1rem; flex:none; }
    .ho-call { background:#2563eb; }
    .ho-wa { background:#16a34a; }

    .ho-courier { display:flex; flex-direction:column; gap:.6rem; }
    .ho-crow { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:.2rem .75rem; align-items:center; }
    .ho-cname { display:flex; align-items:center; gap:.4rem; font-size:.82rem; font-weight:600; min-width:0; }
    .ho-cname img { width:1.1rem; height:1.1rem; border-radius:.25rem; object-fit:contain; }
    .ho-cname span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .ho-cnum { font-size:.75rem; text-align:right; white-space:nowrap; color:color-mix(in srgb, var(--color-ink-700) 70%, transparent); }
    .ho-cnum b { color:var(--color-ink-900); }
    .ho-bar { grid-column:1 / -1; height:.45rem; border-radius:999px; background:#f0c4b7; overflow:hidden; }
    .ho-bar i { display:block; height:100%; background:#5c8552; border-radius:999px; }
    .ho-empty { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-stale { font-size:.72rem; color:#7a4b06; background:#fdf6e7; border:1px solid #f3dba5; border-radius:.5rem; padding:.35rem .6rem; margin-bottom:.6rem; }

    .ho-reports { background:#fdf1ee; border:1px solid #f0c4b7; border-radius:.75rem; padding:.7rem .8rem; }
    .ho-reports p.t { font-weight:700; font-size:.82rem; color:#853827; }
    .ho-reports li { font-size:.75rem; color:#6b2d20; margin-top:.45rem; }

    .ho-past { display:flex; flex-direction:column; gap:.35rem; }
    .ho-prow { display:flex; align-items:center; gap:.5rem; font-size:.8rem; }
    .ho-prow a { color:var(--color-gold-700); font-weight:600; text-decoration:none; }
    .ho-prow time { color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); font-size:.72rem; }
    .ho-prow .amt { margin-left:auto; }
    .ho-st { font-size:.65rem; font-weight:700; padding:.08rem .45rem; border-radius:999px; background:var(--color-ink-100); color:var(--color-ink-700); white-space:nowrap; }
    .ho-st.delivered, .ho-st.partially_delivered { background:#e0e9db; color:#2f4a2b; }
    .ho-st.cancelled, .ho-st.returned { background:#f9e0d9; color:#853827; }
    .ho-flag { margin-top:.4rem; font-size:.75rem; font-weight:600; color:#853827; }

    .ho-items { display:flex; flex-direction:column; gap:.5rem; }
    .ho-item { display:flex; align-items:center; gap:.65rem; font-size:.85rem; }
    .ho-item img { width:2.75rem; height:2.75rem; border-radius:.55rem; object-fit:cover; background:var(--color-ink-50); flex:none; }
    .ho-item span { min-width:0; flex:1; line-height:1.3; }
    .ho-item b { flex:none; font-weight:600; }

    .ho-actions { display:grid; grid-template-columns:1fr 1.6fr; gap:.6rem; padding:.9rem 1.1rem 1.1rem; background:var(--color-ink-50); border-top:1px solid var(--color-ink-100); }
    .ho-actions form { display:contents; }
    .ho-reject, .ho-approve { border-radius:.75rem; padding:.85rem .75rem; font-size:.95rem; font-weight:700; cursor:pointer; transition:filter .15s; }
    .ho-reject { background:#fff; border:1.5px solid #f0c4b7; color:#a04530; }
    .ho-approve { background:var(--color-gold-600); border:1.5px solid var(--color-gold-600); color:#fff; }
    .ho-reject:hover, .ho-approve:hover { filter:brightness(.95); }

    .ho-none { text-align:center; padding:2.5rem 1rem; background:#fff; border:1px dashed var(--color-ink-200); border-radius:1.1rem; margin-bottom:1.25rem; }
    .ho-none b { display:block; font-size:1rem; margin-top:.4rem; }
    .ho-none p { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); margin-top:.2rem; }

    .ho-fold { background:#fff; border:1px solid var(--color-ink-100); border-radius:1.1rem; margin-top:1rem; }
    .ho-fold > summary { cursor:pointer; padding:1rem 1.1rem; font-weight:600; font-size:.9rem; display:flex; justify-content:space-between; align-items:center; gap:.5rem; list-style:none; }
    .ho-fold > summary::-webkit-details-marker { display:none; }
    .ho-fold > summary::after { content:'▾'; font-size:.8rem; opacity:.5; transition:transform .15s; }
    .ho-fold[open] > summary::after { transform:rotate(180deg); }
    .ho-fold > summary em { font-style:normal; font-weight:400; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); margin-left:auto; }
    .ho-fold-body { padding:0 1.1rem 1.1rem; }

    .ho-dec { display:flex; align-items:center; gap:.6rem; padding:.65rem 0; border-top:1px solid var(--color-ink-100); font-size:.8rem; }
    .ho-dec:first-child { border-top:0; }
    .ho-dec .who { min-width:0; flex:1; }
    .ho-dec .who small { display:block; font-size:.7rem; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .ho-dec .out { text-align:right; flex:none; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); }
    .ho-dec .out b { display:block; font-size:.75rem; }
    .ho-dec .out b.approved { color:#3c5e36; } .ho-dec .out b.rejected { color:#a04530; }
</style>

@php
    $waIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.18 8.18 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.83 2.42a8.19 8.19 0 0 1 2.41 5.83c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.13-.16.24-.64.8-.79.97-.14.16-.29.18-.54.06-.25-.13-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.15.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.11-.22-.17-.47-.29Z"/></svg>';
    $callIcon = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.24.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2Z"/></svg>';
    $ringColour = ['red' => '#b4503a', 'amber' => '#c98a12', 'green' => '#5c8552', 'ink' => '#8f8f98'];
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
@endphp

<div class="ho">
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
                    <p class="ho-note">📝 {{ $order->notes }}</p>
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
                        <p class="t">⚠️ Fraud reports ({{ count($record['reports']) }})</p>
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
                    <p class="ho-flag">✋ {{ $wasRejected }} earlier order{{ $wasRejected === 1 ? '' : 's' }} from this number rejected here.</p>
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
                      onsubmit="return confirm('Reject order {{ $order->order_number }}? It is cancelled and its stock goes back. It will never appear among the orders.')">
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
                            {{ $order->hold_resolved_by }} · {{ $order->hold_resolved_at?->diffForHumans(null, true) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    <details class="ho-fold" id="order-check" @if($errors->any()) open @endif>
        <summary>⚙️ Check settings <em>{{ $settings['enabled'] ? 'On' : 'Off' }}</em></summary>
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
