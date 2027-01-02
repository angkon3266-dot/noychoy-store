@extends('layouts.admin')
@section('title', $order->po_number)
@section('heading', 'PO · '.$order->po_number)

@section('content')
<div class="flex flex-wrap items-center gap-3 mb-4">
    <span class="badge capitalize {{ $order->status === 'received' ? 'bg-green-100 text-green-700' : ($order->status === 'cancelled' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700') }}">{{ $order->statusLabel() }}</span>
    <form action="{{ route('admin.purchase-orders.status', $order) }}" method="POST" class="flex items-center gap-2">
        @csrf
        <select name="status" onchange="submitForm(this.form)" class="input py-1.5 text-sm">
            @foreach($statuses as $key => $label)
                <option value="{{ $key }}" @selected($order->status==$key)>{{ $label }}</option>
            @endforeach
        </select>
    </form>
    {{-- Share the PDF itself, as a file (owner, 2026-12-17): the phone's or
         Windows' share sheet hands it to WhatsApp, WeChat, Gmail… as an
         attachment. Where the browser can't share files it downloads instead. --}}
    <div class="ml-auto" x-data="poShare(@js(route('admin.purchase-orders.pdf', $order)), @js($order->po_number.'.pdf'), @js('Purchase order '.$order->po_number.' from '.store_name()))">
        <button type="button" class="btn-primary text-sm py-1.5" @click="share()" :disabled="busy">
            <span x-show="!busy"><x-admin.icon name="upload" /> Share PDF</span><span x-show="busy" x-cloak>Preparing PDF…</span>
        </button>
        <p x-show="note" x-cloak x-text="note" class="mt-1 text-[11px] text-ink-700/60 max-w-xs"></p>
    </div>
    <a href="{{ route('admin.purchase-orders.pdf', $order) }}" class="btn-outline text-sm py-1.5"><x-admin.icon name="download" /> Export PDF</a>
    <a href="{{ route('admin.purchase-orders.export', $order) }}" class="btn-outline text-sm py-1.5"><x-admin.icon name="download" /> Export Excel</a>
    <a href="{{ route('admin.purchase-orders.edit', $order) }}" class="btn-outline text-sm py-1.5">Edit</a>
    @if($order->items->sum('qty') > 1)
        <button type="button" x-data @click="$dispatch('open-po-split')" class="btn-outline text-sm py-1.5"><x-admin.icon name="copy" /> Split into 2 POs</button>
    @endif
    <form action="{{ route('admin.purchase-orders.destroy', $order) }}" method="POST" onsubmit="return confirm('Delete this purchase order?')">
        @csrf @method('DELETE')
        <button class="btn-outline text-sm py-1.5 text-red-600">Delete</button>
    </form>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-4 py-3">Product</th><th class="px-4 py-3">Qty</th><th class="px-4 py-3">Received</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3 text-right">Line</th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($order->items as $it)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="flex items-start gap-2">
                                @if($it->image_url)<img src="{{ $it->image_url }}" alt="" class="w-9 h-9 rounded object-cover shrink-0">@endif
                                <div class="min-w-0">
                                    <div class="font-medium">
                                        @if($it->product_link)<a href="{{ $it->product_link }}" target="_blank" rel="noopener" class="text-gold-700 hover:underline">{{ $it->product_name }}</a>@else{{ $it->product_name }}@endif
                                    </div>
                                    @if($it->sku)<div class="text-xs text-ink-700/50">{{ $it->sku }}</div>@endif
                                    @if($it->variants)
                                        <ul class="text-xs text-ink-700/60 mt-0.5">
                                            @foreach($it->variants as $v)
                                                <li>{{ collect($v['attrs'] ?? [])->map(fn ($val, $k) => "$k: $val")->implode(', ') }} — ×{{ $v['qty'] ?? 0 }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $it->qty }}</td>
                        <td class="px-4 py-3">{{ $it->received_qty }}@if($it->received_qty < $it->qty)<span class="text-amber-600 text-xs"> (−{{ $it->qty - $it->received_qty }})</span>@endif</td>
                        <td class="px-4 py-3">{{ $order->currency }} {{ number_format($it->unit_cost, 2) }}</td>
                        <td class="px-4 py-3 text-right">{{ $order->currency }} {{ number_format($it->lineTotal(), 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-ink-700/50">No items on this PO.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="space-y-6">
        <div class="card p-5">
            <h2 class="font-semibold mb-2">Supplier</h2>
            @if($order->supplier)
                <p class="font-medium">{{ $order->supplier->name }}</p>
                <p class="text-xs text-ink-700/60">{{ $order->supplier->country }}@if($order->supplier->contact) · {{ $order->supplier->contact }}@endif</p>
                <p class="text-xs text-ink-700/60">{{ $order->supplier->phone }}@if($order->supplier->wechat) · WeChat {{ $order->supplier->wechat }}@endif</p>
            @else
                <p class="text-sm text-ink-700/50">—</p>
            @endif
        </div>

        <div class="card p-5">
            <h2 class="font-semibold mb-2">Totals</h2>
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between"><dt class="text-ink-700/60">Items</dt><dd>{{ $order->currency }} {{ number_format($order->itemsSubtotal(), 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-700/60">Courier</dt><dd>{{ $order->currency }} {{ number_format($order->courier_cost, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-700/60">Processing ({{ rtrim(rtrim(number_format((float) $order->processing_pct, 2), '0'), '.') }}%)</dt><dd>—</dd></div>
                <div class="flex justify-between font-semibold border-t border-ink-100 pt-2"><dt>Total</dt><dd>{{ $order->currency }} {{ number_format($order->total_cost, 2) }}</dd></div>
                @if($order->totalInBdt())<div class="flex justify-between text-xs text-ink-700/50"><dt>≈ in BDT</dt><dd>{{ money($order->totalInBdt()) }}</dd></div>@endif
            </dl>
            @if($order->courier_name || $order->courier_tracking)
                <div class="text-xs text-ink-700/60 mt-3 border-t border-ink-100 pt-2 break-words">
                    @if($order->courier_name)<p>Courier: {{ $order->courier_name }}</p>@endif
                    @if($order->courier_tracking)<p class="whitespace-pre-line mt-1">{{ $order->courier_tracking }}</p>@endif
                </div>
            @endif
            <div class="text-xs text-ink-700/50 mt-2">
                Ordered: {{ $order->ordered_at?->format('d M Y') ?? '—' }} · Expected: {{ $order->expected_at?->format('d M Y') ?? '—' }}
                @if($order->arrived_at) · Arrived: {{ $order->arrived_at->format('d M Y') }}@endif
            </div>
        </div>

        @if($order->notes)
            <div class="card p-5"><h2 class="font-semibold mb-2">Notes</h2><p class="text-sm text-ink-700/70 whitespace-pre-line">{{ $order->notes }}</p></div>
        @endif
    </div>
</div>

{{--
    "Split into 2 POs" (owner, 2 Jan 2027): tick what goes to a new PO, and
    how many pieces of it; the rest stays. Written inline, with no script of its own, because the edit form's
    Save swaps this page in without running its scripts. ?split=1 opens it.
--}}
@if($order->items->sum('qty') > 1)
    <form method="POST" action="{{ route('admin.purchase-orders.split', $order) }}"
          x-data="{
              open: @js(request()->boolean('split') || $errors->has('items')),
              lines: @js($order->items->map(fn ($i) => ['on' => false, 'cost' => (float) $i->unit_cost, 'rows' => array_map(fn ($r) => ['qty' => $r['qty'], 'move' => $r['qty']], $i->qtyRows())])->values()),
              goes(l) { return l.on ? l.rows.reduce((s, r) => s + Math.min(Math.max(parseInt(r.move) || 0, 0), r.qty), 0) : 0; },
              get moving() { return this.lines.reduce((s, l) => s + this.goes(l), 0); },
              get all() { return this.lines.reduce((s, l) => s + l.rows.reduce((n, r) => n + r.qty, 0), 0); },
              get ready() { return this.moving > 0 && this.moving < this.all; },
              money(n) { return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
              get movingCost() { return this.lines.reduce((s, l) => s + this.goes(l) * l.cost, 0); },
              get allCost() { return this.lines.reduce((s, l) => s + l.rows.reduce((n, r) => n + r.qty, 0) * l.cost, 0); },
          }"
          x-init="location.search.includes('split=') && history.replaceState(null, '', location.pathname)"
          @open-po-split.window="open = true" @keydown.escape.window="open = false"
          x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
        @csrf
        <input type="hidden" name="version" value="{{ $order->linesVersion() }}">
        <div class="absolute inset-0 bg-black/50" @click="open = false"></div>
        <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="po-split-title">
            <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-ink-100">
                <h2 id="po-split-title" class="font-semibold">Tick the products for the new PO</h2>
                <button type="button" @click="open = false" class="text-ink-700/60 hover:text-ink-900 text-xl leading-none px-2" aria-label="Close">×</button>
            </div>
            @error('items')<p class="px-5 pt-3 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
            <div class="overflow-y-auto flex-1 px-5 py-3">
                <ul class="divide-y divide-ink-100 rounded-md border border-ink-100">
                    @foreach($order->items as $it)
                        <li>
                            <label class="flex items-center gap-3 px-3 py-2 text-sm cursor-pointer hover:bg-ink-50">
                                <input type="checkbox" name="items[]" value="{{ $it->id }}" x-model="lines[{{ $loop->index }}].on">
                                <span class="w-10 h-10 rounded-md bg-ink-100 overflow-hidden shrink-0 grid place-items-center text-ink-400 text-xs">
                                    @if($it->image_url)<img src="{{ $it->image_url }}" class="w-full h-full object-cover" alt="">@else IMG @endif
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block truncate font-medium">{{ $it->product_name }}</span>
                                    <span class="block truncate text-xs text-ink-700/50">{{ collect([$it->sku, collect($it->variants ?: [])->map(fn ($v) => implode('/', array_filter((array) ($v['attrs'] ?? []))))->filter()->implode(', ')])->filter()->implode(' · ') }}</span>
                                </span>
                                <span class="text-xs text-ink-700/70 shrink-0 whitespace-nowrap text-right">Qty <strong>{{ $it->qty }}</strong><br>{{ $order->currency }} {{ number_format($it->lineTotal(), 2) }}</span>
                            </label>
                            {{-- How many go: all of them unless changed. Off while the
                                 line is not ticked, so an untouched box is not posted. --}}
                            <div x-show="lines[{{ $loop->index }}].on" class="flex flex-wrap gap-2 px-3 pb-3 text-sm">
                                @foreach($it->qtyRows() as $r => $row)
                                    <label class="flex items-center gap-2 rounded-md border border-ink-100 px-3 py-2">
                                        <span>{{ $row['label'] ?: 'Move' }}</span>
                                        <input type="number" inputmode="numeric" min="0" max="{{ $row['qty'] }}" step="1" name="qty[{{ $it->id }}][{{ $r }}]"
                                               x-model="lines[{{ $loop->parent->index }}].rows[{{ $r }}].move" :disabled="!lines[{{ $loop->parent->index }}].on" class="input py-1 text-sm w-20">
                                        <span class="text-xs text-ink-700/60 whitespace-nowrap">of {{ $row['qty'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="px-5 py-3 border-t border-ink-100">
                <p class="text-sm">Stays here: <strong>{{ $order->currency }} <span x-text="money(allCost - movingCost)"></span></strong> (<span x-text="all - moving"></span> pcs) · New PO: <strong>{{ $order->currency }} <span x-text="money(movingCost)"></span></strong> (<span x-text="moving"></span> pcs)</p>
                <p class="text-xs text-ink-700/50 mt-1">The new PO gets the same supplier, status, dates, rate, processing %, ship-to address and notes. Courier cost and tracking stay on this one.</p>
                <div class="flex flex-wrap items-center justify-end gap-3 mt-3">
                    <p x-show="moving === all" class="text-xs text-red-600 flex-1">Leave at least one piece on this PO.</p>
                    <button type="button" @click="open = false" class="text-sm text-ink-700/60 hover:text-ink-900">Cancel</button>
                    <button type="submit" :disabled="!ready" class="btn-primary text-sm disabled:opacity-50"
                            x-text="moving ? 'Move ' + moving + (moving === 1 ? ' piece' : ' pieces') + ' to a new PO' : 'Tick products to move'"></button>
                </div>
            </div>
        </div>
    </form>
@endif
@endsection

@include('admin.purchase-orders._share-script')
