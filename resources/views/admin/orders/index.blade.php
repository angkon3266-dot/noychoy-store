@extends('layouts.admin')
@section('title', 'Orders')
@section('heading', 'Orders')

@section('content')
@php
    // Opening line for the WhatsApp button on each row. Editable under
    // Settings → "WhatsApp message"; placeholders match the SMS templates.
    $waTemplate = \App\Models\Setting::get('whatsapp_order_template')
        ?: 'Hello {name}, this is {store} regarding your order {order_number}.';
    $waMessage = fn ($order) => strtr($waTemplate, [
        '{name}' => trim((string) $order->customer_name),
        '{store}' => store_name(),
        '{order_number}' => (string) $order->order_number,
        '{total}' => money($order->total),
    ]);
@endphp
{{-- bookedIds: the rows on this page that are Booked with courier — the only
     ones "Mark shipped" moves, and what "Select booked" ticks. --}}
<div x-data="{ sel: [], pageIds: [{{ $orders->pluck('id')->implode(',') }}],
               bookedIds: [{{ $orders->where('status', 'booked')->pluck('id')->implode(',') }}],
               get allChecked(){ return this.pageIds.length && this.sel.length === this.pageIds.length },
               get selBooked(){ return this.sel.filter(id => this.bookedIds.includes(id)) },
               toggleAll(e){ this.sel = e.target.checked ? [...this.pageIds] : [] },
               selectBooked(){ this.sel = [...new Set([...this.sel, ...this.bookedIds])] } }">

    {{-- Status slicer.

         The dropdown can only say one thing at a time, and the owner's day is
         spent bouncing between the same handful of queues — so those get a
         pill each, with a live count, one click away. "Multi" changes what a
         click means: off, a pill REPLACES the filter (the dropdown's
         behaviour); on, it ADDS to it, which is the only way to watch Pending
         and Processing side by side. Which statuses get a pill is the owner's
         call, editable right here. --}}
    @php
        // Carried through every pill so a filter click never silently drops
        // the search term or bounces you out of Trash.
        $base = array_filter([
            'q' => $search,
            'trashed' => $trashed ? 1 : null,
        ], fn ($v) => filled($v)) + (($window ?? null) ? $window->queryParams() : []);

        // Anything currently filtered on gets a pill whether it is pinned or
        // not. Without this, landing on the default Processing queue with
        // Processing unpinned lit up no pill at all — the row said "All" was
        // off and named nothing that was on.
        $pillKeys = $quickFilters;
        foreach ($selectedStatuses as $active) {
            if (! in_array($active, $pillKeys, true)) {
                $pillKeys[] = $active;
            }
        }

        // Both destinations are worked out server-side so the pills stay plain
        // links: the href is the single-select one, and Alpine swaps in the
        // additive one only while "Multi" is on. Nothing here needs JS to work.
        $pillHref = function (string $key) use ($base, $selectedStatuses) {
            $toggled = in_array($key, $selectedStatuses, true)
                ? array_values(array_diff($selectedStatuses, [$key]))
                : [...$selectedStatuses, $key];

            return [
                'single' => route('admin.orders.index', $base + ['status' => $key]),
                // Untoggling the last pill has to say "all" out loud — an empty
                // status means "use the default", which would snap back to
                // Processing instead of clearing.
                'multi' => route('admin.orders.index', $base + ['status' => $toggled ? implode(',', $toggled) : 'all']),
            ];
        };
        $multiSelected = count($selectedStatuses) > 1;
    @endphp
    @if($window ?? null)
        {{-- Opened from a dashboard card: only orders placed in its window. --}}
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-lg border border-gold-200 bg-gold-50 px-3 py-2 text-sm">
            <span>Orders placed <strong>{{ \Illuminate\Support\Str::lower($window->label) }}</strong></span>
            <a href="{{ route('admin.orders.index', array_filter(['q' => $search, 'trashed' => $trashed ? 1 : null, 'status' => request('status')])) }}" class="ml-auto text-gold-700 hover:underline">Show all dates</a>
        </div>
    @endif
    <div class="grid xl:grid-cols-[1fr_320px] gap-5 items-start">
    <div class="min-w-0">

    <div class="card"
         {{-- Read in init(), inside a try: localStorage THROWS outright when site
              data is blocked, and an x-data that throws leaves the component
              dead — which is the one state where the pills must still work. --}}
         x-data="{ multi: false, init() { try { this.multi = localStorage.getItem('orderStatusMulti') === '1' } catch (e) {} } }">
    <div class="lst-tabs lst-tabs-tools"
         {{-- On a phone the tab that is on can sit past the edge: bring it in. --}}
         x-init="$nextTick(() => { const on = $el.querySelector('.is-on'); if (on) $el.scrollLeft = Math.max(0, on.offsetLeft + on.offsetWidth + 16 + parseFloat(getComputedStyle($el).paddingRight) - $el.clientWidth) })">

        @php $allOn = $selectedStatuses === []; @endphp
        <a href="{{ route('admin.orders.index', $base + ['status' => 'all']) }}"
           class="lst-tab{{ $allOn ? ' is-on' : '' }}" @if($allOn) aria-current="page" @endif>
            All <span>{{ $statusCounts->sum() }}</span>
        </a>

        @foreach($pillKeys as $key)
            @php $on = in_array($key, $selectedStatuses, true); $href = $pillHref($key); @endphp
            <a href="{{ $href['single'] }}" :href="multi ? @js($href['multi']) : @js($href['single'])"
               class="lst-tab{{ $on ? ' is-on' : '' }}" @if($on) aria-current="page" @endif>
                {{ $statuses[$key] }}
                <span>{{ $statusCounts[$key] ?? 0 }}</span>
            </a>
        @endforeach

    </div>
    <div class="lst-bar">
        <form method="GET" class="lst-form">
            {{-- Without this, searching or changing the status from inside Trash
                 dropped ?trashed and dumped you back into the live list. --}}
            @if($trashed)<input type="hidden" name="trashed" value="1">@endif
            <div class="lst-search">
                <x-admin.icon name="search" />
                <input name="q" type="search" value="{{ $search }}" placeholder="Order number, name or phone" aria-label="Search orders" class="input" enterkeyhint="search">
            </div>
            <select name="status" onchange="submitForm(this.form)" aria-label="Status" class="input lst-status" style="width: auto; max-width: 11rem">
                @if($multiSelected)
                    {{-- The tabs can express a set this dropdown cannot. Say so,
                         rather than letting it read "All statuses" while the table
                         is showing two. --}}
                    <option value="{{ implode(',', $selectedStatuses) }}" selected>{{ count($selectedStatuses) }} statuses selected</option>
                @endif
                {{-- "all" is spelled out because an empty value means "use the
                     default", which is Processing — the day's packing queue. --}}
                <option value="all" @selected(! $multiSelected && $status==='all')>All statuses</option>
                @foreach($statuses as $key => $label)
                    <option value="{{ $key }}" @selected(! $multiSelected && $status===$key)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="sr-only">Search</button>
        </form>
        @if($trashed)
            <a href="{{ route('admin.orders.index') }}" class="btn-outline whitespace-nowrap">← Back to active orders</a>
        @else
            <div class="lst-acts">
                <a href="{{ route('admin.orders.labels') }}" target="_blank" class="btn-outline whitespace-nowrap"
                   title="Labels for every order booked with the courier and still waiting to be handed over"><x-admin.icon name="printer" /> <span class="lst-word">Print all labels</span><span class="lst-short" aria-hidden="true">Labels</span></a>
                <a href="{{ route('admin.orders.cards') }}" target="_blank" class="btn-outline whitespace-nowrap"
                   title="Thank-you cards for every order currently being packed"><x-admin.icon name="heart" /> Cards</a>
                <a href="{{ route('admin.orders.index', ['trashed' => 1]) }}" class="btn-outline whitespace-nowrap" title="Deleted orders"><x-admin.icon name="trash" /> <span class="lst-word">Trash</span>{{ $trashCount ? ' ('.$trashCount.')' : '' }}</a>
            </div>
        @endif
        {{-- Kept together at the right, so the popover opens leftwards from
             the edge and cannot run off a phone's screen. --}}
        <div class="lst-tools">
        <label class="inline-flex cursor-pointer select-none items-center gap-1.5 text-xs text-ink-700/60"
               title="Off: a pill replaces the filter. On: pills add up, so you can watch Pending and Processing together.">
            <input type="checkbox" x-model="multi"
                   @change="(() => { try { localStorage.setItem('orderStatusMulti', multi ? '1' : '0') } catch (e) {} })()"
                   class="rounded border-ink-300">
            Multi
        </label>

        <div class="relative" x-data="{ open: false, max: {{ $maxQuickFilters }}, picked: @js($quickFilters) }">
            <button type="button" @click="open = ! open"
                    class="text-xs text-ink-500 hover:text-ink-900 inline-flex items-center gap-1"
                    title="Choose which statuses are tabs" aria-label="Edit tabs"><x-admin.icon name="sliders" /> <span class="lst-word">Edit tabs</span></button>
            <div x-show="open" x-cloak @click.outside="open = false"
                 class="absolute right-0 top-full z-30 mt-2 w-60 rounded-lg border border-ink-200 bg-white p-3 shadow-lg">
                <p class="mb-2 text-xs text-ink-700/60">Pin up to {{ $maxQuickFilters }} statuses as pills.</p>
                <form action="{{ route('admin.orders.quick-filters') }}" method="POST">
                    @csrf
                    {{-- Held at the cap in the browser as well as on the server:
                         the server rejects one over the cap, but bouncing the owner off
                         to a validation error to say so is a worse answer than
                         greying the box out. --}}
                    @foreach($statuses as $key => $label)
                        <label class="flex items-center gap-2 py-1 text-sm"
                               :class="picked.length >= max && ! picked.includes('{{ $key }}') ? 'opacity-40' : ''">
                            <input type="checkbox" name="statuses[]" value="{{ $key }}" x-model="picked"
                                   :disabled="picked.length >= max && ! picked.includes('{{ $key }}')"
                                   class="rounded border-ink-300">
                            {{ $label }}
                        </label>
                    @endforeach
                    <button class="btn-primary mt-3 w-full py-1.5 text-xs">Save pills</button>
                </form>
            </div>
        </div>
        </div>
    </div>
    {{-- What the rows below add up to. The page, not the whole filter, so it
         always reconciles with what she can see and count. The courier wallet
         is here too: this is the screen orders are booked from, so a balance
         running dry belongs on it rather than one order deep. --}}
    <div class="lst-sum">
        <span><b>{{ number_format($pageTotals['orders']) }}</b> {{ \Illuminate\Support\Str::plural('order', $pageTotals['orders']) }}@if($orders->hasPages()) of {{ number_format($orders->total()) }}@endif</span>
        <span><b>{{ number_format($pageTotals['items']) }}</b> {{ \Illuminate\Support\Str::plural('item', $pageTotals['items']) }}</span>
        <span>Value <b>{{ money($pageTotals['value']) }}</b></span>
        @if(! $trashed && ($bookedOnPage = $orders->where('status', 'booked')->count()))
            <button type="button" class="font-medium text-gold-700 hover:underline" @click="selectBooked()"
                    title="Tick every order on this page that is Booked with courier">Select booked ({{ $bookedOnPage }})</button>
        @endif
        @if($courierBalance !== null)
            @php $lowBalance = $courierBalance < 500; @endphp
            <span class="ml-auto inline-flex items-center gap-1.5 {{ $lowBalance ? 'text-red-700' : '' }}">
                <x-admin.icon name="wallet" /> Courier balance <b class="{{ $lowBalance ? '!text-red-700' : '' }}">৳{{ number_format($courierBalance, 0) }}</b>
                @if($lowBalance)<span>· low, top up Steadfast before booking more parcels</span>@endif
            </span>
        @endif
    </div>

    <div class="overflow-x-auto">
        <table class="ol w-full text-sm">
            <thead class="text-left">
                <tr>
                    <th><input type="checkbox" :checked="allChecked" @change="toggleAll($event)" aria-label="Select every order on this page"></th>
                    <th>Order</th><th>Customer</th><th>Products</th>
                    @if($bdCourierOn)
                        <th title="This customer's delivery record across every courier (BDCourier)">Courier History</th>
                    @endif
                    <th class="text-right">Total</th><th>Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($orders as $order)
                    @php
                        $repeat = ($orderCounts[$order->customer_phone] ?? 1) > 1;
                        $booked = $order->shipment && $order->shipment->consignment_id;
                        // Read off the stored shipment row (already eager-loaded) —
                        // never the live API, or a page of 20 orders would fire 20
                        // courier calls. The webhook and Refresh keep it current.
                        $courierRaw = $order->courierStatus();
                        [$courierLabel, , $courierTone] = \App\Services\SteadfastService::describeStatus($courierRaw, forStaff: true);
                        $locked = $order->isStatusLocked();
                        $courierTones = [
                            'green' => 'bg-green-100 text-green-700',
                            'amber' => 'bg-amber-100 text-amber-700',
                            'red' => 'bg-red-100 text-red-700',
                            'gold' => 'bg-gold-100 text-gold-700',
                            'ink' => 'bg-ink-100 text-ink-700',
                        ];
                        // BDCourier reputation, from cache only — never fetched on a page view.
                        $bdRow = $bdHistory[$order->customer_phone] ?? null;
                    @endphp
                    <tr class="{{ $trashed ? 'opacity-70' : 'cursor-pointer' }}" @unless($trashed) onclick="window.location='{{ route('admin.orders.show', $order) }}'" @endunless>
                        <td class="ol-c-pick" onclick="event.stopPropagation()">
                            <input type="checkbox" value="{{ $order->id }}" x-model.number="sel" aria-label="Select order {{ $order->order_number }}">
                        </td>
                        <td class="ol-c-no">
                            <span class="ol-no">{{ $order->order_number }}</span>@if($repeat)<span class="ol-back" title="Returning customer: {{ $orderCounts[$order->customer_phone] }} orders in all"><x-admin.icon name="repeat" /><span class="sr-only">Returning customer</span></span>@endif
                            <div class="ol-sub">{{ store_time($order->created_at)->format('d M, g:i a') }}</div>
                        </td>
                        <td class="ol-c-who">
                            <div class="flex items-center gap-2">
                                <div class="min-w-0">
                                    <div class="truncate font-medium">{{ $order->customer_name }}</div>
                                    <div class="ol-sub">{{ $order->customer_phone }}</div>
                                </div>
                                <span class="ol-reach ml-auto">
                                @if($tel = tel_link($order->customer_phone))
                                    {{-- stopPropagation: the row itself opens the order. --}}
                                    <a href="{{ $tel }}" onclick="event.stopPropagation()" title="Call {{ $order->customer_name }}">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.24.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2Z"/>
                                        </svg>
                                    </a>
                                @endif
                                @if($wa = wa_link($order->customer_phone, $waMessage($order)))
                                    <a href="{{ $wa }}" target="_blank" rel="noopener" onclick="event.stopPropagation()"
                                       class="is-wa"
                                       title="WhatsApp {{ $order->customer_name }}">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.18 8.18 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.83 2.42a8.19 8.19 0 0 1 2.41 5.83c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.13-.16.24-.64.8-.79.97-.14.16-.29.18-.54.06-.25-.13-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.15.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.11-.22-.17-.47-.29Z"/>
                                        </svg>
                                    </a>
                                @endif
                                </span>
                            </div>
                        </td>
                        {{-- What was ordered, at a glance: the ordered size/colour's own
                             photo when it has one, the product's otherwise. --}}
                        <td class="ol-c-items">
                            @php
                                $thumbs = $order->items;
                                $shown = $thumbs->take(4);
                            @endphp
                            <div class="flex items-center gap-1">
                                @foreach($shown as $ti)
                                    @php $tImg = $ti->variant?->image?->url ?? $ti->product?->thumbnail; @endphp
                                    <span class="relative w-9 h-9 rounded-md bg-ink-100 overflow-hidden shrink-0 ring-1 ring-ink-100"
                                          title="{{ $ti->name }}{{ $ti->attributes ? ' ('.collect($ti->attributes)->implode(', ').')' : '' }} × {{ $ti->quantity }}">
                                        @if($tImg)
                                            <img src="{{ $tImg }}" alt="{{ $ti->name }}" class="w-full h-full object-cover" loading="lazy">
                                        @else
                                            <span class="grid h-full w-full place-items-center text-[9px] text-ink-700/40">?</span>
                                        @endif
                                        @if($ti->quantity > 1)
                                            <span class="absolute bottom-0 right-0 rounded-tl bg-ink-900/75 px-1 text-[9px] font-semibold leading-tight text-white">×{{ $ti->quantity }}</span>
                                        @endif
                                    </span>
                                @endforeach
                                @if($thumbs->count() > $shown->count())
                                    <span class="text-[11px] text-ink-700/50 pl-0.5" title="{{ $thumbs->slice(4)->pluck('name')->implode(', ') }}">+{{ $thumbs->count() - $shown->count() }}</span>
                                @endif
                                <span class="ol-sub pl-1">{{ $order->items_count }} {{ \Illuminate\Support\Str::plural('item', $order->items_count) }}</span>
                                @if($thumbs->contains('is_preorder', true))<span class="badge bg-blue-100 text-blue-700 text-[10px]" title="{{ $thumbs->where('is_preorder', true)->map(fn ($i) => $i->name.($i->attributes ? ' ('.collect($i->attributes)->implode(', ').')' : ''))->implode(', ') }}">Pre-order</span>@endif
                            </div>
                        </td>
                        @if($bdCourierOn)
                            <td class="ol-c-history whitespace-nowrap">
                                @if($bdRow)
                                    <span class="badge {{ $courierTones[$bdRow['risk']['tone']] ?? 'bg-ink-100 text-ink-700' }} text-[10px]"
                                          title="{{ $bdRow['risk']['note'] }}">{{ $bdRow['risk']['label'] }}</span>
                                    @if(($bdRow['summary']['total_parcel'] ?? 0) > 0)
                                        <div class="text-[11px] text-ink-700/60 mt-0.5">
                                            {{ $bdRow['summary']['success_ratio'] }}%
                                            <span class="text-ink-700/35">· {{ $bdRow['summary']['success_parcel'] }}/{{ $bdRow['summary']['total_parcel'] }}</span>
                                        </div>
                                    @endif
                                    @if(! empty($bdRow['reports']))
                                        <div class="text-[10px] text-red-700 mt-0.5" title="{{ count($bdRow['reports']) }} fraud report(s)"><x-admin.icon name="alert" /> {{ count($bdRow['reports']) }} report(s)</div>
                                    @endif
                                    @if($bdRow['stale'] ?? false)
                                        {{-- Shown rather than hidden: a paid-for answer from months ago
                                             still says whether the number takes parcels. Dated so nobody
                                             mistakes it for today's. --}}
                                        <div class="text-[10px] text-ink-700/40 mt-0.5"
                                             title="Older than {{ \App\Services\BdCourierService::FRESH_HOURS }} hours — select the row and re-check for current figures">{{ \Illuminate\Support\Carbon::parse($bdRow['checked_at'])->diffForHumans(short: true) }}</div>
                                    @endif
                                @elseif($repeat)
                                    <span class="text-xs text-ink-700/35" title="Returning customer — new orders are not checked automatically. Select the row and press “Check courier history” to look them up.">Repeat buyer</span>
                                @else
                                    <span class="text-xs text-ink-700/35" title="Select orders and press “Check courier history”">Not checked</span>
                                @endif
                            </td>
                        @endif
                        <td class="ol-c-total text-right whitespace-nowrap">
                            <div class="font-medium tabular-nums">{{ money($order->total) }}</div>
                            {{-- Where it came from. An order the AI assistant took is
                                 called out so it can be checked before it is booked. --}}
                            <div class="ol-sub">
                                @if($order->source === 'chat')<span class="font-semibold text-gold-700" title="Taken by the AI assistant in chat">AI chat</span>@endif
                                @if($order->source_channel)<span title="{{ $order->source_campaign ? 'Campaign: '.$order->source_campaign : ($order->source_referrer ?: '') }}">{{ \App\Support\TrafficSource::label($order->source_channel) }}</span>@endif
                            </div>
                        </td>
                        <td class="ol-c-status" onclick="event.stopPropagation()">
                            @if($trashed)
                                <div class="flex items-center gap-3">
                                    <form action="{{ route('admin.orders.restore', $order) }}" method="POST">@csrf<button class="text-xs font-medium text-emerald-700 hover:underline"><x-admin.icon name="repeat" /> Restore</button></form>
                                    <form action="{{ route('admin.orders.force-delete', $order) }}" method="POST" onsubmit="return confirm('Permanently delete order {{ $order->order_number }}? This cannot be undone.')">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Delete forever</button></form>
                                </div>
                            @else
                                @if($locked)
                                    {{-- Courier confirmed delivery: goods gone, COD collected, status final. --}}
                                    <select disabled
                                            class="st st-{{ $order->status }}" aria-label="Status"
                                            title="Locked — the courier confirmed delivery.">
                                        <option>{{ $statuses[$order->status] ?? $order->status }}</option>
                                    </select>
                                    <div class="ol-sub"><x-admin.icon name="lock" /> confirmed by courier</div>
                                @else
                                    <form action="{{ route('admin.orders.status', $order) }}" method="POST">
                                        @csrf
                                        <select name="status" onchange="submitForm(this.form)"
                                                class="st st-{{ $order->status }}" aria-label="Status of order {{ $order->order_number }}">
                                            @foreach($statuses as $key => $label)
                                                <option value="{{ $key }}" @selected($order->status==$key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif
                            @endif
                            {{-- What Steadfast last said about the parcel, off the
                                 stored shipment. --}}
                            @if(! $locked && filled($courierRaw))
                                <div class="ol-sub" title="Steadfast: {{ $courierRaw }}{{ $booked ? ' · parcel '.$order->shipment->consignment_id : '' }}">
                                    <span class="{{ ['green' => 'text-green-700', 'amber' => 'text-amber-700', 'red' => 'text-red-700'][$courierTone] ?? '' }}"><x-admin.icon name="truck" /> {{ $courierLabel }}</span>
                                </div>
                            @elseif(! $locked && $booked)
                                <div class="ol-sub" title="Booked, no status yet"><x-admin.icon name="truck" /> {{ $order->shipment->consignment_id }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $bdCourierOn ? 7 : 6 }}" class="ol-c-none px-4 py-10 text-center text-ink-700/50">No orders found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>
    {{-- Bulk action bar (active orders only) --}}
    @unless($trashed)
    <div x-show="sel.length" x-cloak
         class="lst-bulk">
        <span class="px-1 font-semibold"><span x-text="sel.length"></span> selected</span>

        <form action="{{ route('admin.orders.bulk-shipped') }}" method="POST" class="inline-flex items-center gap-2"
              x-show="selBooked.length"
              onsubmit="return confirm('Mark the selected Booked-with-courier orders as Shipped?')">
            @csrf
            <template x-for="id in selBooked" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button class="btn-primary text-xs"><x-admin.icon name="box" /> Mark <span x-text="selBooked.length"></span> shipped</button>
            <label class="flex items-center gap-1 text-xs" title="Sends each customer the order_shipped SMS">
                <input type="checkbox" name="notify" value="1"> SMS customers
            </label>
        </form>

        <form action="{{ route('admin.orders.bulk-steadfast') }}" method="POST" class="inline"
              onsubmit="return confirm('Send the selected orders to Steadfast? Orders already booked are skipped.')">
            @csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button class="btn-primary text-xs"><x-admin.icon name="truck" /> Send to Steadfast</button>
        </form>

        @if($bdCourierOn)
            <form action="{{ route('admin.orders.bulk-courier-check') }}" method="POST" class="inline"
                  onsubmit="return confirm('Look up courier history for the selected customers? Numbers already checked in the last 48 hours are skipped, and repeats count once — so this usually costs fewer credits than orders selected.')">
                @csrf
                <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                <button class="btn-outline text-xs"><x-admin.icon name="search" /> Check courier history</button>
            </form>
        @endif

        <button type="button" class="btn-outline text-xs"
                @click="window.open('{{ route('admin.orders.labels') }}?ids=' + sel.join(','), '_blank')">
            <x-admin.icon name="printer" /> Print labels
        </button>

        <button type="button" class="btn-outline text-xs"
                @click="window.open('{{ route('admin.orders.cards') }}?ids=' + sel.join(','), '_blank')">
            <x-admin.icon name="heart" /> Print thank-you cards
        </button>

        <form action="{{ route('admin.orders.merge') }}" method="POST" class="inline"
              onsubmit="return confirm('Merge the selected orders into one? This combines their items under the earliest order number and removes the others.')">
            @csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button class="btn-outline text-xs" x-show="sel.length >= 2"><x-admin.icon name="link" /> Merge orders</button>
        </form>

        <form action="{{ route('admin.orders.bulk-delete') }}" method="POST" class="inline"
              onsubmit="return confirm('Move the selected order(s) to Trash? Stock from non-cancelled orders is returned to inventory. You can restore them from Trash.')">
            @csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button class="btn-outline text-xs"><x-admin.icon name="trash" /> Delete</button>
        </form>

        <button type="button" class="ml-auto px-2 opacity-75 hover:opacity-100" @click="sel = []">Clear</button>
    </div>
    @endunless

    <div class="mt-6">{{ $orders->links() }}</div>
    </div>

    {{-- Fulfilment queue: the pieces inside whatever the list is showing. --}}
    <aside class="card p-4 xl:sticky" style="top: 4.5rem">
        <div class="flex items-center justify-between gap-2 mb-1">
            <h2 class="font-semibold">To prepare · {{ $queueLabel }}</h2>
            <span class="badge bg-amber-100 text-amber-700 text-[10px] shrink-0">{{ $processingItems->sum('qty') }} units</span>
        </div>
        <p class="text-xs text-ink-700/50 mb-3">
            Still to pack across the orders this filter is showing{{ $search !== '' ? ', matching your search' : '' }} —
            delivered parcels left out.
        </p>
        @forelse($processingItems as $it)
            @php
                $pp = $it->product_id ? ($processingProducts[$it->product_id] ?? null) : null;
                $ppVariants = $pp?->has_variants ? $pp->variants : collect();
                // A sized product with no sizes left has nothing safe to quick-edit.
                $canProducts ??= (bool) auth()->user()?->canAccess('products');
                $ppQuick = $canProducts && $pp && (! $pp->has_variants || $ppVariants->isNotEmpty());
                $ppTracks = $pp && ($pp->has_variants || $pp->manage_stock);
            @endphp
            <div class="py-2 border-b border-ink-50 last:border-0 text-sm"
                 x-data="{ open: false, stock: {{ $ppTracks ? (int) $pp->stock_quantity : 'null' }} }"
                 @product-saved="if (stock !== null) stock = $event.detail.product_stock ?? $event.detail.stock_quantity">
                <div class="flex items-start gap-2.5">
                    <span class="w-10 h-10 rounded-md bg-ink-100 overflow-hidden shrink-0">
                        @if($it->product_id && ($processingImages[$it->product_id] ?? null))
                            <img src="{{ $processingImages[$it->product_id] }}" alt="" class="w-full h-full object-cover" loading="lazy">
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        @if($pp && $canProducts)
                            <a href="{{ route('admin.products.edit', $pp) }}" target="_blank" rel="noopener"
                               class="block truncate hover:text-gold-700 hover:underline" title="Open this product's editor in a new tab">{{ $it->name }}</a>
                        @else
                            <div class="truncate">{{ $it->name }}</div>
                        @endif
                        <div class="text-[11px] text-ink-700/45">
                            @if($it->product_id)ID #{{ $processingSerials[$it->product_id] ?? $it->product_id }}@else (deleted) @endif
                            · {{ $it->orders }} order{{ $it->orders > 1 ? 's' : '' }}
                        </div>
                        @if($pp)
                            <div class="text-[11px] mt-0.5 flex flex-wrap items-center gap-x-2">
                                @if($ppTracks)
                                    <span :class="stock > 0 ? 'text-green-700' : 'text-red-600'"
                                          x-text="stock > 0 ? stock + ' in stock' : 'Out of stock'">{{ $pp->stock_quantity > 0 ? $pp->stock_quantity.' in stock' : 'Out of stock' }}</span>
                                @endif
                                @if($pp->status !== 'published')<span class="text-ink-700/50 capitalize">· {{ $pp->status }}</span>@endif
                                @if($ppQuick)
                                    <button type="button" @click="open = !open" class="text-gold-700 hover:underline"
                                            x-text="open ? 'Close' : 'Quick edit'">Quick edit</button>
                                @endif
                            </div>
                        @endif
                    </div>
                    <span class="shrink-0 font-semibold tabular-nums">×{{ $it->qty }}</span>
                </div>
                @if($ppQuick)
                    <div x-show="open" x-cloak class="mt-2 rounded-md bg-ink-50/70 p-2.5 space-y-2.5">
                        @if($pp->has_variants)
                            @foreach($ppVariants as $ppv)
                                @include('admin.products._quick-form', ['product' => $pp, 'variant' => $ppv])
                            @endforeach
                        @else
                            @include('admin.products._quick-form', ['product' => $pp, 'variant' => null])
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-ink-700/50">
                @if($queueLabel === 'Delivered')
                    Every parcel here is delivered — nothing left to pack.
                @else
                    Nothing left to pack in {{ $queueLabel }}.
                @endif
            </p>
        @endforelse
    </aside>
    </div>
</div>
@endsection
