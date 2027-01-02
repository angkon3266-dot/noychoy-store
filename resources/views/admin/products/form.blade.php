@extends('layouts.admin')
@section('title', $product->exists ? 'Edit product' : 'Add product')
@section('heading', $product->exists ? 'Edit product' : 'Add product')

@section('content')
@if($product->exists)
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <p class="text-sm text-ink-700/50">Product ID <span class="font-semibold text-ink-700">#{{ $product->serial }}</span>@if($product->sku) · SKU {{ $product->sku }}@endif</p>
        <div class="flex flex-wrap items-center gap-2">
            @php
                // Block form on purpose: Blade's one-line php directive, in a file
                // that also uses the block form, swallows everything after it.
                $reviewTotal = (int) collect($reviewCounts ?? [])->sum();
            @endphp
            <a href="{{ route('admin.reviews.index', ['product' => $product->id]) }}" class="btn-outline text-sm py-1.5 inline-flex items-center gap-1.5"
               title="Read, add, edit and moderate this product's reviews">
                Reviews <span class="text-ink-700/50">({{ $reviewTotal }})</span>
                @if((int) ($reviewCounts['pending'] ?? 0))<span class="badge bg-amber-100 text-amber-700 text-[10px]">{{ (int) $reviewCounts['pending'] }} pending</span>@endif
            </a>
            <a href="{{ route('admin.products.export-one', $product) }}" class="btn-outline text-sm py-1.5 inline-flex items-center gap-1.5"
               title="This product's details as a CSV — opens in Excel">
                Export details
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
            </a>
            <a href="{{ route('product.show', $product) }}" target="_blank" rel="noopener" class="btn-outline text-sm py-1.5 inline-flex items-center gap-1.5">
                View in website
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5h5v5m0-5L10 14M11 5H6a1 1 0 00-1 1v12a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
            </a>
        </div>
    </div>
@endif
@if($errors->any())
    <div class="rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm mb-4">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

{{-- Sold out and still on the shop: the same question the bell asks (owner,
     6 Oct 2026). Outside the main form — forms cannot nest. --}}
@if($product->exists && $product->status === 'published' && $product->manage_stock && (int) $product->stock_quantity <= 0 && ! $product->isPreorder() && $product->preorderVariants()->isEmpty())
    <div class="rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 text-sm mb-4 flex flex-wrap items-center gap-x-4 gap-y-2">
        <p class="flex-1 min-w-[14rem]"><span class="font-semibold">This product is sold out.</span> Take it off the shop, or keep it up and take pre-orders?</p>
        <div class="flex gap-2">
            <form method="POST" action="{{ route('admin.products.sold-out', [$product, 'draft']) }}">@csrf
                <button class="btn-outline text-sm py-1.5">Move to draft</button>
            </form>
            <form method="POST" action="{{ route('admin.products.sold-out', [$product, 'preorder']) }}">@csrf
                <button class="btn-primary text-sm py-1.5">Take pre-orders</button>
            </form>
        </div>
    </div>
@endif

@php
    $vType = old('product_type', $product->has_variants ? 'variable' : 'simple');
    $vAttributes = collect(old('attributes', collect($product->options ?? [])->map(fn ($o) => ['name' => $o['name'] ?? '', 'values' => implode(', ', $o['values'] ?? [])])->all()))->values();
    $vVariants = collect(old('variants', $product->variants->map(fn ($v) => ['attrs' => $v->attributes ?? [], 'price' => $v->price, 'compare' => $v->compare_at_price, 'stock' => $v->stock_quantity, 'preorder' => $v->is_preorder, 'sku' => $v->sku, 'image_id' => $v->image_id])->all()))->values();
    $formConfig = [
        'type' => $vType,
        'attributes' => $vAttributes,
        'variants' => $vVariants,
        'images' => $product->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url])->values(),
        // Rows saved before offer types existed carry `percent` only — read them
        // as a percent tier so nothing is lost when the product is re-saved.
        'offers' => collect(old('quantity_offers', $product->quantity_offers ?? []))->map(fn ($t) => [
            'min_qty' => $t['min_qty'] ?? '',
            'type' => $t['type'] ?? 'percent',
            'value' => $t['value'] ?? $t['percent'] ?? '',
            'title' => $t['title'] ?? '',
            'badge' => $t['badge'] ?? '',
            'highlight' => (bool) ($t['highlight'] ?? false),
            'preorder_only' => (bool) ($t['preorder_only'] ?? false),
        ])->values(),
        'isPreorder' => (bool) old('is_preorder', $product->is_preorder ?? false),
        'price' => (float) old('price', $product->price ?: 0),
        'cost' => (float) old('cost_price', $product->cost_price ?: 0),
        'transport' => (float) old('transport_cost', $product->transport_cost ?: 0),
    ];
@endphp
<form action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}"
      method="POST" enctype="multipart/form-data" id="product-form" x-data="productForm(@js($formConfig))">
    @csrf
    @if($product->exists) @method('PUT') @endif

    <div class="grid lg:grid-cols-3 gap-6">
        <!-- main -->
        <div class="lg:col-span-2 space-y-6">
            <div class="card p-6 space-y-4">
                <div>
                    <label class="label">Product name *</label>
                    <input name="name" value="{{ old('name', $product->name) }}" class="input" required>
                </div>
                <div class="grid sm:grid-cols-3 gap-4">
                    <div>
                        <label class="label">Product ID</label>
                        <input name="serial" type="number" min="1" value="{{ old('serial', $product->serial) }}" class="input" placeholder="auto">
                        <p class="text-xs text-ink-700/50 mt-1">Your own number — shown in the admin list and on courier labels, hidden from customers. Leave empty to auto-assign; must be unique.</p>
                    </div>
                    <div><label class="label">SKU</label><input name="sku" value="{{ old('sku', $product->sku) }}" class="input"></div>
                    <div>
                        <label class="label">Primary category</label>
                        <select name="category_id" class="input" onchange="primaryCatChanged(this.value)">
                            <option value="">— None —</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('category_id', $product->category_id)==$cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-ink-700/50 mt-1">Used for the breadcrumb &amp; page template. Selecting it auto-ticks its sub-categories below.</p>
                    </div>
                </div>

                {{-- Multiple categories (for browsing + Meta catalog ad sets) --}}
                @php
                    $existingCats = $product->exists ? $product->categories->pluck('id')->all() : [];
                    $selectedCats = collect(old('category_ids', $existingCats))->map(fn ($i) => (int) $i)->all();
                @endphp
                {{-- Grouped by main category (owner, 2026-11-27: the flat list of
                     "— Earrings" rows did not say which parent each belonged to).
                     Ticked ones are summed up on top as "Parent › Child" chips. --}}
                @php
                    $catTree = $categories->whereNull('parent_id')->sortBy([['position', 'asc'], ['name', 'asc']])->values()
                        ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'children' => $categories->where('parent_id', $c->id)->sortBy('name')->values()->map(fn ($k) => ['id' => $k->id, 'name' => $k->name])->all()]);
                    $placed = $catTree->flatMap(fn ($g) => array_merge([$g['id']], array_column($g['children'], 'id')))->all();
                    $orphans = $categories->whereNotIn('id', $placed)->sortBy('name')->values()->map(fn ($k) => ['id' => $k->id, 'name' => $k->name])->all();
                    if ($orphans) {
                        $catTree->push(['id' => null, 'name' => 'Other', 'children' => $orphans]);
                    }
                @endphp
                <div x-data="{
                        q: '',
                        tree: @js($catTree->values()),
                        selected: @js(array_map('strval', $selectedCats)),
                        has(id) { return this.selected.includes(String(id)); },
                        toggle(id) { id = String(id); this.selected = this.has(id) ? this.selected.filter(x => x !== id) : [...this.selected, id]; },
                        match(name) { return this.q === '' || name.toLowerCase().includes(this.q.toLowerCase()); },
                        groupShown(g) { return this.q === '' || this.match(g.name) || g.children.some(c => this.match(c.name)); },
                        childShown(g, c) { return this.q === '' || this.match(c.name) || this.match(g.name); },
                        label(id) {
                            for (const g of this.tree) {
                                if (String(g.id) === String(id)) return g.name;
                                const c = g.children.find(c => String(c.id) === String(id));
                                if (c) return (g.id ? g.name + ' › ' : '') + c.name;
                            }
                            return '#' + id;
                        },
                        primary(id) {
                            if (!id) return;
                            const g = this.tree.find(g => String(g.id) === String(id));
                            const ids = [String(id), ...(g ? g.children.map(c => String(c.id)) : [])];
                            this.selected = [...new Set([...this.selected, ...ids])];
                        },
                     }" @primary-category.window="primary($event.detail)">
                    <div class="flex items-baseline justify-between gap-3">
                        <label class="label mb-0">Categories</label>
                        <span class="text-xs text-ink-700/60"><span x-text="selected.length"></span> selected · a piece can sit in several</span>
                    </div>

                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="category_ids[]" :value="id">
                    </template>

                    {{-- What is ticked, in words --}}
                    <div class="mt-2 flex flex-wrap gap-1.5 min-h-[2rem]">
                        <template x-for="id in selected" :key="'chip' + id">
                            <span class="inline-flex items-center gap-1 rounded-full bg-ink-900 text-white text-xs pl-3 pr-1 py-1">
                                <span x-text="label(id)"></span>
                                <button type="button" @click="toggle(id)" class="grid place-items-center w-5 h-5 rounded-full text-white/60 hover:text-white hover:bg-white/10" :aria-label="'Remove ' + label(id)">&times;</button>
                            </span>
                        </template>
                        <span x-show="!selected.length" class="text-xs text-ink-700/50 py-1.5">None yet — tick below.</span>
                    </div>

                    <div class="relative mt-2">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-700/40" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                        <input x-model="q" placeholder="Find a category…" class="input py-1.5 pl-9" @keydown.enter.prevent>
                    </div>

                    <div class="mt-2 max-h-80 overflow-y-auto rounded-lg border border-ink-100 bg-ink-50/40 p-2 grid sm:grid-cols-2 gap-2">
                        <template x-for="g in tree" :key="'g' + (g.id ?? 'other')">
                            <div x-show="groupShown(g)" class="rounded-lg border bg-white p-2.5 transition-colors" :class="g.id && has(g.id) ? 'border-gold-400 ring-1 ring-gold-300' : 'border-ink-100'">
                                <template x-if="g.id">
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" :checked="has(g.id)" @change="toggle(g.id)" class="rounded">
                                        <span class="text-sm font-semibold text-ink-900" x-text="g.name"></span>
                                        <span class="ml-auto text-[11px] text-ink-700/40" x-show="g.children.length" x-text="g.children.length + ' sub'"></span>
                                    </label>
                                </template>
                                <template x-if="!g.id">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-700/50" x-text="g.name"></p>
                                </template>
                                <div x-show="g.children.length" class="mt-2 flex flex-wrap gap-1.5" :class="g.id ? 'pl-6' : ''">
                                    <template x-for="c in g.children" :key="c.id">
                                        <button type="button" x-show="childShown(g, c)" @click="toggle(c.id)" :aria-pressed="has(c.id)"
                                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs transition"
                                                :class="has(c.id) ? 'border-ink-900 bg-ink-900 text-white' : 'border-ink-200 bg-white text-ink-700 hover:border-ink-400'">
                                            <svg x-show="has(c.id)" class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                            <span x-text="c.name"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <p class="text-xs text-ink-700/50 mt-1">Tick the main category and every sub-category this piece belongs to — browsing and category-based Meta catalog ads both use them.</p>
                </div>
                <script>
                    // Picking a primary category ticks it and its sub-categories.
                    function primaryCatChanged(id) {
                        if (id) window.dispatchEvent(new CustomEvent('primary-category', { detail: id }));
                    }
                </script>
                <div>
                    <label class="label">Short description</label>
                    <textarea name="short_description" rows="2" class="input">{{ old('short_description', $product->short_description) }}</textarea>
                </div>
                <div>
                    <label class="label">Full description</label>
                    <textarea name="description" rows="6" class="input">{{ old('description', $product->description) }}</textarea>
                </div>
            </div>

            <!-- Pricing -->
            <div class="card p-6 space-y-4">
                <h2 class="font-semibold">Pricing &amp; stock</h2>

                {{-- Product type --}}
                <div>
                    <span class="label">Product type</span>
                    <div class="flex gap-2">
                        <label class="flex-1 cursor-pointer rounded-md border px-4 py-3 text-sm" :class="type==='simple' ? 'border-gold-500 bg-gold-50' : 'border-ink-100'">
                            <input type="radio" name="product_type" value="simple" x-model="type" class="mr-1"> Simple product
                            <span class="block text-xs text-ink-700/50 mt-0.5">One price, one SKU.</span>
                        </label>
                        <label class="flex-1 cursor-pointer rounded-md border px-4 py-3 text-sm" :class="type==='variable' ? 'border-gold-500 bg-gold-50' : 'border-ink-100'">
                            <input type="radio" name="product_type" value="variable" x-model="type" class="mr-1"> Variable product
                            <span class="block text-xs text-ink-700/50 mt-0.5">Options (size, colour) each with its own price &amp; stock.</span>
                        </label>
                    </div>
                </div>

                {{-- Simple-only price (hidden for variable; price comes from variations) --}}
                <div class="grid sm:grid-cols-2 gap-4" x-show="type==='simple'">
                    <div><label class="label">Price (৳) *</label><input name="price" type="number" step="0.01" x-model.number="price" :required="type==='simple'" class="input"></div>
                    <div>
                        <label class="label">Compare-at (৳)</label><input name="compare_at_price" type="number" step="0.01" value="{{ old('compare_at_price', $product->compare_at_price) }}" class="input">
                        <span class="block text-xs text-ink-700/50 mt-0.5">Optional. While a live offer (Offers page) covers this product, the store strikes through its regular price instead.</span>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div><label class="label">Product cost (৳)</label><input name="cost_price" type="number" step="0.01" x-model.number="cost" class="input" placeholder="What you pay supplier"></div>
                    <div><label class="label">Transport / packaging (৳)</label><input name="transport_cost" type="number" step="0.01" x-model.number="transport" class="input" placeholder="Inbound + packing per unit"></div>
                    <div class="sm:col-span-2">
                        <label class="label">Supplier link <span class="text-ink-700/40 font-normal">(Alibaba, 1688…, only shown in admin)</span></label>
                        <div class="flex gap-2">
                            <input name="source_url" value="{{ old('source_url', $product->source_url) }}" class="input flex-1" placeholder="https://www.alibaba.com/product-detail/…">
                            @if($product->source_url)<a href="{{ $product->source_url }}" target="_blank" rel="noopener noreferrer" class="btn-outline text-sm whitespace-nowrap">Open ↗</a>@endif
                        </div>
                    </div>
                </div>

                {{-- Live margin readout --}}
                <div class="rounded-lg border p-3 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm"
                     :class="profit < 0 ? 'border-red-200 bg-red-50' : (margin < 20 ? 'border-amber-200 bg-amber-50' : 'border-green-200 bg-green-50')">
                    <span class="text-ink-700/60">Landed cost: <strong x-text="fmt(cost + transport)"></strong></span>
                    <span class="text-ink-700/60">Profit / unit: <strong x-text="fmt(profit)" :class="profit < 0 ? 'text-red-700' : 'text-green-700'"></strong></span>
                    <span class="text-ink-700/60">Margin: <strong x-text="margin.toFixed(1) + '%'" :class="profit < 0 ? 'text-red-700' : 'text-green-700'"></strong></span>
                    <span x-show="type==='variable'" class="text-ink-700/40 text-xs">Margin uses the simple price; per-variation prices set below.</span>
                </div>

                <div class="flex flex-wrap items-end gap-4" x-show="type==='simple'">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="manage_stock" value="1" @checked(old('manage_stock', $product->manage_stock))> Track stock</label>
                    <div><label class="label">Stock quantity</label><input name="stock_quantity" type="number" value="{{ old('stock_quantity', $product->stock_quantity) }}" class="input w-32"></div>
                </div>
            </div>

            <!-- Variations (variable products only) -->
            <div class="card p-6" x-show="type==='variable'" x-cloak>
                <h2 class="font-semibold mb-1">Variations</h2>
                <p class="text-xs text-ink-700/60 mb-4">Define options like <strong>Size</strong> and <strong>Colour</strong>, then set a price &amp; stock for each combination. Tick <strong>Pre-order</strong> on one to take pre-orders for it only, even at zero stock; the others sell as usual.</p>

                {{-- Attributes --}}
                <div class="space-y-2 mb-4">
                    <template x-for="(a, i) in attributes" :key="i">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <input :name="`attributes[${i}][name]`" x-model="a.name" @change="generate()" class="input py-2 col-span-4" placeholder="Option name (e.g. Size)">
                            <input :name="`attributes[${i}][values]`" x-model="a.values" @change="generate()" @blur="generate()" class="input py-2 col-span-7" placeholder="Comma-separated values (e.g. 6, 7, 8)">
                            <button type="button" @click="removeAttribute(i)" class="col-span-1 text-red-600 text-lg">×</button>
                        </div>
                    </template>
                    <button type="button" @click="addAttribute()" class="btn-outline py-1.5">+ Add option (Size, Colour…)</button>
                </div>

                {{-- Generated variation matrix --}}
                <template x-if="variants.length">
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium"><span x-text="variants.length"></span> variation(s)</p>
                            <button type="button" @click="generate()" class="text-xs text-gold-700 hover:underline"><x-admin.icon name="repeat" /> Regenerate</button>
                        </div>
                        <div class="grid grid-cols-12 gap-2 text-xs text-ink-700/60 px-1">
                            <span class="col-span-1">Image</span><span class="col-span-2">Variation</span><span class="col-span-2">Price ৳</span><span class="col-span-2">Compare ৳</span><span class="col-span-2">Stock</span><span class="col-span-1 text-center">Pre-order</span><span class="col-span-2">SKU</span>
                        </div>
                        <template x-for="(v, i) in variants" :key="keyOf(v.attrs)">
                            <div class="grid grid-cols-12 gap-2 items-center">
                                <div class="col-span-1 relative" x-data="{ pick: false }">
                                    <button type="button" @click="pick = !pick" class="w-10 h-10 rounded-lg border overflow-hidden flex items-center justify-center bg-white transition"
                                            :class="imageThumb(v.image_id) ? 'border-gold-400' : 'border-dashed border-ink-300 hover:border-gold-400'"
                                            title="This variation's photo — shown when a customer picks it, and printed on labels">
                                        <template x-if="imageThumb(v.image_id)"><img :src="imageThumb(v.image_id)" class="w-full h-full object-cover"></template>
                                        <template x-if="!imageThumb(v.image_id)"><span class="text-ink-700/40 text-base">＋</span></template>
                                    </button>
                                    <div x-show="pick" @click.outside="pick = false" x-cloak
                                         class="absolute left-0 z-30 mt-1 w-60 rounded-lg border border-ink-100 bg-white shadow-xl p-2.5">
                                        <p class="text-xs text-ink-700/60 mb-1.5">Photo for <span class="font-medium" x-text="label(v.attrs)"></span></p>
                                        <div class="grid grid-cols-4 gap-1.5" x-show="images.length">
                                            <template x-for="im in images" :key="im.id">
                                                <button type="button" @click="v.image_id = im.id; pick = false"
                                                        class="aspect-square rounded overflow-hidden border-2 transition"
                                                        :class="Number(v.image_id) === Number(im.id) ? 'border-gold-600' : 'border-transparent hover:border-gold-300'">
                                                    <img :src="im.url" class="w-full h-full object-cover">
                                                </button>
                                            </template>
                                        </div>
                                        <p x-show="!images.length" class="text-xs text-ink-700/50">Upload product photos and save first — then pick here.</p>
                                        <button type="button" x-show="v.image_id" @click="v.image_id = ''; pick = false" class="text-xs text-red-600 hover:underline mt-2">Remove image</button>
                                    </div>
                                </div>
                                <span class="col-span-2 text-sm" x-text="label(v.attrs)"></span>
                                <input :name="`variants[${i}][price]`" x-model="v.price" type="number" step="0.01" class="input py-2 col-span-2" placeholder="0.00">
                                <input :name="`variants[${i}][compare]`" x-model="v.compare" type="number" step="0.01" class="input py-2 col-span-2" placeholder="—" title="Original price (strike-through)">
                                <input :name="`variants[${i}][stock]`" x-model="v.stock" type="number" class="input py-2 col-span-2" placeholder="0">
                                <label class="col-span-1 flex justify-center py-2" title="Take pre-orders for this variation">
                                    <input type="checkbox" :name="`variants[${i}][preorder]`" value="1" x-model="v.preorder" :aria-label="'Pre-order: ' + label(v.attrs)">
                                </label>
                                <input :name="`variants[${i}][sku]`" x-model="v.sku" class="input py-2 col-span-2" placeholder="SKU">
                                <input type="hidden" :name="`variants[${i}][image_id]`" :value="v.image_id">
                                <template x-for="(val, name) in v.attrs" :key="name">
                                    <input type="hidden" :name="`variants[${i}][attrs][${name}]`" :value="val">
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
                <template x-if="!variants.length">
                    <p class="text-sm text-ink-700/50">Add at least one option with values to generate variations.</p>
                </template>
            </div>

            <!-- Quantity / bundle offers -->
            <div class="card p-6">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h2 class="font-semibold">Product offers</h2>
                        <p class="text-xs text-ink-700/60">
                            Discounts shown on the product page and applied automatically in cart &amp; checkout.
                            Set the quantity to <strong>1</strong> for a plain discount on every order.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2 justify-end">
                        <button type="button" @click="addFlatOffer()" class="btn-outline py-1.5">+ Simple discount</button>
                        <button type="button" @click="addOffer()" class="btn-outline py-1.5">+ Quantity tier</button>
                        <button type="button" @click="offerPreset()" class="btn-outline py-1.5" x-show="!offers.length"><x-admin.icon name="spark" /> Suggest tiers</button>
                    </div>
                </div>

                <template x-if="offers.length">
                    <div class="space-y-3">
                        <template x-for="(o, i) in offers" :key="i">
                            <div class="rounded-lg border p-3"
                                 :class="o.preorder_only ? 'border-violet-300 bg-violet-50/40' : (o.highlight ? 'border-gold-400 bg-gold-50/50' : 'border-ink-100')">
                                <div class="grid grid-cols-12 gap-2 items-end">
                                    <div class="col-span-3">
                                        <label class="label text-[11px]">Minimum quantity</label>
                                        <input :name="`quantity_offers[${i}][min_qty]`" x-model.number="o.min_qty" type="number" min="1" class="input py-2" placeholder="1">
                                        <p class="text-[10px] text-ink-700/45 mt-0.5" x-text="Number(o.min_qty) <= 1 ? 'Applies to every order' : `Needs ${o.min_qty} in the cart`"></p>
                                    </div>
                                    <div class="col-span-4">
                                        <label class="label text-[11px]">Offer type</label>
                                        <select :name="`quantity_offers[${i}][type]`" x-model="o.type" class="input py-2">
                                            <option value="percent">% off each</option>
                                            <option value="amount">৳ off each</option>
                                            <option value="unit_price">Fixed price each</option>
                                        </select>
                                    </div>
                                    <div class="col-span-4">
                                        <label class="label text-[11px]" x-text="o.type === 'percent' ? 'Discount %' : (o.type === 'amount' ? 'Amount off each (৳)' : 'Price each (৳)')"></label>
                                        <input :name="`quantity_offers[${i}][value]`" x-model.number="o.value" type="number" step="0.01" min="0.01" class="input py-2"
                                               :placeholder="o.type === 'percent' ? '5' : (o.type === 'amount' ? '100' : '1900')">
                                    </div>
                                    <button type="button" @click="offers.splice(i,1)" class="col-span-1 text-red-600 text-xl pb-1.5" title="Remove">×</button>
                                </div>

                                <div class="grid grid-cols-12 gap-2 mt-2 items-end">
                                    <div class="col-span-6">
                                        <label class="label text-[11px]">Title shown to customers <span class="text-ink-700/40">(optional)</span></label>
                                        <input :name="`quantity_offers[${i}][title]`" x-model="o.title" class="input py-2" maxlength="60"
                                               :placeholder="autoOfferLabel(o)">
                                    </div>
                                    <div class="col-span-3">
                                        <label class="label text-[11px]">Badge <span class="text-ink-700/40">(optional)</span></label>
                                        <input :name="`quantity_offers[${i}][badge]`" x-model="o.badge" class="input py-2" maxlength="24" placeholder="MOST POPULAR">
                                    </div>
                                    <div class="col-span-3 flex flex-col gap-1 pb-1">
                                        <label class="flex items-center gap-2 text-xs">
                                            <input type="checkbox" :name="`quantity_offers[${i}][highlight]`" value="1"
                                                   :checked="o.highlight" @change="setHighlight(i, $event.target.checked)" class="rounded">
                                            Highlight this offer
                                        </label>
                                        <label class="flex items-center gap-2 text-xs">
                                            <input type="checkbox" :name="`quantity_offers[${i}][preorder_only]`" value="1"
                                                   x-model="o.preorder_only" class="rounded">
                                            Pre-order only
                                        </label>
                                    </div>
                                </div>

                                <p class="text-[11px] mt-2" :class="offerPercent(o) > 0 ? 'text-green-700' : 'text-ink-700/45'"
                                   x-text="offerSummary(o)"></p>
                                <p x-show="o.preorder_only && !takesPreorders" class="text-[11px] mt-1 text-amber-700">
                                    <x-admin.icon name="alert" /> This product isn’t marked as a pre-order, so this offer stays hidden until you tick
                                    “Pre-order” for it or one of its variations (or its category is a pre-order category).
                                </p>
                            </div>
                        </template>
                        <p class="text-[11px] text-ink-700/45">
                            Only one offer can be highlighted. “Pre-order only” offers show while the product is a pre-order and
                            switch themselves off once it isn’t — perfect for “prebook now and save”.
                            “৳ off” and “fixed price” are converted to a percentage of this product’s price when the discount is
                            applied, so variants priced differently discount proportionally.
                        </p>
                    </div>
                </template>
                <template x-if="!offers.length"><p class="text-sm text-ink-700/50">No quantity offers. Click “Add offer” to create tiered pricing, or “Suggest tiers” for a proven 2/3/5 ladder.</p></template>
            </div>

            <!-- Upsell / cross-sell -->
            @php
                $allProductsJs = $allProducts->map(fn($p)=>['id'=>$p->id,'name'=>$p->name,'thumb'=>$p->thumbnail])->values();
                $selUp = collect(old('upsell_ids', $product->upsell_ids ?? []))->map(fn($i)=>(int)$i)->values();
                $selCross = collect(old('cross_sell_ids', $product->cross_sell_ids ?? []))->map(fn($i)=>(int)$i)->values();
            @endphp
            <div class="card p-6 space-y-4">
                <div><h2 class="font-semibold">Related products</h2><p class="text-xs text-ink-700/60">Search and add products to recommend. Drives bigger orders.</p></div>
                <div class="grid sm:grid-cols-2 gap-6">
                    @foreach([['upsell_ids','“You may also like” (upsells)',$selUp],['cross_sell_ids','“Frequently bought together” (cross-sells)',$selCross]] as [$field,$label,$sel])
                        <div x-data="relatedPicker({{ Js::from($allProductsJs) }}, {{ Js::from($sel) }}, '{{ $field }}')" @click.outside="open=false">
                            <label class="label">{{ $label }}</label>
                            <div class="relative">
                                <input x-model="q" @focus="open=true" @input="open=true" placeholder="Search, then tick as many as you like…" class="input py-2" autocomplete="off">
                                <div x-show="open" x-cloak class="absolute z-20 mt-1 w-full rounded-lg border border-ink-100 bg-white shadow-lg">
                                    <div class="max-h-56 overflow-y-auto">
                                        <template x-for="p in results" :key="p.id">
                                            <button type="button" @click="toggle(p.id)" class="flex items-center gap-2 w-full text-left px-3 py-2 text-sm hover:bg-gold-50">
                                                <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition"
                                                      :class="has(p.id) ? 'bg-gold-600 border-gold-600' : 'border-ink-300 bg-white'">
                                                    <svg x-show="has(p.id)" class="w-3 h-3 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                                </span>
                                                <img :src="p.thumb" x-show="p.thumb" class="w-8 h-8 rounded object-cover bg-ink-100 shrink-0" alt="">
                                                <span x-text="p.name" :class="has(p.id) && 'font-medium'"></span>
                                            </button>
                                        </template>
                                        <p x-show="!results.length" class="px-3 py-3 text-xs text-ink-700/50">No products match.</p>
                                    </div>
                                    <div class="flex items-center justify-between border-t border-ink-100 px-3 py-2 bg-ink-50/60 rounded-b-lg">
                                        <span class="text-xs text-ink-700/60"><span x-text="selected.length"></span> selected</span>
                                        <button type="button" @click="open=false; q=''" class="text-xs font-semibold text-gold-700 hover:underline">Done</button>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <template x-for="p in chosen" :key="p.id">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-gold-100 text-gold-800 text-xs pl-1 pr-2 py-1">
                                        <img :src="p.thumb" x-show="p.thumb" class="w-5 h-5 rounded-full object-cover shrink-0" alt="">
                                        <span x-text="p.name"></span>
                                        <button type="button" @click="remove(p.id)" class="text-gold-700 hover:text-red-600">×</button>
                                        <input type="hidden" :name="field + '[]'" :value="p.id">
                                    </span>
                                </template>
                                <template x-if="!chosen.length"><span class="text-xs text-ink-700/40">None selected.</span></template>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- SEO -->
            <div class="card p-6 space-y-4"
                 x-data="{
                    mt: '{{ addslashes(old('meta_title', $product->meta_title) ?? '') }}',
                    md: '{{ addslashes(old('meta_description', $product->meta_description) ?? '') }}',
                    slug: '{{ addslashes(old('slug', $product->slug) ?? '') }}',
                    name: @js(old('name', $product->name)),
                    get title(){ return this.mt || this.name || 'Product title'; }
                 }">
                <div><h2 class="font-semibold">SEO (Google &amp; search)</h2><p class="text-xs text-ink-700/60">Control how this product appears in Google search results.</p></div>

                {{-- Google preview --}}
                <div class="rounded-lg border border-ink-100 p-3 bg-white">
                    <p class="text-[#1a0dab] text-base leading-tight truncate" x-text="title"></p>
                    <p class="text-[#006621] text-xs">{{ config('app.url') }}/product/<span x-text="slug || 'product-name'"></span></p>
                    <p class="text-ink-700/70 text-sm line-clamp-2" x-text="md || '{{ addslashes(Str::limit(strip_tags($product->short_description ?? ''),150)) }}' || 'Your meta description preview appears here.'"></p>
                </div>

                <div>
                    <label class="label">URL slug</label>
                    <input name="slug" x-model="slug" class="input" placeholder="auto-generated from name">
                </div>
                <div>
                    <label class="label flex justify-between">Meta title <span class="text-xs text-ink-700/40" x-text="mt.length + '/60'"></span></label>
                    <input name="meta_title" x-model="mt" maxlength="60" class="input" placeholder="Defaults to product name">
                </div>
                <div>
                    <label class="label flex justify-between">Meta description <span class="text-xs text-ink-700/40" x-text="md.length + '/160'"></span></label>
                    <textarea name="meta_description" x-model="md" maxlength="160" rows="2" class="input" placeholder="A short, enticing summary for search results"></textarea>
                </div>
            </div>

            <!-- "Why buy from us" points beside the buy button -->
            <div class="card p-6">
                <h2 class="font-semibold">Product page points</h2>
                <p class="text-xs text-ink-700/60 mb-3">The “why buy from us” list beside the buy button. Leave it inheriting unless this piece needs different promises.</p>
                <div class="mb-4">
                    <label class="label" for="warranty">Warranty badge</label>
                    <input id="warranty" name="warranty" value="{{ old('warranty', $product->warranty) }}" maxlength="60" class="input" placeholder="e.g. 1-Year Warranty">
                    <p class="text-xs text-ink-700/50 mt-1">Shown as a green shield badge beside the price. Leave empty for none.</p>
                </div>
                @include('admin.partials.pdp-points-editor', [
                    'points' => old('pdp_points_custom') !== null ? (old('pdp_points_custom') ? old('pdp_points') : null) : $product->pdp_points,
                    'inherited' => \App\Support\Storefront\PdpPoints::inheritedFor($product->exists ? $product : null),
                    'inheritsFrom' => 'its category, or the store-wide list if the category has none',
                    'copyFromProduct' => $product->id ?? 0,
                ])
            </div>

            <!-- Story sections (editorial image + text blocks shown on the product page) -->
            <div class="card p-6 space-y-4"
                 x-data="sectionBuilder(@js($product->content_sections ?? []), {
                     uploadUrl: '{{ route('admin.products.section-image') }}',
                     videoUploadUrl: '{{ route('admin.products.section-video') }}',
                     csrf: '{{ csrf_token() }}',
                     {{-- What an "auto" row shows: the saved gallery, in order, and the first uploaded video. --}}
                     photos: @js($product->exists ? $product->images->map(fn ($i) => image_variant($i->url) ?: $i->url)->values() : []),
                     video: @js($product->exists ? (collect($product->galleryVideos())->firstWhere('type', 'file')['src'] ?? null) : null),
                     @if($product->exists) saveUrl: '{{ route('admin.products.save-template', $product) }}', @endif
                 })">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-semibold">Story sections</h2>
                        <p class="text-xs text-ink-700/60">The first row left on “Product's own” is this piece's design line in “Know your piece” on the product page: a heading of about 3 words and about 30 words of text. The product's video now plays in the gallery, not here. A row given its own image or video (drop one onto its box), or set to text only, still shows as a full row under the buy box.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <select @change="applyTemplate($event)" class="input py-1.5 text-sm w-auto">
                            <option value="">Apply a template…</option>
                            @foreach($contentTemplates ?? [] as $t)
                                <option value="{{ $t->id }}" data-sections='@json($t->sections)'>{{ $t->name }}</option>
                            @endforeach
                        </select>
                        <a href="{{ route('admin.content-templates.index') }}" target="_blank" class="btn-outline text-sm py-1.5">Manage</a>
                    </div>
                </div>

                @include('admin.partials.story-section-fields', ['headingPlaceholder' => 'Heading (e.g. Botanical Sway)'])

                <template x-if="!sections.length"><p class="text-sm text-ink-700/40">No sections yet.</p></template>

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="add()" class="btn-outline text-sm">+ Add section</button>
                    @if($product->exists)<button type="button" @click="saveAsTemplate()" class="btn-outline text-sm">Save as template</button>@endif
                </div>

                <input type="hidden" name="content_sections_json" :value="json">
            </div>
        </div>

        <!-- sidebar -->
        <div class="space-y-6">
            @if($product->exists && auth()->user()->can('meta.access'))
                @include('admin.meta._product-status')
            @endif
            <div class="card p-6 space-y-4">
                <div>
                    <label class="label">Status</label>
                    <select name="status" class="input">
                        <option value="published" @selected(old('status', $product->status)=='published')>Published</option>
                        <option value="draft" @selected(old('status', $product->status)=='draft')>Draft</option>
                    </select>
                </div>
                <div>
                    <label class="label">Tags</label>
                    <input name="tags" value="{{ old('tags', $product->tags) }}" class="input" placeholder="bestseller, new-arrival, eid">
                    <p class="text-xs text-ink-700/50 mt-1">Comma-separated. Used to filter products in the admin list &amp; on the shop.</p>
                </div>
                <div>
                    <label class="label">Colours</label>
                    <input name="colors" value="{{ old('colors', implode(', ', $product->color_list ?? [])) }}" class="input" placeholder="Gold, Rose Gold, Silver">
                    <p class="text-xs text-ink-700/50 mt-1">Comma-separated. Shown as a colour filter on the shop &amp; category pages.</p>
                </div>
                {{-- Every custom field is one reorderable list. The old single
                     "primary" field (custom_label/value/show) loads as the first
                     row and is folded into custom_fields when the product saves. --}}
                <div class="border-t border-ink-100 pt-4"
                     x-data="{
                        rows: @js(array_values(old('custom_fields', $product->customFieldList()))),
                        move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; },
                        copied: '',
                        takeCopy(detail) {
                            if (detail.kind !== 'custom_fields') return;
                            const add = detail.data.map(r => ({ label: r.label, value: r.value, show: !!r.show }));
                            this.rows = detail.mode === 'append' ? this.rows.concat(add) : add;
                            this.copied = 'Copied from ' + detail.name + '. Save the product to keep it.';
                        },
                     }"
                     @copy-from-product="takeCopy($event.detail)">
                    <label class="label">Custom fields (any purpose)</label>

                    <template x-for="(row, i) in rows" :key="i">
                        <div class="mt-3 rounded-md border border-ink-100 p-3">
                            <div class="flex gap-2 items-start">
                                <div class="grid grid-cols-2 gap-2 flex-1 min-w-0">
                                    <input :name="`custom_fields[${i}][label]`" x-model="row.label" class="input" placeholder="Label (e.g. Material)">
                                    <input :name="`custom_fields[${i}][value]`" x-model="row.value" class="input" placeholder="Value (e.g. 22k Gold)">
                                </div>
                                <div class="flex shrink-0 pt-1.5">
                                    <button type="button" @click="move(i, -1)" :disabled="i === 0" class="px-1.5 text-ink-700/50 hover:text-ink-900 disabled:opacity-25" title="Move up">▲</button>
                                    <button type="button" @click="move(i, 1)" :disabled="i === rows.length - 1" class="px-1.5 text-ink-700/50 hover:text-ink-900 disabled:opacity-25" title="Move down">▼</button>
                                    <button type="button" @click="rows.splice(i, 1)" class="text-red-500 px-2 text-xl leading-none" title="Remove">&times;</button>
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm mt-2">
                                <input type="checkbox" :name="`custom_fields[${i}][show]`" value="1" x-model="row.show"> Show on product page
                            </label>
                        </div>
                    </template>

                    <button type="button" @click="rows.push({label:'', value:'', show:false})" class="btn-outline mt-3 text-sm">+ Add a custom field</button>
                    @include('admin.partials.copy-from-product', ['kind' => 'custom_fields', 'noun' => 'custom fields', 'exceptId' => $product->id])
                    <p x-show="copied" x-text="copied" class="text-xs text-success-700 mt-2"></p>
                    <p class="text-xs text-ink-700/50 mt-2">Use for anything (material, purity, weight…). Shown fields appear on the product page in this order (▲▼ to move); all are filterable in the admin list.</p>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured))> Featured on homepage</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_bestseller" value="1" @checked(old('is_bestseller', $product->is_bestseller))> Mark as best seller</label>
                <button class="btn-primary w-full" data-main-save>{{ $product->exists ? 'Save changes' : 'Create product' }}</button>
            </div>

            <!-- Pre-order -->
            {{-- isPreorder lives on the parent productForm scope so the offers
                 panel can warn when a pre-order-only offer would never show. --}}
            <div class="card p-6 space-y-4">
                <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_preorder" value="1" x-model="isPreorder" @checked(old('is_preorder', $product->is_preorder))> <x-admin.icon name="calendar" /> Pre-order item</label>
                <p class="text-xs text-ink-700/60 -mt-2">Shows a "Book now" button instead of the normal buy button. Sellable even with zero stock. Only one colour or size? Tick Pre-order beside that variation instead. Tip: you can also flag a whole category as pre-order under Categories. A piece in the Pre-book category is always a pre-order, and shows on the Pre-book page instead of Shop All.</p>
                <p x-show="!isPreorder && takesPreorders" x-cloak class="text-xs text-blue-700">On for <span class="font-medium" x-text="preorderLabels"></span> only. The date and note below are shown when a customer picks it.</p>
                <div x-show="takesPreorders" x-cloak class="space-y-3">
                    <div>
                        <label class="label">Expected availability date</label>
                        <input name="preorder_release_date" type="date" value="{{ old('preorder_release_date', optional($product->preorder_release_date)->format('Y-m-d')) }}" class="input">
                    </div>
                    <div>
                        <label class="label">Pre-order note (shown on product page)</label>
                        <input name="preorder_note" value="{{ old('preorder_note', $product->preorder_note) }}" class="input" placeholder="e.g. Reserve now, ships in 2 weeks">
                    </div>
                </div>
            </div>

            <!-- Images -->
            <div class="card p-6">
                <h2 class="font-semibold mb-3">Images</h2>
                @if($product->exists && $product->images->isNotEmpty())
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-xs text-ink-700/50">Drag to reorder (or focus an image and use ← →). The ★ image is the primary. Tick boxes to delete several at once. <strong>Save the product</strong> to keep a new order.</p>
                        <button type="button" id="imgBulkDelBtn" class="text-xs text-red-600 hover:underline hidden">Delete selected (<span id="imgSelCount">0</span>)</button>
                    </div>
                    {{-- Star and Del act over fetch, so choosing a primary image
                         or removing one doesn't reload the page and lose the
                         rest of the half-filled product form. --}}
                    <div id="imgGrid" class="grid grid-cols-3 gap-2 mb-3" role="list" x-data="imageGrid()">
                        @foreach($product->images as $image)
                            {{-- touch-none: without it the browser claims the
                                 gesture for scrolling and a drag never starts on
                                 a phone or tablet. tabindex, so the arrow keys
                                 have something to move. --}}
                            <div class="img-card relative group cursor-move touch-none select-none rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500"
                                 tabindex="0" role="listitem" data-img-id="{{ $image->id }}"
                                 aria-label="Image {{ $loop->iteration }} of {{ $product->images->count() }} — drag, or press left and right arrow to move"
                                 :class="busy === {{ $image->id }} && 'opacity-40 pointer-events-none'">
                                <img src="{{ $image->url }}" data-img draggable="false"
                                     class="aspect-square w-full object-cover rounded-lg pointer-events-none {{ $image->is_primary ? 'ring-2 ring-gold-500' : '' }}" alt="">
                                <input type="checkbox" class="img-sel-cb absolute top-1.5 left-1.5 w-4 h-4 z-10" value="{{ $image->id }}" title="Select for bulk delete">
                                <span data-star class="absolute top-1 right-1 text-xs bg-gold-500 text-white rounded px-1 {{ $image->is_primary ? '' : 'hidden' }}">★</span>
                                <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition flex items-center justify-center gap-1 rounded-lg">
                                    <button type="button" data-make-primary
                                            @click="makePrimary({{ $image->id }}, '{{ route('admin.products.images.primary', $image) }}')"
                                            class="text-[10px] bg-white rounded px-1.5 py-0.5 {{ $image->is_primary ? 'hidden' : '' }}">Primary</button>
                                    <button type="button"
                                            @click="remove({{ $image->id }}, '{{ route('admin.products.images.delete', $image) }}')"
                                            class="text-[10px] bg-red-600 text-white rounded px-1.5 py-0.5">Del</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div id="imgOrderInputs"></div>
                @endif
                <div x-data="fileDrop()"
                     @dragover.prevent="over = true" @dragenter.prevent="over = true"
                     @dragleave.prevent="over = false" @drop.prevent="drop($event)"
                     :class="over ? 'border-gold-400 bg-gold-50/50' : 'border-ink-200'"
                     class="rounded-lg border-2 border-dashed p-3 transition">
                    <input type="file" name="images[]" multiple accept="image/*" class="input text-sm" x-ref="input" @change="sync()">
                    <p class="text-xs text-ink-700/50 mt-2">Upload JPG/PNG/WebP from your device, or <strong>drag &amp; drop images here</strong>. First uploaded becomes primary if none set.</p>
                    <div class="grid grid-cols-4 sm:grid-cols-6 gap-2 mt-3" x-show="previews.length" x-cloak>
                        <template x-for="(p, i) in previews" :key="i">
                            <div class="relative aspect-square rounded-lg overflow-hidden border border-ink-100 bg-ink-50">
                                <img :src="p.url" class="w-full h-full object-cover" alt="">
                            </div>
                        </template>
                    </div>
                </div>

                {{-- …or pick existing images from the media library. --}}
                <div class="mt-3" x-data="{ picks: [] }">
                    <button type="button" @click="$store.mediaLib.openWith(sel => { (Array.isArray(sel) ? sel : [sel]).forEach(u => { if(!picks.includes(u)) picks.push(u) }) }, 'products', { multi: true })" class="btn-outline text-sm">+ Add from media library</button>
                    <div class="grid grid-cols-3 gap-2 mt-2" x-show="picks.length" x-cloak>
                        <template x-for="(u, i) in picks" :key="i">
                            <div class="relative">
                                <img :src="u" class="aspect-square w-full object-cover rounded-lg" alt="">
                                <button type="button" @click="picks.splice(i, 1)" class="absolute top-1 right-1 bg-red-600 text-white rounded px-1.5 text-xs leading-none">&times;</button>
                                <input type="hidden" name="image_urls[]" :value="u">
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Gallery videos (YouTube/Vimeo link or uploaded MP4). The
                     storefront CSP only lets <video> load from this site
                     (media-src 'self'), so a pasted link to another site's .mp4
                     never plays; and an iPhone .mov is usually HEVC, which
                     Chrome often cannot decode. --}}
                <div class="border-t border-ink-100 mt-4 pt-4" x-data="{ vids: @js(array_values(old('video_urls', $product->video_urls ?? []))) }">
                    <label class="label">Gallery videos</label>
                    <p class="text-xs text-ink-700/50 mb-2">Paste a YouTube/Vimeo link, or upload an MP4 below. Videos show inside the product image gallery. An iPhone .mov (HEVC) may not play in Chrome, and links to .mp4 files on other websites are blocked — upload the file here or use a YouTube/Vimeo link.</p>
                    <template x-for="(v, i) in vids" :key="i">
                        <div class="flex gap-2 mb-2">
                            <input :name="`video_urls[${i}]`" x-model="vids[i]" class="input flex-1" placeholder="https://youtu.be/…">
                            <button type="button" @click="vids.splice(i, 1)" class="text-red-500 px-2 text-xl leading-none" title="Remove">&times;</button>
                        </div>
                    </template>
                    <button type="button" @click="vids.push('')" class="btn-outline text-sm">+ Add video link</button>
                    {{-- Owner, 2026-12-16: choose which products' videos Meta
                         may use in catalogue ads. Hidden 0 so unticking saves. --}}
                    <div class="mt-3 rounded-lg bg-ink-50 border border-ink-100 px-3 py-2.5">
                        <input type="hidden" name="meta_video" value="0">
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="meta_video" value="1" class="mt-0.5" @checked(old('meta_video', $product->meta_video ?? true))>
                            <span>
                                <span class="font-medium">Send this product's videos to Meta</span>
                                <span class="block text-xs text-ink-700/50">Lets catalogue ads on Facebook &amp; Instagram show the uploaded videos. Untick to keep them on the website only — Meta removes its copy at the next sync. YouTube/Vimeo links are never sent.</span>
                            </span>
                        </label>
                    </div>
                    <div class="mt-3">
                        <label class="label text-xs">Or upload MP4 / WebM / MOV</label>
                        <div x-data="fileDrop()"
                             @dragover.prevent="over = true" @dragenter.prevent="over = true"
                             @dragleave.prevent="over = false" @drop.prevent="drop($event)"
                             :class="over ? 'border-gold-400 bg-gold-50/50' : 'border-ink-200'"
                             class="rounded-lg border-2 border-dashed p-3 transition">
                            <input type="file" name="video_files[]" multiple accept="video/mp4,video/webm,video/quicktime,video/x-m4v" class="input text-sm" x-ref="input" @change="sync()">
                            <p class="text-xs text-ink-700/50 mt-1">Drag &amp; drop videos here, or click to choose. Max upload on this server: <strong>{{ upload_limit_mb() }} MB</strong> per file. Bigger videos are dropped before upload — compress them first (or paste a YouTube link instead).</p>
                            <div class="flex flex-wrap gap-2 mt-2" x-show="previews.length" x-cloak>
                                <template x-for="(p, i) in previews" :key="i">
                                    <span class="inline-flex items-center gap-1 text-xs bg-ink-100 rounded px-2 py-1"><x-admin.icon name="play" /> <span class="truncate max-w-[160px]" x-text="p.name"></span></span>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Floating save (owner, 2026-11-27): the form is long and the real
         button sits at the end of the right column. This one submits the same
         form (so admin-ajax saves it in the background as before), shows a dot
         once anything is edited, and steps aside while the in-page button is
         on screen. --}}
    <div x-data="{
            dirty: false,
            inView: false,
            init() {
                const form = document.getElementById('product-form');
                if (!form) return;
                const mark = (e) => { if (e.target.form === form || form.contains(e.target)) this.dirty = true; };
                document.addEventListener('input', mark);
                document.addEventListener('change', mark);
                form.addEventListener('submit', () => { this.dirty = false; });
                const real = document.querySelector('[data-main-save]');
                if (real && 'IntersectionObserver' in window) {
                    new IntersectionObserver(([e]) => { this.inView = e.isIntersecting; }).observe(real);
                }
            },
         }"
         x-show="!inView" x-transition.opacity
         class="fixed bottom-5 right-5 sm:bottom-6 sm:right-6 z-40">
        <button type="submit" form="product-form"
                class="inline-flex items-center gap-2.5 rounded-full bg-ink-900 text-white pl-4 pr-5 py-3 text-sm font-semibold shadow-2xl ring-1 ring-black/10 hover:bg-ink-800 hover:-translate-y-0.5 transition">
            <span class="relative grid place-items-center w-5 h-5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 4h11l3 3v13H5zM8 4v5h7V4M8 20v-6h8v6"/></svg>
                <span x-show="dirty" class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-gold-400 ring-2 ring-ink-900"></span>
            </span>
            <span>{{ $product->exists ? 'Save changes' : 'Create product' }}</span>
            <span x-show="dirty" class="hidden sm:inline text-xs font-normal text-white/60">· unsaved</span>
        </button>
    </div>
</form>

{{-- Bulk delete still submits normally: it removes several images at once and a
     reload afterwards is the clearer outcome. The single-image actions moved to
     fetch (see the imageGrid component). --}}
@if($product->exists && $product->images->isNotEmpty())
    <form id="img-bulk-del" action="{{ route('admin.products.images.bulk-delete', $product) }}" method="POST" class="hidden">@csrf @method('DELETE')<div id="imgBulkInputs"></div></form>
@endif

{{-- The reordering and bulk-delete script that used to sit here is now the
     imageGrid Alpine component in resources/js/app.js. It had to move: this
     markup renders inside <main>, admin-ajax.js swaps <main> with innerHTML
     after a background save, and a <script> introduced that way never runs
     again — so image dragging worked once per full page load and was dead
     from the first save onwards. Alpine re-initialises swapped-in components,
     so the behaviour comes back every time. --}}
@endsection
