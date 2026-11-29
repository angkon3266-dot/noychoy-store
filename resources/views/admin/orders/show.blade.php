@extends('layouts.admin')
@section('title', $order->order_number)
@section('heading', 'Order '.$order->order_number)

{{-- This page shows no field errors of its own, so a save the server turned
     down (amend, details, SMS…) came back looking exactly like nothing had
     happened. In the flash zone it also raises the red toast. --}}
@section('flash')
    @if($errors->any())<div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">Not saved — {{ $errors->first() }}</div>@endif
@endsection

@section('content')
@if($order->is_gift)
    <div class="mb-4 rounded-xl border-2 border-gold-300 bg-gold-50 px-4 py-3 text-sm flex items-start gap-3">
        <span class="text-xl">🎁</span>
        <div>
            <p class="font-semibold text-gold-800">Gift order — pack it as a gift (no invoice/price slip in the box).</p>
            @if(filled($order->card_message))
                <p class="text-ink-700/80 mt-0.5">Card message from the buyer: <em>“{{ $order->card_message }}”</em> — print it from the thank-you card panel below.</p>
            @else
                <p class="text-ink-700/60 mt-0.5">No card message was written.</p>
            @endif
        </div>
    </div>
@endif
@php
    // "Book again with courier" (owner's call, 2026-09-17). The confirmation
    // spells out exactly what will be sent — the order as it is NOW — and that
    // the earlier consignment stays live at Steadfast until she cancels it
    // there, because a forgotten one can be charged as a second delivery.
    $currentShipment = $order->shipment;
    $rebookConfirm = null;
    // The consignment being replaced was prepaid (COD 0) and this one would
    // collect money — usually because a cancellation reset a paid order to
    // unpaid. The server refuses that unless the form ticks confirm_cod.
    $codNeedsConfirm = false;
    if ($currentShipment?->consignment_id && $courierNow) {
        $codNeedsConfirm = $currentShipment->cod_amount !== null
            && (float) $currentShipment->cod_amount == 0.0
            && (float) $courierNow['cod_amount'] > 0;
        $rebookConfirm = (in_array($order->status, ['delivered', 'partially_delivered'], true)
                ? '⚠ This order is marked '.strtoupper($statuses[$order->status] ?? $order->status).".\n"
                    ."Booking again sends a SECOND parcel with its own COD and delivery charge, and whatever Steadfast "
                    ."reports for the new consignment — a cancellation included — will drive this order's status from now on.\n\n"
                : '')
            .($codNeedsConfirm
                ? '⚠ Consignment #'.$currentShipment->consignment_id.' was booked as PREPAID (COD '.money(0).'). '
                    .'This one asks the rider to collect '.money($courierNow['cod_amount']).".\n\n"
                : '')
            ."Book this order with Steadfast again?\n\n"
            ."A new consignment will be created from the order as it is NOW:\n"
            .'• COD: '.money($courierNow['cod_amount'])."\n"
            .'• Name: '.$courierNow['recipient_name']."\n"
            .'• Phone: '.$courierNow['recipient_phone']."\n"
            .'• Address: '.$courierNow['recipient_address']."\n\n"
            .'The earlier consignment #'.$currentShipment->consignment_id.' is NOT cancelled at Steadfast by this. '
            .'If that parcel should not go out, cancel it in the Steadfast panel — otherwise the delivery may be charged twice.';
    }
@endphp
@if(! empty($courierDrift))
    {{-- Editing a booked order is allowed, and Steadfast keeps its own copy.
         This says precisely what the parcel still carries the old version of. --}}
    <div id="courier-drift" class="mb-4 rounded-xl border-2 border-amber-300 bg-amber-50 px-4 py-3 text-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-amber-900">⚠️ Out of date with the courier</p>
                <p class="mt-0.5 text-amber-900/80">
                    This order changed after consignment <strong>#{{ $currentShipment->consignment_id }}</strong> was booked.
                    Steadfast still has the old details, and the parcel goes out with them unless you book it again.
                </p>
                <ul class="mt-2 space-y-1 text-amber-900/90">
                    @foreach($courierDrift as $drift)
                        <li class="break-words">
                            <span class="font-medium">{{ $drift['label'] }}:</span>
                            @if($drift['booked'] !== null)
                                <span class="line-through decoration-amber-700/60">{{ $drift['booked'] !== '' ? $drift['booked'] : '(blank)' }}</span>
                                → <span>{{ $drift['now'] !== '' ? $drift['now'] : '(blank)' }}</span>
                            @else
                                {{ $drift['now'] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
            @if($rebookConfirm)
                <form action="{{ route('admin.orders.steadfast.rebook', $order) }}" method="POST" class="shrink-0" data-no-ajax
                      onsubmit="return confirm({{ \Illuminate\Support\Js::from($rebookConfirm) }})">
                    @csrf
                    <input type="hidden" name="replaces" value="{{ $currentShipment->id }}">
                    <button class="btn-primary text-sm py-1.5">↻ Book again with courier</button>
                    @if($codNeedsConfirm)
                        <label class="mt-1.5 flex max-w-xs items-start gap-1.5 text-xs text-amber-900">
                            <input type="checkbox" name="confirm_cod" value="1" required class="mt-0.5">
                            <span>Collect {{ money($courierNow['cod_amount']) }} on delivery — #{{ $currentShipment->consignment_id }} was booked as prepaid (COD {{ money(0) }})</span>
                        </label>
                    @endif
                </form>
            @endif
        </div>
    </div>
@endif
<div class="flex flex-wrap items-center justify-between gap-3">
    <a href="{{ route('admin.orders.index') }}" class="text-sm text-gold-700 hover:underline">← Back to orders</a>
    @php
        $waTemplate = \App\Models\Setting::get('whatsapp_order_template')
            ?: 'Hello {name}, this is {store} regarding your order {order_number}.';
        $waHref = wa_link($order->customer_phone, strtr($waTemplate, [
            '{name}' => trim((string) $order->customer_name),
            '{store}' => store_name(),
            '{order_number}' => (string) $order->order_number,
            '{total}' => money($order->total),
        ]));
    @endphp
    <div class="flex items-center gap-2">
    @if($telHref = tel_link($order->customer_phone))
        <a href="{{ $telHref }}"
           class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 transition"
           title="{{ $order->customer_phone }}">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.24.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2Z"/>
            </svg>
            Call
        </a>
    @endif
    @if($waHref)
        <a href="{{ $waHref }}" target="_blank" rel="noopener"
           class="inline-flex items-center gap-1.5 rounded-md bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700 transition">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.18 8.18 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.83 2.42a8.19 8.19 0 0 1 2.41 5.83c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.13-.16.24-.64.8-.79.97-.14.16-.29.18-.54.06-.25-.13-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.01-.38.11-.5.11-.11.25-.29.37-.43.13-.15.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.11-.22-.17-.47-.29Z"/>
            </svg>
            WhatsApp {{ \Illuminate\Support\Str::before($order->customer_name, ' ') ?: 'customer' }}
        </a>
    @endif
    </div>
</div>

{{-- Where this customer came from — first touch found them, last touch closed. --}}
@php
    $srcClass = \App\Support\TrafficSource::class;
    $last = $order->source_channel;
    $first = $order->first_touch_channel;
@endphp
<div class="card p-4 mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
    <span class="text-ink-700/60">Came from</span>
    @if($last)
        <span class="badge {{ $srcClass::badgeClass($last) }}">{{ $srcClass::label($last) }}</span>
        @if($order->source_campaign)
            <span class="text-ink-700/70">Campaign: <strong>{{ $order->source_campaign }}</strong></span>
        @endif
        @if($first && $first !== $last)
            <span class="text-ink-700/60">First found you via
                <span class="badge {{ $srcClass::badgeClass($first) }}">{{ $srcClass::label($first) }}</span>
            </span>
        @endif
        @if($order->source_referrer)
            <span class="text-xs text-ink-700/45">via {{ $order->source_referrer }}</span>
        @endif
        @if($order->landing_path)
            <span class="text-xs text-ink-700/45 truncate">landed on {{ \Illuminate\Support\Str::start(ltrim($order->landing_path, '/'), '/') }}</span>
        @endif
    @else
        <span class="text-ink-700/50">
            Not recorded — this order predates traffic tracking, or was created in the admin.
        </span>
    @endif
</div>

<div class="grid lg:grid-cols-3 gap-6 mt-4">
    <!-- main -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card overflow-hidden"
             x-data="orderAmend({
                items: {{ Illuminate\Support\Js::from($order->items->map(fn($i) => ['id'=>$i->id,'name'=>$i->name,'price'=>(float)$i->price,'quantity'=>(int)$i->quantity])) }},
                searchUrl: {{ Illuminate\Support\Js::from(route('admin.orders.product-search')) }},
                newLines: [],
                shipping: {{ (float) $order->shipping_cost }},
                discount: {{ (float) $order->discount }},
                adjustments: {{ Illuminate\Support\Js::from(collect($order->adjustments ?? [])->map(fn($a) => ['label'=>$a['label'],'amount'=>(float)$a['amount']])->values()) }},
             })">
            <div class="px-5 py-4 border-b border-ink-100 flex items-center justify-between">
                <h2 class="font-semibold">Items &amp; amounts</h2>
                <div class="flex items-center gap-2">
                    <span class="badge bg-gold-100 text-gold-800 capitalize">{{ $order->status }}</span>
                    {{-- Nothing ever moved this off 'unpaid' before, so the shop
                         had no record of which cash-on-delivery money had
                         actually come in. Delivery now sets it automatically;
                         this is for the cases delivery cannot express. --}}
                    <form action="{{ route('admin.orders.payment', $order) }}" method="POST" class="inline">
                        @csrf
                        <select name="payment_status" onchange="submitForm(this.form)"
                                class="badge border-0 capitalize {{ ['unpaid'=>'bg-amber-100 text-amber-800','paid'=>'bg-green-100 text-green-700','refunded'=>'bg-ink-100 text-ink-700'][$order->payment_status] ?? 'bg-ink-100' }}"
                                title="Payment status">
                            @foreach(['unpaid' => 'Unpaid', 'paid' => 'Paid', 'refunded' => 'Refunded'] as $k => $label)
                                <option value="{{ $k }}" @selected($order->payment_status === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </form>
                    <button type="button" @click="editing = !editing" class="btn-outline text-xs py-1" x-text="editing ? 'Cancel' : '✎ Amend amounts'"></button>
                </div>
            </div>

            {{-- Read-only view --}}
            <div x-show="!editing">
                <table class="w-full text-sm">
                        {{-- One tbody per item, so the item row and its quick-edit
                             row share one Alpine scope. --}}
                        @foreach($order->items as $item)
                            @php
                                $itemProduct = $item->product;
                                // The full editor rebuilds variants on every save, so an
                                // older order's variant_id can point at a row that is gone:
                                // fall back to the live variant with the same size/colour.
                                $norm = fn ($a) => collect($a ?? [])->map(fn ($v) => (string) $v)->sortKeys()->all();
                                $itemVariant = $item->variant
                                    ?? ($itemProduct?->has_variants && $item->attributes
                                        ? $itemProduct->variants->first(fn ($v) => $norm($v->attributes) === $norm($item->attributes))
                                        : null);
                                // Prefer the exact variation's photo, same as the packing label,
                                // so the picture matches the colour/size actually ordered.
                                $itemImg = $item->variant?->image?->url ?? $itemProduct?->thumbnail;
                                // A variable product whose ordered size no longer exists has
                                // nothing safe to quick-edit here: the full editor still works.
                                $quickable = $itemProduct && (! $itemProduct->has_variants || $itemVariant);
                                $tracksStock = $itemVariant || $itemProduct?->manage_stock;
                                $stockNow = $itemVariant ? (int) $itemVariant->stock_quantity : (int) $itemProduct?->stock_quantity;
                            @endphp
                            <tbody class="border-t border-ink-100 first:border-t-0"
                                   x-data="orderItemQuick({{ Illuminate\Support\Js::from($quickable ? ($itemVariant
                                        ? route('admin.products.variant-quick', [$itemProduct, $itemVariant])
                                        : route('admin.products.quick', $itemProduct)) : null) }}, {{ $tracksStock ? $stockNow : 'null' }})">
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded bg-gold-100 overflow-hidden shrink-0">
                                            @if($itemImg)
                                                <img src="{{ $itemImg }}" loading="lazy" alt=""
                                                     class="w-full h-full object-cover">
                                            @endif
                                        </div>
                                        <div>
                                            @if($itemProduct)
                                                <a href="{{ route('admin.products.edit', $itemProduct) }}" target="_blank" rel="noopener"
                                                   class="hover:text-gold-700 hover:underline" title="Open this product's editor in a new tab">{{ $item->name }}</a>
                                            @else
                                                {{ $item->name }}
                                            @endif
                                            @if($item->attributes)<span class="text-xs text-ink-700/50">({{ collect($item->attributes)->implode(', ') }})</span>@endif
                                            <div class="text-xs text-ink-700/40">
                                                @if($itemProduct)Product ID #{{ $itemProduct->serial }}@endif
                                                @if($item->sku) · SKU {{ $item->sku }}@endif
                                            </div>
                                            @if($itemProduct)
                                                <div class="text-xs mt-0.5 flex flex-wrap items-center gap-x-2">
                                                    @if($tracksStock)
                                                        <span :class="stock > 0 ? 'text-green-700' : 'text-red-600'"
                                                              x-text="stock > 0 ? stock + ' in stock' : 'Out of stock'">{{ $stockNow > 0 ? $stockNow.' in stock' : 'Out of stock' }}</span>
                                                    @endif
                                                    @if($itemProduct->status !== 'published')
                                                        <span class="text-ink-700/50 capitalize">· {{ $itemProduct->status }}</span>
                                                    @endif
                                                    @if($quickable)
                                                        <button type="button" @click="open = !open" class="text-gold-700 hover:underline"
                                                                x-text="open ? 'Close' : 'Quick edit'">Quick edit</button>
                                                    @endif
                                                    <a href="{{ route('admin.products.edit', $itemProduct) }}" target="_blank" rel="noopener"
                                                       class="text-ink-700/60 hover:underline">Edit product ↗</a>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-ink-700/70">{{ money($item->price) }} × {{ $item->quantity }}</td>
                                <td class="px-5 py-3 text-right font-medium">{{ money($item->subtotal) }}</td>
                            </tr>
                            @if($quickable)
                                {{-- Changes the product (or this size/colour) in the catalogue,
                                     not this order: the order keeps the price it was placed at.
                                     "Amend amounts" is for the order's own figures. --}}
                                <tr x-show="open" x-cloak>
                                    <td colspan="3" class="bg-ink-50/60 px-5 py-3">
                                        <form @submit.prevent="save($event.target)" class="flex flex-wrap items-end gap-3">
                                            @csrf @method('PATCH')
                                            <div>
                                                <label class="label">Price (৳)</label>
                                                <input name="price" type="number" step="0.01" min="0" class="input py-1 w-24 text-xs"
                                                       value="{{ $itemVariant ? $itemVariant->effective_price : $itemProduct->price }}">
                                            </div>
                                            <div>
                                                <label class="label">Compare-at (৳)</label>
                                                <input name="compare_at_price" type="number" step="0.01" min="0" class="input py-1 w-24 text-xs" placeholder="None"
                                                       value="{{ $itemVariant ? $itemVariant->compare_at_price : $itemProduct->compare_at_price }}">
                                            </div>
                                            <div>
                                                <label class="label">Stock{{ $itemVariant ? ' ('.collect($itemVariant->attributes)->implode(' / ').')' : '' }}</label>
                                                <input name="stock_quantity" type="number" min="0" class="input py-1 w-20 text-xs"
                                                       value="{{ $tracksStock ? $stockNow : '' }}" @disabled(! $tracksStock) placeholder="∞"
                                                       @if(! $tracksStock) title="Stock isn't tracked for this product — turn it on in the editor." @endif>
                                            </div>
                                            @unless($itemVariant)
                                                <div>
                                                    <label class="label">Status</label>
                                                    <select name="status" class="input py-1 w-28 text-xs">
                                                        <option value="published" @selected($itemProduct->status === 'published')>Published</option>
                                                        <option value="draft" @selected($itemProduct->status === 'draft')>Draft</option>
                                                    </select>
                                                </div>
                                            @endunless
                                            <button class="btn-primary text-xs py-1.5" :disabled="busy"
                                                    x-text="busy ? 'Saving…' : 'Save'">Save</button>
                                            <span class="text-xs" x-show="message" x-text="message"
                                                  :class="state === 'error' ? 'text-red-600' : 'text-green-700'"></span>
                                        </form>
                                        <p class="mt-2 text-[11px] text-ink-700/50">
                                            Updates the product in the catalogue — this order keeps the price it was placed at.
                                            @if($itemVariant) Only the {{ collect($itemVariant->attributes)->implode(' / ') }} option changes. @endif
                                        </p>
                                    </td>
                                </tr>
                            @endif
                            </tbody>
                        @endforeach
                    <tfoot class="border-t border-ink-100 text-sm">
                        <tr><td colspan="2" class="px-5 py-1.5 text-right text-ink-700/70">Subtotal</td><td class="px-5 py-1.5 text-right">{{ money($order->subtotal) }}</td></tr>
                        @php $walletUsed = (float) $order->wallet_amount; $otherDiscount = (float) $order->discount - $walletUsed; @endphp
                        @if($walletUsed > 0 ? $otherDiscount >= 0.01 : $order->discount > 0)<tr><td colspan="2" class="px-5 py-1.5 text-right text-green-700">Discount {{ $order->coupon_code ? '('.$order->coupon_code.')' : '' }}</td><td class="px-5 py-1.5 text-right text-green-700">−{{ money($walletUsed > 0 ? $otherDiscount : $order->discount) }}</td></tr>@endif
                        {{-- Store credit from the number's wallet; inside `discount`. --}}
                        @if($walletUsed > 0)<tr><td colspan="2" class="px-5 py-1.5 text-right text-green-700">Wallet credit{{ $order->wallet_refunded_at ? ' (returned to wallet '.store_time($order->wallet_refunded_at)->format('d M').')' : '' }}</td><td class="px-5 py-1.5 text-right text-green-700">−{{ money($walletUsed) }}</td></tr>@endif
                        @if(($order->ladder_tier ?? 0) > 0)
                            <tr><td colspan="3" class="px-5 py-1 text-right text-xs text-ink-700/60">Reward ladder · rung {{ $order->ladder_tier }}: {{ collect($order->ladder_rewards ?? [])->pluck('label')->implode(' · ') }}</td></tr>
                        @endif
                        @foreach($order->adjustments ?? [] as $adj)
                            <tr><td colspan="2" class="px-5 py-1.5 text-right {{ $adj['amount'] < 0 ? 'text-green-700' : 'text-ink-700/70' }}">{{ $adj['label'] }}</td><td class="px-5 py-1.5 text-right {{ $adj['amount'] < 0 ? 'text-green-700' : '' }}">{{ $adj['amount'] < 0 ? '−'.money(abs($adj['amount'])) : money($adj['amount']) }}</td></tr>
                        @endforeach
                        <tr><td colspan="2" class="px-5 py-1.5 text-right text-ink-700/70">Shipping</td><td class="px-5 py-1.5 text-right">{{ money($order->shipping_cost) }}</td></tr>
                        <tr class="font-semibold"><td colspan="2" class="px-5 py-2 text-right">Total (COD)</td><td class="px-5 py-2 text-right">{{ money($order->total) }}</td></tr>
                    </tfoot>
                </table>
            </div>

            {{-- Edit form --}}
            <form x-show="editing" x-cloak action="{{ route('admin.orders.amend', $order) }}" method="POST" class="p-5 space-y-3 text-sm">
                @csrf
                <template x-for="(it, i) in items" :key="it.id">
                    <div class="grid grid-cols-12 gap-2 items-center">
                        <div class="col-span-6">
                            <span x-text="it.name" class="font-medium"></span>
                            <input type="hidden" :name="`items[${i}][id]`" :value="it.id">
                        </div>
                        <div class="col-span-3">
                            <label class="label text-[10px]">Unit price ৳</label>
                            <input type="number" step="0.01" min="0" :name="`items[${i}][price]`" x-model.number="it.price" class="input py-1 text-sm">
                        </div>
                        <div class="col-span-2">
                            <label class="label text-[10px]">Qty</label>
                            <input type="number" min="1" :name="`items[${i}][quantity]`" x-model.number="it.quantity" class="input py-1 text-sm">
                        </div>
                        <div class="col-span-1 text-right">
                            {{-- Removing a line puts its units back on the shelf. --}}
                            <button type="button" @click="items.splice(i, 1)" x-show="items.length + newLines.length > 1"
                                    class="text-red-600 text-xs hover:underline" aria-label="Remove this item">✕</button>
                        </div>
                    </div>
                </template>

                {{-- Products being added. "She rang back and wanted the matching
                     earrings too" had no answer here before; neither did a
                     variable product, which the old picker left out entirely. --}}
                <template x-for="(line, i) in newLines" :key="'n' + i">
                    <div class="rounded-lg border border-ink-100 p-2.5">
                        <div class="grid grid-cols-12 gap-2 items-start">
                            <div class="col-span-6">
                                {{-- Nothing picked yet: search. --}}
                                <div x-show="!line.product" class="relative">
                                    <input type="text" :value="query[i] || ''"
                                           @input="search(i, $event.target.value)"
                                           placeholder="Search by name, SKU or product ID…"
                                           autocomplete="off"
                                           class="input py-1 text-sm">
                                    <p class="mt-1 text-[11px] text-ink-700/50" x-show="searching[i]">Searching…</p>
                                    <p class="mt-1 text-[11px] text-ink-700/50"
                                       x-show="!searching[i] && (query[i] || '').trim().length >= 2 && (results[i] || []).length === 0">
                                        Nothing matched.
                                    </p>

                                    <ul x-show="(results[i] || []).length" x-cloak
                                        class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-lg border border-ink-200 bg-white shadow-lg">
                                        <template x-for="p in (results[i] || [])" :key="p.id">
                                            <li>
                                                <button type="button" @click="choose(i, p)"
                                                        class="w-full flex items-center gap-2 px-2 py-1.5 text-left hover:bg-gold-50">
                                                    <img :src="p.thumbnail" x-show="p.thumbnail" alt=""
                                                         class="h-8 w-8 rounded object-cover shrink-0">
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block text-sm truncate" x-text="p.name"></span>
                                                        <span class="block text-[11px] text-ink-700/50">
                                                            <span x-text="'#' + p.serial"></span>
                                                            <template x-if="p.sku"><span x-text="' · ' + p.sku"></span></template>
                                                            <template x-if="p.variants.length">
                                                                <span x-text="' · ' + p.variants.length + ' option' + (p.variants.length === 1 ? '' : 's')"></span>
                                                            </template>
                                                        </span>
                                                    </span>
                                                    <span class="text-xs shrink-0" x-text="money(p.price)"></span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>
                                </div>

                                {{-- Picked. --}}
                                <div x-show="line.product" x-cloak>
                                    <div class="flex items-center gap-2">
                                        <span class="font-medium text-sm" x-text="line.product?.name"></span>
                                        <button type="button" @click="clearChoice(i)"
                                                class="text-[11px] text-gold-700 hover:underline">change</button>
                                    </div>
                                    <input type="hidden" :name="`new_lines[${i}][product_id]`" :value="line.product?.id">

                                    {{-- A variable product is only half-chosen until
                                         the option is too. --}}
                                    <template x-if="line.product?.variants?.length">
                                        <div class="mt-1.5">
                                            <select :name="`new_lines[${i}][variant_id]`" x-model="line.variant_id"
                                                    class="input py-1 text-sm"
                                                    :class="needsVariant(line) ? 'border-red-400' : ''">
                                                <option value="">Choose the option…</option>
                                                <template x-for="v in line.product.variants" :key="v.id">
                                                    <option :value="v.id"
                                                            x-text="v.label + ' · ' + money(v.price) + (v.stock > 0 ? ' · ' + v.stock + ' left' : ' · out of stock')"></option>
                                                </template>
                                            </select>
                                            <p class="mt-1 text-[11px] text-red-600" x-show="needsVariant(line)">
                                                Pick which one before saving.
                                            </p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <div class="col-span-3">
                                <label class="label text-[10px]">Unit price ৳</label>
                                <input type="number" step="0.01" min="0" :name="`new_lines[${i}][price]`" x-model.number="line.price"
                                       :placeholder="catalogPrice(line)" class="input py-1 text-sm">
                            </div>
                            <div class="col-span-2">
                                <label class="label text-[10px]">Qty</label>
                                <input type="number" min="1" :name="`new_lines[${i}][qty]`" x-model.number="line.qty" class="input py-1 text-sm">
                            </div>
                            <div class="col-span-1 text-right pt-4">
                                <button type="button" @click="newLines.splice(i, 1)" class="text-red-600 text-xs hover:underline" aria-label="Remove">✕</button>
                            </div>
                        </div>
                    </div>
                </template>

                <button type="button" @click="newLines.push({ product: null, variant_id: '', qty: 1, price: '' })"
                        class="text-xs text-gold-700 hover:underline">+ Add a product</button>

                <div class="border-t border-ink-100 pt-3 space-y-2">
                    <p class="font-medium text-xs text-ink-700/60">Custom adjustments (positive = extra charge, negative = discount)</p>
                    <template x-for="(adj, i) in adjustments" :key="i">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <input :name="`adjustments[${i}][label]`" x-model="adj.label" maxlength="60" placeholder="Label (e.g. Gift wrap)" class="input py-1 text-sm col-span-7">
                            <input type="number" step="0.01" :name="`adjustments[${i}][amount]`" x-model.number="adj.amount" placeholder="Amount ৳" class="input py-1 text-sm col-span-4">
                            <button type="button" @click="adjustments.splice(i,1)" class="col-span-1 text-red-600">✕</button>
                        </div>
                    </template>
                    <button type="button" @click="adjustments.push({label:'',amount:0})" class="text-xs text-gold-700 hover:underline">+ Add adjustment</button>
                </div>

                <div class="grid grid-cols-2 gap-3 border-t border-ink-100 pt-3">
                    <div><label class="label text-xs">Overall discount ৳</label><input type="number" step="0.01" min="0" name="discount" x-model.number="discount" class="input py-1 text-sm"></div>
                    <div><label class="label text-xs">Shipping ৳</label><input type="number" step="0.01" min="0" name="shipping_cost" x-model.number="shipping" class="input py-1 text-sm"></div>
                </div>
                <div><label class="label text-xs">Reason / note (optional)</label><input name="reason" class="input py-1 text-sm" placeholder="Why this amendment?"></div>

                <div class="rounded-lg bg-ink-50 p-3 space-y-1 text-xs">
                    <div class="flex justify-between"><span>Items subtotal</span><span x-text="money(subtotal())"></span></div>
                    <div class="flex justify-between text-green-700" x-show="discount>0"><span>Discount</span><span x-text="'−'+money(discount)"></span></div>
                    <div class="flex justify-between"><span>Adjustments</span><span x-text="money(adjTotal())"></span></div>
                    <div class="flex justify-between"><span>Shipping</span><span x-text="money(shipping)"></span></div>
                    <div class="flex justify-between font-semibold text-sm border-t border-ink-200 pt-1"><span>New total</span><span x-text="money(total())"></span></div>
                </div>
                {{-- A half-picked line would post a variable product with no
                     option, taking stock off the parent and losing which one
                     she actually bought. --}}
                <button class="btn-primary w-full" :disabled="incomplete()"
                        x-text="incomplete() ? 'Finish the added line first' : 'Save amended amounts'"></button>
            </form>
        </div>

        <!-- Timeline -->
        <div class="card p-5">
            <h2 class="font-semibold mb-4">History</h2>
            <ol class="space-y-3 border-l-2 border-gold-200 pl-4">
                @foreach($order->history as $h)
                    <li>
                        <div class="font-medium text-sm">{{ $h->label }} @if($h->created_by)<span class="text-xs text-ink-700/50 font-normal">by {{ $h->created_by }}</span>@endif</div>
                        @if($h->note)<div class="text-sm text-ink-700/60">{{ $h->note }}</div>@endif
                        <div class="text-xs text-ink-700/40">{{ $h->created_at->format('d M Y, g:i a') }}</div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>

    <!-- sidebar -->
    <div class="space-y-6">
        <!-- Customer -->
        <div class="card p-5 text-sm">
            <div class="flex items-center justify-between mb-2">
                <h2 class="font-semibold">Customer</h2>
                @if($insight['is_repeat'])
                    <span class="badge bg-violet-100 text-violet-700">🔁 Repeat ({{ $insight['total'] + 1 }} orders)</span>
                @else
                    <span class="badge bg-ink-100 text-ink-700">New customer</span>
                @endif
            </div>
            <div x-data="{ edit: false }">
                <div x-show="!edit">
                    <p class="font-medium">{{ $order->customer_name }}</p>
                    <p class="text-ink-700/70">{{ $order->customer_phone }}</p>
                    @if($order->customer_email)<p class="text-ink-700/70">{{ $order->customer_email }}</p>@endif
                    <p class="mt-2 text-ink-700/70">{{ $order->shipping_address }}{{ $order->area ? ', '.$order->area : '' }}{{ $order->district ? ', '.$order->district : '' }}</p>
                    <p class="mt-1 text-xs text-ink-700/50">{{ $order->is_inside_dhaka ? 'Inside Dhaka' : 'Outside Dhaka' }}</p>
                    @if($order->notes)<p class="mt-2 rounded bg-gold-100/60 p-2 text-xs">Note: {{ $order->notes }}</p>@endif

                    <button type="button" @click="edit = true" class="mt-3 text-xs text-gold-700 hover:underline">✎ Correct these details</button>
                    @if($order->shipment?->consignment_id)
                        <p class="mt-1 text-xs text-ink-700/50">
                            Booked with the courier — a correction here is not sent to Steadfast until you use
                            <strong>Book again with courier</strong>.
                        </p>
                    @endif

                    {{-- Block the number where the order that prompted it is
                         open. Same list as Customers → Blocked numbers; the
                         order itself is left as it is. Staff see that a number
                         is blocked (they take the phone orders) but the list is
                         a Customers-section decision, so only roles with that
                         section get the buttons. --}}
                    @php $canBlock = (bool) auth()->user()?->canAccess('customers'); @endphp
                    @if($blockedPhone)
                        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 p-2.5 text-xs text-red-800">
                            <p class="font-medium">🚫 This number is blocked from ordering.</p>
                            @if($blockedPhone->reason)<p class="mt-0.5">{{ $blockedPhone->reason }}</p>@endif
                            <p class="mt-0.5 text-red-800/60">Blocked {{ store_time($blockedPhone->created_at)->format('d M Y') }}{{ $blockedPhone->blockedBy ? ' by '.$blockedPhone->blockedBy->name : '' }}</p>
                            @if($canBlock)
                                <form action="{{ route('admin.customers.blocked.destroy', $blockedPhone) }}" method="POST" class="mt-1.5"
                                      onsubmit="return confirm(@js('Let '.$order->customer_phone.' order again?'))">
                                    @csrf @method('DELETE')
                                    <button class="font-medium underline hover:no-underline">Unblock</button>
                                </form>
                            @endif
                        </div>
                    @elseif($canBlock && bd_phone((string) $order->customer_phone) !== '')
                        <div x-data="{ blocking: false }" class="mt-3 border-t border-ink-100 pt-3">
                            <button type="button" x-show="!blocking" @click="blocking = true" class="text-xs text-red-600 hover:underline">🚫 Block this number</button>
                            <form x-show="blocking" x-cloak action="{{ route('admin.customers.blocked.quick') }}" method="POST" class="space-y-2"
                                  onsubmit="return confirm(@js('Block '.$order->customer_phone.'? They will not be able to place another order.'))">
                                @csrf
                                <input type="hidden" name="phone" value="{{ $order->customer_phone }}">
                                <div>
                                    <label class="label text-xs" for="block-reason">Why — shown on the blocked list</label>
                                    <input id="block-reason" name="reason" value="Order {{ $order->order_number }}" maxlength="200" class="input py-1.5 text-sm">
                                </div>
                                <p class="text-[11px] text-ink-700/50">They will not be able to order again — on the site, through the chat assistant, or typed in here. This order stays as it is: cancel it too if it should not go out.</p>
                                <div class="flex items-center gap-2">
                                    <button class="rounded-lg bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700">Block {{ $order->customer_phone }}</button>
                                    <button type="button" @click="blocking = false" class="text-xs text-ink-700/60 hover:underline">Cancel</button>
                                </div>
                            </form>
                        </div>
                    @endif
                </div>

                {{-- "Wrong flat number" / "use my office address" is the most
                     common call a cash-on-delivery shop gets. Without this the
                     only options were to book a parcel you knew would fail, or
                     delete the order. --}}
                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.orders.details', $order) }}" class="space-y-2">
                    @csrf
                    <div><label class="label text-xs">Name</label><input name="customer_name" value="{{ old('customer_name', $order->customer_name) }}" class="input py-1.5 text-sm" required maxlength="120"></div>
                    <div><label class="label text-xs">Phone</label><input name="customer_phone" value="{{ old('customer_phone', $order->customer_phone) }}" class="input py-1.5 text-sm" required></div>
                    <div><label class="label text-xs">Email (optional)</label><input type="email" name="customer_email" value="{{ old('customer_email', $order->customer_email) }}" class="input py-1.5 text-sm" maxlength="160"></div>
                    <div><label class="label text-xs">Address</label><textarea name="shipping_address" rows="2" class="input py-1.5 text-sm" required maxlength="500">{{ old('shipping_address', $order->shipping_address) }}</textarea></div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="label text-xs">Area / Thana</label><input name="area" value="{{ old('area', $order->area) }}" class="input py-1.5 text-sm" maxlength="120"></div>
                        <div><label class="label text-xs">District</label><input name="district" value="{{ old('district', $order->district) }}" class="input py-1.5 text-sm" maxlength="120"></div>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_inside_dhaka" value="1" @checked($order->is_inside_dhaka)> Inside Dhaka</label>
                    <div><label class="label text-xs">Customer note</label><textarea name="notes" rows="2" class="input py-1.5 text-sm" maxlength="500">{{ old('notes', $order->notes) }}</textarea></div>
                    <div class="flex gap-2">
                        <button class="btn-primary text-sm py-1.5">Save details</button>
                        <button type="button" @click="edit = false" class="text-xs text-ink-700/60 hover:underline">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- What she bought before, folded away until asked for (owner,
             2026-09-24). Every other order on this phone number, newest first,
             each one opening onto its own lines — so a customer on the phone
             about "the same one as last time" can be answered without leaving
             this order. --}}
        @if($insight['orders']->isNotEmpty())
            @php
                $pastBadge = fn ($status) => match (true) {
                    str_contains($status, 'deliver') => 'bg-green-100 text-green-700',
                    in_array($status, \App\Models\Order::NOT_SALES, true) => 'bg-red-100 text-red-700',
                    default => 'bg-gold-100 text-gold-800',
                };
            @endphp
            <details class="card p-5 text-sm">
                <summary class="flex cursor-pointer items-center justify-between gap-2 font-semibold">
                    <span>Earlier orders</span>
                    <span class="badge bg-violet-100 text-violet-700">{{ $insight['orders']->count() }}</span>
                </summary>

                <p class="mt-2 text-xs text-ink-700/50">
                    Everything else ordered from {{ $order->customer_phone }} — tap one to see what was in it.
                </p>

                <div class="mt-3 divide-y divide-ink-100">
                    @foreach($insight['orders'] as $past)
                        <details class="py-2">
                            <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                <span class="font-medium text-gold-700">{{ $past->order_number }}</span>
                                <span class="text-xs text-ink-700/50">{{ store_time($past->created_at)?->format('d M Y') }}</span>
                                <span class="badge {{ $pastBadge(strtolower((string) $past->status)) }} capitalize">{{ $statuses[$past->status] ?? $past->status }}</span>
                                <span class="ml-auto tabular-nums">{{ money($past->total) }}</span>
                            </summary>

                            <ul class="mt-1.5 space-y-1 pl-1 text-xs text-ink-700/70">
                                @forelse($past->items as $item)
                                    <li class="flex justify-between gap-2">
                                        <span>{{ $item->name }}@if($item->quantity > 1) <span class="text-ink-700/45">× {{ $item->quantity }}</span>@endif</span>
                                        <span class="tabular-nums shrink-0">{{ money($item->subtotal) }}</span>
                                    </li>
                                @empty
                                    <li class="text-ink-700/45">No lines on this order.</li>
                                @endforelse
                            </ul>

                            <a href="{{ route('admin.orders.show', $past) }}" class="mt-1.5 inline-block text-xs text-gold-700 hover:underline">Open this order →</a>
                        </details>
                    @endforeach
                </div>

                @if($order->customer)
                    <a href="{{ route('admin.customers.show', $order->customer) }}" class="mt-3 inline-block text-xs text-gold-700 hover:underline">
                        Everything {{ \Illuminate\Support\Str::before($order->customer_name, ' ') ?: 'this customer' }} has bought →
                    </a>
                @endif
            </details>
        @endif

        <!-- Delivery reliability (from this store's own order history) -->
        @php
            $riskStyles = [
                'high'   => ['border-red-300 bg-red-50',     'bg-red-100 text-red-700',     '⚠️ High delivery risk'],
                'medium' => ['border-amber-300 bg-amber-50', 'bg-amber-100 text-amber-700', '⚠️ Caution'],
                'low'    => ['border-green-300 bg-green-50', 'bg-green-100 text-green-700', '✓ Reliable'],
                'none'   => ['border-ink-100',               'bg-ink-100 text-ink-700',     'No history yet'],
            ];
            [$cardCls, $badgeCls, $riskLabel] = $riskStyles[$insight['risk']];
        @endphp
        <div class="card p-5 text-sm border {{ $cardCls }}">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold">Delivery reliability</h2>
                <span class="badge {{ $badgeCls }}">{{ $riskLabel }}</span>
            </div>
            @if($insight['total'] === 0)
                <p class="text-ink-700/60">First order from this number — no past delivery history.</p>
            @else
                <p class="text-xs text-ink-700/60 mb-2">Across {{ $insight['total'] }} previous order(s) on this phone:</p>
                <div class="flex flex-wrap gap-1.5">
                    <span class="badge bg-green-100 text-green-700">{{ $insight['delivered'] }} delivered</span>
                    <span class="badge bg-amber-100 text-amber-700">{{ $insight['pending'] }} pending</span>
                    <span class="badge bg-red-100 text-red-700">{{ $insight['cancelled'] }} cancelled</span>
                    <span class="badge bg-red-100 text-red-700">{{ $insight['returned'] }} returned</span>
                </div>
                @if($insight['success_rate'] !== null)
                    <div class="mt-3">
                        <div class="flex justify-between text-xs mb-1"><span>Success rate</span><span class="font-semibold">{{ $insight['success_rate'] }}%</span></div>
                        <div class="h-2 rounded-full bg-ink-100 overflow-hidden">
                            <div class="h-full {{ $insight['success_rate'] >= 70 ? 'bg-green-500' : ($insight['success_rate'] >= 50 ? 'bg-amber-500' : 'bg-red-500') }}" style="width: {{ $insight['success_rate'] }}%"></div>
                        </div>
                    </div>
                @endif
                @if($insight['risk'] === 'high')
                    <p class="mt-3 text-xs text-red-700">High cancel/return rate on COD. Consider confirming by call or taking advance payment.</p>
                @endif
            @endif
        </div>

        <!-- Profitability (internal) -->
        <div class="card p-5 text-sm">
            <h2 class="font-semibold mb-3">Profitability <span class="text-xs font-normal text-ink-700/50">(internal)</span></h2>
            @php $cogs = $order->cost_of_goods; @endphp
            <dl class="space-y-1.5">
                <div class="flex justify-between"><dt class="text-ink-700/70">Revenue (after discount)</dt><dd>{{ money($order->subtotal - $order->discount) }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-700/70">Cost of goods + transport</dt><dd>−{{ money($cogs) }}</dd></div>
                <div class="flex justify-between font-semibold border-t border-ink-100 pt-1.5">
                    <dt>Gross profit</dt>
                    <dd class="{{ $order->gross_profit >= 0 ? 'text-green-700' : 'text-red-700' }}">
                        {{ money($order->gross_profit) }}@if($order->margin_percent !== null) <span class="text-xs font-normal text-ink-700/50">({{ $order->margin_percent }}%)</span>@endif
                    </dd>
                </div>
            </dl>
            @unless($order->has_full_cost_data)
                <p class="mt-2 text-xs text-amber-700">Some items have no cost recorded — profit is an over-estimate. Add cost/transport on the product to improve accuracy.</p>
            @endunless
            <p class="mt-2 text-[11px] text-ink-700/40">Shipping ({{ money($order->shipping_cost) }}) excluded — courier charge is separate.</p>
        </div>

        <!-- Update status -->
        <div class="card p-5">
            <h2 class="font-semibold mb-3">Update status</h2>
            @if($order->isStatusLocked())
                {{-- Courier confirmed delivery: goods handed over, COD collected. --}}
                <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-3 text-sm">
                    <p class="font-medium text-green-800">🔒 Delivered — status locked</p>
                    <p class="mt-1 text-green-900/70 text-xs">
                        Steadfast has confirmed this order was delivered, so its status is final
                        and can no longer be changed.
                    </p>
                </div>
            @else
                <form action="{{ route('admin.orders.status', $order) }}" method="POST" class="space-y-3">
                    @csrf
                    <select name="status" class="input">
                        @foreach($statuses as $key => $label)<option value="{{ $key }}" @selected($order->status==$key)>{{ $label }}</option>@endforeach
                    </select>
                    <input name="note" placeholder="Note (optional)" class="input">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1"> Send SMS to customer</label>
                    <button class="btn-dark w-full">Update</button>
                </form>
                @if(\App\Models\Order::statusForCourierStatus($order->courierStatus()) === 'cancelled')
                    <p class="mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded px-2 py-1.5">
                        The courier reported <strong>{{ str_replace('_', ' ', $order->courierStatus()) }}</strong>,
                        so this order was set to Cancelled automatically. You can still change it.
                    </p>
                @endif
            @endif
        </div>

        <!-- BDCourier — COD risk check across every courier -->
        @if($bdCourierOn)
            @php
                $tones = [
                    'green' => ['bg-green-50 border-green-200', 'bg-green-100 text-green-700', 'text-green-900/70'],
                    'amber' => ['bg-amber-50 border-amber-200', 'bg-amber-100 text-amber-700', 'text-amber-900/70'],
                    'red'   => ['bg-red-50 border-red-200',     'bg-red-100 text-red-700',     'text-red-900/70'],
                    'ink'   => ['bg-ink-50 border-ink-200',     'bg-ink-100 text-ink-700',     'text-ink-700/70'],
                ];
            @endphp
            <div class="card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold">Courier History</h2>
                    @if($bdCourier)
                        <span class="text-[11px] {{ ($bdCourier['stale'] ?? false) ? 'text-amber-700' : 'text-ink-700/45' }}"
                              title="{{ ($bdCourier['stale'] ?? false) ? 'Older than ' . \App\Services\BdCourierService::FRESH_HOURS . ' hours — press to fetch it again' : 'Current — pressing again inside ' . \App\Services\BdCourierService::FRESH_HOURS . ' hours costs nothing' }}">checked {{ \Illuminate\Support\Carbon::parse($bdCourier['checked_at'])->diffForHumans() }}</span>
                    @endif
                </div>

                @if(! $bdCourier)
                    {{-- Nothing stored. Say why nobody looked, when the shop has
                         automatic checks on and this order was passed over. --}}
                    @if($bdCourierSkip === \App\Jobs\CheckOrderCourier::SKIP_REPEAT)
                        <p class="text-sm text-ink-700/60 mb-3">
                            Not checked automatically — <strong>{{ $order->customer_name }}</strong> has
                            ordered here {{ $insight['total'] }} time{{ $insight['total'] === 1 ? '' : 's' }}
                            before, so the shop's own record stands in for it: see
                            <strong>Delivery reliability</strong> on this page. Check anyway if you want
                            the picture from every other courier too.
                        </p>
                    @elseif($bdCourierSkip === null && $bdCourierAuto)
                        <p class="text-sm text-ink-700/60 mb-3">
                            First order from <strong>{{ $order->customer_phone }}</strong>, and a number
                            nobody has sold to before is looked up automatically. If nothing appears here
                            in a minute or two, press below to do it now.
                        </p>
                    @else
                        <p class="text-sm text-ink-700/60 mb-3">
                            Check how many parcels <strong>{{ $order->customer_phone }}</strong> has accepted
                            versus refused across every major courier, before you ship COD.
                        </p>
                    @endif
                @else
                    @if($bdCourier['stale'] ?? false)
                        <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-3">
                            This is the last check on record, from
                            {{ \Illuminate\Support\Carbon::parse($bdCourier['checked_at'])->format('d M Y') }}.
                            It may have moved since — re-check below for today's figures.
                        </p>
                    @endif
                    @php [$panelTone, $badgeTone, $noteTone] = $tones[$bdCourier['risk']['tone']] ?? $tones['ink']; @endphp

                    <div class="rounded-lg border {{ $panelTone }} px-3 py-3 mb-4">
                        <div class="flex items-center gap-2">
                            <span class="badge {{ $badgeTone }}">{{ $bdCourier['risk']['label'] }}</span>
                            <span class="text-lg font-semibold">{{ $bdCourier['summary']['success_ratio'] }}%</span>
                            <span class="text-xs text-ink-700/50">success rate</span>
                        </div>
                        <p class="mt-1 text-xs {{ $noteTone }}">{{ $bdCourier['risk']['note'] }}</p>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-center mb-4">
                        <div class="rounded-lg bg-ink-50 py-2">
                            <div class="text-lg font-semibold">{{ number_format($bdCourier['summary']['total_parcel']) }}</div>
                            <div class="text-[11px] text-ink-700/55">Total orders</div>
                        </div>
                        <div class="rounded-lg bg-green-50 py-2">
                            <div class="text-lg font-semibold text-green-700">{{ number_format($bdCourier['summary']['success_parcel']) }}</div>
                            <div class="text-[11px] text-ink-700/55">Delivered</div>
                        </div>
                        <div class="rounded-lg bg-red-50 py-2">
                            <div class="text-lg font-semibold text-red-700">{{ number_format($bdCourier['summary']['cancelled_parcel']) }}</div>
                            <div class="text-[11px] text-ink-700/55">Cancelled</div>
                        </div>
                    </div>

                    @if(! empty($bdCourier['couriers']))
                        <details class="mb-3">
                            <summary class="cursor-pointer text-xs font-medium text-ink-700/70 hover:text-ink-900">
                                Breakdown by courier ({{ count($bdCourier['couriers']) }})
                            </summary>
                            <table class="mt-2 w-full text-xs">
                                <thead class="text-ink-700/50 text-left">
                                    <tr><th class="py-1">Courier</th><th class="py-1 text-right">Total</th><th class="py-1 text-right">OK</th><th class="py-1 text-right">Cancel</th><th class="py-1 text-right">Rate</th></tr>
                                </thead>
                                <tbody class="divide-y divide-ink-100">
                                    @foreach($bdCourier['couriers'] as $c)
                                        <tr>
                                            <td class="py-1.5">
                                                <span class="flex items-center gap-1.5">
                                                    @if($c['logo'])<img src="{{ $c['logo'] }}" alt="" class="h-4 w-4 rounded object-contain" loading="lazy">@endif
                                                    {{ $c['name'] }}
                                                </span>
                                            </td>
                                            <td class="py-1.5 text-right">{{ $c['total_parcel'] }}</td>
                                            <td class="py-1.5 text-right text-green-700">{{ $c['success_parcel'] }}</td>
                                            <td class="py-1.5 text-right text-red-700">{{ $c['cancelled_parcel'] }}</td>
                                            <td class="py-1.5 text-right font-medium">{{ $c['success_ratio'] }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </details>
                    @endif

                    @if(! empty($bdCourier['reports']))
                        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-3 mb-3">
                            <p class="text-sm font-semibold text-red-800">
                                ⚠️ Fraud reports ({{ count($bdCourier['reports']) }})
                            </p>
                            <ul class="mt-2 space-y-2">
                                @foreach($bdCourier['reports'] as $r)
                                    <li class="text-xs text-red-900/80">
                                        <div class="flex items-center gap-1.5 font-medium">
                                            @if(! empty($r['courierLogo']))<img src="{{ $r['courierLogo'] }}" alt="" class="h-3.5 w-3.5 rounded object-contain" loading="lazy">@endif
                                            {{ $r['name'] ?? 'Reported' }}
                                            @if(! empty($r['courierName']))<span class="text-red-900/50">· {{ $r['courierName'] }}</span>@endif
                                        </div>
                                        @if(! empty($r['details']))<p class="mt-0.5">{{ $r['details'] }}</p>@endif
                                        @if(! empty($r['created_at']))
                                            <p class="text-red-900/45">{{ \Illuminate\Support\Carbon::parse($r['created_at'])->format('d M Y') }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif

                <form action="{{ route('admin.orders.courier-check', $order) }}" method="POST">
                    @csrf
                    <button class="btn-outline w-full">
                        {{ $bdCourier ? '↻ Re-check courier history' : '🔍 Check courier history' }}
                    </button>
                </form>
                <p class="mt-2 text-[11px] text-ink-700/40 text-center">Uses one BDCourier credit.</p>
            </div>
        @endif

        <!-- Steadfast -->
        <div class="card p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold">Courier (Steadfast)</h2>
                @if($balance !== null)<span class="text-xs text-ink-700/50">Balance: <strong>৳{{ number_format((float) $balance, 0) }}</strong></span>@endif
            </div>
            @if($order->shipment?->consignment_id)
                @php
                    $cs = strtolower((string) $order->shipment->status);
                    $deliveryBadge = str_contains($cs, 'partial') ? 'bg-amber-100 text-amber-700'
                        : (str_contains($cs, 'deliver') ? 'bg-green-100 text-green-700'
                        : (str_contains($cs, 'cancel') || str_contains($cs, 'return') ? 'bg-red-100 text-red-700'
                        : 'bg-gold-100 text-gold-800'));
                    $resp = (array) ($order->shipment->response ?? []);
                @endphp
                <div class="text-sm space-y-1.5">
                    <p>Delivery status: <span class="badge {{ $deliveryBadge }} capitalize">{{ str_replace('_', ' ', $order->shipment->status) }}</span></p>
                    <p class="text-ink-700/70">Consignment: <strong>{{ $order->shipment->consignment_id }}</strong></p>
                    <p class="text-ink-700/70">Tracking: <strong>{{ $order->shipment->tracking_code }}</strong></p>
                    <p class="text-ink-700/70">Invoice: <strong>{{ $order->shipment->bookedInvoice() }}</strong> · COD {{ money($order->shipment->cod_amount) }}</p>
                    @if(!empty($resp['note']) || !empty($resp['delivery_note']))<p class="text-xs text-ink-700/60">Courier note: {{ $resp['note'] ?? $resp['delivery_note'] }}</p>@endif
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <form action="{{ route('admin.orders.steadfast.refresh', $order) }}" method="POST">@csrf<button class="btn-outline w-full">Refresh status</button></form>
                    @if($order->isAwaitingLabel())
                        <a href="{{ route('admin.orders.labels', ['ids' => $order->id]) }}" target="_blank" class="btn-outline w-full text-center">🖨 Print label</a>
                    @else
                        <span class="btn-outline w-full text-center opacity-50 cursor-not-allowed"
                              title="Labels print while the order is booked with the courier and waiting to be handed over">🖨 Print label</span>
                    @endif
                    <a href="{{ route('admin.orders.cards', ['ids' => $order->id]) }}" target="_blank" class="btn-outline w-full text-center">💌 Print thank-you card</a>
                </div>

                {{-- A changed COD, a corrected address, a replacement parcel: a
                     new consignment from the order as it is now. data-no-ajax so
                     a cancelled confirmation really cancels, and the result
                     (with its reminder about the old consignment) is a full,
                     unmissable page message rather than a three-second toast. --}}
                @if($rebookConfirm)
                    <form action="{{ route('admin.orders.steadfast.rebook', $order) }}" method="POST" class="mt-2" data-no-ajax
                          onsubmit="return confirm({{ \Illuminate\Support\Js::from($rebookConfirm) }})">
                        @csrf
                        <input type="hidden" name="replaces" value="{{ $currentShipment->id }}">
                        @if($codNeedsConfirm)
                            <label class="mb-1.5 flex items-start gap-1.5 text-xs text-amber-900">
                                <input type="checkbox" name="confirm_cod" value="1" required class="mt-0.5">
                                <span>Collect {{ money($courierNow['cod_amount']) }} on delivery — #{{ $currentShipment->consignment_id }} was booked as prepaid (COD {{ money(0) }})</span>
                            </label>
                        @endif
                        <button class="btn-outline w-full">↻ Book again with courier</button>
                    </form>
                    <p class="mt-1 text-[11px] text-ink-700/45 text-center">
                        Sends a new consignment with the order as it is now. The current one is not cancelled at Steadfast.
                    </p>
                @endif

                @if($replacedShipments->isNotEmpty())
                    <div class="mt-4 pt-3 border-t border-ink-100">
                        <p class="text-xs text-ink-700/60 mb-1.5">Replaced consignments ({{ $replacedShipments->count() }}) — kept for reference, they no longer move this order:</p>
                        <ul class="space-y-1.5 text-xs">
                            @foreach($replacedShipments as $old)
                                <li class="rounded border border-ink-100 px-2 py-1.5">
                                    <div class="flex flex-wrap justify-between gap-x-2">
                                        <span class="break-all">#{{ $old->consignment_id }} · inv {{ $old->bookedInvoice() }}</span>
                                        <span class="capitalize">{{ str_replace('_', ' ', $old->status ?: 'unknown') }}</span>
                                    </div>
                                    <div class="text-ink-700/50">COD {{ money($old->cod_amount) }} · replaced {{ $old->superseded_at?->format('d M, H:i') }}</div>
                                    @unless($old->isSettled())
                                        <div class="mt-0.5 text-amber-800">Still live at Steadfast unless it was cancelled in their panel.</div>
                                    @endunless
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <p class="text-sm text-ink-700/60 mb-3">Create a courier consignment for COD ৳{{ number_format($order->total,0) }}.</p>
                <form action="{{ route('admin.orders.steadfast', $order) }}" method="POST">@csrf<button class="btn-primary w-full">Send to Steadfast</button></form>
            @endif

            {{-- Courier-confirmed track record for this customer --}}
            @if(($courier['total'] ?? 0) > 0)
                <div class="mt-4 pt-3 border-t border-ink-100">
                    <p class="text-xs text-ink-700/60 mb-1.5">Courier outcomes across {{ $courier['total'] }} shipment(s):</p>
                    <div class="flex flex-wrap gap-1.5 text-[11px]">
                        <span class="badge bg-green-100 text-green-700">{{ $courier['delivered'] }} delivered</span>
                        @if($courier['partial'])<span class="badge bg-amber-100 text-amber-700">{{ $courier['partial'] }} partial</span>@endif
                        @if($courier['cancelled'])<span class="badge bg-red-100 text-red-700">{{ $courier['cancelled'] }} cancelled</span>@endif
                        @if($courier['returned'])<span class="badge bg-red-100 text-red-700">{{ $courier['returned'] }} returned</span>@endif
                        @if($courier['pending'])<span class="badge bg-ink-100 text-ink-600">{{ $courier['pending'] }} in transit</span>@endif
                    </div>
                    @if($courier['success_rate'] !== null)<p class="mt-1.5 text-xs text-ink-700/60">Courier success rate: <strong>{{ $courier['success_rate'] }}%</strong></p>@endif
                </div>
            @endif
        </div>

        <!-- Thank-you card message for this customer -->
        <div class="card p-5">
            <h2 class="font-semibold mb-1">💌 Thank-you card</h2>
            <p class="text-xs text-ink-700/60 mb-3">
                Printed message for this customer. Leave it empty to use the
                {{ (int) ($order->customer?->total_orders ?? 0) > 1 ? 'repeat-customer' : 'new-customer' }} default.
                <a href="{{ route('admin.orders.card-templates') }}" class="text-gold-700 underline">Edit defaults</a>
            </p>
            <form action="{{ route('admin.orders.cards.messages') }}" method="POST" class="space-y-2">
                @csrf
                <textarea name="messages[{{ $order->id }}]" rows="4" class="input text-sm"
                          placeholder="Dear {{ $order->customer_name }}, thank you for…">{{ $order->card_message }}</textarea>
                @if(blank($order->card_message))
                    <p class="text-[11px] text-ink-700/50 whitespace-pre-line border-l-2 border-ink-100 pl-2">{{ \App\Http\Controllers\Admin\OrderController::cardMessageFor($order) }}</p>
                @endif
                @php $packing = in_array($order->status, ['processing', 'booked'], true); @endphp
                <div class="grid grid-cols-2 gap-2">
                    <button class="btn-outline w-full">Save message</button>
                    @if($packing)
                        <a href="{{ route('admin.orders.cards', ['ids' => $order->id]) }}" target="_blank"
                           class="btn-outline w-full text-center">🖨 Print card</a>
                    @else
                        <span class="btn-outline w-full text-center opacity-50 cursor-not-allowed"
                              title="Cards print while the order is being packed">🖨 Print card</span>
                    @endif
                </div>
                @unless($packing)
                    <p class="text-[11px] text-ink-700/50">Cards print while this order is being packed — <strong>Processing</strong> or <strong>Booked with courier</strong>.</p>
                @endunless
            </form>
        </div>

        <!-- Custom SMS -->
        <div class="card p-5">
            <h2 class="font-semibold mb-3">Send SMS</h2>
            <form action="{{ route('admin.orders.sms', $order) }}" method="POST" class="space-y-2">
                @csrf
                <textarea name="message" rows="3" class="input" placeholder="Message to {{ $order->customer_phone }}">Dear {{ $order->customer_name }}, </textarea>
                <button class="btn-outline w-full">Send SMS</button>
            </form>
        </div>
    </div>
</div>
@endsection
