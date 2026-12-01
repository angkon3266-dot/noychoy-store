{{--
    A collection's or category's own filter sidebar (App\Services\CollectionFilters).
    Expects: $filterFacets (settings rows), $filtersEnabled (bool), $ownerWord ('collection' | 'category'),
    $pageUrl (the storefront page, or null before the first save).
--}}
<div class="card p-6" id="shopper-filters"
     x-data="shopperFilters({ enabled: @js($filtersEnabled), facets: @js($filterFacets) })">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h2 class="font-semibold">Shopper filters</h2>
            <p class="text-xs text-ink-700/60 mt-1">
                The filter sidebar on this {{ $ownerWord }}'s page. Switch each filter on or off, move it up or down, and rename it.
                The choices inside come from the products themselves, so they keep up as you add pieces.
            </p>
        </div>
        @if($pageUrl)
            <a href="{{ $pageUrl }}" target="_blank" rel="noopener" class="text-xs text-gold-700 underline whitespace-nowrap">See the page</a>
        @endif
    </div>

    <input type="hidden" name="filters_json" :value="json()">

    @if(empty($filterFacets) && ! $pageUrl)
        <p class="mt-4 text-sm text-ink-700/70 rounded-md bg-ink-50 px-4 py-3">Save the {{ $ownerWord }} first. Its filters are built from the pieces in it.</p>
    @elseif(empty($filterFacets))
        <p class="mt-4 text-sm text-ink-700/70 rounded-md bg-ink-50 px-4 py-3">No published pieces here yet, so there is nothing to filter by.</p>
    @else
        <label class="mt-4 flex items-start gap-2 text-sm">
            <input type="checkbox" x-model="enabled" class="mt-0.5">
            <span>Give this {{ $ownerWord }} its own filters</span>
        </label>
        <p x-show="!enabled" class="text-xs text-ink-700/50 mt-1 ml-6">
            Off: the page uses the store-wide filters from
            <a href="{{ route('admin.appearance') }}#find={{ rawurlencode('Storefront filters') }}" class="text-gold-700 underline">Appearance → Storefront filters</a>.
        </p>

        <div x-show="enabled" x-cloak class="mt-4">
            <p class="text-xs text-ink-700/60 mb-2"><strong x-text="onCount()"></strong> showing, top to bottom in this order. A filter with only one choice that every piece shares hides itself.</p>
            <div class="space-y-2">
                <template x-for="(f, i) in facets" :key="f.key">
                    <div class="rounded-md border p-3" :class="f.on && f.available ? 'border-gold-200 bg-gold-50/40' : 'border-ink-100'">
                        <div class="flex items-center gap-2">
                            <div class="flex flex-col leading-none">
                                <button type="button" @click="move(i, -1)" :disabled="i === 0" class="px-1 text-ink-700/60 hover:text-ink-900 disabled:opacity-25" :aria-label="`Move ${f.label} up`">&#9650;</button>
                                <button type="button" @click="move(i, 1)" :disabled="i === facets.length - 1" class="px-1 text-ink-700/60 hover:text-ink-900 disabled:opacity-25" :aria-label="`Move ${f.label} down`">&#9660;</button>
                            </div>
                            <input type="checkbox" x-model="f.on" :disabled="!f.available" :aria-label="`Show ${f.label}`">
                            <input type="text" x-model="f.label" maxlength="60" class="input py-1.5 flex-1 min-w-0" :aria-label="`Name shown to shoppers for ${f.source}`">
                        </div>
                        <p class="text-xs text-ink-700/55 mt-1.5 ml-11">
                            <span x-text="f.source"></span><span x-show="f.summary"> · </span><span x-text="f.summary"></span>
                        </p>

                        <div x-show="f.key === 'collections' && f.on" class="ml-11 mt-2">
                            <p class="text-xs text-ink-700/60 mb-1">Collections offered (shown in this order):</p>
                            <div class="flex flex-wrap gap-x-4 gap-y-1">
                                <template x-for="c in (f.collection_choices || [])" :key="c.id">
                                    <label class="text-xs flex items-center gap-1.5">
                                        <input type="checkbox" :checked="f.collections.includes(c.id)" @change="toggle(f, 'collections', c.id)">
                                        <span x-text="`${c.name} (${c.count})`"></span>
                                    </label>
                                </template>
                            </div>
                        </div>

                        <div x-show="f.key === 'category' && f.on" class="ml-11 mt-2">
                            <p class="text-xs text-ink-700/60 mb-1">Categories offered (a parent includes its sub-categories):</p>
                            <div class="flex flex-wrap gap-x-4 gap-y-1">
                                <template x-for="c in (f.category_choices || [])" :key="c.id">
                                    <label class="text-xs flex items-center gap-1.5">
                                        <input type="checkbox" :checked="f.categories.includes(c.id)" @change="toggle(f, 'categories', c.id)">
                                        <span x-text="`${c.name} (${c.count})`"></span>
                                    </label>
                                </template>
                            </div>
                        </div>

                        <div x-show="f.key === 'price' && f.on" class="ml-11 mt-2">
                            <label class="text-xs text-ink-700/60 block mb-1">Price bands in taka, one per line: <code>0-999</code>, <code>1000-1499</code>, <code>3000+</code></label>
                            <textarea x-model="f.rangesText" rows="4" class="input py-1.5 text-sm font-mono w-48"></textarea>
                            <p class="text-xs text-ink-700/50 mt-1">Judged by the listed price, after any live offer. A band no piece falls in hides itself.</p>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    @endif
</div>
