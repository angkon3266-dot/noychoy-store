@extends('layouts.admin')
@section('title', 'Products')
@section('heading', 'Products')

{{-- A bulk action the server refuses says why, instead of looking saved. --}}
@section('flash')
    @if($errors->any())<div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">{{ $errors->first() }}</div>@endif
@endsection

@section('content')
{{-- Nothing on this list reloads the page (owner, 2026-12-24): deleting,
     duplicating, bulk actions, filters and page numbers all happen in place.
     See resources/js/admin-product-list.js, which finds its way around by the
     data-list-* and data-product-* attributes below. --}}
<div x-data="productList({{ Js::from(route('admin.products.index')) }})" @submit="onSubmit($event)" @click="onClick($event)">
<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    {{-- On a phone the nine filters stacked full width filled the whole first
         screen before a single product showed, so below lg they fold behind
         one button — open on arrival whenever a filter is already applied.
         From lg up they share one row, shrinking to fit (owner, 2026-12-24);
         the buttons join that row once the screen is wide enough for both. --}}
    @php $filtering = collect(request()->only(['status', 'type', 'preorder', 'tag', 'category', 'custom', 'sort']))->filter()->isNotEmpty() || request('per_page', '20') !== '20'; @endphp
    <form method="GET" data-list-filters data-no-lock class="flex flex-wrap gap-2 lg:w-full lg:flex-nowrap min-[1700px]:w-auto min-[1700px]:flex-1" x-data="{ more: @js($filtering) }">
        <input name="q" value="{{ request('q') }}" placeholder="Search products…" class="input py-2 w-48 max-lg:flex-1 lg:w-auto lg:min-w-0 lg:flex-[1.4]">
        <button type="button" @click="more = !more" class="btn-outline lg:hidden" :aria-expanded="more.toString()">
            <span x-text="more ? 'Hide filters' : 'Filters'">Filters</span>
        </button>
        <div class="hidden w-full flex-wrap gap-2 lg:contents" :class="more && 'max-lg:flex'">
        <select name="status" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1">
            <option value="">All status</option>
            <option value="published" @selected(request('status')=='published')>Published</option>
            <option value="draft" @selected(request('status')=='draft')>Draft</option>
        </select>
        <select name="type" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1">
            <option value="">All types</option>
            <option value="simple" @selected(request('type')=='simple')>Simple</option>
            <option value="variable" @selected(request('type')=='variable')>Variable</option>
        </select>
        {{-- Each choice starts with its own word: a laptop cuts them short. --}}
        <select name="preorder" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-[1.4]" title="Filter by pre-order">
            <option value="">All + pre-order</option>
            <option value="yes" @selected(request('preorder')=='yes')>Pre-order only</option>
            <option value="no" @selected(request('preorder')=='no')>Not pre-order</option>
        </select>
        <select name="tag" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1">
            <option value="">All tags</option>
            @foreach($allTags as $tag)
                <option value="{{ $tag }}" @selected(request('tag')==$tag)>{{ $tag }}</option>
            @endforeach
        </select>
        <select name="category" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1" title="Filter by category">
            <option value="">All categories</option>
            @foreach($bulkCategories as $cat)
                <option value="{{ $cat->id }}" @selected((string) request('category') === (string) $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <input name="custom" value="{{ request('custom') }}" placeholder="Custom field value…" class="input py-2 w-40 lg:w-auto lg:min-w-0 lg:flex-1">
        <select name="sort" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1" title="Sort products">
            <option value="">Newest first</option>
            <option value="serial" @selected(request('sort')=='serial')>Product ID (1 → N)</option>
            <option value="name" @selected(request('sort')=='name')>Name A–Z</option>
            <option value="price" @selected(request('sort')=='price')>Price: low to high</option>
            <option value="price_desc" @selected(request('sort')=='price_desc')>Price: high to low</option>
            <option value="stock" @selected(request('sort')=='stock')>Stock: low first</option>
        </select>
        <select name="per_page" onchange="submitForm(this.form)" class="input py-2 lg:w-auto lg:min-w-0 lg:flex-1" title="Products per page">
            @foreach(['20','50','100','200','all'] as $pp)
                <option value="{{ $pp }}" @selected((string) request('per_page', '20') === $pp)>{{ $pp === 'all' ? 'Show all' : $pp.' / page' }}</option>
            @endforeach
        </select>
        <button class="btn-outline shrink-0">Filter</button>
        </div>
    </form>
    <div class="lst-scroll flex gap-2 lg:ml-auto">
        {{-- Carries the filters, so this exports the list actually on screen --}}
        <a href="{{ route('admin.products.export', request()->query()) }}" data-list-export class="btn-outline"
           title="Download these products as a CSV — opens in Excel">Export CSV</a>
        <a href="{{ route('admin.products.size-chart') }}" class="btn-outline" title="Your ring and bangle sizes, for &quot;Find my size&quot;">Size chart</a>
        <a href="{{ route('admin.products.import') }}" class="btn-outline">Import CSV</a>
        <a href="{{ route('admin.products.create') }}" class="btn-primary">+ Add product</a>
    </div>
</div>

<div>

    {{-- Bulk action bar --}}
    <div x-show="sel.length" x-cloak class="flex flex-wrap items-center gap-2 mb-3 rounded-lg bg-gold-50 border border-gold-200 px-4 py-2.5 text-sm">
        <span class="font-medium"><span x-text="sel.length"></span> selected</span>
        <span class="text-ink-300">|</span>
        <button type="button" @click="run('publish')" class="text-gold-700 hover:underline">Publish</button>
        <button type="button" @click="run('draft')" class="text-gold-700 hover:underline">Set draft</button>
        <button type="button" @click="run('feature')" class="text-gold-700 hover:underline">Feature on home</button>
        <button type="button" @click="run('unfeature')" class="text-gold-700 hover:underline">Unfeature</button>
        <button type="button" @click="run('bestseller')" class="text-gold-700 hover:underline">Mark bestseller</button>
        <button type="button" @click="run('unbestseller')" class="text-gold-700 hover:underline">Unmark bestseller</button>
        <button type="button" @click="run('meta_video_on')" class="text-gold-700 hover:underline" title="Send the uploaded videos of these products to the Meta catalogue">Meta video on</button>
        <button type="button" @click="run('meta_video_off')" class="text-gold-700 hover:underline" title="Stop sending these products' videos to Meta and remove them from the catalogue. The website still shows them.">Meta video off</button>
        @if($bulkCategories->contains('slug', \App\Models\Category::PREBOOK))
            <button type="button" @click="run('prebook')" class="text-gold-700 hover:underline" title="Show them on /pre-book as pre-orders and take them off Shop All">Add to Pre-book</button>
        @endif
        @if(auth()->user()?->canAccess('purchase-orders'))
            <button type="button" @click="run('restock')" class="text-gold-700 hover:underline" title="Put them aside to reorder later">Add to restock list</button>
            <button type="button" @click="run('purchase_order')" class="text-gold-700 hover:underline" title="Start a new purchase order with these products">Create purchase order</button>
        @endif
        <button type="button" @click="run('generate_serials')" class="text-gold-700 hover:underline" title="Assign ID 1, 2, 3… to the selected products, oldest first">Generate IDs 1–N</button>
        <span class="text-ink-300">|</span>
        <select x-model="catIds" multiple size="1" class="input py-1 text-xs w-44 h-auto max-h-24" title="Ctrl/Cmd-click to pick several">
            @foreach($bulkCategories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
        </select>
        <button type="button" @click="run('category')" class="text-gold-700 hover:underline">Set categories (<span x-text="catIds.length"></span>)</button>
        <span class="text-[11px] text-ink-700/40">replaces existing · Ctrl/Cmd-click for several</span>
        <span class="text-ink-300">|</span>
        <input x-model="tagText" list="bulkTags" class="input py-1 text-xs w-40"
               placeholder="gift, eid"
               title="Comma-separated. Whole tags only — &quot;gift&quot; never matches &quot;gift-card&quot;.">
        <button type="button" @click="run('tag_add')" class="text-gold-700 hover:underline">Add tags</button>
        <button type="button" @click="run('tag_remove')" class="text-gold-700 hover:underline">Remove tags</button>
        <button type="button" @click="run('tag_replace')" class="text-gold-700 hover:underline" title="Replaces every existing tag">Replace tags</button>
        <datalist id="bulkTags">@foreach($allTags as $tag)<option value="{{ $tag }}"></option>@endforeach</datalist>
        <button type="button" @click="run('delete')" class="text-red-600 hover:underline ml-auto">Delete</button>
    </div>

    {{-- Hidden bulk form --}}
    <form x-ref="bulk" action="{{ route('admin.products.bulk') }}" method="POST" class="hidden">
        @csrf
        <input type="hidden" name="action" x-ref="act">
        <input type="hidden" name="tags" :value="tagText">
        <template x-for="cid in catIds" :key="cid"><input type="hidden" name="category_ids[]" :value="cid"></template>
        <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
    </form>

    {{-- Below lg every product is a stacked card: the table is ~1,060px wide,
         and the old overflow-hidden card clipped everything from the price
         column on — price, stock, margin and Edit/Delete were unreachable on a
         phone (owner, 2026-09-19). Above lg it stays a table that scrolls
         sideways rather than clips, since the sidebar leaves a laptop short of
         room too. The margin label is a ::before because the inline editors
         repaint that cell's HTML after a save. --}}
    @if($products->isNotEmpty())
        <label class="lg:hidden mb-2 flex items-center gap-2 text-xs text-ink-700/70">
            <input type="checkbox" @change="toggleAll($event)" :checked="sel.length && sel.length === allIds.length"> Select all on this page
        </label>
    @endif
    <div class="card overflow-x-auto">
        <table data-product-list class="w-full text-sm transition-opacity max-lg:block" :class="loading && 'opacity-50'">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60 max-lg:hidden">
                <tr>
                    <th class="px-4 py-3 w-8"><input type="checkbox" @change="toggleAll($event)" :checked="sel.length && sel.length === allIds.length"></th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Category</th>
                    <th class="px-4 py-3">Price &amp; stock</th>
                    <th class="px-4 py-3">Margin</th>
                    <th></th>
                </tr>
            </thead>
            @forelse($products as $product)
            <tbody x-data="{ q: false }" data-product-row="{{ $product->id }}" class="border-b border-ink-100 max-lg:block">
                <tr class="hover:bg-ink-50 max-lg:grid max-lg:grid-cols-[auto_minmax(0,1fr)] max-lg:gap-x-3 max-lg:gap-y-2 max-lg:px-4 max-lg:py-3">
                    <td class="px-4 py-3 max-lg:p-0"><input type="checkbox" value="{{ $product->id }}" x-model.number="sel"></td>
                    <td class="px-4 py-3 max-lg:col-start-2 max-lg:p-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-ink-100 overflow-hidden shrink-0">
                                <img src="{{ $product->thumbnail }}" data-row-thumb
                                     class="w-full h-full object-cover {{ $product->thumbnail ? '' : 'hidden' }}" alt="">
                            </div>
                            <div>
                                {{-- One click to the supplier listing (owner, 2026-12-07): the
                                     product's own link, else the latest PO line's for it. --}}
                                @if($src = $sourceLinks[$product->id] ?? null)
                                    <a href="{{ $src['url'] }}" target="_blank" rel="noopener noreferrer" data-source-link
                                       class="inline-flex items-center gap-1 text-xs text-gold-700 hover:underline"
                                       title="{{ $src['from_po'] ? 'From the latest purchase order · ' : '' }}{{ $src['url'] }}">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                        {{ \App\Models\Product::sourceLabel($src['url']) }}@if($src['from_po'])<span class="text-ink-700/50">(PO)</span>@endif
                                    </a>
                                @endif
                                <div><a href="{{ route('admin.products.edit', $product) }}" class="pl-name">{{ $product->name }}</a> @if($product->is_featured)<span class="text-gold-500" title="Featured on the home page">★</span>@endif
                                    @if($product->meta_video === false)<span class="badge bg-ink-100 text-ink-600 text-[10px]" title="This product's videos are not sent to the Meta catalogue">No Meta video</span>@endif</div>
                                <div class="text-xs text-ink-700/50 flex items-center gap-1.5 flex-wrap">
                                    {{-- Saves itself on blur / Enter — no button, no reload. --}}
                                    <span class="inline-flex items-center gap-1 text-[10px] text-ink-600"
                                          x-data="serialField('{{ route('admin.products.serial', $product) }}', '{{ $product->serial }}')">
                                        ID #<input type="number" min="1" x-ref="input" value="{{ $product->serial }}"
                                                   data-product-id="{{ $product->id }}"
                                                   class="input py-0.5 px-1 w-14 text-[11px] transition"
                                                   :class="state === 'saved' ? 'ring-1 ring-green-400' : (state === 'error' ? 'ring-1 ring-red-400' : '')"
                                                   @blur="save()" @keydown.enter.prevent="$el.blur()"
                                                   title="Product ID — type a number, it saves when you click away">
                                        <span x-show="busy" class="text-ink-700/40">…</span>
                                        <span x-show="note" x-text="note" x-transition
                                              :class="state === 'error' ? 'text-red-600' : 'text-green-700'"
                                              class="whitespace-nowrap"></span>
                                    </span>
                                    @if($product->has_variants)<span class="badge bg-violet-100 text-violet-700 text-[10px]">{{ $product->type_label }}</span>@endif
                                    @if($product->isPreorder())<span class="badge bg-blue-100 text-blue-700 text-[10px]" title="{{ $product->is_preorder ? 'Taking pre-orders' : 'Taking pre-orders because its category is pre-order' }}">Pre-order</span>
                                    @elseif(($preorderVariants = $product->preorderVariants())->isNotEmpty())<span class="badge bg-blue-100 text-blue-700 text-[10px]" title="Taking pre-orders for these variations only">Pre-order: {{ $preorderVariants->map(fn ($v) => collect($v->attributes)->implode(' / '))->implode(', ') }}</span>@endif
                                    @if($product->sku)<span>{{ $product->sku }}</span>@endif
                                    @foreach($product->tag_list as $t)<span class="badge bg-gold-50 text-gold-700 text-[10px]">{{ $t }}</span>@endforeach
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-ink-700/70 max-lg:col-start-2 max-lg:p-0 max-lg:text-xs">
                        @php $rowCats = $product->categories->isNotEmpty() ? $product->categories->pluck('name') : collect([$product->category?->name])->filter(); @endphp
                        <span class="lg:hidden text-ink-700/50">Category:</span>
                        {{ $rowCats->isNotEmpty() ? $rowCats->implode(', ') : '—' }}
                    </td>
                    {{-- Saves inline via fetch — no page reload, so filters, page
                         number and scroll position all survive an edit. --}}
                    <td class="px-4 py-3 max-lg:col-start-2 max-lg:p-0" x-data="quickPrice('{{ route('admin.products.quick', $product) }}')">
                        <form @submit.prevent="save($event.target)" class="flex items-center gap-1.5 max-lg:flex-wrap">
                            @csrf @method('PATCH')
                            <span class="text-ink-700/50 text-xs">৳</span>
                            <input name="price" type="number" step="0.01" value="{{ $product->price }}" class="input py-1 w-20 text-xs" title="Selling price"
                                   @keydown.enter.prevent="save($el.form)">
                            {{-- The struck-through price, on the row itself
                                 (owner, 2026-09-24) — she works down the list
                                 setting them, and the full editor was a page
                                 load away. Blank means none. --}}
                            <input name="compare_at_price" type="number" step="0.01" min="0" value="{{ $product->compare_at_price }}"
                                   class="input py-1 w-20 text-xs" placeholder="Compare"
                                   title="Compare-at price — shown struck through while it is above the selling price and no live offer covers this product. Leave blank for none."
                                   @keydown.enter.prevent="save($el.form)">
                            <input name="stock_quantity" type="number" value="{{ $product->stock_quantity }}" class="input py-1 w-16 text-xs" title="Stock"
                                   @disabled(!$product->manage_stock) placeholder="∞" @keydown.enter.prevent="save($el.form)">
                            {{-- Publish/draft without opening the editor. Saves with
                                 the row, so the status badge updates in place. --}}
                            <select name="status" class="st pl-status" title="Published or draft" aria-label="Status" @change="save($el.form)">
                                <option value="published" @selected($product->status === 'published')>Published</option>
                                <option value="draft" @selected($product->status === 'draft')>Draft</option>
                            </select>
                            <button class="pl-save text-xs text-gold-700 hover:underline whitespace-nowrap" :disabled="busy"
                                    x-text="busy ? '…' : (state === 'saved' ? '✓ Saved' : (state === 'error' ? 'Retry' : 'Save'))"
                                    :class="state === 'error' && 'text-red-600'"></button>
                        </form>
                    </td>
                    <td class="px-4 py-3 max-lg:col-start-2 max-lg:flex max-lg:items-baseline max-lg:gap-1.5 max-lg:p-0 max-lg:before:content-['Margin'] max-lg:before:text-xs max-lg:before:text-ink-700/50" data-margin-cell>
                        @if($product->margin_percent !== null)
                            <span class="font-medium {{ $product->margin_amount < 0 ? 'text-red-600' : ($product->margin_percent < 20 ? 'text-amber-600' : 'text-green-700') }}">{{ $product->margin_percent }}%</span>
                            <div class="text-xs text-ink-700/50">{{ money($product->margin_amount) }}/unit</div>
                        @else
                            <span class="text-xs text-ink-700/40">—</span>
                        @endif
                    </td>
                    {{-- The row's own Published/Draft select says the same, in the same
                         colours; this one only carries the state for the scripts. --}}
                    <td class="hidden"><span data-status-badge class="badge {{ $product->status=='published' ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }} capitalize">{{ $product->status }}</span></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap max-lg:col-start-2 max-lg:p-0 max-lg:text-left max-lg:whitespace-normal max-lg:leading-7">
                        <span class="pl-act">
                            <button type="button" @click="q=!q" :aria-expanded="q" class="btn-outline whitespace-nowrap py-1 px-2.5 text-xs" x-text="q ? 'Close' : 'Quick edit'">Quick edit</button>
                            <a href="{{ route('admin.products.edit', $product) }}" class="lst-icon" title="Edit" aria-label="Edit {{ $product->name }}"><x-admin.icon name="pencil" /></a>
                            <form action="{{ route('admin.products.duplicate', $product) }}" method="POST" data-row-action="duplicate" data-no-lock class="inline">@csrf<button class="lst-icon" title="Duplicate" aria-label="Duplicate {{ $product->name }}"><x-admin.icon name="copy" /></button></form>
                            <form action="{{ route('admin.products.destroy', $product) }}" method="POST" data-row-action="delete" data-no-lock class="inline" onsubmit="return confirm('Delete this product?')">
                                @csrf @method('DELETE')<button class="lst-icon is-danger" title="Delete" aria-label="Delete {{ $product->name }}"><x-admin.icon name="trash" /></button>
                            </form>
                        </span>
                    </td>
                </tr>
                {{-- Inline quick-edit: price, stock, add images & video links without opening the full editor --}}
                <tr x-show="q" x-cloak class="max-lg:block">
                    <td colspan="7" class="bg-ink-50/60 px-4 py-4 max-lg:block">
                        <form x-data="quickPanel('{{ route('admin.products.quick-media', $product) }}')"
                              @submit.prevent="save($event.target)"
                              enctype="multipart/form-data" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-start">
                            @csrf
                            <div><label class="label">Selling price (৳)</label><input name="price" type="number" step="0.01" value="{{ $product->price }}" class="input"></div>
                            {{-- The price the selling price is struck through
                                 against. Blank takes it off again. A live offer
                                 on the Offers page still wins over it. --}}
                            <div>
                                <label class="label">Compare-at (৳)</label>
                                <input name="compare_at_price" type="number" step="0.01" min="0" value="{{ $product->compare_at_price }}" class="input" placeholder="None">
                                <span class="mt-0.5 block text-[11px] text-ink-700/50">Shows struck through while it is above the selling price and no live offer covers this product.</span>
                            </div>
                            <div>
                                <label class="label">Status</label>
                                <select name="status" class="input">
                                    <option value="published" @selected($product->status === 'published')>Published</option>
                                    <option value="draft" @selected($product->status === 'draft')>Draft</option>
                                </select>
                            </div>
                            <div><label class="label">Stock</label><input name="stock_quantity" type="number" value="{{ $product->stock_quantity }}" class="input" @disabled(!$product->manage_stock) placeholder="{{ $product->manage_stock ? '' : 'Not tracked' }}"></div>
                            <div><label class="label">Product cost (৳)</label><input name="cost_price" type="number" step="0.01" value="{{ $product->cost_price }}" class="input" placeholder="Supplier cost"></div>
                            <div><label class="label">Transport / packaging (৳)</label><input name="transport_cost" type="number" step="0.01" value="{{ $product->transport_cost }}" class="input" placeholder="Per unit"></div>
                            <div class="lg:col-span-4"><label class="label">Meta description <span class="text-ink-700/40 font-normal">(SEO)</span></label><textarea name="meta_description" rows="2" class="input" placeholder="Short summary shown in Google results">{{ $product->meta_description }}</textarea></div>
                            <div class="lg:col-span-2" x-data="{ picks: [] }">
                                <label class="label">Add images <span class="text-ink-700/40 font-normal">({{ $product->images->count() }} now)</span></label>
                                <input type="file" name="images[]" accept="image/*" multiple class="input text-sm">
                                <button type="button" @click="$store.mediaLib.openWith(u => { if(!picks.includes(u)) picks.push(u) }, 'products')" class="btn-outline text-xs py-1 mt-1">+ From library</button>
                                <div class="flex flex-wrap gap-1 mt-1" x-show="picks.length" x-cloak>
                                    <template x-for="(u, i) in picks" :key="i">
                                        <div class="relative">
                                            <img :src="u" class="w-10 h-10 object-cover rounded" alt="">
                                            <button type="button" @click="picks.splice(i, 1)" class="absolute -top-1 -right-1 bg-red-600 text-white rounded-full w-4 h-4 text-[10px] leading-none">&times;</button>
                                            <input type="hidden" name="image_urls[]" :value="u">
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <div class="lg:col-span-2"><label class="label">Add video link</label><input name="video_urls[]" class="input" placeholder="YouTube or Vimeo link"></div>
                            <div class="lg:col-span-2"><label class="label">Upload video <span class="text-ink-700/40 font-normal">(MP4/WebM/MOV, max {{ upload_limit_mb() }} MB)</span></label><input type="file" name="video_files[]" accept="video/mp4,video/webm,video/quicktime,video/x-m4v" multiple class="input text-sm"></div>
                            <div class="lg:col-span-2"><label class="label">Supplier link <span class="text-ink-700/40 font-normal">(Alibaba…, admin only)</span></label><input name="source_url" value="{{ $product->source_url }}" class="input" placeholder="https://www.alibaba.com/product-detail/…"></div>
                            <div><label class="label">Tags</label><input name="tags" value="{{ $product->tags }}" class="input" placeholder="bestseller, eid"></div>
                            <div><label class="label">Colours</label><input name="colors" value="{{ implode(', ', $product->color_list ?? []) }}" class="input" placeholder="Gold, Silver"></div>
                            {{-- Choose the gallery photo customers see first. Only
                                 pictures already saved appear — one uploaded above
                                 becomes selectable after this save. --}}
                            @if($product->images->isNotEmpty())
                                <div class="lg:col-span-4">
                                    <label class="label">Primary image <span class="text-ink-700/40 font-normal">(click to choose)</span></label>
                                    <input type="hidden" name="primary_image_id" x-ref="primary" value="">
                                    <div class="flex flex-wrap gap-2">
                                        @foreach($product->images as $image)
                                            <button type="button" data-primary-pick="{{ $image->id }}"
                                                    @click="pickPrimary({{ $image->id }})"
                                                    class="relative h-14 w-14 rounded-lg overflow-hidden border-2 transition
                                                           {{ $image->is_primary ? 'border-gold-600' : 'border-transparent hover:border-gold-300' }}"
                                                    title="Make this the primary image">
                                                <img src="{{ $image->url }}" class="h-full w-full object-cover" alt="">
                                                <span data-primary-star class="absolute top-0 right-0 bg-gold-500 text-white text-[9px] px-1 rounded-bl {{ $image->is_primary ? '' : 'hidden' }}">★</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                            <div class="lg:col-span-2 flex items-center gap-3">
                                <button class="btn-primary" :disabled="busy"
                                        x-text="busy ? 'Saving…' : (state === 'saved' ? '✓ Saved' : (state === 'error' ? 'Retry' : 'Save'))"
                                        :class="state === 'error' && 'bg-red-600'"></button>
                                <span x-show="note" x-cloak x-text="note" x-transition
                                      class="text-xs" :class="state === 'error' ? 'text-red-600' : 'text-green-700'"></span>
                                <a href="{{ route('admin.products.edit', $product) }}" class="text-xs text-ink-700/60 hover:underline">Open full editor (related products, variants, SEO, reorder…)</a>
                            </div>
                        </form>
                    </td>
                </tr>
            </tbody>
            @empty
            <tbody data-product-empty class="max-lg:block"><tr class="max-lg:block"><td colspan="7" class="px-4 py-10 text-center text-ink-700/50 max-lg:block">No products yet. <a href="{{ route('admin.products.create') }}" class="text-gold-700 hover:underline">Add your first product</a>.</td></tr></tbody>
            @endforelse
        </table>
    </div>
</div>
<div class="mt-6" data-list-pages>{{ $products->links() }}</div>
</div>
@endsection
