@extends('layouts.admin')
@section('title', 'Menu')
@section('heading', 'Navigation menu')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
@if(session('success'))<div class="mb-4 rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-2.5 text-sm">{{ session('success') }}</div>@endif

<form action="{{ route('admin.menu.update') }}" method="POST" x-data="menuBuilder({{ Js::from($items) }}, {{ Js::from($collections) }})">
    @csrf
    <input type="hidden" name="menu_json" :value="json">

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- Menu items --}}
        <div class="lg:col-span-2 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Menu items</h2>
                <button type="button" @click="add()" class="btn-outline py-1.5">+ Add item</button>
            </div>

            <template x-for="(item, i) in items" :key="i">
                <div class="card overflow-hidden">
                    {{-- Row header --}}
                    <div class="flex items-center gap-2 px-4 py-3 bg-ink-50">
                        @include('admin.partials.move-arrows', ['list' => 'items', 'index' => 'i'])
                        <button type="button" @click="toggle(i)" class="flex-1 text-left font-medium flex items-center gap-2">
                            <span x-text="item.label || '(no label)'"></span>
                            <span class="badge bg-ink-100 text-ink-600 text-[10px] capitalize" x-text="item.type"></span>
                            <span x-show="item.badge" class="badge bg-gold-100 text-gold-700 text-[10px]" x-text="item.badge"></span>
                        </button>
                        <button type="button" @click="toggle(i)" class="text-xs text-gold-700 hover:underline" x-text="open===i ? 'Close' : 'Edit'"></button>
                        <button type="button" @click="remove(i)" class="text-red-600 text-lg leading-none">×</button>
                    </div>

                    {{-- Editor --}}
                    <div x-show="open===i" x-cloak class="p-4 space-y-4">
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div><label class="label">Label *</label><input x-model="item.label" class="input"></div>
                            <div>
                                <label class="label">Links to</label>
                                <div class="flex gap-2">
                                    <select x-model="item.target" @change="applyTarget(item)" class="input w-36 shrink-0">
                                        <option value="custom">A URL</option>
                                        <option value="collection">A collection</option>
                                    </select>
                                    <input x-show="item.target!=='collection'" x-model="item.url" class="input flex-1 min-w-0" placeholder="/shop or https://…">
                                    <select x-show="item.target==='collection'" x-model="item.collection_id" @change="applyTarget(item)" class="input flex-1 min-w-0">
                                        <option value="">Choose a collection…</option>
                                        <template x-for="c in collections" :key="c.id">
                                            <option :value="c.id" x-text="c.name" :selected="String(c.id) === String(item.collection_id)"></option>
                                        </template>
                                    </select>
                                </div>
                                <p x-show="item.target==='collection' && collections.length===0" class="text-xs text-red-600 mt-1">
                                    No active collections yet. Make one under
                                    <a href="{{ route('admin.collections.index') }}" class="underline">Collections</a> first.
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="label">Menu type</label>
                            <div class="flex gap-2">
                                <template x-for="t in ['link','dropdown','mega']" :key="t">
                                    <button type="button" @click="item.type=t"
                                        class="px-3 py-1.5 rounded-md border text-sm capitalize"
                                        :class="item.type===t ? 'border-gold-500 bg-gold-50 text-gold-800' : 'border-ink-100'"
                                        x-text="t==='mega' ? 'Mega menu' : t"></button>
                                </template>
                            </div>
                        </div>

                        <div>
                            <label class="label">Icon in the phone menu</label>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="item.icon = null" class="h-10 px-3 rounded-md border text-sm" :class="!item.icon ? 'border-gold-500 bg-gold-50 text-gold-800' : 'border-ink-100'">Automatic</button>
                                @foreach($icons as $name => $svg)
                                    <button type="button" @click="item.icon = '{{ $name }}'" class="grid h-10 w-10 place-items-center rounded-md border" :class="item.icon === '{{ $name }}' ? 'border-gold-500 bg-gold-50 text-gold-800' : 'border-ink-100 text-ink-700'" title="{{ ucfirst($name) }}" aria-label="{{ ucfirst($name) }}">{!! $svg !!}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="grid sm:grid-cols-2 gap-3">
                            <div><label class="label">Badge (optional)</label><input x-model="item.badge" class="input" placeholder="New / Sale"></div>
                            <div class="flex items-end gap-4">
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="item.new_tab"> New tab</label>
                                <label class="flex items-center gap-2 text-sm" x-show="item.type!=='link'"><input type="checkbox" x-model="item.view_all_mobile"> “View All” on mobile</label>
                            </div>
                        </div>

                        {{-- Dropdown children --}}
                        <div x-show="item.type==='dropdown'" class="space-y-2">
                            <label class="label">Dropdown links</label>
                            <template x-for="(c, j) in item.children" :key="j">
                                <div class="flex flex-wrap sm:flex-nowrap gap-2 items-center">
                                    <input x-model="c.label" class="input py-1.5 order-1 flex-1 basis-[52%] min-w-0 sm:order-none sm:basis-auto" placeholder="Label">
                                    <select x-model="c.target" @change="applyTarget(c)" class="input py-1.5 w-28 shrink-0 order-3 sm:order-none">
                                        <option value="custom">URL</option>
                                        <option value="collection">Collection</option>
                                    </select>
                                    <input x-show="c.target!=='collection'" x-model="c.url" class="input py-1.5 flex-1 min-w-0 order-3 sm:order-none" placeholder="URL">
                                    <select x-show="c.target==='collection'" x-model="c.collection_id" @change="applyTarget(c)" class="input py-1.5 flex-1 min-w-0 order-3 sm:order-none">
                                        <option value="">Choose…</option>
                                        <template x-for="c2 in collections" :key="c2.id">
                                            <option :value="c2.id" x-text="c2.name" :selected="String(c2.id) === String(c.collection_id)"></option>
                                        </template>
                                    </select>
                                    <label class="text-xs flex items-center gap-1 order-3 sm:order-none"><input type="checkbox" x-model="c.new_tab"> ↗</label>
                                    @include('admin.partials.move-arrows', ['class' => 'order-2 sm:order-none', 'list' => 'item.children', 'index' => 'j'])
                                    <button type="button" @click="removeChild(item,j)" class="order-2 px-1 text-lg leading-none text-red-600 sm:order-none" aria-label="Remove">×</button>
                                </div>
                            </template>
                            <button type="button" @click="addChild(item)" class="text-sm text-gold-700 hover:underline">+ Add link</button>
                        </div>

                        {{-- Mega columns --}}
                        <div x-show="item.type==='mega'" class="space-y-3">
                            <div class="flex items-center justify-between">
                                <label class="label mb-0">Columns</label>
                                <button type="button" @click="addColumn(item)" class="text-sm text-gold-700 hover:underline">+ Add column</button>
                            </div>
                            <template x-for="(col, k) in item.columns" :key="k">
                                <div class="rounded-lg border border-ink-100 p-3 space-y-2">
                                    <div class="flex gap-2 items-center">
                                        <input x-model="col.heading" class="input py-1.5 font-medium" placeholder="Column heading (e.g. Rings)">
                                        @include('admin.partials.move-arrows', ['list' => 'item.columns', 'index' => 'k'])
                                        <button type="button" @click="removeColumn(item,k)" class="text-red-600">×</button>
                                    </div>
                                    <template x-for="(l, m) in col.links" :key="m">
                                        <div class="flex flex-wrap sm:flex-nowrap gap-2 items-center pl-3">
                                            <input x-model="l.label" class="input py-1.5 order-1 flex-1 basis-[52%] min-w-0 sm:order-none sm:basis-auto" placeholder="Link label">
                                            <select x-model="l.target" @change="applyTarget(l)" class="input py-1.5 w-28 shrink-0 order-3 sm:order-none">
                                        <option value="custom">URL</option>
                                        <option value="collection">Collection</option>
                                    </select>
                                    <input x-show="l.target!=='collection'" x-model="l.url" class="input py-1.5 flex-1 min-w-0 order-3 sm:order-none" placeholder="URL">
                                    <select x-show="l.target==='collection'" x-model="l.collection_id" @change="applyTarget(l)" class="input py-1.5 flex-1 min-w-0 order-3 sm:order-none">
                                        <option value="">Choose…</option>
                                        <template x-for="c2 in collections" :key="c2.id">
                                            <option :value="c2.id" x-text="c2.name" :selected="String(c2.id) === String(l.collection_id)"></option>
                                        </template>
                                    </select>
                                            @include('admin.partials.move-arrows', ['class' => 'order-2 sm:order-none', 'list' => 'col.links', 'index' => 'm'])
                                            <button type="button" @click="removeLink(col,m)" class="order-2 px-1 text-lg leading-none text-red-600 sm:order-none" aria-label="Remove">×</button>
                                        </div>
                                    </template>
                                    <button type="button" @click="addLink(col)" class="text-xs text-gold-700 hover:underline pl-3">+ Add link</button>
                                </div>
                            </template>
                            <template x-if="!item.columns.length"><p class="text-sm text-ink-700/50">No columns yet — add one.</p></template>
                        </div>
                    </div>
                </div>
            </template>

            <template x-if="!items.length"><div class="card p-8 text-center text-ink-700/50">No menu items. Click “Add item”.</div></template>
        </div>

        {{-- Behaviour + save --}}
        <div class="space-y-6">
            <div class="card p-6 space-y-4">
                <h2 class="font-semibold">Behaviour</h2>
                <div>
                    <label class="label">Desktop dropdowns open on</label>
                    <select name="menu_desktop_trigger" class="input">
                        <option value="hover" @selected(($theme['menu_desktop_trigger'] ?? 'hover')==='hover')>Hover</option>
                        <option value="click" @selected(($theme['menu_desktop_trigger'] ?? 'hover')==='click')>Click</option>
                    </select>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="menu_show_search" value="1" @checked($theme['menu_show_search'] ?? true)> Show search box in header</label>
                <div><label class="label">CTA button label</label><input name="menu_cta_label" value="{{ $theme['menu_cta_label'] ?? '' }}" class="input" placeholder="Shop gifts"></div>
                <div><label class="label">CTA button link</label><input name="menu_cta_link" value="{{ $theme['menu_cta_link'] ?? '' }}" class="input" placeholder="/shop"></div>
                <p class="text-xs text-ink-700/50">This is the only filled button in your header — the most prominent thing on the site. Spend it on something you sell. Order tracking is already in the mobile menu and the footer, which is where people look for it. Leave blank to fall back to “Shop gifts”.</p>
            </div>
            <div class="card p-6 space-y-3">
                <h2 class="font-semibold">Floating buttons</h2>
                <p class="text-xs text-ink-700/60">A floating button follows shoppers down the page, in the bottom right corner. Tablets and computers only: on phones all three are always in the bar at the bottom.</p>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="float_bag" value="1" @checked($theme['float_bag'] ?? true)> Bag</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="float_loved" value="1" @checked($theme['float_loved'] ?? true)> Loved items</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="float_menu" value="1" @checked($theme['float_menu'] ?? true)> Menu button (tablets)</label>
            </div>
            <div class="card p-6">
                <button class="btn-primary w-full">Save menu</button>
                <p class="text-xs text-ink-700/50 mt-2">Tip: use <strong>Mega menu</strong> for big categories (Womens) with columns of links; <strong>Dropdown</strong> for a simple list; <strong>Link</strong> for a single page. On mobile, dropdown/mega items expand as an accordion.</p>
            </div>
        </div>
    </div>
</form>
@endsection
