@extends('layouts.admin')
@section('title', 'Appearance')
@section('heading', 'Appearance & Theme')

@section('content')
<form action="{{ route('admin.appearance.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6 pb-24" :class="tab === 'homepage' ? 'max-w-none' : 'max-w-4xl'"
      x-data="{ tab: ({ sections: 'homepage' })[localStorage.getItem('appearanceTab')] || localStorage.getItem('appearanceTab') || 'branding' }"
      x-init="$watch('tab', v => localStorage.setItem('appearanceTab', v))">
    @csrf

    @if($errors->any())
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold mb-1">Couldn't save — please fix:</p>
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif
    @if(session('success'))
        <div class="rounded-lg border border-green-300 bg-green-50 p-4 text-sm text-green-700">{{ session('success') }}</div>
    @endif

    {{-- ── Appearance tabs ──────────────────────────────────────────────── --}}
    {{-- Sticks just below the admin header rather than over it: at top-2 it
         slid across the header and covered the notification bell, its panel
         and the sidebar fold button. --}}
    <div class="flex flex-wrap gap-1 bg-ink-50 rounded-lg p-1 sticky top-[4.5rem] z-20 text-sm">
        @foreach(['branding'=>'Branding','homepage'=>'Homepage','filters'=>'Filters','cards'=>'Cards & print'] as $t => $lbl)
            <button type="button" @click="tab='{{ $t }}'"
                    :class="tab==='{{ $t }}' ? 'bg-white shadow-sm text-gold-800 font-medium' : 'text-ink-700/60 hover:text-ink-700'"
                    class="px-4 py-2 rounded-md">{{ $lbl }}</button>
        @endforeach
    </div>

    <!-- Branding -->
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-4">Branding</h2>
        <div class="grid sm:grid-cols-2 gap-6">
            <div>
                <x-media-field name="logo" :value="theme_asset($theme['logo']) ?: ''" folder="branding"
                    label="Logo"
                    help="Desktop logo. PNG with transparent background recommended. Leave empty to use the text logo." />

                <div class="mt-3">
                    <x-media-field name="logo_mobile" :value="theme_asset($theme['logo_mobile'] ?? null) ?: ''" folder="branding"
                        label="Mobile logo"
                        help="Optional. When set, this is used instead of the desktop logo on phones." />
                </div>

                <div class="grid grid-cols-3 gap-3 mt-3">
                    <div><label class="label text-xs">Logo height — desktop (px)</label><input type="number" name="logo_height_desktop" value="{{ $theme['logo_height_desktop'] ?? 40 }}" min="16" max="120" class="input text-sm"></div>
                    <div><label class="label text-xs">Logo height — mobile (px)</label><input type="number" name="logo_height_mobile" value="{{ $theme['logo_height_mobile'] ?? 32 }}" min="16" max="100" class="input text-sm"></div>
                    <div>
                        <label class="label text-xs">Logo placement</label>
                        <select name="logo_align" class="input text-sm">
                            @foreach(['left'=>'Left','center'=>'Middle','right'=>'Right'] as $v=>$lbl)
                                <option value="{{ $v }}" @selected(($theme['logo_align'] ?? 'left')===$v)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-4">
                    <x-media-field name="header_center_image" :value="theme_asset($theme['header_center_image'] ?? null) ?: ''" folder="branding"
                        label="Mobile center image (optional)" />
                </div>
                <div class="grid grid-cols-2 gap-3 mt-2">
                    <div><label class="label text-xs">Center image link</label><input name="header_center_link" value="{{ $theme['header_center_link'] ?? '' }}" class="input text-sm" placeholder="(optional)"></div>
                    <div><label class="label text-xs">Center image height (px)</label><input type="number" name="header_center_height" value="{{ $theme['header_center_height'] ?? 32 }}" min="16" max="100" class="input text-sm"></div>
                </div>
                <p class="text-xs text-ink-700/50 mt-1">Shows centered in the mobile header (e.g. a badge or campaign mark).</p>

                <div class="mt-4">
                    <x-media-field name="menu_icon" :value="theme_asset($theme['menu_icon'] ?? null) ?: ''" folder="branding"
                        label="Mobile menu icon" />
                </div>
                <div class="grid grid-cols-2 gap-3 mt-2">
                    <div><label class="label text-xs">Rotation when menu opens (°)</label><input type="number" name="menu_icon_rotation" value="{{ $theme['menu_icon_rotation'] ?? 45 }}" min="0" max="360" class="input text-sm"></div>
                    <div><label class="label text-xs">Icon size (px)</label><input type="number" name="menu_icon_height" value="{{ $theme['menu_icon_height'] ?? 28 }}" min="16" max="80" class="input text-sm"></div>
                </div>
                <p class="text-xs text-ink-700/50 mt-1">Used as the mobile menu toggle (e.g. your "M" mark). Tapping opens the menu and rotates the icon by this angle over 300ms; tapping again closes &amp; rotates back. Mobile only.</p>
            </div>
            <div>
                <x-media-field name="favicon" :value="theme_asset($theme['favicon']) ?: ''" folder="branding"
                    label="Favicon" />
            </div>
            @php
                $colorRoles = [
                    'primary' => ['Primary', 'Buttons, links, prices'],
                    'accent' => ['Accent', 'Secondary highlights & progress bars'],
                    'background' => ['Background', 'Page background & light surfaces'],
                    'text' => ['Text / Ink', 'Headings & body text'],
                ];
            @endphp
            @foreach($colorRoles as $key => [$label, $hint])
                <div x-data="{ c: '{{ $theme[$key] ?? '#000000' }}' }">
                    <label class="label">{{ $label }} colour</label>
                    <div class="flex items-center gap-2">
                        <input type="color" name="{{ $key }}" x-model="c" class="h-10 w-14 rounded border border-ink-100">
                        <input type="text" x-model="c" class="input py-1.5 w-28 font-mono text-xs uppercase">
                    </div>
                    <p class="text-xs text-ink-700/50 mt-1">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        {{-- One-click 4-colour preset palettes --}}
        <div class="mt-6">
            <label class="label">Quick palettes</label>
            <p class="text-xs text-ink-700/50 mb-3">Click one to set all four colours, then Save. Fine-tune above afterwards.</p>
            <div class="flex flex-wrap gap-3">
                @foreach(config('theme.palettes', []) as $key => $pal)
                    <button type="button"
                        onclick="['primary','accent','background','text'].forEach(k=>{const v={primary:'{{ $pal['primary'] }}',accent:'{{ $pal['accent'] }}',background:'{{ $pal['background'] }}',text:'{{ $pal['text'] }}'}[k];document.querySelectorAll('[name='+k+']').forEach(e=>{e.value=v;e.dispatchEvent(new Event('input'))})});"
                        class="group flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 hover:border-gold-400 hover:shadow-sm transition">
                        <span class="flex -space-x-1">
                            <span class="h-6 w-6 rounded-full border-2 border-white shadow" style="background: {{ $pal['primary'] }}"></span>
                            <span class="h-6 w-6 rounded-full border-2 border-white shadow" style="background: {{ $pal['accent'] }}"></span>
                            <span class="h-6 w-6 rounded-full border-2 border-white shadow" style="background: {{ $pal['background'] }}"></span>
                            <span class="h-6 w-6 rounded-full border-2 border-white shadow" style="background: {{ $pal['text'] }}"></span>
                        </span>
                        <span class="text-sm">{{ $pal['label'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Button colours (owner, 27 Dec 2026). ButtonGradient::ink() works out the
         words' colour; the sample below does the same sum. --}}
    @php $sun = ['from' => \App\Support\Storefront\ButtonGradient::FROM, 'to' => \App\Support\Storefront\ButtonGradient::TO]; @endphp
    <div class="card p-6" id="button-colours" x-show="tab==='branding'"
         x-data="{
            style: @js(($theme['button_style'] ?? 'gradient') === 'solid' ? 'solid' : 'gradient'),
            from: @js($theme['button_from'] ?? $sun['from']), to: @js($theme['button_to'] ?? $sun['to']),
            own: @js(filled($theme['button_ink'] ?? null)), word: @js($theme['button_ink'] ?? '#17283d'),
            lum(h) { return [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16) / 255).map(c => c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4).reduce((t, c, i) => t + c * [.2126, .7152, .0722][i], 0) },
            contrast(a, b) { const [x, y] = [this.lum(a), this.lum(b)]; return (Math.max(x, y) + .05) / (Math.min(x, y) + .05) },
            get end() { return this.style === 'solid' ? this.from : this.to },
            worst(ink) { return Math.min(this.contrast(ink, this.from), this.contrast(ink, this.end)) },
            get ink() { return this.own ? this.word : (this.worst('#17283d') >= this.worst('#ffffff') ? '#17283d' : '#ffffff') },
            get look() { return `background:linear-gradient(110deg, ${this.from} 12%, ${this.end} 100%);color:${this.ink};box-shadow:inset 0 0 0 1px ${this.from}` },
            code(e, key) { const v = e.target.value.trim(); if (/^#[0-9a-f]{6}$/i.test(v)) this[key] = v; else e.target.value = this[key] },
         }">
        <h2 class="font-semibold mb-1">Button colours</h2>
        <p class="text-xs text-ink-700/60 mb-4">For Buy now, the floating bag, the search button and the discount badges.</p>
        <div class="flex flex-wrap gap-2 text-sm mb-5">
            @foreach(['gradient' => 'Gradient', 'solid' => 'One solid colour'] as $value => $label)
                <label class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 cursor-pointer" :class="style === '{{ $value }}' ? 'border-gold-500 ring-1 ring-gold-400' : 'border-ink-200'">
                    <input type="radio" name="button_style" value="{{ $value }}" x-model="style">{{ $label }}
                </label>
            @endforeach
        </div>
        <div class="grid sm:grid-cols-3 gap-6">
            <div>
                <label class="label" for="button-from" x-text="style === 'solid' ? 'Button colour' : 'First colour'">First colour</label>
                <div class="flex items-center gap-2">
                    <input id="button-from" type="color" name="button_from" x-model="from" class="h-10 w-14 rounded border border-ink-100">
                    <input type="text" :value="from" @change="code($event, 'from')" aria-label="First colour, as a code" class="input py-1.5 w-28 font-mono text-xs uppercase">
                </div>
            </div>
            <div x-show="style === 'gradient'">
                <label class="label" for="button-to">Fades into</label>
                <div class="flex items-center gap-2">
                    <input id="button-to" type="color" name="button_to" x-model="to" class="h-10 w-14 rounded border border-ink-100">
                    <input type="text" :value="to" @change="code($event, 'to')" aria-label="Fades into, as a code" class="input py-1.5 w-28 font-mono text-xs uppercase">
                </div>
            </div>
            <div>
                <label class="label" for="button-word">Colour of the words</label>
                <select id="button-word" class="input py-1.5" :value="own ? 'own' : 'auto'" @change="word = ink; own = $event.target.value === 'own'">
                    <option value="auto">Automatic (navy or white)</option>
                    <option value="own">My own colour</option>
                </select>
                <div class="flex items-center gap-2 mt-2" x-show="own" x-cloak>
                    <input type="color" x-model="word" aria-label="Colour of the words" class="h-10 w-14 rounded border border-ink-100">
                    <input type="text" :value="word" @change="code($event, 'word')" aria-label="Colour of the words, as a code" class="input py-1.5 w-28 font-mono text-xs uppercase">
                </div>
                <input type="hidden" name="button_ink" :value="own ? word : ''">
            </div>
        </div>
        <div class="mt-5 flex flex-wrap items-center gap-3">
            <span class="grid h-11 w-40 place-items-center rounded-xl text-sm font-semibold" :style="look">Buy now</span>
            <span class="rounded-full px-2.5 py-1 text-xs font-bold" :style="look">−7%</span>
            <button type="button" class="text-xs text-gold-700 underline" @click="style = 'gradient'; from = @js($sun['from']); to = @js($sun['to']); own = false">Back to orange and off-white</button>
        </div>
        <p class="text-xs text-red-700 mt-3" x-show="worst(ink) < 4.5" x-cloak>The words are hard to read on these colours. Try a darker or lighter colour for the words.</p>
    </div>

    {{-- The two photos of a product card (SecondPhoto.jsx) --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Changing product photos</h2>
        <p class="text-xs text-ink-700/60 mb-4">Product cards on the screen change between their first and second photo by themselves. The second photo is the second one in the product's photo list.</p>
        <label class="label" for="card-photo-seconds">How long each photo stays</label>
        <select id="card-photo-seconds" name="card_photo_seconds" class="input max-w-xs">
            @foreach(['1' => '1 second, very fast', '1.5' => '1.5 seconds, fast', '2' => '2 seconds, normal', '3' => '3 seconds, slow', '4' => '4 seconds, very slow', '0' => 'Off, keep the first photo'] as $seconds => $label)
                <option value="{{ $seconds }}" @selected((float) ($theme['card_photo_seconds'] ?? 2) === (float) $seconds)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    {{-- Fonts --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Fonts</h2>
        <p class="text-xs text-ink-700/60 mb-4">Pick a built-in font (self-hosted, no external requests), or upload your own brand font file (.woff2/.woff/.ttf/.otf) — e.g. <strong>Blore</strong> for headings.</p>
        <div class="grid sm:grid-cols-2 gap-6">
            @foreach(['heading' => 'Heading font', 'body' => 'Body font'] as $slot => $slotLabel)
                @php
                    $curName = $theme['font_'.$slot] ?? '';
                    $curSrc = $theme['font_'.$slot.'_src'] ?? 'google';
                    $curFile = $theme['font_'.$slot.'_file'] ?? null;
                @endphp
                <div x-data="{ src: '{{ $curSrc }}' }">
                    <label class="label">{{ $slotLabel }}</label>
                    <div class="flex gap-2 mb-2">
                        <label class="flex items-center gap-1.5 text-sm"><input type="radio" name="font_{{ $slot }}_src" value="google" x-model="src"> Built-in</label>
                        <label class="flex items-center gap-1.5 text-sm"><input type="radio" name="font_{{ $slot }}_src" value="custom" x-model="src"> Upload</label>
                    </div>
                    <div x-show="src==='google'">
                        <select name="font_{{ $slot }}" class="input" :disabled="src!=='google'">
                            @foreach(config('theme.fonts', []) as $f)
                                <option value="{{ $f }}" @selected($curName===$f)>{{ $f }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="src==='custom'" x-cloak class="space-y-2">
                        <input name="font_{{ $slot }}" :disabled="src!=='custom'" value="{{ $curSrc==='custom' ? $curName : '' }}" class="input" placeholder="Font name (e.g. Blore)">
                        <input type="file" name="font_{{ $slot }}_file" accept=".woff,.woff2,.ttf,.otf" class="input text-sm">
                        @if($curFile)<p class="text-xs text-green-700">Current: {{ basename($curFile) }}</p>@endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-5 border-t border-ink-100 pt-4 sm:w-1/2 sm:pr-3">
            <label class="label" for="storefront-font">Menu and product page font</label>
            <select id="storefront-font" name="storefront_font" class="input">
                <option value="modern" @selected(($theme['storefront_font'] ?? 'modern') === 'modern')>Modern (Inter and Plus Jakarta Sans)</option>
                <option value="classic" @selected(($theme['storefront_font'] ?? 'modern') === 'classic')>The two fonts above</option>
            </select>
            <p class="text-xs text-ink-700/50 mt-1">For the menu, shop, product, cart and checkout pages. The homepage keeps its own.</p>
        </div>
    </div>

    {{-- Icon-name picker shared by the trust badges and the feature strip.
         These fields used to be free-text emoji boxes. --}}
    <datalist id="storefront-icons">
        @foreach(\App\Support\StorefrontIcons::names() as $iconName)
            <option value="{{ $iconName }}"></option>
        @endforeach
    </datalist>

    <!-- Announcement bar -->
    <div class="card p-6" x-show="tab==='branding'">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">Announcement top bar</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="announcement_enabled" value="1" @checked($theme['announcement_enabled'])> Enabled</label>
        </div>
        <label class="label">Offer messages — one per line</label>
        <textarea name="announcement_messages" rows="4" class="input" placeholder="Free delivery on orders over {free_delivery}&#10;Cash on delivery available&#10;Eid sale — up to 30% off">{{ implode("\n", (array) $theme['announcement_messages']) }}</textarea>
        <p class="text-xs text-ink-700/50 mt-1">
            They take turns in the top bar, one at a time. Add as many offers as you like — one per line.
            Write <code class="px-1 rounded bg-ink-100">{free_delivery}</code> to print the live free-delivery threshold from
            <a href="{{ route('admin.settings') }}" class="text-gold-700 underline">Settings</a>; while that promise is switched off the whole line is hidden,
            so the bar can never advertise free delivery the checkout will not honour.
        </p>
        <div class="grid sm:grid-cols-4 gap-4 mt-4">
            <div><label class="label">Background</label><input type="color" name="announcement_bg" value="{{ $theme['announcement_bg'] }}" class="h-10 w-14 rounded border border-ink-100"></div>
            <div><label class="label">Text colour</label><input type="color" name="announcement_color" value="{{ $theme['announcement_color'] }}" class="h-10 w-14 rounded border border-ink-100"></div>
            <div><label class="label">Speed (sec/msg)</label><input type="number" name="announcement_speed" min="2" max="30" value="{{ $theme['announcement_speed'] ?? 6 }}" class="input"></div>
            <div><label class="label">Link (optional)</label><input name="announcement_link" value="{{ $theme['announcement_link'] }}" class="input" placeholder="/shop"></div>
            <div>
                <label class="label">Bar style</label>
                <select name="announcement_style" class="input">
                    <option value="gradient" @selected(($theme['announcement_style'] ?? 'gradient') === 'gradient')>Brand gradient</option>
                    <option value="colour" @selected(($theme['announcement_style'] ?? '') === 'colour')>My two colours</option>
                </select>
            </div>
            <div><label class="label">Button words</label><input name="announcement_button" maxlength="24" value="{{ $theme['announcement_button'] ?? '' }}" class="input" placeholder="Empty = no button"></div>
        </div>
    </div>

    <!-- Pinned message (owner, 2026-09-19) — App\Support\PinnedMessage -->
    <div class="card p-6" x-show="tab==='branding'"
         x-data="{ ptext: @js($theme['pinned_text'] ?? ''), pbg: @js($theme['pinned_bg'] ?? '#b42318'), pcolor: @js($theme['pinned_color'] ?? '#ffffff'), plabel: @js($theme['pinned_link_label'] ?? '') }">
        <div class="flex items-center justify-between gap-3 mb-1">
            <h2 class="font-semibold">Pinned message</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pinned_enabled" value="1" @checked($theme['pinned_enabled'] ?? false)> Show it</label>
        </div>
        <p class="text-xs text-ink-700/60 mb-4">
            One line that stays at the very top of every page while shoppers scroll — for a sale or a notice, e.g.
            <em>Stock clearance sale — flat 30% off on all products</em>. It only announces: the discount itself is set up in
            <a href="{{ route('admin.offers.index') }}" class="text-gold-700 underline">Offers</a> or
            <a href="{{ route('admin.coupons.index') }}" class="text-gold-700 underline">Coupons</a>, or the checkout will not give it.
        </p>
        <label class="label" for="pinned-text">Message</label>
        <input id="pinned-text" name="pinned_text" x-model="ptext" maxlength="200" class="input" placeholder="Stock clearance sale — flat 30% off on all products">
        <p class="text-[11px] text-ink-700/50 mt-1">
            Type <code>{countdown}</code> anywhere in the line to show a live clock counting down to your next offer's
            end time (set that under <a href="{{ route('admin.offers.index') }}" class="text-gold-700 underline">Offers</a>).
            With no offer counting down, a message containing it stays hidden — so the bar takes itself down when the sale does.
        </p>
        <div class="grid sm:grid-cols-2 gap-4 mt-4">
            <div>
                <label class="label" for="pinned-link">Link (optional)</label>
                <input id="pinned-link" name="pinned_link" value="{{ $theme['pinned_link'] ?? '' }}" class="input" placeholder="/shop">
                <p class="text-[11px] text-ink-700/50 mt-1">A page on the shop (<code>/shop</code>, <code>/category/rings</code>) or a full web address.</p>
            </div>
            <div>
                <label class="label" for="pinned-link-label">Link text</label>
                <input id="pinned-link-label" name="pinned_link_label" x-model="plabel" maxlength="40" class="input" placeholder="Shop now">
            </div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-4">
            <div><label class="label">Background</label><input type="color" name="pinned_bg" x-model="pbg" class="h-10 w-14 rounded border border-ink-100"></div>
            <div><label class="label">Text colour</label><input type="color" name="pinned_color" x-model="pcolor" class="h-10 w-14 rounded border border-ink-100"></div>
            <div class="col-span-2">
                <label class="label" for="pinned-until">Take it down at (optional)</label>
                <input id="pinned-until" type="datetime-local" name="pinned_until" value="{{ $theme['pinned_until'] ?? '' }}" class="input">
                <p class="text-[11px] text-ink-700/50 mt-1">Bangladesh time. Empty keeps it up until you untick “Show it”.</p>
            </div>
        </div>
        <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="pinned_dismissible" value="1" @checked($theme['pinned_dismissible'] ?? false)> Let shoppers close it (×)</label>

        <div class="mt-4">
            <span class="label">Preview</span>
            <div class="overflow-hidden rounded-lg border border-ink-100">
                <div class="px-4 py-2 text-center text-sm leading-snug" :style="`background:${pbg};color:${pcolor}`">
                    <span class="font-semibold" x-text="ptext || 'Your message'"></span>
                    <span x-show="plabel" class="ml-1 underline underline-offset-2" x-text="plabel + ' →'"></span>
                </div>
                <div class="flex h-10 items-center border-t border-gold-200 bg-gold-50 px-3 text-xs text-ink-700/40">{{ store_name() }} header — the message stays above it while the page scrolls</div>
            </div>
        </div>
    </div>

    <!-- Homepage builder: every section, in page order -->
    @include('admin.appearance.home.builder')

    <!-- Registered-customer offer bar -->
    <div class="card p-6" x-show="tab==='branding'">
        <div class="flex items-center justify-between mb-1">
            <h2 class="font-semibold">Registered-customer offer bar</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cbar_enabled" value="1" @checked($theme['cbar_enabled'] ?? false)> Enabled</label>
        </div>
        <p class="text-xs text-ink-700/60 mb-4">A personalised bar shown <strong>only to logged-in customers</strong>, just below the header. Use <code>{name}</code> to greet them by their first name. Great for member-only offers.</p>
        <div class="space-y-4">
            <div><label class="label">Message</label><input name="cbar_text" value="{{ $theme['cbar_text'] ?? '' }}" class="input" placeholder="Welcome back, {name}! Enjoy 10% off today 🎁"></div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label">Promo code (optional)</label><input name="cbar_code" value="{{ $theme['cbar_code'] ?? '' }}" class="input font-mono" placeholder="MEMBER10"></div>
                <div><label class="label">Button label</label><input name="cbar_link_label" value="{{ $theme['cbar_link_label'] ?? 'Shop now' }}" class="input"></div>
            </div>
            <div><label class="label">Button link (optional)</label><input name="cbar_link" value="{{ $theme['cbar_link'] ?? '' }}" class="input" placeholder="/shop"></div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label">Background</label><input type="color" name="cbar_bg" value="{{ $theme['cbar_bg'] ?? '#161618' }}" class="h-10 w-14 rounded border border-ink-100"></div>
                <div><label class="label">Text colour</label><input type="color" name="cbar_color" value="{{ $theme['cbar_color'] ?? '#f5edda' }}" class="h-10 w-14 rounded border border-ink-100"></div>
            </div>
            <p class="text-xs text-ink-700/50">Tip: if you set a promo code, customers can tap it to copy. The bar is dismissible and reappears whenever you change the message or code.</p>
        </div>
    </div>

    <!-- Discover page tiles (mobile bottom-nav "Discover") -->
    <div class="card p-6" x-show="tab==='homepage'" x-data="discoverBuilder({ tiles: @js(array_values($discoverTiles ?? [])) })">
        <h2 class="font-semibold mb-1">Discover page</h2>
        <p class="text-xs text-ink-700/60 mb-4">The tiles shown on the mobile <strong>Discover</strong> tab. Each tile has an image, a name and a link (a category, a product, or any URL). Leave it empty to fall back to your top categories.</p>
        <input type="hidden" name="discover_tiles_json" :value="JSON.stringify(tiles)">

        <template x-for="(t, i) in tiles" :key="i">
            <div class="rounded-lg border border-ink-200 p-3 mb-3 flex flex-wrap items-end gap-2">
                <div class="w-16 shrink-0">
                    <template x-if="t.image"><img :src="t.image.startsWith('http') || t.image.startsWith('/') ? t.image : '/storage/'+t.image" class="w-16 h-16 object-cover rounded bg-ink-50"></template>
                    <template x-if="!t.image"><div class="w-16 h-16 rounded bg-ink-50 flex items-center justify-center text-ink-300 text-xl">🖼</div></template>
                </div>
                <div class="flex-1 min-w-[8rem]"><label class="label text-xs">Name</label><input x-model="t.name" class="input py-1.5 text-sm" placeholder="e.g. Necklaces"></div>
                <div class="flex-1 min-w-[10rem]"><label class="label text-xs">Link</label><input x-model="t.link" class="input py-1.5 text-sm" placeholder="/category/necklaces"></div>
                <div>
                    <label class="label text-xs">Image</label>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="$store.mediaLib.openWith(u => t.image = u, 'discover')" class="btn-outline py-1 text-xs shrink-0">Library</button>
                        <input type="file" :name="`discover_image[${i}]`" accept="image/*" class="text-xs w-28">
                    </div>
                </div>
                <div class="flex gap-1">
                    <button type="button" @click="move(i,-1)" class="px-2">↑</button>
                    <button type="button" @click="move(i,1)" class="px-2">↓</button>
                    <button type="button" @click="remove(i)" class="px-2 text-red-500 text-lg">&times;</button>
                </div>
            </div>
        </template>
        <button type="button" @click="add()" class="btn-outline text-sm">+ Add tile</button>
        <p class="text-xs text-ink-700/50 mt-2">Tip: square images (e.g. 600×600) look best. Upload an image then Save — the stored path fills in automatically.</p>
    </div>

    <!-- Floating contact buttons -->
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Floating contact buttons</h2>
        <p class="text-xs text-ink-700/60 mb-4">Sticky buttons bottom-right of the storefront. The Call button dials your <a href="{{ route('admin.settings') }}" class="text-gold-700 underline">store phone</a>; on mobile it opens the dialer.</p>
        <div class="grid sm:grid-cols-3 gap-2 text-sm mb-4">
            <label class="flex items-center gap-2"><input type="checkbox" name="show_call_button" value="1" @checked($theme['show_call_button'] ?? true)> Call now</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_whatsapp_button" value="1" @checked($theme['show_whatsapp_button'] ?? true)> WhatsApp</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_messenger_button" value="1" @checked($theme['show_messenger_button'] ?? false)> Messenger</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_share_button" value="1" @checked($theme['show_share_button'] ?? true)> Share this page</label>
        </div>
        <div><label class="label">Messenger link (m.me/yourpage)</label><input name="messenger_url" value="{{ $theme['messenger_url'] ?? '' }}" class="input" placeholder="https://m.me/yourpage"></div>

        <div class="mt-6 pt-5 border-t border-ink-100">
            <h3 class="font-semibold mb-1">Recent purchase pop-ups</h3>
            <p class="text-xs text-ink-700/60 mb-3">A small card, bottom-left: "Farhana in Dhaka purchased …", linking to the piece. Built only from real orders placed in the past 7 days (cancelled, returned and partial orders never show). Shoppers see the buyer's first name and inside / outside Dhaka — never a surname, phone or address. The first card appears 12 seconds into a visit, then one every 35–50 seconds, at most 4 per visit, and never on the cart or checkout.</p>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_purchase_pop" value="1" @checked($theme['show_purchase_pop'] ?? true)> Show recent purchase pop-ups</label>
        </div>
    </div>

    <!-- Storefront filters -->
    <div class="card p-6" x-show="tab==='filters'">
        <h2 class="font-semibold mb-1">Storefront filters</h2>
        <p class="text-xs text-ink-700/60 mb-4">Choose which filters appear in the shop sidebar. Values are pulled automatically from your products. "Color" attributes show colour swatches.</p>

        <div class="grid sm:grid-cols-2 gap-4 mb-4 max-w-xl">
            <div>
                <label class="label">Products per page</label>
                <input type="number" name="products_per_page" min="1" max="200" value="{{ $theme['products_per_page'] ?? 20 }}" class="input">
                <p class="text-xs text-ink-700/50 mt-1">How many products show on shop &amp; category pages. Default 20.</p>
            </div>
            <div>
                <label class="label">Default sort order</label>
                @php $ds = $theme['default_sort'] ?? 'new'; @endphp
                <select name="default_sort" class="input">
                    <option value="new" @selected($ds=='new')>Newest</option>
                    <option value="popular" @selected($ds=='popular')>Most popular (by views)</option>
                    <option value="best_selling" @selected($ds=='best_selling')>Best selling (by units sold)</option>
                    <option value="price_asc" @selected($ds=='price_asc')>Price: low to high</option>
                    <option value="price_desc" @selected($ds=='price_desc')>Price: high to low</option>
                    <option value="name" @selected($ds=='name')>Name A–Z</option>
                </select>
                <p class="text-xs text-ink-700/50 mt-1">How the shop &amp; category pages are sorted before a visitor picks. Default: Newest.</p>
            </div>
        </div>

        <label class="label">Categories to show as a filter</label>
        <p class="text-xs text-ink-700/50 mb-1">Pick which categories appear in the sidebar "Category" filter. Leave all unchecked to show every active category.</p>
        @if($allCategories->isEmpty())
            <p class="text-xs text-ink-700/50 mb-4">No categories yet.</p>
        @else
            <div class="grid sm:grid-cols-3 gap-2 text-sm mb-4">
                @foreach($allCategories as $cat)
                    <label class="flex items-center gap-2"><input type="checkbox" name="filter_categories[]" value="{{ $cat->id }}" @checked(in_array($cat->id, $filterConfig['categories'] ?? []))> {{ $cat->name }}</label>
                @endforeach
            </div>
        @endif

        <div class="grid sm:grid-cols-3 gap-2 text-sm mb-4">
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_category" value="1" @checked($filterConfig['category'] ?? true)> Category</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_colors" value="1" @checked($filterConfig['colors'] ?? true)> Colours</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_price" value="1" @checked($filterConfig['price'] ?? true)> Price ranges</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_in_stock" value="1" @checked($filterConfig['in_stock'] ?? true)> In-stock</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_on_sale" value="1" @checked($filterConfig['on_sale'] ?? true)> On-sale</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="filter_tags" value="1" @checked($filterConfig['tags'] ?? false)> Tags</label>
        </div>

        <label class="label">Variation attributes to show as filters</label>
        @if($filterAttributes->isEmpty())
            <p class="text-xs text-ink-700/50">No variation attributes found yet. Add variable products with attributes (e.g. Color, Size) and they'll appear here.</p>
        @else
            <div class="grid sm:grid-cols-3 gap-2 text-sm">
                @foreach($filterAttributes as $attr)
                    <label class="flex items-center gap-2"><input type="checkbox" name="filter_attributes[]" value="{{ $attr }}" @checked(in_array($attr, $filterConfig['attributes'] ?? []))> {{ $attr }}</label>
                @endforeach
            </div>
        @endif

        @if($filterCustomFields->isNotEmpty())
            <label class="label mt-4">Custom fields to show as filters</label>
            <div class="grid sm:grid-cols-3 gap-2 text-sm">
                @foreach($filterCustomFields as $cf)
                    <label class="flex items-center gap-2"><input type="checkbox" name="filter_custom_fields[]" value="{{ $cf }}" @checked(in_array($cf, $filterConfig['custom_fields'] ?? []))> {{ $cf }}</label>
                @endforeach
            </div>
        @endif

        <label class="label mt-4">Price ranges (one per line, "min-max")</label>
        <textarea name="filter_price_ranges" rows="4" class="input font-mono text-sm">{{ collect($filterConfig['price_ranges'] ?? [])->map(fn($r) => $r[0].'-'.$r[1])->implode("\n") }}</textarea>
    </div>

    <!-- Per-page filter overrides -->
    <div class="card p-6" x-show="tab==='filters'"
         x-data="filterOverrides(@js($overridablePages), @js((object) $filterOverrides), @js($allCategories->map(fn($c) => ['id' => $c->id, 'name' => $c->name])->values()), @js($filterAttributes->values()), @js($filterCustomFields->values()))">
        <h2 class="font-semibold mb-1">Per-page filter overrides</h2>
        <p class="text-xs text-ink-700/60 mb-4">By default every shop &amp; category page uses the filters above. Pick a page here to give it its own set of filters — which facets show <em>and</em> which categories are listed. Pages you don't override keep the global default.</p>

        <label class="label">Page</label>
        <select x-model="activeKey" class="input max-w-md">
            <option value="">— Choose a page to customise —</option>
            <template x-for="p in pages" :key="p.key">
                <option :value="p.key" x-text="p.label + (isOn(p.key) ? '   ●' : '')"></option>
            </template>
        </select>
        <p class="text-xs text-ink-700/50 mt-1">A ● marks pages that already have a custom filter set.</p>

        <template x-if="activeKey">
            <div class="mt-4 border-t border-gold-100 pt-4">
                <label class="flex items-center gap-2 font-medium">
                    <input type="checkbox" x-model="cur().enabled">
                    Give this page its own filters (otherwise it uses the global default above)
                </label>

                <div x-show="cur().enabled" x-cloak class="mt-4 space-y-4">
                    <div>
                        <label class="label">Facets to show on this page</label>
                        <div class="grid sm:grid-cols-3 gap-2 text-sm">
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().category"> Category</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().colors"> Colours</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().price"> Price ranges</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().in_stock"> In-stock</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().on_sale"> On-sale</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="cur().tags"> Tags</label>
                        </div>
                    </div>

                    <div x-show="cur().category">
                        <label class="label">Categories listed in the "Category" filter</label>
                        <p class="text-xs text-ink-700/50 mb-1">Leave all unchecked to list every active category.</p>
                        <div class="grid sm:grid-cols-3 gap-2 text-sm">
                            <template x-for="c in categories" :key="c.id">
                                <label class="flex items-center gap-2"><input type="checkbox" :value="c.id" x-model="cur().categories"> <span x-text="c.name"></span></label>
                            </template>
                        </div>
                    </div>

                    <div x-show="attributes.length">
                        <label class="label">Variation attributes to show</label>
                        <div class="grid sm:grid-cols-3 gap-2 text-sm">
                            <template x-for="a in attributes" :key="a">
                                <label class="flex items-center gap-2"><input type="checkbox" :value="a" x-model="cur().attributes"> <span x-text="a"></span></label>
                            </template>
                        </div>
                    </div>

                    <div x-show="customFields.length">
                        <label class="label">Custom fields to show</label>
                        <div class="grid sm:grid-cols-3 gap-2 text-sm">
                            <template x-for="f in customFields" :key="f">
                                <label class="flex items-center gap-2"><input type="checkbox" :value="f" x-model="cur().custom_fields"> <span x-text="f"></span></label>
                            </template>
                        </div>
                    </div>

                    <p class="text-xs text-ink-700/50">Price ranges are inherited from the global default.</p>
                </div>
            </div>
        </template>

        <input type="hidden" name="filter_overrides_json" :value="JSON.stringify(payload())">
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('filterOverrides', (pages, saved, categories, attributes, customFields) => ({
                pages,
                categories,
                attributes,
                customFields,
                data: saved && typeof saved === 'object' ? saved : {},
                activeKey: '',
                blank() {
                    return { enabled: false, category: true, colors: true, price: true, in_stock: true, on_sale: true, tags: false, categories: [], attributes: [], custom_fields: [] };
                },
                cur() {
                    // Must return the SAME stored object so x-model mutations persist.
                    if (!this.data[this.activeKey]) {
                        this.data[this.activeKey] = this.blank();
                    } else {
                        // Backfill any keys missing on legacy saved entries (once).
                        const b = this.blank();
                        for (const k in b) {
                            if (!(k in this.data[this.activeKey])) this.data[this.activeKey][k] = b[k];
                        }
                    }
                    return this.data[this.activeKey];
                },
                isOn(key) {
                    return !!(this.data[key] && this.data[key].enabled);
                },
                payload() {
                    const out = {};
                    for (const k in this.data) {
                        if (this.data[k] && this.data[k].enabled) out[k] = this.data[k];
                    }
                    return out;
                },
            }));

            // Ordered category picker (Highlighted categories + Category scroller).
            Alpine.data('catPicker', (all, initialIds) => ({
                all,
                selected: (initialIds || []).map((id) => all.find((c) => c.id === id)).filter(Boolean),
                addId: '',
                get available() { return this.all.filter((c) => !this.selected.some((s) => s.id === c.id)); },
                add() {
                    const id = parseInt(this.addId, 10);
                    const c = this.all.find((x) => x.id === id);
                    if (c && !this.selected.some((s) => s.id === id)) this.selected.push(c);
                    this.addId = '';
                },
                remove(i) { this.selected.splice(i, 1); },
                move(i, d) {
                    const j = i + d;
                    if (j < 0 || j >= this.selected.length) return;
                    const t = this.selected[i]; this.selected[i] = this.selected[j]; this.selected[j] = t;
                },
            }));
        });
    </script>

    <!-- Marketing -->
    {{-- The Pixel ID used to live here too. Two editable copies in two places
         is one copy too many: this one lost the precedence contest inside
         meta_pixel_id() and sat here reading like the live value while a
         different number actually fired. Pixel now has exactly one home. --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-4">Marketing &amp; tracking</h2>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="label">WhatsApp number (with country code)</label><input name="whatsapp_number" value="{{ $theme['whatsapp_number'] }}" class="input" placeholder="8801XXXXXXXXX"></div>
        </div>

        {{-- WhatsApp catalogue (Nov 2026) — App\Support\WhatsAppCatalog --}}
        <div class="mt-5 rounded-lg border border-ink-100 bg-ink-50/40 p-4">
            <label class="inline-flex items-start gap-2 text-sm font-medium">
                <input type="hidden" name="whatsapp_catalog" value="0">
                <input type="checkbox" name="whatsapp_catalog" value="1" class="mt-0.5" @checked($theme['whatsapp_catalog'] ?? false)>
                <span>My WhatsApp catalogue is connected — show “Browse our catalogue on WhatsApp” on the site</span>
            </label>
            <p class="text-xs text-ink-700/60 mt-2">
                Your products already go to Meta every hour (catalogue “Noychoy.com”, fed from
                <a href="{{ route('feed.meta') }}" target="_blank" rel="noopener" class="underline">/feed/meta.csv</a>).
                Connect that same catalogue to WhatsApp once, then tick this box:
            </p>
            <ol class="text-xs text-ink-700/70 mt-2 list-decimal pl-5 space-y-1">
                <li><strong>Business Suite route:</strong> Meta Business Suite → Settings → All tools → <em>WhatsApp Manager</em> → choose your WhatsApp account → <em>Catalogue</em> → pick “Noychoy.com” → <em>Connect catalogue</em>.</li>
                <li><strong>Or in the WhatsApp Business app</strong> on your phone: Business tools → Catalogue. The app needs your Facebook Page linked to both the catalogue and the WhatsApp account.</li>
                <li>Open the catalogue in the app and make sure it shows your pieces, then tick the box above and save.</li>
            </ol>
            @if(filled($theme['whatsapp_number']))
                <p class="text-xs mt-2">Test the link first:
                    <a href="https://wa.me/c/{{ preg_replace('/\D/', '', $theme['whatsapp_number']) }}" target="_blank" rel="noopener" class="underline font-medium">wa.me/c/{{ preg_replace('/\D/', '', $theme['whatsapp_number']) }}</a>
                    — if WhatsApp says “Invalid catalog link”, the catalogue is not connected yet and the box should stay unticked.</p>
            @endif
        </div>
        <p class="text-xs text-ink-700/50 mt-2">
            The Meta Pixel and the server-side Conversions API are configured under
            <a href="{{ route('admin.meta.tracking') }}" class="underline font-medium">Meta Integration → Tracking</a>.
            Pixel fires PageView, ViewContent, AddToCart, InitiateCheckout &amp; Purchase automatically, deduplicated with the server events.
        </p>
    </div>

    <!-- Conversion features -->
    <div class="card p-6" x-show="tab==='homepage'">
        <h2 class="font-semibold mb-4">Conversion features</h2>
        <div class="grid sm:grid-cols-2 gap-3 text-sm">
            @php $toggles = [
                'free_shipping_bar' => 'Free-shipping progress bar',
                'sticky_buy_bar' => 'Sticky mobile buy-bar',
                'urgency_low_stock' => 'Low-stock urgency badges',
                'show_delivery_estimate' => 'Delivery estimate',
                'show_reviews' => 'Product reviews & ratings',
                'show_recently_viewed' => 'Recently viewed products',
                'show_frequently_bought' => 'Frequently bought together',
                'exit_intent' => 'Exit-intent discount popup',
            ]; @endphp
            @foreach($toggles as $key => $label)
                <label class="flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2.5">
                    <input type="checkbox" name="{{ $key }}" value="1" @checked($theme[$key])> {{ $label }}
                </label>
            @endforeach
        </div>
        <div class="mt-6 border-t border-ink-100 pt-4">
            <h3 class="font-medium text-sm">Animated characters</h3>
            <p class="text-xs text-ink-700/60 mt-0.5 mb-3">Small moving figures that make the shop feel alive, on phones only. They keep to the edges of the screen, load after the page, and stay away for shoppers whose phone is set to reduce motion. <a class="underline" href="{{ url('/') }}?mascot=gallery" target="_blank" rel="noopener">See all her moods</a>.</p>
            <div class="grid sm:grid-cols-2 gap-3 text-sm">
                @foreach([
                    'mascot_girl' => ['The girl on the right-hand edge', 'Says hello from the Shop all button, ties her rope to it, then hangs from that rope half-way down the right-hand edge, swinging. She catches each piece that is added and throws it down into the cart (now and then she misses, and ropes it back in). A shopper can hold her: shake, swing or pull her down. Now and then she rides down to walk the bottom bar, pulls faces, goes up to Shop all, or dozes off.'],
                    'mascot_runner' => ['The delivery boy on Add to cart', 'Only when the girl is switched off (she catches the piece herself): he catches it in his backpack, runs down the edge of the screen and throws it into the cart.'],
                    'mascot_party' => ['Checkout bag and thank-you party', 'The bag pours the pieces out at the top of checkout, and the two of them celebrate on the thank-you page.'],
                ] as $key => [$label, $help])
                    <label class="flex items-start gap-2 rounded-lg border border-ink-100 px-3 py-2.5">
                        <input type="checkbox" name="{{ $key }}" value="1" class="mt-0.5" @checked($theme[$key] ?? true)>
                        <span><span class="font-medium">{{ $label }}</span><span class="block text-xs text-ink-700/60 mt-0.5">{{ $help }}</span></span>
                    </label>
                @endforeach
            </div>
            {{-- Her gift (Support/MascotGift): a small amount off for a shopper who
                 looks round with an empty bag. --}}
            @php $giftTally = \App\Support\MascotGift::tally(); @endphp
            <div class="mt-3 rounded-lg border border-ink-100 px-3 py-3 text-sm">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="mascot_gift" value="1" class="mt-0.5" @checked($theme['mascot_gift'] ?? true)>
                    <span><span class="font-medium">Her gift to a shopper who has not picked anything</span><span class="block text-xs text-ink-700/60 mt-0.5">After a while of looking round with an empty cart she hands over a small amount off ("Ei nao, tao kichu kino!"). The coin waits at the cart and comes off the first piece added. Once per visitor and once per phone number; it never replaces another code. Needs the girl switched on.</span></span>
                </label>
                <div class="grid grid-cols-3 gap-3 mt-3 max-w-md">
                    <div>
                        <label class="label text-xs">Amount (৳)</label>
                        <input name="mascot_gift_amount" type="number" min="0" max="1000" step="1" value="{{ $theme['mascot_gift_amount'] ?? 50 }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs">After idle (minutes)</label>
                        <input name="mascot_gift_minutes" type="number" min="0.5" max="60" step="0.5" value="{{ $theme['mascot_gift_minutes'] ?? 1 }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs">Good for (hours)</label>
                        <input name="mascot_gift_hours" type="number" min="1" max="720" step="1" value="{{ $theme['mascot_gift_hours'] ?? 24 }}" class="input">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3 mt-3 max-w-md">
                    <div>
                        <label class="label text-xs">Tip for a swing (৳)</label>
                        <input name="mascot_tip_amount" type="number" min="0" max="500" step="1" value="{{ $theme['mascot_tip_amount'] ?? 10 }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs">Fine for a pull (৳)</label>
                        <input name="mascot_fine_amount" type="number" min="0" max="50" step="1" value="{{ $theme['mascot_fine_amount'] ?? 2 }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs">All count from (৳)</label>
                        <input name="mascot_stack_min" type="number" min="0" max="100000" step="50" value="{{ $theme['mascot_stack_min'] ?? 1500 }}" class="input">
                    </div>
                </div>
                <p class="text-xs text-ink-700/60 mt-2">She can be held on a phone. <strong>Shaken</strong>, she throws up her gift at once instead of after the wait. <strong>Swung</strong>, she tips this much, once. <strong>Pulled down</strong>, she fines this much, up to {{ \App\Support\MascotGift::MAX_FINES }} times: it only ever comes out of what she gave (or what she gives next), never onto a price. Under the "all count from" amount only the biggest of her gift, her tip and her free delivery is on the order; from it upward they are all on it together. 0 in a box switches that one off (0 in the last box lets them always count together).</p>
                <p class="text-xs text-ink-700/60 mt-2">"Idle" means the screen has not been touched, with the cart empty. Given so far: <strong>{{ number_format($giftTally['given']) }}</strong> · spent on an order: <strong>{{ number_format($giftTally['used']) }}</strong></p>
            </div>
            {{-- What she says, where, and how much (Support/MascotLines). --}}
            @php
                $talk = \App\Support\MascotLines::talk();
                $scriptRows = \App\Support\MascotLines::rows();
            @endphp
            <div class="mt-3 rounded-lg border border-ink-100 px-3 py-3 text-sm" id="mascot-talk"
                 x-data="{
                    rows: @js($scriptRows),
                    where: @js(\App\Support\MascotLines::WHERE),
                    max: {{ \App\Support\MascotLines::MAX }},
                    add(on = 'all') { if (this.rows.length < this.max) this.rows.push({ on, ref: '', say: '', times: 1 }); },
                 }">
                <input type="hidden" name="mascot_script_present" value="1">
                <h3 class="font-medium">What she says, and how often</h3>
                <p class="text-xs text-ink-700/60 mt-0.5">She speaks about the page the shopper is on: your lines first, then her own. Everything here is yours to set: what she says on which page or piece, how long she waits, and how many times a visit hears her.</p>

                <div class="grid sm:grid-cols-2 gap-2 mt-3">
                    @foreach([
                        'mascot_talk' => ['She talks about the page', 'Off, she says none of the lines below: only her reactions stay (a catch, her gift, a pull).', $talk['on']],
                        'mascot_talk_own' => ['Her own lines too', 'What she already knows: moissanite (GRA certificate, rhodium over silver), necklaces, earrings, rings, bracelets, and paying only after seeing the piece. Off, she says only your lines.', $talk['own']],
                        'mascot_small_talk' => ['Small talk', 'A friendly word now and then ("Aj ki khujcho?"), at most five a visit.', $talk['chat']],
                        'mascot_best' => ['Tap her for a best seller', 'A shopper who taps her sees her let a rope down and haul one of your best sellers up from the bottom of the screen. Best sellers are what sold most in the last two months.', (bool) ($theme['mascot_best'] ?? true)],
                    ] as $key => [$label, $help, $on])
                        <label class="flex items-start gap-2 rounded-lg border border-ink-100 px-3 py-2">
                            <input type="checkbox" name="{{ $key }}" value="1" class="mt-0.5" @checked($on)>
                            <span><span class="font-medium">{{ $label }}</span><span class="block text-xs text-ink-700/60 mt-0.5">{{ $help }}</span></span>
                        </label>
                    @endforeach
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-3 max-w-2xl">
                    <div>
                        <label class="label text-xs" for="mascot_talk_first">First line after (seconds)</label>
                        <input id="mascot_talk_first" name="mascot_talk_first" type="number" min="1" max="300" step="1" value="{{ $talk['first'] }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs" for="mascot_talk_gap">Gap between lines (seconds)</label>
                        <input id="mascot_talk_gap" name="mascot_talk_gap" type="number" min="5" max="900" step="1" value="{{ $talk['gap'] }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs" for="mascot_talk_page">Lines on one page</label>
                        <input id="mascot_talk_page" name="mascot_talk_page" type="number" min="0" max="20" step="1" value="{{ $talk['page'] }}" class="input">
                    </div>
                    <div>
                        <label class="label text-xs" for="mascot_talk_visit">Lines in one visit</label>
                        <input id="mascot_talk_visit" name="mascot_talk_visit" type="number" min="0" max="200" step="1" value="{{ $talk['visit'] }}" class="input">
                    </div>
                </div>
                <p class="text-xs text-ink-700/60 mt-1.5">A visit is one sitting in the shop, however many pages. 0 in either of the last two boxes keeps her quiet about pages.</p>

                <p class="font-medium mt-4">Your lines</p>
                <p class="text-xs text-ink-700/60 mt-0.5 mb-2">Choose where a line belongs, write it the way she talks, and say how many times one visit may hear it. A line for one product or one category is said before a line for every page.</p>
                <div class="space-y-2">
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="rounded-lg border border-ink-100 bg-ink-50/40 p-2">
                            <div class="grid gap-2 sm:grid-cols-[13rem_1fr]">
                                <select class="input py-1.5 text-sm" :name="'mascot_script[' + i + '][on]'" x-model="row.on" @change="row.ref = ''" aria-label="Where she says it">
                                    <template x-for="(label, id) in where" :key="id"><option :value="id" x-text="label" :selected="row.on === id"></option></template>
                                </select>
                                <div>
                                    <template x-if="row.on === 'cat'">
                                        <select class="input py-1.5 text-sm" :name="'mascot_script[' + i + '][ref]'" x-model="row.ref" aria-label="Category">
                                            <option value="">Choose a category…</option>
                                            @foreach($allCategories as $c)<option value="{{ $c->id }}" :selected="String(row.ref) === '{{ $c->id }}'">{{ $c->name }}</option>@endforeach
                                        </select>
                                    </template>
                                    <template x-if="row.on === 'prod'">
                                        <select class="input py-1.5 text-sm" :name="'mascot_script[' + i + '][ref]'" x-model="row.ref" aria-label="Product">
                                            <option value="">Choose a product…</option>
                                            @foreach($homeProducts as $p)<option value="{{ $p['id'] }}" :selected="String(row.ref) === '{{ $p['id'] }}'">{{ $p['name'] }}</option>@endforeach
                                        </select>
                                    </template>
                                    <template x-if="row.on === 'word'">
                                        <input class="input py-1.5 text-sm" type="text" maxlength="200" :name="'mascot_script[' + i + '][ref]'" x-model="row.ref" placeholder="moissanite, ring, angti" aria-label="Words to look for">
                                    </template>
                                    <template x-if="!['cat', 'prod', 'word'].includes(row.on)">
                                        <p class="px-1 py-2 text-xs text-ink-700/50" x-text="row.on === 'all' ? 'Said anywhere in the shop.' : 'Said on that kind of page.'"></p>
                                    </template>
                                </div>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <input class="input py-1.5 text-sm flex-1" type="text" maxlength="160" :name="'mascot_script[' + i + '][say]'" x-model="row.say" placeholder="Egulo GRA certificate shoho ashe!" aria-label="What she says">
                                <label class="flex items-center gap-1 text-xs text-ink-700/60 shrink-0" title="How many times one visit may hear this line">
                                    <input class="input py-1.5 text-sm w-14 text-center" type="number" min="1" max="20" step="1" :name="'mascot_script[' + i + '][times]'" x-model.number="row.times" aria-label="Times in one visit">×
                                </label>
                                <button type="button" class="shrink-0 rounded-md px-2 py-1.5 text-ink-700/50 hover:bg-red-50 hover:text-red-600" @click="rows.splice(i, 1)" title="Remove this line" aria-label="Remove this line">✕</button>
                            </div>
                        </div>
                    </template>
                    <p x-show="!rows.length" class="text-xs text-ink-700/50">No lines of your own yet: she uses what she knows.</p>
                </div>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" class="rounded-md border border-ink-200 px-3 py-1.5 text-xs font-medium hover:bg-ink-50" @click="add('all')">+ Line for every page</button>
                    <button type="button" class="rounded-md border border-ink-200 px-3 py-1.5 text-xs font-medium hover:bg-ink-50" @click="add('cat')">+ Line for a category</button>
                    <button type="button" class="rounded-md border border-ink-200 px-3 py-1.5 text-xs font-medium hover:bg-ink-50" @click="add('prod')">+ Line for a product</button>
                    <span class="self-center text-xs text-ink-700/50" x-text="rows.length + ' of ' + max"></span>
                </div>
                <p class="text-xs text-ink-700/60 mt-2">"Pages with these words" looks in the page address, the piece's name and its details: <code>moissanite, ring</code> fits any page that has either word.</p>
            </div>
            {{-- Her picks (Support/MascotPicks). --}}
            <div class="mt-3 rounded-lg border border-ink-100 px-3 py-3 text-sm">
                <p class="font-medium">Pieces she holds up</p>
                <p class="text-xs text-ink-700/60 mt-0.5 mb-2">Now and then a small card of one of these opens beside her and she says "Eta kintu manabe tomake!". Tapping the card opens the piece. Tick up to {{ \App\Support\MascotPicks::MAX }}; she shows them in turn, never the one the shopper is already looking at, and not on the cart or checkout. A shopper who closes a card is not shown another on that visit. Leave it empty to switch this off.</p>
                <input type="hidden" name="mascot_picks_present" value="1">
                <div x-data="relatedPicker(@js($homeProducts), @js(array_values(array_map('intval', (array) ($theme['mascot_picks'] ?? [])))), 'mascot_picks')" @click.outside="open = false">
                    <div class="relative max-w-xl">
                        <input x-model="q" @focus="open = true" @input="open = true" placeholder="Search products, then tick the ones she should show…" class="input py-2" autocomplete="off">
                        <div x-show="open" x-cloak class="absolute z-30 mt-1 w-full rounded-lg border border-ink-100 bg-white shadow-lg">
                            <div class="max-h-64 overflow-y-auto">
                                <template x-for="item in results" :key="item.id">
                                    <button type="button" @click="toggle(item.id)" class="flex items-center gap-2 w-full text-left px-3 py-2 text-sm hover:bg-gold-50">
                                        <span class="w-4 h-4 rounded border grid place-items-center shrink-0 text-[10px] leading-none" :class="has(item.id) ? 'bg-gold-600 border-gold-600 text-white' : 'border-ink-300 bg-white'" x-text="has(item.id) ? '✓' : ''"></span>
                                        <img :src="item.thumb" x-show="item.thumb" class="w-8 h-8 rounded object-cover bg-ink-100 shrink-0" alt="">
                                        <span x-text="item.name" :class="has(item.id) && 'font-medium'"></span>
                                    </button>
                                </template>
                                <p x-show="!results.length" class="px-3 py-3 text-xs text-ink-700/50">No products match.</p>
                            </div>
                            <div class="flex items-center justify-between border-t border-ink-100 px-3 py-2 bg-ink-50/60 rounded-b-lg">
                                <span class="text-xs text-ink-700/60"><span x-text="selected.length"></span> picked</span>
                                <button type="button" @click="open = false; q = ''" class="text-xs font-semibold text-gold-700 hover:underline">Done</button>
                            </div>
                        </div>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <template x-for="(item, n) in chosen" :key="item.id">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white border border-ink-100 text-xs pl-1 pr-2 py-1">
                                <span class="text-ink-700/40 tabular-nums w-4 text-center" x-text="n + 1"></span>
                                <img :src="item.thumb" x-show="item.thumb" class="w-5 h-5 rounded-full object-cover shrink-0" alt="">
                                <span x-text="item.name"></span>
                                <button type="button" @click="remove(item.id)" class="text-ink-700/50 hover:text-red-600" title="Take out">×</button>
                                <input type="hidden" :name="field + '[]'" :value="item.id">
                            </span>
                        </template>
                        <template x-if="!chosen.length"><span class="text-xs text-ink-700/50">None picked yet. She shows them in the order you pick them.</span></template>
                    </div>
                </div>
                <div class="mt-3 max-w-xs">
                    <label class="label text-xs">One every (seconds)</label>
                    <input name="mascot_pick_seconds" type="number" min="15" max="600" step="1" value="{{ $theme['mascot_pick_seconds'] ?? 40 }}" class="input">
                </div>
            </div>
            {{-- Free delivery from her (Support/MascotDelivery). --}}
            <div class="mt-3 rounded-lg border border-ink-100 px-3 py-3 text-sm">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="mascot_delivery" value="1" class="mt-0.5" @checked($theme['mascot_delivery'] ?? true)>
                    <span><span class="font-medium">Free delivery from her</span><span class="block text-xs text-ink-700/60 mt-0.5">A shopper who opens the checkout and comes back without ordering sees her set the cart alight, fireworks fill the screen, and delivery becomes free for that order. She shows it every time they come back, for as long as delivery is free; it is good for as many hours as her gift.</span></span>
                </label>
                <label class="flex items-start gap-2 mt-3">
                    <input type="checkbox" name="mascot_tour" value="1" class="mt-0.5" @checked($theme['mascot_tour'] ?? true)>
                    <span><span class="font-medium">She leads a shopper who has stopped</span><span class="block text-xs text-ink-700/60 mt-0.5">When the screen has stood still she asks why ("Ki holo, theme gele keno?"), opens the page below and makes delivery free there. Once a visit. On a product page she stays put and gives the free delivery where the shopper is, so nobody is pulled away from a piece they are looking at.</span></span>
                </label>
                <div class="mt-3 max-w-xs">
                    <label class="label text-xs">After an order used it, not again for (days)</label>
                    <input name="mascot_delivery_days" type="number" min="0" max="365" step="1" value="{{ $theme['mascot_delivery_days'] ?? 30 }}" class="input">
                    <p class="text-xs text-ink-700/60 mt-1">Counted from the order that had its delivery free, on that phone's browser. 0 gives it on every order. A shopper who has not ordered can always be given it.</p>
                </div>
                <p class="text-xs text-ink-700/60 mt-3 max-w-xl">
                    @if (free_shipping_threshold())
                        <strong>A bag of {{ money(free_shipping_threshold()) }} or more</strong> already has free delivery by the store's own rule, and she shows it with the fire and the fireworks the moment the bag gets there.
                    @else
                        The store has no "free delivery over" amount at the moment, so she has no big-bag fireworks to show.
                    @endif
                    The amount is <a href="{{ route('admin.settings') }}" class="text-gold-700 underline">Settings → Free delivery over</a>.
                </p>
                <div class="grid grid-cols-3 gap-3 mt-3 max-w-xl">
                    <div>
                        <label class="label text-xs">Still for (seconds)</label>
                        <input name="mascot_tour_seconds" type="number" min="8" max="600" step="1" value="{{ $theme['mascot_tour_seconds'] ?? 20 }}" class="input">
                    </div>
                    <div class="col-span-2">
                        <label class="label text-xs">Page she opens</label>
                        <input name="mascot_tour_url" type="text" maxlength="255" value="{{ $theme['mascot_tour_url'] ?? '' }}" placeholder="{{ parse_url((string) app(\App\Support\MascotDelivery::class)->tourUrl(), PHP_URL_PATH) ?: '/category/necklace' }}" class="input">
                    </div>
                </div>
                <p class="text-xs text-ink-700/60 mt-2">Leave the page blank for the premium necklace category. Write it as it appears after noychoy.com, starting with a slash.</p>
            </div>
            <div class="mt-3 max-w-xs">
                <label class="label text-xs">Her size (%)</label>
                <input name="mascot_size" type="number" min="50" max="200" step="1" value="{{ $theme['mascot_size'] ?? 100 }}" class="input">
                <p class="text-xs text-ink-700/60 mt-1">100 is her normal size. She already grows on wider phones and shrinks on narrow ones; this makes her bigger or smaller everywhere.</p>
            </div>
        </div>
        <div class="mt-4 max-w-xs">
            <label class="label">Low-stock threshold</label>
            <input name="low_stock_threshold" type="number" value="{{ $theme['low_stock_threshold'] }}" class="input">
        </div>

        <div class="mt-6 border-t border-ink-100 pt-4">
            <h3 class="font-medium text-sm">Delivery window</h3>
            <p class="text-xs text-ink-700/70 mt-0.5">
                Working days, counted from the order. Fridays are skipped automatically, so the
                date quoted is always one the courier actually works. The product page shows the
                nationwide window, because it does not know where the buyer is yet; the order
                confirmation uses whichever zone the customer picked.
            </p>
            <div class="grid sm:grid-cols-2 gap-4 mt-3 max-w-lg">
                <div>
                    <label class="label text-xs">Inside Dhaka — fastest (days)</label>
                    <input name="delivery_days_inside_min" type="number" min="0" max="60" value="{{ $theme['delivery_days_inside_min'] }}" class="input">
                </div>
                <div>
                    <label class="label text-xs">Inside Dhaka — slowest (days)</label>
                    <input name="delivery_days_inside_max" type="number" min="0" max="60" value="{{ $theme['delivery_days_inside_max'] }}" class="input">
                </div>
                <div>
                    <label class="label text-xs">Outside Dhaka — fastest (days)</label>
                    <input name="delivery_days_min" type="number" min="0" max="60" value="{{ $theme['delivery_days_min'] }}" class="input">
                </div>
                <div>
                    <label class="label text-xs">Outside Dhaka — slowest (days)</label>
                    <input name="delivery_days_max" type="number" min="0" max="60" value="{{ $theme['delivery_days_max'] }}" class="input">
                </div>
            </div>
        </div>
    </div>

    <!-- Gift orders -->
    <div class="card p-6" x-show="tab==='homepage'">
        <h2 class="font-semibold mb-1">Gift orders</h2>
        <p class="text-xs text-ink-700/60 mb-4">
            The “this is a gift” option at checkout. When a customer ticks it the order is flagged for
            your packing team (no price slip in the box) and their message is saved to the order, ready
            to print from the thank-you card panel on the order page.
        </p>

        <label class="flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2.5 text-sm mb-4">
            <input type="checkbox" name="gift_enabled" value="1" @checked($theme['gift_enabled'] ?? true)>
            Offer the gift option at checkout
        </label>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label">Checkbox label</label>
                <input name="gift_title" value="{{ $theme['gift_title'] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.gift_title') }}">
            </div>
            <div>
                <label class="label">Message field label</label>
                <input name="gift_message_label" value="{{ $theme['gift_message_label'] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.gift_message_label') }}">
            </div>
            <div class="sm:col-span-2">
                <label class="label">Explanation under the checkbox</label>
                <input name="gift_note" value="{{ $theme['gift_note'] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.gift_note') }}">
            </div>
            <div class="sm:col-span-2">
                <label class="label">Example message (placeholder)</label>
                <input name="gift_message_placeholder" value="{{ $theme['gift_message_placeholder'] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.gift_message_placeholder') }}">
            </div>
            <div>
                <label class="label">Note under the message box</label>
                <input name="gift_message_help" value="{{ $theme['gift_message_help'] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.gift_message_help') }}">
                <p class="text-xs text-ink-700/50 mt-1">Say how the message actually reaches the box — printed, hand-written, or tucked in with the invoice.</p>
            </div>
            <div>
                <label class="label">Character limit</label>
                <input name="gift_message_max" type="number" min="20" max="240" value="{{ $theme['gift_message_max'] ?? 100 }}" class="input">
                <p class="text-xs text-ink-700/50 mt-1">What fits on your card. Enforced in the browser and on the server.</p>
            </div>
        </div>
    </div>

    {{-- Footer --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Footer</h2>
        <p class="text-xs text-ink-700/60 mb-4">The Shop / Help / Contact columns fill automatically from your categories &amp; store details. Customise the rest here.</p>
        <div class="space-y-4">
            <div>
                <label class="label">Footer brand text</label>
                <input name="footer_brand" value="{{ $theme['footer_brand'] ?? '' }}" class="input" placeholder="{{ store_name() }}">
                <p class="text-xs text-ink-700/50 mt-1">The big heading in the footer. Leave empty to use your store name (set in <a href="{{ route('admin.settings') }}" class="text-gold-700 underline">Settings</a>).</p>
            </div>
            <div>
                <label class="label">About text</label>
                <textarea name="footer_about" rows="2" class="input" placeholder="Handpicked jewelry, delivered across Bangladesh…">{{ $theme['footer_about'] ?? '' }}</textarea>
            </div>
            <div>
                <div class="grid sm:grid-cols-2 gap-4">
                    @foreach(\App\Support\SocialLinks::PLATFORMS as $platform => $social)
                        @php $socialKey = \App\Support\SocialLinks::key($platform); @endphp
                        <div>
                            <label class="label" for="social-{{ $platform }}">{{ $social['field'] }}</label>
                            <input id="social-{{ $platform }}" name="{{ $socialKey }}" value="{{ old($socialKey, $theme[$socialKey] ?? '') }}" class="input" placeholder="{{ $social['placeholder'] }}">
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-ink-700/50 mt-1">Paste the link to each page, or just the @handle. Each one filled in shows as an icon in the footer and the phone menu; leave a box empty to hide that icon.</p>
            </div>
            <div>
                <label class="label">Copyright line</label>
                <input name="footer_copyright" value="{{ $theme['footer_copyright'] ?? '' }}" class="input" placeholder="© {{ date('Y') }} {{ store_name() }}. All rights reserved.">
            </div>

            {{-- Footer "Shop" categories (ordered; empty = show all top-level categories) --}}
            <div class="border-t border-ink-100 pt-4">
                @include('admin.partials._category-picker', [
                    'field' => 'footer_category_ids',
                    'label' => 'Footer “Shop” categories',
                    'help' => 'Pick exactly which categories appear in the footer Shop column, in order. Leave empty to auto-show your top-level categories.',
                    'selectedIds' => $theme['footer_category_ids'] ?? [],
                    'allCategories' => $allCategories,
                ])
            </div>

            {{-- Footer trust strip (reuses the editable trust badges) --}}
            <div class="border-t border-ink-100 pt-4">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="footer_show_trust" value="1" @checked($theme['footer_show_trust'] ?? false)> Show a trust strip in the footer</label>
                <p class="text-xs text-ink-700/50 mt-1">Displays your <strong>Trust badges</strong> (edited in the Storefront trust strip section) as a reassurance row above the footer columns.</p>
            </div>
        </div>
    </div>

    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Promises under the buy buttons</h2>
        <p class="text-xs text-ink-700/60 mb-4">Three lines on every product page, below Buy Now. Empty a line to leave it out.</p>
        <label class="flex items-center gap-2 text-sm mb-4"><input type="checkbox" name="trust_on_product" value="1" @checked($theme['trust_on_product'] ?? false)> Show them on product pages</label>
        <div class="grid sm:grid-cols-3 gap-4">
            @foreach(['trust_quality' => 'Quality', 'trust_returns' => 'Returns', 'trust_cod' => 'Payment'] as $trustKey => $trustLabel)
                <div><label class="label" for="{{ $trustKey }}">{{ $trustLabel }}</label><input id="{{ $trustKey }}" name="{{ $trustKey }}" maxlength="60" value="{{ $theme[$trustKey] ?? '' }}" class="input" placeholder="{{ config('theme.defaults.'.$trustKey) }}"></div>
            @endforeach
        </div>
    </div>

    {{-- Which tab leads (InfoTabs in Product.jsx) --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Product page: what opens first</h2>
        <p class="text-xs text-ink-700/60 mb-4">Description, Care and Reviews are tabs under each product. This one is open when a shopper arrives.</p>
        <label class="label" for="product-first-tab">Open first</label>
        <select id="product-first-tab" name="product_first_tab" class="input max-w-xs">
            <option value="description" @selected(($theme['product_first_tab'] ?? 'description') !== 'reviews')>Description</option>
            <option value="reviews" @selected(($theme['product_first_tab'] ?? 'description') === 'reviews')>Reviews, when the product has any</option>
        </select>
    </div>

    {{-- Product page points --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Product page points</h2>
        <p class="text-xs text-ink-700/60 mb-4">The “why buy from us” list beside the buy button on every product page. A category or a single product can replace it with its own list (edit the category or product). Remove every point to hide the list.</p>
        <label class="label">Heading</label>
        <input name="pdp_points_heading" value="{{ $theme['pdp_points_heading'] ?? '' }}" class="input mb-4" maxlength="80" placeholder="কেন আমাদের থেকে কিনবেন?">
        @include('admin.partials.pdp-points-editor', ['points' => $theme['pdp_points'] ?? [], 'scope' => 'store'])
    </div>

    {{-- Product page care instructions --}}
    <div class="card p-6" x-show="tab==='branding'">
        <h2 class="font-semibold mb-1">Product page care instructions</h2>
        <p class="text-xs text-ink-700/60 mb-4">Shown on every product page under the Details table, folded shut until a shopper taps <strong>Care instructions</strong>. A line starting with “- ” becomes a bullet, “## ” a heading, and a blank line starts a new paragraph. Leave it empty to hide the section.</p>
        <textarea name="pdp_care_text" rows="6" maxlength="2000" class="input font-mono text-xs">{{ $theme['pdp_care_text'] ?? '' }}</textarea>
    </div>

    {{-- Trust badges --}}
    <div class="card p-6" x-show="tab==='branding'" x-data="{ badges: @js(array_values($theme['trust_badges'] ?? config('theme.defaults.trust_badges', []))) }">
        <h2 class="font-semibold mb-1">Trust badges</h2>
        <p class="text-xs text-ink-700/60 mb-4">The reassurance strip shown in the footer and on the ad landing pages (the product page uses <strong>Product page points</strong> above). Add, remove or reorder freely — each badge has an icon, a title and an optional line of text.</p>
        <div class="space-y-3">
            <template x-for="(b, i) in badges" :key="i">
                <div class="flex gap-2 items-start">
                    <input :name="`trust_badges[${i}][icon]`" x-model="b.icon" list="storefront-icons" class="input w-40" placeholder="cash" maxlength="24">
                    <input :name="`trust_badges[${i}][title]`" x-model="b.title" class="input flex-1" placeholder="Title (e.g. Cash on delivery)">
                    <input :name="`trust_badges[${i}][text]`" x-model="b.text" class="input flex-1" placeholder="Subtext (optional)">
                    <button type="button" @click="badges.splice(i, 1)" class="text-red-500 px-2 text-xl leading-none" title="Remove">&times;</button>
                </div>
            </template>
        </div>
        <button type="button" @click="badges.push({icon:'check', title:'', text:''})" class="btn-outline mt-3 text-sm">+ Add badge</button>
        <p class="text-xs text-ink-700/50 mt-2">Tip: 3–4 badges look best. Icons are names from the site's own set — {{ implode(', ', \App\Support\StorefrontIcons::suggested()) }}… — so they match the rest of the storefront instead of being emoji.</p>
    </div>

    {{-- ── Thank-you cards ─────────────────────────────────────────────────
         The folded card (owner, 2026-11-29) has its own settings page; the old
         single-face designer that lived here is retired. --}}
    <div class="card p-6" x-show="tab==='cards'" id="cards">
        <h2 class="font-semibold mb-1">Thank-you card</h2>
        <p class="text-sm text-ink-700/70">
            The folded card (4 × 3.5 inch, six to an A4 sheet) — its quotes, care line, Facebook link and
            sign-off are set in <a href="{{ route('admin.orders.card-templates') }}" class="text-gold-700 underline">Orders → Thank-you card</a>.
        </p>
        <a href="{{ route('admin.orders.cards') }}" target="_blank" class="btn-outline mt-3 inline-block py-1.5 text-sm">Open print preview</a>
    </div>

    <div class="flex justify-end">
        <button class="btn-primary">Save appearance</button>
    </div>

    {{-- Floating save button — always reachable from anywhere on the page --}}
    <button type="submit"
        class="btn-primary fixed bottom-6 right-6 z-50 shadow-lg shadow-black/20 flex items-center gap-2 rounded-full px-5 py-3">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        Save
    </button>
</form>
@endsection
