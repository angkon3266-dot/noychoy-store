@extends('layouts.admin')
@section('title', 'Customers')
@section('heading', 'Customers')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
@php
    $nextBatch = min($courier['batchSize'], $courier['unchecked']);
    $batchRunning = (bool) ($courier['batch']['running'] ?? false);
@endphp
<div class="lst-scroll flex flex-wrap items-center justify-end gap-2 mb-3">
    {{-- The birthdays page is built alongside this one; the button waits for its route. --}}
    @if(\Illuminate\Support\Facades\Route::has('admin.customers.occasions'))
        <a href="{{ route('admin.customers.occasions') }}" class="btn-outline text-sm"><x-admin.icon name="cake" /> Birthdays &amp; anniversaries</a>
    @endif
    <a href="{{ route('admin.customers.blocked') }}" class="btn-outline text-sm"><x-admin.icon name="ban" /> Blocked numbers</a>
    <a href="{{ route('admin.customers.wallets') }}" class="btn-outline text-sm"><x-admin.icon name="wallet" /> Wallets</a>
    <a href="{{ route('admin.customers.outreach.templates') }}" class="btn-outline text-sm"><x-admin.icon name="chat" /> Message templates</a>
    <a href="{{ route('admin.customers.all-offers') }}" class="btn-outline text-sm inline-flex items-center gap-1.5">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
        Member offers
    </a>

    {{-- Courier lookups in batches (owner, 2026-09-17). She chose "Batches
         when I click" over checking all 670 customers automatically: every
         lookup is a paid BDCourier credit, so one press looks up at most
         fifty never-checked customers, biggest spenders first, and says what
         it will cost before it starts. --}}
    @if(! $courier['configured'])
        <span class="text-xs text-ink-700/50">BDCourier is not set up — add the API key under Admin → Integrations to check customers.</span>
        <button type="button" class="btn-outline text-sm" disabled><x-admin.icon name="search" /> Check next {{ $courier['batchSize'] }} customers</button>
    @else
        <form action="{{ route('admin.customers.courier-batch') }}" method="POST"
              onsubmit="return confirm('Look up courier history for the next {{ $nextBatch }} customers who have never been checked, biggest spenders first? Uses up to {{ $nextBatch }} BDCourier credits.')">
            @csrf
            <button class="btn-outline text-sm" @disabled($batchRunning || $nextBatch === 0)
                    title="{{ $batchRunning ? 'A batch is already running — wait for it to finish.' : ($nextBatch === 0 ? 'Every customer with a phone number has been checked.' : 'Looks up the next '.$nextBatch.' never-checked customers on BDCourier, one credit each.') }}">
                <x-admin.icon name="search" /> Check next {{ $courier['batchSize'] }} customers
                <span class="text-xs font-normal text-ink-700/55 tabular-nums">{{ number_format($courier['unchecked']) }} unchecked</span>
            </button>
        </form>
    @endif
</div>
{{-- Credit just added from a row: tell them on WhatsApp, message already
     written (as on the Wallets page). Nothing is sent until she presses send. --}}
@if(($sent = session('wallet_whatsapp')) && ($sent['url'] ?? null))
    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm">
        <span class="text-green-800">Let {{ $sent['phone'] }} know about the credit:</span>
        <a href="{{ $sent['url'] }}" target="_blank" rel="noopener"
           class="inline-flex items-center gap-1.5 rounded-md bg-green-600 px-3 py-1.5 font-medium text-white hover:bg-green-700"><x-admin.icon name="chat" /> Message on WhatsApp</a>
    </div>
@endif
{{-- Bulk credit just added: a prefilled WhatsApp for each number. Each
     opens her WhatsApp; she presses send. Crossed off once clicked. --}}
@if(($bulkSent = session('wallet_whatsapp_bulk')) && count($bulkSent))
    <details class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm" open>
        <summary class="cursor-pointer font-medium text-green-800">Tell {{ count($bulkSent) }} {{ count($bulkSent) === 1 ? 'customer' : 'customers' }} about the credit on WhatsApp</summary>
        <ul class="mt-2 grid sm:grid-cols-2 lg:grid-cols-3 gap-1.5">
            @foreach($bulkSent as $row)
                <li x-data="{ done: false }" class="flex items-center justify-between gap-2 rounded border border-green-100 bg-white px-2.5 py-1.5">
                    <span class="min-w-0 truncate" :class="done && 'line-through opacity-50'">{{ $row['name'] ?: $row['phone'] }} <span class="text-xs text-ink-700/50">· {{ $row['balance'] }}</span></span>
                    @if($row['url'])
                        <a href="{{ $row['url'] }}" target="_blank" rel="noopener" @click="done = true"
                           class="shrink-0 rounded bg-green-600 px-2 py-0.5 text-xs font-medium text-white hover:bg-green-700">WhatsApp</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
{{-- Analytics --}}
<div class="stats grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    <div class="card p-4"><div class="text-xs text-ink-700/50">Total customers</div><div class="text-2xl font-semibold">{{ number_format($analytics['total']) }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">Repeat buyers</div><div class="text-2xl font-semibold">{{ number_format($analytics['repeat']) }}</div><div class="text-xs text-ink-700/40">{{ $analytics['total'] ? round($analytics['repeat']/$analytics['total']*100) : 0 }}% of base</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">Avg. spend</div><div class="text-2xl font-semibold">{{ money($analytics['avg_spend']) }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">Lifetime revenue</div><div class="text-2xl font-semibold">{{ money($analytics['lifetime']) }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">Registered members</div><div class="text-2xl font-semibold">{{ number_format($analytics['members']) }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">New this month</div><div class="text-2xl font-semibold">{{ number_format($analytics['new_month']) }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-700/50">Blacklisted</div><div class="text-2xl font-semibold text-red-600">{{ number_format($analytics['blacklisted']) }}</div></div>
</div>

<form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
    {{-- Searching from inside a tier stays inside that tier. --}}
    @if($courier['active'])<input type="hidden" name="tier" value="{{ $courier['active'] }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Name, phone or email…" class="input py-2 w-56">
    <select name="sort" onchange="submitForm(this.form)" class="input py-2">
        <option value="spend" @selected($sort=='spend')>Top spenders</option>
        <option value="orders" @selected($sort=='orders')>Most orders</option>
        <option value="recent" @selected($sort=='recent')>Recently ordered</option>
        <option value="points" @selected($sort=='points')>Most points</option>
        <option value="parcels" @selected($sort=='parcels')>Most parcels</option>
        <option value="name" @selected($sort=='name')>Name (A–Z)</option>
    </select>
    <input name="min_spend" value="{{ request('min_spend') }}" type="number" min="0" placeholder="Min spend ৳" class="input py-2 w-32">
    <input name="min_orders" value="{{ request('min_orders') }}" type="number" min="0" placeholder="Min orders" class="input py-2 w-28">
    <label class="flex items-center gap-1.5 text-sm px-1"><input type="checkbox" name="repeat" value="1" onchange="submitForm(this.form)" @checked(request('repeat'))> Repeat</label>
    <label class="flex items-center gap-1.5 text-sm px-1"><input type="checkbox" name="members" value="1" onchange="submitForm(this.form)" @checked(request('members'))> Members</label>
    <label class="flex items-center gap-1.5 text-sm px-1"><input type="checkbox" name="has_email" value="1" onchange="submitForm(this.form)" @checked(request('has_email'))> Has email</label>
    <label class="flex items-center gap-1.5 text-sm px-1"><input type="checkbox" name="has_points" value="1" onchange="submitForm(this.form)" @checked(request('has_points'))> Has points</label>
    <label class="flex items-center gap-1.5 text-sm px-1"><input type="checkbox" name="lapsed" value="1" onchange="submitForm(this.form)" @checked(request('lapsed'))> Lapsed 30d+</label>
    <label class="flex items-center gap-1.5 text-sm px-1" title="Hide customers sent a WhatsApp or SMS from here in the last 7 days"><input type="checkbox" name="unmessaged" value="1" onchange="submitForm(this.form)" @checked(request('unmessaged'))> Not messaged 7d</label>
    <button class="btn-outline">Filter</button>
    <a href="{{ route('admin.customers.export', request()->query()) }}" class="btn-outline ml-auto"><x-admin.icon name="download" /> Export Excel</a>
    <a href="{{ route('admin.customers.import') }}" class="btn-outline"><x-admin.icon name="upload" /> Import CSV</a>
</form>

{{-- Batch progress. A batch runs in the background for a few minutes, so the
     banner asks the server how far it has got every few seconds rather than
     leaving the owner to guess — and stops asking once it is done, or once
     the page it sat on has been swapped away. --}}
@if($batch = $courier['batch'])
    @php
        $bannerTones = [
            'info' => 'border-gold-200 bg-gold-50 text-gold-800',
            'success' => 'border-green-200 bg-green-50 text-green-800',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
            'error' => 'border-red-200 bg-red-50 text-red-800',
        ];
    @endphp
    <div x-data="{
            b: @js($batch),
            tones: @js($bannerTones),
            get toneClasses() {
                return Object.fromEntries(Object.entries(this.tones).map(([tone, classes]) => [classes, this.b.tone === tone]));
            },
            init() { if (this.b.running) this.poll(); },
            poll() {
                setTimeout(async () => {
                    if (! this.$el.isConnected) return;
                    try {
                        const res = await fetch(@js(route('admin.customers.courier-batch.status')), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        const data = res.ok ? await res.json() : null;
                        if (data && data.id) this.b = data;
                    } catch (e) { /* a blip — the next tick asks again */ }
                    if (this.b.running) this.poll();
                }, 4000);
            },
         }"
         :class="toneClasses"
         class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-4 py-2.5 text-sm {{ $bannerTones[$batch['tone']] ?? $bannerTones['info'] }}"
         role="status" aria-live="polite">
        <span x-text="b.message">{{ $batch['message'] }}</span>
        <a href="{{ request()->fullUrl() }}" x-show="b.finished" @style(['display: none' => ! $batch['finished']])
           class="font-medium underline">Refresh the list</a>
    </div>
@endif

{{-- Courier value slicer (owner, 2026-09-17): "categorise them by colour code
     too and add a slicer on the customer section to quickly navigate".

     Tiered by the TOTAL parcels a number has sent with every courier, the
     owner's pick. Counts come from one grouped query over whatever the
     filters above are showing, but never the tier itself — a pill keeps its
     own total while another is on. Each pill carries the rest of the query
     string, so a click never drops the search, the sort or a ticked box. --}}
@php
    $pillQuery = request()->except(['tier', 'page']);
    $pillBase = 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-3 py-1.5 text-sm font-medium transition hover:opacity-90';
    $pillOn = 'ring-2 ring-gold-500 shadow-sm';
    $tierCounts = $courier['counts'];
    $activeTier = $courier['active'];
@endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    <span class="mr-1 text-xs font-medium uppercase tracking-wide text-ink-700/50">Courier parcels</span>
    <a href="{{ route('admin.customers.index', $pillQuery) }}" @if($activeTier === null) aria-current="true" @endif
       class="{{ $pillBase }} border-ink-200 bg-white text-ink-700 {{ $activeTier === null ? $pillOn : '' }}">
        All <span class="tabular-nums opacity-70">{{ number_format($tierCounts['all']) }}</span>
    </a>
    <a href="{{ route('admin.customers.index', $pillQuery + ['tier' => \App\Support\CourierTier::UNCHECKED]) }}"
       @if($activeTier === \App\Support\CourierTier::UNCHECKED) aria-current="true" @endif
       title="Customers with a phone number that has never been looked up"
       class="{{ $pillBase }} border-dashed border-ink-300 bg-white text-ink-700/70 {{ $activeTier === \App\Support\CourierTier::UNCHECKED ? $pillOn : '' }}">
        Not checked <span class="tabular-nums opacity-70">{{ number_format($tierCounts['unchecked']) }}</span>
    </a>
    @foreach($courier['tiers'] as $key => $t)
        <a href="{{ route('admin.customers.index', $pillQuery + ['tier' => $key]) }}" @if($activeTier === $key) aria-current="true" @endif
           title="{{ $t['max'] === null ? number_format($t['min']).' or more' : number_format($t['min']).' to '.number_format($t['max'] - 1) }} parcels with all couriers"
           class="{{ $pillBase }} border-transparent {{ $t['badge'] }} {{ $activeTier === $key ? $pillOn : '' }}">
            {{ $t['label'] }} <span class="tabular-nums opacity-70">{{ number_format($tierCounts[$key]) }}</span>
        </a>
    @endforeach
    @if($tierCounts['no-phone'] > 0)
        <span class="text-xs text-ink-700/45">· {{ number_format($tierCounts['no-phone']) }} without a phone number</span>
    @endif
</div>

<div x-data="{ sel: [], showOffer: false, showWallet: false }" @outreach-queue-done.window="sel = []">
    {{-- Bulk personalised-offer bar --}}
    <div x-show="sel.length" x-cloak class="mb-4 rounded-lg border border-gold-200 bg-gold-50 p-4">
        <div class="flex flex-wrap items-center gap-3">
            <span class="text-sm font-medium"><span x-text="sel.length"></span> selected</span>
            <button type="button" @click="showOffer = !showOffer; showWallet = false" class="btn-primary py-2 text-sm"><x-admin.icon name="gift" /> Apply personalised offer</button>
            <button type="button" @click="showWallet = !showWallet; showOffer = false; $nextTick(() => showWallet && $refs.bulkAmount.focus())" class="btn-outline py-2 text-sm bg-white"><x-admin.icon name="wallet" /> Add wallet credit</button>
            {{-- Send queue (owner, 2026-12-12): one template + links, then step
                 through the ticked customers one by one in WhatsApp / SMS. --}}
            <button type="button" @click="$dispatch('outreach-queue', { ids: sel })"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#25D366] px-3 py-2 text-sm font-semibold text-white hover:brightness-95">
                <x-admin.icon name="chat" /> Message one by one
            </button>
            <button type="button" @click="sel = []" class="text-sm text-ink-700/60 hover:underline ml-auto">Clear</button>
        </div>
        {{-- The same credit for every ticked customer (owner, 2026-12-13). --}}
        <form x-show="showWallet" x-cloak action="{{ route('admin.customers.wallets.bulk') }}" method="POST"
              x-data="{ amount: '', money(n) { return '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 }); } }"
              @submit="if (! confirm('Add ' + money(amount) + ' wallet credit to each of the ' + sel.length + ' selected customers (' + money(amount * sel.length) + ' in all)?')) $event.preventDefault()"
              class="mt-3 grid sm:grid-cols-3 gap-2 border-t border-gold-200 pt-3">
            @csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <div>
                <label class="label text-xs" for="bulk-amount">Amount each ৳</label>
                <input id="bulk-amount" x-ref="bulkAmount" x-model.number="amount" name="amount" type="number" min="1" step="0.01" class="input w-full" required>
            </div>
            <div>
                <label class="label text-xs" for="bulk-min">Minimum spend ৳ <span class="font-normal text-ink-700/50">— blank = any order</span></label>
                <input id="bulk-min" name="min_spend" type="number" min="0" step="1" class="input w-full" placeholder="e.g. 2000">
            </div>
            <div>
                <label class="label text-xs" for="bulk-note">Note (optional)</label>
                <input id="bulk-note" name="note" class="input w-full" maxlength="200" placeholder="e.g. Eid gift">
            </div>
            <p class="sm:col-span-3 text-[11px] text-ink-700/60">Each customer's wallet gets this amount, and the minimum replaces any they already have. Customers without a phone number are left out. Afterwards you get a WhatsApp button for each.</p>
            <button class="btn-primary sm:col-span-3" :disabled="! amount">Add <span x-text="amount ? money(amount) : ''"></span> to <span x-text="sel.length"></span> customer(s)</button>
        </form>
        <form x-show="showOffer" x-cloak action="{{ route('admin.customers.bulk-offer') }}" method="POST" class="mt-3 grid sm:grid-cols-2 gap-2 border-t border-gold-200 pt-3">
            @csrf
            <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <input name="title" class="input" placeholder="Offer title (e.g. VIP 10% off) *" required>
            <input name="description" class="input" placeholder="Short description (optional)">
            <select name="type" class="input">
                @foreach(\App\Models\CustomerOffer::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <input name="value" type="number" step="0.01" class="input" placeholder="Value (% / ৳ / points)">
            <input name="code" class="input" placeholder="Code (optional)">
            <input name="expires_at" type="date" class="input">
            <textarea name="message" rows="2" class="input sm:col-span-2" placeholder="Message (optional) — used in the web push and SMS. Empty = auto-written from the title & reward."></textarea>
            <div class="sm:col-span-2 flex flex-wrap items-center gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="send_push" value="1" checked> <x-admin.icon name="bell" /> Send web push + bell notification</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="send_sms" value="1"> <x-admin.icon name="chat" /> Also send SMS <span class="text-xs text-ink-700/50">(uses SMS credits)</span></label>
            </div>
            <button class="btn-primary sm:col-span-2">Apply offer to <span x-text="sel.length"></span> customer(s)</button>
        </form>
    </div>

<div class="card overflow-x-auto">
    <table class="w-full min-w-[720px] text-sm">
        <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
            <tr><th class="px-3 py-3 w-8"></th><th class="px-4 py-3">Customer</th><th class="px-4 py-3" title="Parcels this number has sent with every courier (BDCourier), and how many were delivered">Courier</th><th class="px-4 py-3">Orders</th><th class="px-4 py-3">Spent</th><th class="px-4 py-3">Points</th><th class="px-4 py-3">Last order</th><th class="px-4 py-3">Type</th><th class="px-4 py-3"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody class="divide-y divide-ink-100">
            @forelse($customers as $c)
                <tr class="cursor-pointer hover:bg-ink-50" onclick="window.location='{{ route('admin.customers.show', $c) }}'">
                    <td class="px-3 py-3" onclick="event.stopPropagation()"><input type="checkbox" value="{{ $c->id }}" x-model.number="sel"></td>
                    <td class="px-4 py-3">
                        <div class="font-medium">{{ $c->name }} @if($c->blacklisted)<span class="badge bg-red-100 text-red-700 text-[10px]">Blacklisted</span>@endif</div>
                        <div class="text-xs text-ink-700/50">{{ $c->phone }}@if($c->email) · {{ $c->email }}@endif</div>
                        {{-- Last promotional message; a send from the composer updates it in place. --}}
                        <div x-data="{ l: @js(\App\Http\Controllers\Admin\OutreachController::lastLabel($c->lastOutreach)) }"
                             @outreach-logged.window="if ($event.detail.id === {{ $c->id }}) l = $event.detail.label"
                             x-show="l" @style(['display: none' => ! $c->lastOutreach])
                             class="mt-0.5 text-[10px] text-green-700" title="Last promotional message sent from here"><x-admin.icon name="chat" /> <span x-text="l">{{ \App\Http\Controllers\Admin\OutreachController::lastLabel($c->lastOutreach) }}</span></div>
                    </td>
                    {{-- The tier, in its colour, with the parcel count, and the
                         delivered rate beside it. Read from the stored lookup
                         only; "Check" is the one thing here that spends a
                         credit, and only when pressed. --}}
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($check = $c->courierCheck)
                            @php
                                $tier = \App\Support\CourierTier::forTotal((int) $check->total_parcel);
                                $delivery = \App\Support\CourierTier::delivery($check->success_ratio, (int) $check->total_parcel);
                            @endphp
                            <div class="flex items-center gap-1.5">
                                <span class="badge {{ $tier['badge'] }} text-[10px] tabular-nums" title="{{ $tier['label'] }} parcels">{{ number_format($check->total_parcel) }} parcels</span>
                                <span class="badge border bg-white {{ $delivery['classes'] }} text-[10px]" title="{{ $delivery['note'] }}">{{ $delivery['label'] }}</span>
                            </div>
                            @unless($check->isFresh(\App\Services\BdCourierService::FRESH_HOURS))
                                <div class="mt-0.5 text-[10px] text-ink-700/40" title="{{ store_time($check->checked_at)?->format('j M Y') }}">checked {{ $check->checked_at?->diffForHumans() }}</div>
                            @endunless
                        @elseif(blank($c->phone))
                            <span class="text-xs text-ink-700/35">No phone</span>
                        @else
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-ink-700/40">Not checked</span>
                                @if($courier['configured'])
                                    {{-- stopPropagation: the row itself opens the customer. --}}
                                    <form action="{{ route('admin.customers.courier-check', $c) }}" method="POST" onclick="event.stopPropagation()">
                                        @csrf
                                        <button class="rounded-full border border-ink-200 bg-white px-2 py-0.5 text-[11px] font-medium text-ink-700 hover:border-gold-300 hover:bg-gold-50"
                                                title="Look this number up on BDCourier — uses one credit">Check</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $c->total_orders }}</td>
                    <td class="px-4 py-3">{{ money($c->total_spent) }}</td>
                    <td class="px-4 py-3 text-gold-700">{{ number_format($c->points) }}</td>
                    <td class="px-4 py-3 text-ink-700/60">{{ store_time($c->last_order_at)?->format('d M Y') ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if($c->total_orders > 1)<span class="badge bg-violet-100 text-violet-700 text-[10px]"><x-admin.icon name="repeat" /> Repeat</span>@endif
                        @if($c->password)<span class="badge bg-gold-100 text-gold-800 text-[10px]">Member</span>@else<span class="badge bg-ink-100 text-ink-600 text-[10px]">Guest</span>@endif
                    </td>
                    {{-- A repeat buyer on the phone, straight into the order form
                         with her details filled in (owner, 2026-09-17: "add
                         option so I can create new order from customer list").
                         The click stops here so the row does not also open the
                         customer page underneath it. Blacklisted customers keep
                         the button; the form warns before anything is saved. --}}
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        {{-- Promotional message from a template (owner, 2026-12-12). --}}
                        @if($c->phone)
                            <button type="button" @click.stop="$dispatch('outreach', @js(\App\Http\Controllers\Admin\OutreachController::customerDetail($c)))"
                                    class="inline-flex items-center gap-1 rounded-lg border border-green-200 bg-green-50 px-2.5 py-1 text-xs font-medium text-green-800 hover:bg-green-100"
                                    title="WhatsApp or SMS from a template, with product / collection links">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.05.7C5.79.7.7 5.79.7 12.04c0 2 .52 3.95 1.52 5.67L.6 23.3l5.73-1.5a11.33 11.33 0 005.72 1.46h.01c6.25 0 11.34-5.09 11.34-11.34S18.3.7 12.05.7zm5.42 13.68c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49 2.47 1.07 2.97.86 3.5.8.57-.08 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.12-.27-.2-.57-.35z"/></svg>
                                Message
                            </button>
                        @endif
                        {{-- Wallet credit straight from the list (owner, 2026-12-13:
                             "add wallet money from top rather than going in the
                             customer profile"). Shows the balance when there is one. --}}
                        @if($c->phone)
                            @php $bal = (float) ($c->wallet?->balance ?? 0); $min = $c->wallet?->minSpend(); @endphp
                            <button type="button"
                                    @click.stop="$dispatch('wallet-topup', @js(['phone' => bd_phone($c->phone), 'name' => $c->name, 'balance' => money($bal), 'min' => $min]))"
                                    class="rounded-lg border px-2.5 py-1 text-xs font-medium {{ $bal > 0 ? 'border-green-200 bg-white text-green-700 hover:bg-green-50' : 'border-ink-200 bg-white text-ink-700 hover:border-gold-300 hover:bg-gold-50' }}"
                                    title="{{ $bal > 0 ? 'Wallet '.money($bal).($min !== null ? ', on orders of '.money($min).' or more' : '').' — add more' : 'Add wallet credit' }}">
                                <x-admin.icon name="wallet" /> {{ $bal > 0 ? money($bal) : 'Add' }}
                            </button>
                        @endif
                        <a href="{{ route('admin.orders.create', ['customer' => $c->id]) }}" onclick="event.stopPropagation()"
                           class="btn-outline py-1 text-xs whitespace-nowrap">+ New order</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="px-4 py-10 text-center text-ink-700/50">No customers found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $customers->links() }}</div>
</div>

{{-- Add wallet credit from a row. Posts to the Wallets page's own form
     handler, which comes back here with the WhatsApp offer above. --}}
<div x-data="{ open: false, w: {} }" @wallet-topup.window="w = $event.detail; open = true; $nextTick(() => $refs.amount.focus())"
     @keydown.escape.window="open = false" x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
    <div class="absolute inset-0 bg-black/50" @click="open = false"></div>
    <form action="{{ route('admin.customers.wallets.store') }}" method="POST" class="relative w-full max-w-md rounded-xl bg-white p-5 shadow-2xl space-y-3" role="dialog" aria-modal="true" aria-labelledby="topup-title">
        @csrf
        <input type="hidden" name="phone" :value="w.phone">
        <input type="hidden" name="direction" value="add">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="topup-title" class="font-semibold">Add wallet credit</h3>
                <div class="text-xs text-ink-700/55"><span x-text="w.name"></span> · <span x-text="w.phone"></span> · balance <span x-text="w.balance"></span></div>
            </div>
            <button type="button" @click="open = false" class="text-xl leading-none text-ink-700/50 hover:text-ink-900" aria-label="Close">&times;</button>
        </div>
        <div>
            <label class="label text-xs" for="topup-amount">Amount to add ৳</label>
            <input id="topup-amount" x-ref="amount" type="number" name="amount" min="1" step="0.01" class="input w-full" required>
        </div>
        <div>
            <label class="label text-xs" for="topup-min">Minimum spend ৳ <span class="font-normal text-ink-700/50">— blank = any order</span></label>
            <input id="topup-min" type="number" name="min_spend" min="0" step="1" class="input w-full" placeholder="e.g. 2000" :value="w.min ?? ''">
            <p class="mt-1 text-[11px] text-ink-700/55">The credit comes off automatically at checkout when the products come to at least this much. This replaces any minimum already on the wallet.</p>
        </div>
        <input name="note" class="input w-full" maxlength="200" placeholder="Why (optional) — e.g. Eid gift">
        <div class="flex justify-end gap-2 pt-1">
            <a :href="@js(route('admin.customers.wallets')) + '?phone=' + encodeURIComponent(w.phone || '')" class="btn-outline text-sm mr-auto">Take off / history</a>
            <button type="button" @click="open = false" class="btn-outline text-sm">Cancel</button>
            <button class="btn-primary text-sm">Add credit</button>
        </div>
    </form>
</div>

@include('admin.customers.partials.outreach-composer', [
    'outreachRows' => $customers->getCollection()->map(fn ($c) => \App\Http\Controllers\Admin\OutreachController::customerDetail($c))->values(),
])
@endsection
