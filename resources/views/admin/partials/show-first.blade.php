{{--
    "Show these first" (App\Models\Concerns\HasShowFirst): the pieces a shopper
    sees first on this collection's or category's page, in the owner's order.
    Expects: $showFirst (ShowFirstPicker::props, or null before the first save),
    $ownerWord ('collection' | 'category'), $pageUrl (storefront page or null).
    Posts its whole list as first_products_json, inside the page's main form.
--}}
<div class="card p-6" id="show-first">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h2 class="font-semibold">Show these first</h2>
            <p class="text-xs text-ink-700/60 mt-1">
                Pick the pieces a shopper sees first when they open this {{ $ownerWord }}, and drag them into order.
                Everything else follows in the page's normal order.
                If a shopper picks a sort of their own (price, newest…) they get exactly that; “Featured” in the sort menu brings your order back.
            </p>
        </div>
        @if($pageUrl)
            <a href="{{ $pageUrl }}" target="_blank" rel="noopener" class="text-xs text-gold-700 underline whitespace-nowrap">See the page</a>
        @endif
    </div>

    @if(! $showFirst)
        <p class="mt-4 text-sm text-ink-700/70 rounded-md bg-ink-50 px-4 py-3">Save the {{ $ownerWord }} first, then pick from the pieces in it.</p>
    @else
        <div x-data="showFirstPicker(@js($showFirst))" class="mt-4">
            <input type="hidden" name="first_products_json" :value="json()">

            <div class="relative" @click.outside="q = ''">
                <input type="search" x-model="q" data-no-dirty
                       @keydown.enter.prevent="matches()[0] && add(matches()[0])"
                       @keydown.escape="q = ''"
                       :disabled="chosen.length >= max"
                       :placeholder="chosen.length >= max ? `That's the most (${max}). Remove one to add another.` : 'Search this {{ $ownerWord }}’s pieces by name or SKU…'"
                       class="input text-sm" aria-label="Find a product to show first">
                <ul x-show="q.trim() !== ''" x-cloak
                    class="absolute z-20 left-0 right-0 mt-1 bg-white border border-ink-100 rounded-md shadow-lg max-h-72 overflow-y-auto">
                    <template x-for="p in matches()" :key="p.id">
                        <li>
                            <button type="button" @click="add(p)" class="w-full flex items-center gap-3 px-3 py-2 text-left hover:bg-gold-50">
                                <img x-show="p.thumb" :src="p.thumb" alt="" class="w-8 h-8 rounded object-cover bg-mist-100 shrink-0">
                                <span x-show="!p.thumb" class="w-8 h-8 rounded bg-ink-100 shrink-0"></span>
                                <span class="text-sm flex-1 truncate" x-text="p.name"></span>
                                <span class="text-xs text-ink-700/40" x-text="p.sku"></span>
                                <span class="text-xs font-medium text-gold-700">Add</span>
                            </button>
                        </li>
                    </template>
                    <li x-show="matches().length === 0" class="px-3 py-2 text-sm text-ink-700/60">No piece on this {{ $ownerWord }}'s page matches, or it is already on the list.</li>
                </ul>
            </div>

            <p x-show="chosen.length === 0" class="mt-3 text-sm text-ink-700/60 rounded-md bg-ink-50 px-4 py-3">
                Nothing picked: the page opens in its normal order.
            </p>

            <ol x-show="chosen.length > 0" class="mt-3 divide-y divide-ink-100 border border-ink-100 rounded-md">
                <template x-for="(p, i) in chosen" :key="p.id">
                    <li class="flex items-center gap-3 px-3 py-2 bg-white"
                        draggable="true"
                        @dragstart="dragStart(i, $event)" @dragend="dragging = null; over = null"
                        @dragover.prevent="over = i" @drop.prevent="drop(i)"
                        :class="{ 'opacity-40': dragging === i, 'ring-2 ring-gold-400 ring-inset': over === i && dragging !== null && dragging !== i }">
                        <span class="cursor-grab text-ink-700/40 select-none" title="Drag to reorder" aria-hidden="true">⋮⋮</span>
                        <span class="w-6 text-xs font-semibold text-ink-700/60 text-right" x-text="i + 1"></span>
                        <img x-show="p.thumb" :src="p.thumb" alt="" class="w-10 h-10 rounded object-cover bg-mist-100 shrink-0" :class="p.missing && 'opacity-50'">
                        <span x-show="!p.thumb" class="w-10 h-10 rounded bg-ink-100 shrink-0"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium truncate" :class="p.missing && 'text-ink-700/50'" x-text="p.name"></p>
                            <p class="text-xs text-ink-700/50">
                                <span x-text="p.sku"></span>
                                <span x-show="p.missing" class="text-amber-700">Not on the page right now (draft, removed, or no longer matching), so it is skipped.</span>
                            </p>
                        </div>
                        <button type="button" @click="move(i, -1)" :disabled="i === 0" class="px-1.5 text-ink-700/60 hover:text-ink-900 disabled:opacity-25" title="Move up" aria-label="Move up">▲</button>
                        <button type="button" @click="move(i, 1)" :disabled="i === chosen.length - 1" class="px-1.5 text-ink-700/60 hover:text-ink-900 disabled:opacity-25" title="Move down" aria-label="Move down">▼</button>
                        <button type="button" @click="remove(i)" class="text-xs font-medium text-red-600 border border-red-200 rounded-md px-2.5 py-1 hover:bg-red-50 shrink-0">Remove</button>
                    </li>
                </template>
            </ol>

            <p class="text-xs text-ink-700/50 mt-2">
                <span x-text="chosen.length"></span> of <span x-text="max"></span> picked. Save the {{ $ownerWord }} to put them live.
            </p>
        </div>
    @endif
</div>
