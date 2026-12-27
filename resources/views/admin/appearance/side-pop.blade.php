@extends('layouts.admin')
@section('title', 'Side pop-up')
@section('heading', 'Side pop-up')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
@php $old = fn ($key) => old($key, $s[$key] ?? null); @endphp
<form action="{{ route('admin.appearance.side-pop.update') }}" method="POST" enctype="multipart/form-data"
      class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start pb-24"
      x-data="{ source: @js($old('source')), label: @js($old('label')), title: @js($old('title')), message: @js($old('message')), button: @js($old('button_text')), side: @js($old('side')) }">
    @csrf

    <div class="space-y-6 min-w-0">
        <div class="card p-6">
            <div class="flex items-center justify-between gap-4 mb-1">
                <h2 class="font-semibold">The pop-up on the edge of the shop</h2>
                <label class="flex items-center gap-2 text-sm shrink-0"><input type="checkbox" name="enabled" value="1" @checked($s['enabled'])> Show it</label>
            </div>
            <p class="text-xs text-ink-700/60 mb-4">A slim handle rests on the edge of every shop page. A tap opens the panel. It stays off the cart and checkout.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="label" for="sp-label">Words on the handle</label>
                    <input id="sp-label" name="label" x-model="label" maxlength="24" required class="input" placeholder="New arrivals">
                </div>
                <div>
                    <label class="label" for="sp-title">Heading inside</label>
                    <input id="sp-title" name="title" x-model="title" maxlength="40" class="input" placeholder="Just arrived">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="sp-message">Message (optional)</label>
                    <textarea id="sp-message" name="message" x-model="message" maxlength="220" rows="2" class="input" placeholder="Eid pieces are in. Order before Thursday."></textarea>
                </div>
                <div class="sm:col-span-2">
                    <x-media-field name="image" :value="theme_asset($s['image']) ?: ''" folder="branding" label="Picture at the top (optional)"
                                   help="A wide picture works best, about 800 × 450." />
                </div>
            </div>
        </div>

        <div class="card p-6 space-y-4">
            <h2 class="font-semibold">Which pieces</h2>
            <div class="flex flex-wrap gap-2 text-sm">
                @foreach($sources as $value => $name)
                    <label class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 cursor-pointer transition"
                           :class="source === '{{ $value }}' ? 'border-gold-500 bg-white ring-1 ring-gold-400' : 'border-ink-200 bg-white hover:border-gold-300'">
                        <input type="radio" name="source" value="{{ $value }}" x-model="source" class="sr-only">{{ $name }}
                    </label>
                @endforeach
            </div>

            <div x-show="source === 'collection'" x-cloak>
                <label class="label" for="sp-collection">Collection</label>
                <select id="sp-collection" name="collection_id" class="input">
                    <option value="">Choose a collection…</option>
                    @foreach($collections as $c)<option value="{{ $c->id }}" @selected((int) $old('collection_id') === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>

            <div x-show="source === 'products'" x-cloak x-data="relatedPicker(@js($products), @js($old('product_ids') ?? []), 'product_ids')" @click.outside="open = false">
                <div class="relative">
                    <input x-model="q" @focus="open = true" @input="open = true" placeholder="Search products, then tick up to 8…" class="input py-2" autocomplete="off">
                    <div x-show="open" x-cloak class="absolute z-30 mt-1 w-full rounded-lg border border-ink-100 bg-white shadow-lg max-h-64 overflow-y-auto">
                        <template x-for="item in results" :key="item.id">
                            <button type="button" @click="toggle(item.id)" class="flex items-center gap-2 w-full text-left px-3 py-2 text-sm hover:bg-gold-50">
                                <span class="w-4 h-4 rounded border grid place-items-center shrink-0 text-[10px] leading-none" :class="has(item.id) ? 'bg-gold-600 border-gold-600 text-white' : 'border-ink-300 bg-white'" x-text="has(item.id) ? '✓' : ''"></span>
                                <img :src="item.thumb" x-show="item.thumb" class="w-8 h-8 rounded object-cover bg-ink-100 shrink-0" alt="">
                                <span x-text="item.name"></span>
                            </button>
                        </template>
                        <p x-show="!results.length" class="px-3 py-3 text-xs text-ink-700/50">No products match.</p>
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <template x-for="item in chosen" :key="item.id">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white border border-ink-100 text-xs pl-1 pr-2 py-1">
                            <img :src="item.thumb" x-show="item.thumb" class="w-5 h-5 rounded-full object-cover shrink-0" alt="">
                            <span x-text="item.name"></span>
                            <button type="button" @click="remove(item.id)" class="text-ink-700/50 hover:text-red-600" :aria-label="'Take out ' + item.name">×</button>
                            <input type="hidden" :name="field + '[]'" :value="item.id" :disabled="source !== 'products'">
                        </span>
                    </template>
                    <template x-if="!chosen.length"><span class="text-xs text-ink-700/50">None picked yet. They show in the order you pick them.</span></template>
                </div>
            </div>

            <div x-show="source !== 'none'">
                <label class="label" for="sp-limit">How many pieces</label>
                <input id="sp-limit" type="number" name="limit" min="1" max="8" value="{{ $old('limit') }}" class="input !w-24">
                <p class="text-xs text-ink-700/50 mt-1">Sold-out pieces are skipped. With nothing to show, the pop-up hides itself.</p>
            </div>
        </div>

        <div class="card p-6 space-y-4">
            <h2 class="font-semibold">Button and behaviour</h2>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="label" for="sp-btn">Button words</label>
                    <input id="sp-btn" name="button_text" x-model="button" maxlength="40" class="input" placeholder="Empty = no button">
                </div>
                <div>
                    <label class="label" for="sp-link">Button link</label>
                    <input id="sp-link" name="button_link" value="{{ $old('button_link') }}" list="sp-links" class="input" placeholder="/shop?sort=new">
                    <datalist id="sp-links">
                        <option value="/shop?sort=new"><option value="/best-sellers"><option value="/shop?on_sale=1">
                        @foreach($collections as $c)<option value="/collection/{{ $c->slug }}">@endforeach
                    </datalist>
                </div>
                <div>
                    <label class="label" for="sp-side">Side of the screen</label>
                    <select id="sp-side" name="side" x-model="side" class="input"><option value="left">Left</option><option value="right">Right</option></select>
                </div>
                <div>
                    <label class="label" for="sp-auto">Open by itself after (seconds)</label>
                    <input id="sp-auto" type="number" name="auto_open" min="0" max="120" value="{{ $old('auto_open') }}" class="input !w-24">
                    <p class="text-xs text-ink-700/50 mt-1">0 = never. Otherwise once per visit, never while someone is typing or has something open.</p>
                </div>
            </div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="peek" value="1" class="mt-0.5" @checked($s['peek'])> Let the handle slide out now and then to show its words</label>
        </div>

        <button class="btn-primary">Save</button>
    </div>

    {{-- What it will look like --}}
    <div class="card p-5 lg:sticky lg:top-24">
        <p class="text-xs font-semibold text-ink-700/60 mb-3">Preview</p>
        <div class="rounded-[22px] border border-ink-100 bg-white p-4 shadow-lg">
            <p class="text-lg font-bold" x-text="title || label"></p>
            <p class="mt-1 text-sm text-ink-700/70" x-show="message" x-text="message"></p>
            <div class="mt-3 space-y-2" x-show="source === @js($s['source']) && source !== 'none'">
                @foreach($preview as $p)
                    <div class="flex items-center gap-3 rounded-xl border border-ink-100 p-2">
                        <img src="{{ image_variant($p->thumbnail) ?: $p->thumbnail }}" alt="" class="w-12 h-12 rounded-lg object-cover bg-ink-50">
                        <span class="min-w-0"><span class="block text-xs font-medium truncate">{{ $p->name }}</span><span class="block text-xs text-ink-700/70">{{ money(offer_pricing()->priceFor($p)) }}</span></span>
                    </div>
                @endforeach
                @if($preview->isEmpty())<p class="text-xs text-ink-700/60">No pieces to show with this choice.</p>@endif
            </div>
            <p class="mt-3 text-xs text-ink-700/60" x-show="source !== @js($s['source']) && source !== 'none'">Save to see these pieces.</p>
            <span class="mt-3 grid place-items-center rounded-xl text-sm font-semibold h-11" style="{{ \App\Support\Storefront\ButtonGradient::css() }} background:linear-gradient(110deg, var(--sun-from) 12%, var(--sun-to) 100%); color:var(--sun-ink); box-shadow:inset 0 0 0 1px var(--sun-from)" x-show="button" x-text="button"></span>
        </div>
    </div>
</form>
@endsection
