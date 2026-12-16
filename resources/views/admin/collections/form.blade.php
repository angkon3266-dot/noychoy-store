@extends('layouts.admin')
@section('title', $collection->exists ? 'Edit collection' : 'New collection')
@section('heading', $collection->exists ? 'Edit collection' : 'New collection')

@section('content')
@if($errors->any())<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 text-sm">{{ $errors->first() }}</div>@endif

<form method="POST" id="collection-form"
      action="{{ $collection->exists ? route('admin.collections.update', $collection) : route('admin.collections.store') }}"
      enctype="multipart/form-data"
      class="grid lg:grid-cols-3 gap-6 max-w-6xl pb-24"
      x-data="collectionBuilder({
          rules: {{ Js::from(old('rules', $collection->rules ?? [])) }},
          fields: {{ Js::from($fields) }},
          operatorLabels: {{ Js::from($operatorLabels) }},
          match: '{{ old('match', $collection->match ?? 'all') }}',
          type: '{{ old('type', $collection->type ?? 'smart') }}',
          count: {{ $matchCount }},
          previewUrl: '{{ route('admin.collections.preview') }}',
          collectionId: {{ $collection->id ?? 'null' }}
      })">
    @csrf
    @if($collection->exists) @method('PUT') @endif

    <div class="lg:col-span-2 space-y-6">
        <div class="card p-6 space-y-4">
            <div>
                <label class="label">Name</label>
                <input name="name" value="{{ old('name', $collection->name) }}" class="input" placeholder="Gifts under 2,000" required>
                @if($collection->exists)
                    <p class="text-xs text-ink-700/50 mt-1">Lives at <a href="{{ route('collection.show', $collection->slug) }}" target="_blank" rel="noopener" class="text-gold-700 underline">/collection/{{ $collection->slug }}</a>. Renaming keeps the address, so shared links never break.</p>
                @endif
            </div>
            <div>
                <label class="label">Description</label>
                <textarea name="description" rows="2" class="input" placeholder="One line that tells a shopper what this is.">{{ old('description', $collection->description) }}</textarea>
            </div>
            <div>
                <label class="label">Cover image</label>
                <x-media-field name="image" :value="theme_asset($collection->image)" folder="collections" />
            </div>
        </div>

        <div class="card p-6">
            <div class="flex items-center justify-between mb-1">
                <h2 class="font-semibold">Which products</h2>
                <div class="flex text-sm">
                    <button type="button" @click="type='smart'" :class="type==='smart' ? 'bg-gold-600 text-white' : 'bg-ink-100 text-ink-700'" class="rounded-l-md px-3 py-1.5">Automatic</button>
                    <button type="button" @click="type='manual'" :class="type==='manual' ? 'bg-gold-600 text-white' : 'bg-ink-100 text-ink-700'" class="rounded-r-md px-3 py-1.5">Hand-picked</button>
                </div>
            </div>
            <input type="hidden" name="type" :value="type">
            <input type="hidden" name="match" :value="match">

            <div x-show="type==='smart'" class="mt-4">
                <div class="flex items-center gap-2 text-sm mb-3">
                    <span>Products must match</span>
                    <select x-model="match" @change="preview()" class="input py-1.5 w-auto">
                        <option value="all">all of these conditions</option>
                        <option value="any">any of these conditions</option>
                    </select>
                </div>

                <template x-for="(r, i) in rules" :key="i">
                    <div class="flex flex-wrap gap-2 mb-2 items-start">
                        {{-- Options drawn by x-for arrive after x-model has set the
                             select's value, so the browser fell back to the first
                             option: a saved Category rule showed (and re-saved) as
                             Tag. Field options are printed by the server instead,
                             and every option says itself whether it is chosen. --}}
                        <select :name="`rules[${i}][field]`" x-model="r.field" @change="onFieldChange(r)" class="input py-1.5 w-44">
                            @foreach($fields as $key => $f)
                                <option value="{{ $key }}" :selected="r.field === @js($key)">{{ $f['label'] }}</option>
                            @endforeach
                        </select>

                        <select :name="`rules[${i}][operator]`" x-model="r.operator" @change="preview()" class="input py-1.5 w-52">
                            <template x-for="op in (fields[r.field]?.operators || [])" :key="op">
                                <option :value="op" x-text="operatorLabels[op]" :selected="op === r.operator"></option>
                            </template>
                        </select>

                        <select x-show="fields[r.field]?.type === 'select'"
                                :name="fields[r.field]?.type === 'select' ? `rules[${i}][value]` : ''"
                                x-model="r.value" @change="preview()" class="input py-1.5 w-44">
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>

                        <select x-show="fields[r.field]?.type === 'collection'"
                                :name="fields[r.field]?.type === 'collection' ? `rules[${i}][value]` : ''"
                                x-model="r.value" @change="preview()" class="input py-1.5 w-44">
                            <option value="">Pick a collection…</option>
                            @foreach($otherCollections as $oc)
                                <option value="{{ $oc->id }}" :selected="String(r.value) === @js((string) $oc->id)">{{ $oc->name }}{{ $oc->is_active ? '' : ' (hidden)' }}</option>
                            @endforeach
                        </select>

                        <input x-show="needsTypedValue(r)"
                               :name="needsTypedValue(r) ? `rules[${i}][value]` : ''"
                               :type="['number','date'].includes(fields[r.field]?.type) ? 'number' : 'text'"
                               x-model="r.value" @input.debounce.400ms="preview()"
                               class="input py-1.5 w-44" :placeholder="placeholderFor(r)">

                        <button type="button" @click="rules.splice(i,1); preview()" class="text-red-500 px-2 text-xl leading-none" title="Remove condition">&times;</button>

                        <p x-show="fields[r.field]?.hint" class="w-full text-xs text-ink-700/50 -mt-1" x-text="fields[r.field]?.hint"></p>
                    </div>
                </template>

                <button type="button" @click="addRule()" class="btn-outline text-sm mt-1">+ Add condition</button>

                <div class="mt-4 rounded-md bg-gold-50 border border-gold-200 px-4 py-3 text-sm">
                    <template x-if="rules.length === 0">
                        <p class="text-ink-700/70"><strong>No conditions yet.</strong> A smart collection with no conditions stays empty on purpose — showing the whole catalogue under a name like "Eid Gifts" looks like it worked when it did not.</p>
                    </template>
                    <template x-if="rules.length > 0">
                        <p>
                            <strong x-text="count"></strong> product<span x-show="count !== 1">s</span> match right now.
                            <span x-show="ignored > 0" class="text-red-600" x-text="`(${ignored} incomplete condition${ignored===1?'':'s'} ignored)`"></span>
                            <span class="text-ink-700/50">This keeps itself up to date as your catalogue changes.</span>
                        </p>
                    </template>
                </div>
            </div>

            <div class="mt-4">
                <details class="rounded-md border border-ink-100 p-3" {{ $pinned ? 'open' : '' }}>
                    <summary class="text-sm font-medium cursor-pointer">
                        <span x-text="type==='manual' ? 'Products in this collection' : 'Pinned products'"></span>
                        ({{ count($pinned) }})
                    </summary>
                    <p class="text-xs text-ink-700/60 mt-2" x-text="type==='manual' ? 'Tick the products that belong here.' : 'These always show, on top of whatever the conditions match — for forcing a hero piece to the front.'"></p>
                    <div class="mt-3 max-h-72 overflow-y-auto space-y-1">
                        @foreach($allProducts as $p)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="product_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, old('product_ids', $pinned)))>
                                <span>{{ $p->name }}</span>
                                @if($p->sku)<span class="text-xs text-ink-700/40">{{ $p->sku }}</span>@endif
                            </label>
                        @endforeach
                    </div>
                </details>
            </div>
        </div>

        @if($collection->exists)
            {{-- What the collection holds right now. Remove buttons post the
                 small form below this one (forms cannot nest), via form=. --}}
            <div class="card p-6" x-data="{ q: '' }">
                <div class="flex items-center justify-between gap-3 mb-1">
                    <h2 class="font-semibold">Products in this collection ({{ $members->count() }})</h2>
                    @if($members->count() > 8)
                        <input type="search" x-model="q" data-no-dirty @keydown.enter.prevent placeholder="Find a product…" class="input py-1.5 w-48 text-sm">
                    @endif
                </div>
                <p class="text-xs text-ink-700/60 mb-3">
                    What shoppers see on the page as of your last save.
                    @if($collection->isSmart())
                        Remove takes a piece out and keeps it out, even while it still matches the conditions.
                    @else
                        Remove unticks it from the hand-picked list.
                    @endif
                </p>

                @if($members->isEmpty())
                    <p class="text-sm text-ink-700/60 rounded-md bg-ink-50 px-4 py-3">Nothing in it yet. Set the conditions or pick products above, then save.</p>
                @else
                    <ul class="divide-y divide-ink-100 border border-ink-100 rounded-md max-h-[32rem] overflow-y-auto">
                        @foreach($members as $m)
                            @php $thumb = $m->primaryImage?->url; @endphp
                            <li class="flex items-center gap-3 px-3 py-2" x-show="!q || @js(mb_strtolower($m->name.' '.$m->sku)).includes(q.toLowerCase())">
                                @if($thumb)
                                    <img src="{{ image_variant($thumb) ?: $thumb }}" alt="" class="w-10 h-10 rounded object-cover bg-mist-100 shrink-0" loading="lazy">
                                @else
                                    <span class="w-10 h-10 rounded bg-ink-100 shrink-0"></span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('admin.products.edit', $m) }}" class="text-sm font-medium hover:underline block truncate">{{ $m->name }}</a>
                                    <p class="text-xs text-ink-700/50">
                                        @if($m->sku){{ $m->sku }} · @endif{{ money($m->price) }}
                                        @if(! $m->in_stock) · <span class="text-red-600">Sold out</span>@endif
                                        @if(in_array($m->id, $pinned)) · <span class="text-gold-700">{{ $collection->isSmart() ? 'Pinned' : 'Picked' }}</span>@endif
                                    </p>
                                </div>
                                <button type="submit" form="collection-product-action"
                                        formaction="{{ route('admin.collections.products.remove', [$collection, $m->id]) }}"
                                        onclick="return collectionProductAction(@js('Take “'.$m->name.'” out of this collection?'))"
                                        class="text-xs font-medium text-red-600 border border-red-200 rounded-md px-2.5 py-1 hover:bg-red-50 shrink-0">Remove</button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if($excludedProducts->isNotEmpty())
                    <details class="mt-4 rounded-md border border-ink-100 p-3">
                        <summary class="text-sm font-medium cursor-pointer">Removed from this collection ({{ $excludedProducts->count() }})</summary>
                        <p class="text-xs text-ink-700/60 mt-2">These match the conditions but stay out because you removed them.</p>
                        <ul class="mt-2 divide-y divide-ink-100">
                            @foreach($excludedProducts as $x)
                                @php $thumb = $x->primaryImage?->url; @endphp
                                <li class="flex items-center gap-3 py-2">
                                    @if($thumb)
                                        <img src="{{ image_variant($thumb) ?: $thumb }}" alt="" class="w-8 h-8 rounded object-cover bg-mist-100 shrink-0 opacity-60" loading="lazy">
                                    @else
                                        <span class="w-8 h-8 rounded bg-ink-100 shrink-0"></span>
                                    @endif
                                    <span class="text-sm text-ink-700/70 flex-1 truncate">{{ $x->name }}</span>
                                    <button type="submit" form="collection-product-action"
                                            formaction="{{ route('admin.collections.products.restore', [$collection, $x->id]) }}"
                                            onclick="return collectionProductAction(null)"
                                            class="text-xs font-medium text-gold-700 border border-gold-200 rounded-md px-2.5 py-1 hover:bg-gold-50 shrink-0">Put back</button>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @endif

        @include('admin.partials.show-first', ['ownerWord' => 'collection', 'pageUrl' => $filterPageUrl])

        @include('admin.partials.shopper-filters', ['ownerWord' => 'collection', 'pageUrl' => $filterPageUrl])
    </div>

    <div class="space-y-6">
        <div class="card p-6 space-y-4">
            <h2 class="font-semibold">Visibility</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $collection->is_active ?? true))> Active (visible on the storefront)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_in_menu" value="1" @checked(old('show_in_menu', $collection->show_in_menu ?? false))> Offer in the menu builder</label>
            <p class="text-xs text-ink-700/50 -mt-2">This only makes it <em>available</em> to pick in <a href="{{ route('admin.menu') }}" class="text-gold-700 underline">Menu</a> and on the homepage occasion tiles — it does not add it to the menu for you.</p>
            <div>
                <label class="label">Default sort</label>
                <select name="sort" class="input">
                    @foreach(['new' => 'Newest', 'best_selling' => 'Best selling', 'popular' => 'Most popular', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name A-Z'] as $k => $label)
                        <option value="{{ $k }}" @selected(old('sort', $collection->sort ?? 'new') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Position</label>
                <input name="position" type="number" min="0" value="{{ old('position', $collection->position ?? 0) }}" class="input">
            </div>
        </div>

        <div class="card p-6 space-y-3">
            <h2 class="font-semibold">Meta ads</h2>
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="meta_sync" value="1" class="mt-0.5" @checked(old('meta_sync', $collection->meta_sync ?? true))>
                <span>Make it a product set in Meta, so carousel and catalogue ads can use it</span>
            </label>
            @if($collection->exists)
                @if($collection->meta_sync_error)
                    <p class="text-xs text-red-700">Meta refused the last update: {{ $collection->meta_sync_error }}</p>
                @elseif($collection->meta_product_set_id)
                    <p class="text-xs text-ink-700/60">
                        In Meta as “{{ $collection->name }}” · {{ $collection->meta_set_count }} {{ \Illuminate\Support\Str::plural('item', (int) $collection->meta_set_count) }}
                        · updated {{ $collection->meta_synced_at?->diffForHumans() }}
                    </p>
                @elseif($collection->meta_sync && $collection->is_active)
                    <p class="text-xs text-ink-700/60">Not in Meta yet. It goes up a moment after you save, once it has products.</p>
                @else
                    <p class="text-xs text-ink-700/60">Not in Meta.</p>
                @endif
            @endif
            <p class="text-xs text-ink-700/50">The store refreshes it every hour. Turning it off, deactivating or deleting the collection removes the set from Meta.</p>
        </div>

        <div class="card p-6 space-y-4">
            <h2 class="font-semibold">SEO</h2>
            <div><label class="label">Meta title</label><input name="meta_title" value="{{ old('meta_title', $collection->meta_title) }}" class="input"></div>
            <div><label class="label">Meta description</label><textarea name="meta_description" rows="3" class="input">{{ old('meta_description', $collection->meta_description) }}</textarea></div>
        </div>

        <div class="card p-6">
            <button class="btn-primary w-full">{{ $collection->exists ? 'Save collection' : 'Create collection' }}</button>
            <a href="{{ route('admin.collections.index') }}" class="block text-center text-sm text-ink-700/60 mt-3 hover:underline">Cancel</a>
        </div>
    </div>
</form>

@if($collection->exists)
    {{-- Target of the Remove / Put back buttons above. --}}
    <form id="collection-product-action" method="POST" class="hidden">@csrf</form>
    <script>
        (function () {
            // Those buttons reload the page, so say so when edits above are unsaved.
            let dirty = false;
            const main = document.getElementById('collection-form');
            main?.addEventListener('input', (e) => { if (! e.target.closest('[data-no-dirty]')) dirty = true; });
            main?.addEventListener('change', (e) => { if (! e.target.closest('[data-no-dirty]')) dirty = true; });
            window.collectionProductAction = function (question) {
                if (dirty && ! confirm('You have unsaved changes above. They will be lost. Carry on?')) return false;
                return question ? confirm(question) : true;
            };
        })();
    </script>
@endif
@endsection
