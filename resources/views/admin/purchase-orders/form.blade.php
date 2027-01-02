@extends('layouts.admin')
@section('title', $order->exists ? 'Edit purchase order' : 'New purchase order')
@section('heading', $order->exists ? 'Edit PO · '.$order->po_number : 'New purchase order')

@section('content')
@if($errors->any())<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 text-sm">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ $order->exists ? route('admin.purchase-orders.update', $order) : route('admin.purchase-orders.store') }}"
      x-data="poForm({{ Illuminate\Support\Js::from($initialItems) }}, {{ $order->exists ? 'true' : 'false' }})" x-ref="form"
      @input="queueSave()" @change="queueSave()" @submit="onSubmit($event)" @po-import.window="importItems($event.detail)" class="po-form" data-no-float-save>
    @csrf
    <template x-if="exists"><input type="hidden" name="_method" value="PUT"></template>

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Main: supplier + items --}}
        <div class="min-w-0 lg:col-span-2 space-y-6">
            <div class="card p-5">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <h2 class="font-semibold">Order details</h2>
                    <span class="text-xs" :class="saveTone" x-text="saveLabel" role="status" aria-live="polite"></span>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="label">Supplier *</label>
                        <select name="supplier_id" class="input" required>
                            <option value="">Choose supplier…</option>
                            @foreach($suppliers as $s)
                                <option value="{{ $s->id }}" @selected(old('supplier_id', $order->supplier_id) == $s->id)>{{ $s->name }} ({{ $s->country }})</option>
                            @endforeach
                        </select>
                        @if($suppliers->isEmpty())<p class="text-xs text-red-600 mt-1"><a href="{{ route('admin.suppliers.index') }}" class="underline">Add a supplier</a> first.</p>@endif
                    </div>
                    <div>
                        <label class="label">Status</label>
                        <select name="status" class="input">
                            @foreach($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(old('status', $order->status) == $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">PO number</label>
                        {{-- No browser suggestions: they offer the numbers of earlier
                             POs, and a number can belong to one PO only. --}}
                        <input name="po_number" x-ref="poNumber" value="{{ old('po_number', $order->po_number) }}" class="input" placeholder="Auto-generated if blank" autocomplete="off">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="label">Ordered</label><input type="date" name="ordered_at" x-ref="orderedAt" value="{{ old('ordered_at', $order->ordered_at?->format('Y-m-d')) }}" class="input"></div>
                        <div><label class="label">Expected</label><input type="date" name="expected_at" value="{{ old('expected_at', $order->expected_at?->format('Y-m-d')) }}" class="input"></div>
                    </div>
                </div>
            </div>

            {{-- Line items --}}
            <div class="card p-4 sm:p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold">Items</h2>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" @click="pickProducts('all')" class="btn-primary text-sm py-1.5">+ Add from your products</button>
                        <button type="button" @click="pickProducts('restock')" class="btn-outline text-sm py-1.5">Restock list{{ $restockCount ? ' ('.$restockCount.')' : '' }}</button>
                        <button type="button" @click="$dispatch('open-po-picker', { except: poId, currency })" class="hidden sm:inline-flex btn-outline text-sm py-1.5"><x-admin.icon name="repeat" /> Add from earlier PO</button>
                        <button type="button" @click="addItemAndFocus()" class="hidden sm:inline-flex btn-outline text-sm py-1.5">+ Blank line</button>
                    </div>
                </div>

                <div class="space-y-4">
                    <template x-for="(item, i) in items" :key="i">
                        <div class="rounded-lg border border-ink-100 p-3" data-po-item>
                            <div>
                                {{-- Top row: thumb + name + sku + delete --}}
                                <div class="po-top">
                                    <span class="w-12 h-12 rounded-md bg-ink-100 overflow-hidden shrink-0 grid place-items-center text-ink-400 text-xs">
                                        <template x-if="item.image_url"><img :src="item.image_url" class="w-full h-full object-cover" alt=""></template>
                                        <template x-if="!item.image_url"><span>IMG</span></template>
                                    </span>
                                    <input :name="`items[${i}][product_name]`" x-model="item.product_name" @change="matchProduct(item)" class="input po-name" placeholder="Product name *" list="po-products">
                                    <input :name="`items[${i}][sku]`" x-model="item.sku" class="input po-sku" placeholder="SKU">
                                    <button type="button" @click="duplicateItem(i)" class="shrink-0 text-ink-700/70 hover:bg-ink-100 rounded p-2" title="Duplicate product" aria-label="Duplicate product"><x-admin.icon name="copy" /></button>
                                    <button type="button" @click="removeItem(i)" class="shrink-0 text-red-600 hover:bg-red-50 rounded p-2" title="Remove product" aria-label="Remove product"><x-admin.icon name="trash" /></button>
                                </div>

                                {{-- Which of our own products this line restocks. The name can be
                                     reworded for the supplier without losing that. --}}
                                <input type="hidden" :name="`items[${i}][product_id]`" :value="item.product_id || ''">
                                <p x-show="item.product_id" class="mt-1 text-xs text-ink-700/60">
                                    <span class="text-green-700">✓ Your product</span><span x-show="item.linked_name && item.linked_name !== item.product_name" x-text="': ' + item.linked_name"></span>
                                    <button type="button" @click="item.product_id = null; item.linked_name = ''" class="ml-1 text-ink-700/50 hover:text-red-600 hover:underline" title="This line is for something else">Unlink</button>
                                </p>

                                {{-- Prices --}}
                                <div class="flex flex-wrap items-end gap-2 mt-2">
                                    <div><label class="label">Unit cost ({{ '' }}<span x-text="currency"></span>)</label><input :name="`items[${i}][unit_cost]`" x-model="item.unit_cost" type="number" step="0.01" min="0" class="input w-28" placeholder="0.00"></div>
                                    <div><label class="label">Target</label><input :name="`items[${i}][target_price]`" x-model="item.target_price" type="number" step="0.01" min="0" class="input w-24"></div>
                                    <span class="text-sm text-green-700 pb-2" x-show="rate > 0">= ৳<span x-text="(item.unit_cost * rate).toFixed(0)"></span> each</span>
                                    <span class="text-xs text-ink-700/50 pb-2 ml-auto">Qty <strong x-text="itemQty(item)"></strong> · <span x-text="currency"></span> <span x-text="(itemQty(item) * (item.unit_cost||0)).toFixed(2)"></span></span>
                                </div>

                                {{-- Links: both optional, a PO never needs an Alibaba link --}}
                                <div class="po-links mt-2">
                                    <div class="po-link">
                                        <input :name="`items[${i}][product_link]`" x-model="item.product_link" class="input" placeholder="Supplier link (optional)" aria-label="Supplier link">
                                        <a x-show="linkOf(item)" :href="linkOf(item) || null" target="_blank" rel="noopener noreferrer" title="Open the supplier page in a new tab" class="btn-outline text-xs whitespace-nowrap">Open ↗</a>
                                    </div>
                                    <div class="po-link">
                                        <input :name="`items[${i}][image_url]`" x-model="item.image_url" class="input" placeholder="Image URL (optional)" aria-label="Image URL">
                                        <button type="button" x-show="item.product_link" @click="fetchImg(item)" title="Take the photo from the supplier link" class="btn-outline text-xs whitespace-nowrap"><x-admin.icon name="image" /> Auto-fetch</button>
                                    </div>
                                </div>

                                {{-- Attributes --}}
                                <div class="flex flex-wrap items-center gap-1.5 mt-3">
                                    <span class="text-xs text-ink-700/50">Attributes:</span>
                                    <template x-for="(a, ai) in item.attribute_names" :key="ai">
                                        <span class="inline-flex items-center gap-1 rounded-full bg-ink-100 px-2 py-0.5 text-xs">
                                            <span x-text="a"></span>
                                            <button type="button" @click="removeAttr(item, a)" class="text-ink-700/50 hover:text-red-600">×</button>
                                        </span>
                                    </template>
                                    <template x-for="preset in attrPresets" :key="preset">
                                        <button type="button" x-show="!item.attribute_names.includes(preset)" @click="addAttr(item, preset)" class="rounded-full border border-dashed border-ink-300 px-2 py-0.5 text-xs text-ink-700/60 hover:border-gold-400">+ <span x-text="preset"></span></button>
                                    </template>
                                    <button type="button" @click="addCustomAttr(item)" class="rounded-full border border-dashed border-ink-300 px-2 py-0.5 text-xs text-ink-700/60 hover:border-gold-400">+ Custom</button>
                                </div>

                                {{-- Variant rows --}}
                                <div class="mt-2">
                                    <div class="flex items-center justify-between mb-1">
                                        <span class="text-xs text-ink-700/50">Variants · total qty <strong x-text="itemQty(item)"></strong></span>
                                        <button type="button" @click="addVariant(item)" class="text-xs text-gold-700 hover:underline">+ Add row</button>
                                    </div>
                                    <table class="w-full text-sm po-variants">
                                        <thead>
                                            <tr class="text-left text-xs text-ink-700/50">
                                                <template x-for="a in item.attribute_names" :key="a"><th class="py-1 pr-2" x-text="a"></th></template>
                                                <th class="py-1 pr-2 w-20">Qty</th><th class="w-6"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(v, vi) in item.variants" :key="vi">
                                                <tr>
                                                    <template x-for="a in item.attribute_names" :key="a">
                                                        <td class="py-1 pr-2" :data-label="a"><input x-model="v.attrs[a]" class="input py-1 text-sm" :placeholder="a" :aria-label="a"></td>
                                                    </template>
                                                    <td class="py-1 pr-2" data-label="Qty"><input x-model="v.qty" type="number" min="0" class="input py-1 text-sm w-20" aria-label="Quantity"></td>
                                                    <td class="po-variant-x"><button type="button" @click="removeVariant(item, vi)" class="text-red-600 text-sm px-2 py-1" title="Remove row" aria-label="Remove row">×</button></td>
                                                </tr>
                                            </template>
                                            <tr x-show="!item.attribute_names.length">
                                                <td class="py-1 pr-2 text-xs text-ink-700/40" colspan="2">No attributes — add one above, or just set a quantity:</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                {{-- Hidden serialised attribute/variant data --}}
                                <input type="hidden" :name="`items[${i}][attribute_names_json]`" :value="JSON.stringify(item.attribute_names)">
                                <input type="hidden" :name="`items[${i}][variants_json]`" :value="JSON.stringify(item.variants)">
                                @if($order->exists)<input type="hidden" :name="`items[${i}][received_qty]`" :value="item.received_qty || 0">@endif
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-between items-center mt-3 pt-3 border-t border-ink-100 text-sm">
                    <span class="text-ink-700/60">Total qty: <strong x-text="totalQty"></strong></span>
                    <span class="font-medium">Subtotal: <span x-text="currency"></span> <span x-text="itemsSubtotal.toFixed(2)"></span> <span class="text-ink-700/50" x-show="rate > 0">≈ ৳<span x-text="(itemsSubtotal * rate).toFixed(0)"></span></span></span>
                </div>

                <datalist id="po-products">
                    @foreach($products as $p)<option value="{{ $p->name }}">{{ $p->sku }}</option>@endforeach
                </datalist>
            </div>
        </div>

        {{-- Sidebar: costs + totals --}}
        <div class="space-y-6">
            <div class="card p-5 lg:sticky lg:top-4">
                <h2 class="font-semibold mb-3">Costs &amp; shipping</h2>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">Currency</label><input name="currency" x-model="currency" class="input" placeholder="USD"></div>
                    <div><label class="label">Rate → BDT</label><input name="exchange_rate" x-model="rate" type="number" step="0.0001" min="0" class="input" placeholder="e.g. 122"></div>
                </div>
                {{-- Ship to: typed, or filled from an address saved under a name. The
                     PO keeps its own copy, so a later change to a saved address
                     never rewrites an order already sent. The extra fields here have
                     no name, so neither Save nor the autosave posts them. --}}
                <div class="mt-2" x-data="shipTo(@js($addresses), @js((string) old('ship_to', $order->ship_to)), @js(route('admin.purchase-orders.addresses.store')))">
                    <label class="label" for="po-ship-to">Ship to <span class="font-normal text-ink-700/50">(printed on the PDF)</span></label>
                    <select x-show="saved.length" x-model="chosen" @change="pick()" class="input mb-2" aria-label="Saved addresses">
                        <option value="">Choose a saved address…</option>
                        <template x-for="a in saved" :key="a.id"><option :value="String(a.id)" :selected="String(a.id) === chosen" x-text="a.name"></option></template>
                    </select>
                    <textarea id="po-ship-to" name="ship_to" x-model="text" rows="4" class="input" placeholder="Forwarder / warehouse name, address, contact…"></textarea>

                    <div x-show="!naming" class="flex flex-wrap items-center gap-2 mt-1 text-xs">
                        <button type="button" x-show="current && changed" :disabled="busy" @click="store(current)" class="text-gold-700 hover:underline py-1" x-text="current ? 'Update “' + current.name + '”' : ''"></button>
                        <button type="button" x-show="text.trim() && (!current || changed)" @click="startNaming('')" class="text-gold-700 hover:underline py-1" x-text="current ? 'Save as a new address' : 'Save this address'"></button>
                        <button type="button" x-show="current && !changed" @click="startNaming(current.name, current)" class="text-gold-700 hover:underline py-1">Rename</button>
                        <button type="button" x-show="current && !changed" :disabled="busy" @click="remove()" class="text-red-600 hover:underline py-1">Delete from saved</button>
                        <span x-show="note" x-text="note" class="text-green-700" role="status"></span>
                    </div>
                    <div x-show="naming" x-cloak class="po-link mt-2" @input.stop @change.stop>
                        <input x-ref="name" x-model="name" @keydown.enter.prevent="store(renaming)" @keydown.escape.stop="naming = false" maxlength="80" class="input" placeholder="Name, e.g. FRK Cargo Guangzhou" aria-label="Name for this address" autocomplete="off">
                        <button type="button" :disabled="busy" @click="store(renaming)" class="btn-primary text-xs">Save</button>
                        <button type="button" @click="naming = false; error = ''" class="btn-outline text-xs">Cancel</button>
                    </div>
                    <p x-show="error" x-text="error" class="text-xs text-red-600 mt-1" role="alert"></p>
                </div>
                <div class="mt-2"><label class="label">Courier / shipping name</label><input name="courier_name" value="{{ old('courier_name', $order->courier_name) }}" class="input" placeholder="Pathao, FedEx…"></div>
                <div class="mt-2"><label class="label">Tracking &amp; shipping details</label><textarea name="courier_tracking" rows="4" class="input" placeholder="Tracking numbers, shipping address, forwarder notes…">{{ old('courier_tracking', $order->courier_tracking) }}</textarea></div>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    <div><label class="label">Courier cost</label><input name="courier_cost" x-model="courier" type="number" step="0.01" min="0" class="input"></div>
                    <div><label class="label">Processing %</label><input name="processing_pct" x-model="processing" type="number" step="0.01" min="0" class="input"></div>
                </div>

                <dl class="mt-4 space-y-1.5 text-sm border-t border-ink-100 pt-3">
                    <div class="flex justify-between"><dt class="text-ink-700/60">Items</dt><dd><span x-text="currency"></span> <span x-text="itemsSubtotal.toFixed(2)"></span></dd></div>
                    <div class="flex justify-between"><dt class="text-ink-700/60">Courier</dt><dd><span x-text="currency"></span> <span x-text="(Number(courier)||0).toFixed(2)"></span></dd></div>
                    <div class="flex justify-between"><dt class="text-ink-700/60">Processing</dt><dd><span x-text="currency"></span> <span x-text="processingFee.toFixed(2)"></span></dd></div>
                    <div class="flex justify-between font-semibold text-base border-t border-ink-100 pt-2"><dt>Total</dt><dd><span x-text="currency"></span> <span x-text="grandTotal.toFixed(2)"></span></dd></div>
                    <div class="flex justify-between text-xs text-ink-700/50" x-show="rate > 0"><dt>≈ in BDT</dt><dd>৳<span x-text="(grandTotal * rate).toFixed(0)"></span></dd></div>
                </dl>

                <div class="mt-3"><label class="label">Notes</label><textarea name="notes" rows="3" class="input" placeholder="MOQ, payment terms, packaging…">{{ old('notes', $order->notes) }}</textarea></div>

                <button class="btn-primary w-full mt-4" x-text="exists ? 'Save & close' : 'Create purchase order'">{{ $order->exists ? 'Save & close' : 'Create purchase order' }}</button>
                <p class="text-center text-xs mt-2" :class="saveTone" x-text="saveLabel"></p>
                {{-- Saves first, then opens the split box on the order's own page:
                     what moves is always what was saved. --}}
                <input type="hidden" name="then" x-ref="then" value="">
                <button type="button" x-show="exists && items.length > 1" @click="saveAndSplit()" class="btn-outline w-full mt-3"><x-admin.icon name="copy" /> Split into 2 POs</button>
            </div>
        </div>
    </div>
    {{-- One floating bar for adding lines and saving, reachable from anywhere
         down a long order. Save lives in here, so the panel's own floating Save
         stays off this form (data-no-float-save): the two used to sit on top of
         each other on a phone (owner, 1 Jan 2027). The `fixed` class is what the
         page's entrance animation looks for, so the bar stays put during it. --}}
    <div class="po-bar fixed">
        <p class="po-bar-state" :class="saveTone" x-text="saveLabel"></p>
        <div class="po-bar-row">
            <button type="button" @click="$dispatch('open-po-picker', { except: poId, currency })" class="btn-outline"><x-admin.icon name="repeat" /> Earlier PO</button>
            <button type="button" @click="addItemAndFocus()" class="btn-outline"><x-admin.icon name="plus" /> Blank</button>
            <button type="button" @click="pickProducts('all')" class="btn-outline"><x-admin.icon name="box" /> Products</button>
            <button type="submit" class="btn-primary"><x-admin.icon name="check" /> <span x-text="exists ? 'Save & close' : 'Create'">{{ $order->exists ? 'Save & close' : 'Create' }}</span></button>
        </div>
    </div>
</form>

{{--
    "Add from earlier PO": browse past purchase orders, open one, tick the
    items to bring over. Lives outside the form so its search box and
    checkboxes never reach the autosave; the picked items go back to the form
    as a window `po-import` event ({ po_number, items }).
--}}
<div x-data="poPicker(@js(route('admin.purchase-orders.earlier')))"
     @open-po-picker.window="show($event.detail)" @keydown.escape.window="open && close()"
     x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
    <div class="absolute inset-0 bg-black/50" @click="close()"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="po-picker-title">
        <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-ink-100">
            <h2 id="po-picker-title" class="font-semibold">
                <span x-show="!picked">Add items from an earlier PO</span>
                <span x-show="picked" x-text="picked && (picked.po_number + ' · ' + (picked.supplier || ''))"></span>
            </h2>
            <button type="button" @click="close()" class="text-ink-700/60 hover:text-ink-900 text-xl leading-none px-2" aria-label="Close">×</button>
        </div>

        {{-- Step 1: the list of earlier POs --}}
        <div x-show="!picked" class="flex flex-col min-h-0 flex-1">
            <div class="flex flex-wrap gap-2 px-5 py-3">
                <input x-ref="q" x-model="q" @input="search()" @keydown.enter.prevent="results[0] && pick(results[0])"
                       class="input flex-1 min-w-[180px] text-sm" placeholder="Search PO number, supplier or product…">
                <select x-model="supplier" @change="search(true)" class="input py-2 text-sm w-auto">
                    <option value="">All suppliers</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="overflow-y-auto flex-1 px-5 pb-4">
                <p x-show="loading" class="text-sm text-ink-700/50 py-2">Loading…</p>
                <p x-show="!loading && !results.length" class="text-sm text-ink-700/50 py-2" x-text="q.trim() || supplier ? 'No earlier purchase orders match.' : 'No earlier purchase orders yet.'"></p>
                <ul x-show="results.length" class="divide-y divide-ink-100 rounded-md border border-ink-100">
                    <template x-for="po in results" :key="po.id">
                        <li>
                            <button type="button" @click="pick(po)" class="w-full flex items-center gap-3 px-3 py-2.5 text-left text-sm hover:bg-ink-50">
                                <span class="flex-1 min-w-0">
                                    <span class="font-medium" x-text="po.po_number"></span>
                                    <span class="text-ink-700/60" x-text="' · ' + (po.supplier || '—')"></span>
                                    <span class="block text-xs text-ink-700/50" x-text="[po.ordered_at, po.status, po.items_count + (po.items_count === 1 ? ' item' : ' items')].filter(Boolean).join(' · ')"></span>
                                </span>
                                <span class="text-xs text-ink-700/60 shrink-0 whitespace-nowrap" x-text="po.currency + ' ' + po.total.toFixed(2)"></span>
                                <span class="text-ink-400 shrink-0">›</span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </div>

        {{-- Step 2: that PO's items, ticked to copy --}}
        <div x-show="picked" class="flex flex-col min-h-0 flex-1">
            <div class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                <button type="button" @click="back()" class="text-gold-700 hover:underline">‹ All POs</button>
                <label class="inline-flex items-center gap-2 ml-auto" x-show="items.length">
                    <input type="checkbox" :checked="allChecked" @change="toggleAll($event.target.checked)"> Select all
                </label>
            </div>
            <div x-show="currencyMismatch" class="px-5 pb-2">
                <p class="rounded-md bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 text-xs">
                    That PO was priced in <strong x-text="pickedCurrency"></strong>, this one is in <strong x-text="currency"></strong>. Check the unit costs after adding.
                </p>
            </div>
            <div class="overflow-y-auto flex-1 px-5 pb-3">
                <p x-show="loading" class="text-sm text-ink-700/50 py-2">Loading items…</p>
                <p x-show="error" class="text-sm text-red-600 py-2" x-text="error"></p>
                <ul x-show="!loading && items.length" class="divide-y divide-ink-100 rounded-md border border-ink-100">
                    <template x-for="(it, k) in items" :key="k">
                        <li>
                            <label class="flex items-center gap-3 px-3 py-2 text-sm cursor-pointer hover:bg-ink-50">
                                <input type="checkbox" x-model="checked" :value="k">
                                <span class="w-10 h-10 rounded-md bg-ink-100 overflow-hidden shrink-0 grid place-items-center text-ink-400 text-xs">
                                    <template x-if="it.image_url"><img :src="it.image_url" class="w-full h-full object-cover" alt=""></template>
                                    <template x-if="!it.image_url"><span>IMG</span></template>
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block truncate font-medium" x-text="it.product_name"></span>
                                    <span class="block truncate text-xs text-ink-700/50" x-text="[it.sku, variantSummary(it)].filter(Boolean).join(' · ')"></span>
                                </span>
                                <span class="text-xs text-ink-700/70 shrink-0 whitespace-nowrap text-right">
                                    Qty <strong x-text="qtyOf(it)"></strong><br>
                                    <span x-text="pickedCurrency + ' ' + Number(it.unit_cost || 0).toFixed(2)"></span> each
                                </span>
                            </label>
                        </li>
                    </template>
                </ul>
            </div>
            <div class="flex flex-wrap items-center gap-3 px-5 py-3 border-t border-ink-100">
                <p class="text-xs text-ink-700/50 flex-1 min-w-[180px]">Quantities, costs, links and variants are copied. You can change them after adding.</p>
                <button type="button" @click="close()" class="text-sm text-ink-700/60 hover:text-ink-900">Cancel</button>
                <button type="button" @click="add()" :disabled="!checked.length" class="btn-primary text-sm disabled:opacity-50"
                        x-text="checked.length ? 'Add ' + checked.length + (checked.length === 1 ? ' item' : ' items') : 'Tick items to add'"></button>
            </div>
        </div>
    </div>
</div>

{{--
    "Add from your products" (owner, 2026-12-23): tick any of our own products,
    all of them, only the low-in-stock ones, or the restock list. Photo, SKU,
    variants and (when we have one) the supplier link come with it. Goes back to
    the form the same way as the earlier-PO picker, and ticks survive a new
    search or list.
--}}
<div x-data="productPicker(@js(route('admin.purchase-orders.products')))"
     @open-product-picker.window="show($event.detail)" @keydown.escape.window="open && close()"
     x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
    <div class="absolute inset-0 bg-black/50" @click="close()"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="product-picker-title">
        <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-ink-100">
            <h2 id="product-picker-title" class="font-semibold">Add from your products</h2>
            <button type="button" @click="close()" class="text-ink-700/60 hover:text-ink-900 text-xl leading-none px-2" aria-label="Close">×</button>
        </div>
        <div class="flex flex-wrap gap-2 px-5 py-3">
            <input x-ref="q" x-model="q" @input="search()" @keydown.enter.prevent="results.length === 1 && toggle(results[0])"
                   class="input flex-1 min-w-[180px] text-sm" placeholder="Search name or SKU…" aria-label="Search products">
            <select x-model="list" @change="search(true)" class="input py-2 text-sm w-auto" aria-label="Which products">
                <option value="all">All products</option>
                <option value="low">Low in stock</option>
                <option value="restock">Restock list</option>
            </select>
        </div>
        <div class="overflow-y-auto flex-1 px-5 pb-3">
            <p x-show="loading && !results.length" class="text-sm text-ink-700/50 py-2">Loading…</p>
            <p x-show="error" class="text-sm text-red-600 py-2" x-text="error"></p>
            <p x-show="!loading && !error && !results.length" class="text-sm text-ink-700/50 py-2" x-text="emptyText"></p>
            <label x-show="results.length" class="flex items-center gap-2 px-3 pb-2 text-sm">
                <input type="checkbox" :checked="allPicked" @change="toggleAll($event.target.checked)"> Select all shown
            </label>
            <ul x-show="results.length" class="divide-y divide-ink-100 rounded-md border border-ink-100">
                <template x-for="p in results" :key="p.id">
                    <li>
                        <label class="flex items-center gap-3 px-3 py-2 text-sm cursor-pointer hover:bg-ink-50">
                            <input type="checkbox" :checked="!!picked[p.id]" @change="toggle(p)">
                            <span class="w-10 h-10 rounded-md bg-ink-100 overflow-hidden shrink-0">
                                <template x-if="p.thumb"><img :src="p.thumb" class="w-full h-full object-cover" alt="" loading="lazy"></template>
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block truncate font-medium" x-text="p.name"></span>
                                <span class="block truncate text-xs text-ink-700/50" x-text="detail(p)"></span>
                            </span>
                            <span x-show="p.stock !== null" class="badge shrink-0" :class="p.stock <= 0 ? 'bg-red-100 text-red-700' : (p.low ? 'bg-amber-100 text-amber-700' : 'bg-ink-100 text-ink-700')" x-text="p.stock + ' left'"></span>
                        </label>
                    </li>
                </template>
            </ul>
            <p x-show="results.length >= 200" class="text-xs text-ink-700/50 pt-2">Showing the first 200. Search to find the rest.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3 px-5 py-3 border-t border-ink-100">
            <p class="text-xs text-ink-700/50 flex-1 min-w-[180px]">Each is added with 1 piece per variant. The unit cost is what you last paid, or the product's cost converted. Check both after adding.</p>
            <button type="button" @click="close()" class="text-sm text-ink-700/60 hover:text-ink-900">Cancel</button>
            <button type="button" @click="add()" :disabled="!count" class="btn-primary text-sm disabled:opacity-50"
                    x-text="count ? 'Add ' + count + (count === 1 ? ' product' : ' products') : 'Tick products to add'"></button>
        </div>
    </div>
</div>

<script>
    function productPicker(url) {
        return {
            open: false, q: '', list: 'all', currency: 'USD', rate: 0, onOrder: [],
            results: [], loading: false, error: '', timer: null, seq: 0, picked: {},
            show(detail = {}) {
                this.open = true;
                this.list = detail.list || 'all';
                this.currency = detail.currency || 'USD';
                this.rate = Number(detail.rate) || 0;
                this.onOrder = detail.onOrder || [];
                this.q = ''; this.results = []; this.picked = {};
                this.search(true);
                this.$nextTick(() => this.$refs.q.focus());
            },
            close() { this.open = false; },
            search(now = false) {
                clearTimeout(this.timer);
                this.timer = setTimeout(async () => {
                    const seq = ++this.seq;
                    this.loading = true; this.error = '';
                    const params = new URLSearchParams({ q: this.q.trim(), list: this.list, currency: this.currency, rate: this.rate });
                    try {
                        const r = await fetch(url + '?' + params, { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const json = await r.json();
                        if (seq === this.seq) this.results = json.results || [];
                    } catch (e) { if (seq === this.seq) { this.results = []; this.error = 'Could not load your products. Try again.'; } }
                    if (seq === this.seq) this.loading = false;
                }, now ? 0 : 250);
            },
            get emptyText() {
                if (this.q.trim()) return 'No products match.';
                return { low: 'Nothing is low in stock.', restock: 'Nothing is waiting on your restock list.' }[this.list] || 'No products yet.';
            },
            get count() { return Object.keys(this.picked).length; },
            get allPicked() { return this.results.length > 0 && this.results.every(p => this.picked[p.id]); },
            toggle(p) { if (this.picked[p.id]) delete this.picked[p.id]; else this.picked[p.id] = p; },
            toggleAll(on) { this.results.forEach(p => { if (on) this.picked[p.id] = p; else delete this.picked[p.id]; }); },
            detail(p) {
                const n = p.item.variants.length;
                return [
                    p.sku, p.item.attribute_names.length ? n + (n === 1 ? ' variant' : ' variants') : '',
                    p.draft ? 'Draft' : '',
                    this.onOrder.includes(p.id) ? 'already on this PO' : (p.on_po ? 'on ' + p.on_po : ''),
                    p.restock && this.list !== 'restock' ? 'on restock list' : '',
                ].filter(Boolean).join(' · ');
            },
            add() {
                const items = Object.values(this.picked).map(p => p.item);
                if (!items.length) return;
                window.dispatchEvent(new CustomEvent('po-import', { detail: { items: JSON.parse(JSON.stringify(items)) } }));
                this.close();
            },
        };
    }

    function poPicker(searchUrl) {
        return {
            open: false, q: '', supplier: '', currency: 'USD', exceptId: 0,
            results: [], loading: false, timer: null, seq: 0,
            picked: null, pickedCurrency: '', items: [], checked: [], error: '',
            show(detail = {}) {
                this.open = true;
                this.currency = (detail.currency || 'USD').toUpperCase();
                this.exceptId = Number(detail.except) || 0;
                this.back();
                this.search(true);
                this.$nextTick(() => this.$refs.q.focus());
            },
            close() { this.open = false; this.back(); },
            back() { this.picked = null; this.items = []; this.checked = []; this.error = ''; },
            search(now = false) {
                clearTimeout(this.timer);
                this.timer = setTimeout(async () => {
                    const seq = ++this.seq;
                    this.loading = true;
                    const params = new URLSearchParams({ q: this.q.trim(), supplier: this.supplier, except: this.exceptId || '' });
                    try {
                        const r = await fetch(searchUrl + '?' + params, { headers: { Accept: 'application/json' } });
                        const json = await r.json();
                        if (seq === this.seq) this.results = json.results || [];
                    } catch (e) { if (seq === this.seq) this.results = []; }
                    if (seq === this.seq) this.loading = false;
                }, now ? 0 : 250);
            },
            async pick(po) {
                this.picked = po; this.items = []; this.checked = []; this.error = ''; this.loading = true;
                try {
                    const r = await fetch(po.items_url, { headers: { Accept: 'application/json' } });
                    if (!r.ok) throw new Error();
                    const json = await r.json();
                    this.items = json.items || [];
                    this.pickedCurrency = (json.currency || 'USD').toUpperCase();
                    this.checked = this.items.map((_, k) => k);
                } catch (e) { this.error = 'Could not load that purchase order. Try again.'; }
                this.loading = false;
            },
            get currencyMismatch() { return this.picked && this.pickedCurrency && this.pickedCurrency !== this.currency; },
            get allChecked() { return this.items.length > 0 && this.checked.length === this.items.length; },
            toggleAll(on) { this.checked = on ? this.items.map((_, k) => k) : []; },
            qtyOf(it) { return (it.variants || []).reduce((s, v) => s + (Number(v.qty) || 0), 0); },
            variantSummary(it) {
                return (it.variants || [])
                    .map(v => Object.values(v.attrs || {}).filter(Boolean).join('/'))
                    .filter(Boolean).join(', ');
            },
            add() {
                const picks = this.checked.map(Number).sort((a, b) => a - b).map(k => this.items[k]).filter(Boolean);
                if (!picks.length) return;
                window.dispatchEvent(new CustomEvent('po-import', { detail: { po_number: this.picked.po_number, items: JSON.parse(JSON.stringify(picks)) } }));
                this.close();
            },
        };
    }

    // The Ship to box: saved addresses to pick from, and saving what is typed
    // under a name. Every request answers with the whole list.
    function shipTo(saved, text, url) {
        const same = (a, b) => (a || '').replace(/\r/g, '').trim() === (b || '').replace(/\r/g, '').trim();
        return {
            saved, text,
            chosen: String(saved.find(a => same(a.address, text))?.id ?? ''),
            naming: false, renaming: null, name: '', busy: false, error: '', note: '',
            get current() { return this.saved.find(a => String(a.id) === this.chosen) || null; },
            get changed() { return !!this.current && !same(this.current.address, this.text); },
            pick() {
                this.naming = false; this.error = ''; this.note = '';
                if (this.current) this.text = this.current.address;
            },
            startNaming(name, renaming = null) {
                this.name = name; this.renaming = renaming; this.naming = true; this.error = ''; this.note = '';
                this.$nextTick(() => this.$refs.name.focus());
            },
            store(address = null) {
                const name = this.naming ? this.name.trim() : address.name;
                return this.send(address ? 'PUT' : 'POST', address, { name, address: this.text }, 'Saved');
            },
            remove() {
                if (confirm('Delete “' + this.current.name + '” from your saved addresses? This purchase order keeps the text.')) this.send('DELETE', this.current, {}, 'Deleted');
            },
            async send(method, address, body, done) {
                if (this.busy) return;
                this.busy = true; this.error = ''; this.note = '';
                try {
                    const res = await fetch(url + (address ? '/' + address.id : ''), {
                        method,
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify(body),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.ok) {
                        this.saved = data.addresses; this.naming = false; this.note = done;
                        this.$nextTick(() => { this.chosen = String(data.id ?? ''); });
                    } else {
                        this.error = res.status === 419 ? 'Session expired, reload the page.'
                            : (data.errors ? Object.values(data.errors)[0][0] : 'Could not save that. Try again.');
                    }
                } catch (e) { this.error = 'Connection lost. Try again.'; }
                this.busy = false;
            },
        };
    }

    function poForm(initial, exists) {
        return {
            // Number boxes here use plain x-model, never x-model.number: that one
            // writes the parsed number back into the box. Cutting the 5 off 12.5
            // leaves "12.", which came back as "12" with the cursor at the
            // front, so the 7 typed next made 712 (owner, 2 Jan 2027). They hold
            // what was typed; the sums below turn it into numbers. A cost of 0
            // opens as an empty box.
            items: initial.map(it => ({ ...it, unit_cost: Number(it.unit_cost) ? it.unit_cost : '' })),
            // Autosave: every edit is posted in the background (debounced) to the
            // same store/update routes as JSON. A new PO is created on its first
            // autosave, after which the form keeps saving to that record.
            exists,
            poId: {{ (int) ($order->id ?? 0) }},
            state: exists ? 'saved' : 'new', // new | idle | pending | saving | saved | error
            savedAt: '',
            saveError: '',
            timer: null,
            saving: false,
            dirty: false,
            submitAfterSave: false,
            init() {
                this.$watch('items', () => this.queueSave());
                window.addEventListener('beforeunload', () => { if (this.dirty && !this.saving) this.save(true); });
            },
            get saveLabel() {
                return {
                    new: 'Autosaves as you edit',
                    idle: 'Choose a supplier to start autosaving',
                    pending: 'Unsaved changes…',
                    saving: 'Saving…',
                    saved: this.savedAt ? 'All changes saved · ' + this.savedAt : 'All changes saved',
                    error: 'Not saved — ' + this.saveError,
                }[this.state];
            },
            get saveTone() { return this.state === 'error' ? 'text-red-600' : (this.state === 'saved' ? 'text-green-700' : 'text-ink-700/50'); },
            queueSave() {
                this.dirty = true;
                if (!this.$refs.form.supplier_id.value) { this.state = 'idle'; return; }
                this.state = 'pending';
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.save(), 1200);
            },
            async save(keepalive = false) {
                clearTimeout(this.timer);
                if (!this.$refs.form.supplier_id.value) return;
                if (this.saving) return; // the in-flight save re-runs when it finishes
                this.saving = true; this.dirty = false; this.state = 'saving';
                try {
                    const res = await fetch(this.$refs.form.action, {
                        method: 'POST', keepalive,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(this.$refs.form),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.ok) {
                        this.poId = data.id;
                        if (!this.exists) {
                            this.exists = true;
                            this.$refs.form.action = data.update_url;
                            if (!this.$refs.poNumber.value) this.$refs.poNumber.value = data.po_number;
                            if (!this.$refs.orderedAt.value) this.$refs.orderedAt.value = data.ordered_at || '';
                            history.replaceState(null, '', data.edit_url);
                        }
                        this.savedAt = data.saved_at; this.state = 'saved';
                    } else {
                        this.dirty = true; this.state = 'error';
                        this.saveError = res.status === 419 ? 'session expired, reload the page'
                            : (data.errors ? Object.values(data.errors)[0][0] : (data.message || 'server error ' + res.status));
                    }
                } catch (e) {
                    this.dirty = true; this.state = 'error'; this.saveError = 'connection lost, retrying';
                    this.timer = setTimeout(() => this.save(), 8000);
                }
                this.saving = false;
                if (this.submitAfterSave) { this.submitAfterSave = false; this.dirty = false; this.$nextTick(() => this.$refs.form.submit()); return; }
                if (this.dirty && this.state !== 'error') this.save();
            },
            saveAndSplit() {
                if (!this.$refs.form.reportValidity()) return;
                this.$refs.then.value = 'split';
                this.$refs.form.requestSubmit();
            },
            onSubmit(e) {
                clearTimeout(this.timer);
                // A create still in flight would be duplicated by the normal POST — wait for it.
                if (this.saving) { e.preventDefault(); this.submitAfterSave = true; return; }
                // This POST carries everything. Left "dirty", leaving the page
                // also fired the background save beside it (see beforeunload):
                // on a new PO that was two creates, and with a typed PO number
                // the second one met the unique index and came back as a 500.
                this.dirty = false;
            },
            attrPresets: ['Logo', 'Color', 'Size', 'Finish', 'Material', 'Style'],
            currency: '{{ old('currency', $order->currency ?: 'USD') }}',
            rate: {{ old('exchange_rate', $order->exchange_rate ?: 0) }},
            courier: {{ old('courier_cost', $order->courier_cost ?: 0) }},
            processing: {{ old('processing_pct', $order->processing_pct ?: 0) }},
            pickProducts(list) {
                this.$dispatch('open-product-picker', {
                    list, currency: this.currency, rate: this.rate,
                    onOrder: this.items.map(it => Number(it.product_id)).filter(Boolean),
                });
            },
            // A name typed or taken from the suggestions that is one of our own
            // products: link it, and fill only what is still empty.
            async matchProduct(item) {
                const name = (item.product_name || '').trim();
                if (!name || name === item.linked_name) return;
                try {
                    const params = new URLSearchParams({ name, currency: this.currency, rate: this.rate || 0 });
                    const r = await fetch(@js(route('admin.purchase-orders.products')) + '?' + params, { headers: { Accept: 'application/json' } });
                    const p = r.ok ? (await r.json()).results?.[0]?.item : null;
                    if (!p || (item.product_name || '').trim() !== name) return;
                    item.product_id = p.product_id; item.linked_name = p.linked_name;
                    if (!item.sku) item.sku = p.sku;
                    if (!item.image_url) item.image_url = p.image_url;
                    if (!item.product_link) item.product_link = p.product_link;
                    if (!Number(item.unit_cost)) item.unit_cost = p.unit_cost;
                    if (!item.attribute_names.length && item.variants.length === 1 && p.attribute_names.length) {
                        item.attribute_names = p.attribute_names; item.variants = p.variants;
                    }
                } catch (e) { /* the line still saves as typed */ }
            },
            addItem() { this.items.push({ product_id: null, linked_name: '', product_name: '', sku: '', unit_cost: '', target_price: null, received_qty: 0, product_link: '', image_url: '', attribute_names: [], variants: [{ attrs: {}, qty: 1 }] }); },
            addItemAndFocus() {
                this.addItem();
                this.focusItem(this.items.length - 1);
            },
            // Copy a product (links, image, prices, attributes, variant rows) into
            // a new row right below it; nothing of it has been received yet.
            duplicateItem(i) {
                const copy = JSON.parse(JSON.stringify(this.items[i]));
                copy.received_qty = 0;
                this.items.splice(i + 1, 0, copy);
                this.focusItem(i + 1, true);
            },
            focusItem(index, select = false) {
                this.$nextTick(() => {
                    const card = document.querySelectorAll('[data-po-item]')[index];
                    if (!card) return;
                    card.scrollIntoView({ block: 'center' });
                    const name = card.querySelector('[placeholder="Product name *"]');
                    name?.focus({ preventScroll: true });
                    if (select) name?.select();
                });
            },
            // Items picked from an earlier PO (see poPicker): appended as fresh
            // copies. A form that is still just its one empty row loses that row.
            importItems({ items }) {
                if (!items || !items.length) return;
                const rows = items.map(it => ({
                    product_id: it.product_id ?? null, linked_name: it.linked_name || '',
                    product_name: it.product_name || '', sku: it.sku || '',
                    unit_cost: Number(it.unit_cost) || '',
                    target_price: it.target_price ?? null,
                    received_qty: 0,
                    product_link: it.product_link || '', image_url: it.image_url || '',
                    attribute_names: Array.isArray(it.attribute_names) ? it.attribute_names : [],
                    variants: (it.variants && it.variants.length ? it.variants : [{ attrs: {}, qty: Number(it.qty) || 1 }])
                        .map(v => ({ attrs: Array.isArray(v.attrs) ? {} : { ...(v.attrs || {}) }, qty: Number(v.qty) || 0 })),
                }));
                const blank = this.items.length === 1 && !this.items[0].product_name && !this.items[0].product_link && !this.items[0].image_url;
                const start = blank ? 0 : this.items.length;
                if (blank) this.items.splice(0, 1, ...rows); else this.items.push(...rows);
                this.focusItem(start);
            },
            removeItem(i) { this.items.splice(i, 1); if (!this.items.length) this.addItem(); },
            addAttr(item, name) { if (!item.attribute_names.includes(name)) { item.attribute_names.push(name); item.variants.forEach(v => { if (!(name in v.attrs)) v.attrs[name] = ''; }); } },
            addCustomAttr(item) { const n = (prompt('Attribute name (e.g. Length)') || '').trim(); if (n) this.addAttr(item, n); },
            removeAttr(item, name) { item.attribute_names = item.attribute_names.filter(a => a !== name); item.variants.forEach(v => { delete v.attrs[name]; }); },
            addVariant(item) { const attrs = {}; item.attribute_names.forEach(a => attrs[a] = ''); item.variants.push({ attrs, qty: 1 }); },
            removeVariant(item, vi) { item.variants.splice(vi, 1); if (!item.variants.length) this.addVariant(item); },
            // The web page in a line's supplier link, for its Open button. The
            // Alibaba app shares a sentence with the address inside it, and a
            // typed one often lacks the https://. Anything else has no button.
            linkOf(item) {
                const typed = String(item.product_link || '').trim();
                const found = typed.match(/https?:\/\/[^\s<>"']+/i)?.[0]
                    || (/^[\w-]+(\.[\w-]+)+([\/?#]\S*)?$/.test(typed) ? 'https://' + typed : '');
                try { return found ? new URL(found).href : ''; } catch (e) { return ''; }
            },
            itemQty(item) { return (item.variants || []).reduce((s, v) => s + (Number(v.qty) || 0), 0); },
            async fetchImg(item) {
                if (!item.product_link) return;
                try {
                    const res = await fetch('{{ route('admin.purchase-orders.fetch-image') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                        body: JSON.stringify({ url: item.product_link })
                    });
                    const data = await res.json();
                    if (data.ok && data.image) item.image_url = data.image;
                    else alert('Could not auto-fetch an image from that link. Paste the image URL manually.');
                } catch (e) { alert('Auto-fetch failed.'); }
            },
            get totalQty() { return this.items.reduce((s, it) => s + this.itemQty(it), 0); },
            get itemsSubtotal() { return this.items.reduce((s, it) => s + this.itemQty(it) * (Number(it.unit_cost) || 0), 0); },
            get processingFee() { return (this.itemsSubtotal + (Number(this.courier) || 0)) * ((Number(this.processing) || 0) / 100); },
            get grandTotal() { return this.itemsSubtotal + (Number(this.courier) || 0) + this.processingFee; },
        };
    }
</script>
@endsection

@include('admin.purchase-orders._share-script')
