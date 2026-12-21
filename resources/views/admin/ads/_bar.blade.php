{{-- The bar that floats under the header on both Meta ads tabs: Manage ⇄
     Analysis, the date range (presets, or a slider over the account's own
     spend), and on Analysis the campaign › ad set › ad picker. It stays on
     screen while the page scrolls, so the view can be changed from anywhere.

     $range, $timeline; on Analysis also $picker and $scope. --}}
@php
    $onAnalysis = request()->routeIs('admin.ads.analysis');
    $scope = $scope ?? null;
    $rangeQ = $range->queryParams();
    $scopeQ = $scope ? ['level' => $scope['type'], 'id' => $scope['id']] : [];
    $here = $onAnalysis ? route('admin.ads.analysis') : route('admin.ads.index');
    $presets = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'all' => 'Maximum'];

    // Where the slider's two handles start: the window on screen.
    $n = count($timeline);
    $index = fn (?\Illuminate\Support\Carbon $d, int $fallback) => $d === null ? $fallback
        : max(0, min($n - 1, (int) round(\Illuminate\Support\Carbon::parse($timeline[0]['d'], \App\Support\DateRange::timezone())->diffInDays($d->copy()->startOfDay(), false))));
    $lo = $index($range->start, 0);
    $hi = $index($range->end, $n - 1);
    $cur = ['campaign' => $scope['campaign_id'] ?? null, 'adset' => $scope['adset_id'] ?? null, 'ad' => ($scope['type'] ?? null) === 'ad' ? $scope['id'] : null];
@endphp

<style>
    .ads-bar { position: sticky; top: var(--ads-top, 4rem); z-index: 30; margin: -1rem -1rem 1rem; padding: .5rem 1rem; background: rgb(255 255 255 / .94); backdrop-filter: saturate(1.4) blur(10px); border-bottom: 1px solid #e4e6eb; }
    @media (min-width: 640px) { .ads-bar { margin: -1.5rem -1.5rem 1.25rem; padding: .625rem 1.5rem; } }
    .ads-bar-row { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
    .ads-seg { display: inline-flex; padding: .1875rem; border-radius: .625rem; background: #f0f2f5; }
    .ads-seg a { padding: .3125rem .75rem; border-radius: .5rem; font-size: .8125rem; font-weight: 600; color: #65676b; white-space: nowrap; }
    .ads-seg a[aria-current] { background: #fff; color: #1c1e21; box-shadow: 0 1px 2px rgb(0 0 0 / .12); }
    .ads-pick { display: inline-flex; align-items: center; gap: .375rem; max-width: 100%; min-width: 0; height: 2rem; padding: 0 .625rem; border: 1px solid #dfe1e6; border-radius: .625rem; background: #fff; font-size: .8125rem; font-weight: 500; color: #1c1e21; white-space: nowrap; }
    .ads-pick:hover { border-color: #b8bcc4; }
    .ads-pick.is-set { border-color: var(--app-accent, #0866ff); background: var(--app-accent-soft, #ebf5ff); color: #0a4fc2; }
    .ads-pick.is-open { border-color: var(--app-accent, #0866ff); box-shadow: 0 0 0 3px rgb(8 102 255 / .15); }
    .ads-pick small { font-size: .6875rem; font-weight: 500; color: #8a8d91; }
    .ads-pick.is-set small { color: #4b79c9; }
    .ads-pick span { overflow: hidden; text-overflow: ellipsis; max-width: 11rem; }
    .ads-pick svg { width: .875rem; height: .875rem; flex: none; opacity: .6; }
    .ads-crumb { color: #b8bcc4; font-size: .875rem; }
    /* On a phone the three pickers take one row of their own that slides sideways, so the bar stays two rows tall. */
    .ads-picks { order: 3; flex: 0 0 100%; display: flex; align-items: center; gap: .5rem; overflow-x: auto; padding: 3px; margin: -3px; scrollbar-width: none; }
    .ads-picks::-webkit-scrollbar { display: none; }
    .ads-picks > div { flex: none; }
    @media (min-width: 640px) { .ads-picks { display: contents; } .ads-picks > div { flex: initial; } }
    .ads-panel { position: absolute; top: calc(100% + .375rem); left: 1rem; right: 1rem; z-index: 31; max-width: 30rem; border: 1px solid #dfe1e6; border-radius: .875rem; background: #fff; box-shadow: 0 12px 32px rgb(0 0 0 / .16); overflow: hidden; }
    @media (min-width: 640px) { .ads-panel { left: 1.5rem; right: auto; width: 30rem; } .ads-panel.is-right { left: auto; right: 1.5rem; } }
    .ads-panel-list { max-height: min(22rem, 55vh); overflow-y: auto; overscroll-behavior: contain; }
    .ads-opt { display: flex; align-items: center; gap: .625rem; width: 100%; padding: .5rem .75rem; text-align: left; font-size: .8125rem; color: #1c1e21; }
    .ads-opt:hover, .ads-opt:focus-visible { background: #f0f2f5; outline: none; }
    .ads-opt.is-current { background: var(--app-accent-soft, #ebf5ff); font-weight: 600; }
    .ads-opt img, .ads-opt .ads-noimg { width: 1.75rem; height: 1.75rem; border-radius: .375rem; object-fit: cover; background: #f0f2f5; flex: none; }
    .ads-dot { width: .5rem; height: .5rem; border-radius: 9999px; background: #c4c8cf; flex: none; }
    .ads-dot.is-on { background: #1f9d55; }
    .ads-busy { position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; overflow: hidden; }
    .ads-busy::after { content: ""; position: absolute; inset: 0; width: 40%; background: var(--app-accent, #0866ff); animation: ads-busy 1s ease-in-out infinite; }
    @keyframes ads-busy { from { transform: translateX(-100%); } to { transform: translateX(250%); } }

    /* The date slider: two range inputs laid over the spend bars. */
    .ads-brush { position: relative; height: 3.5rem; margin: 0 .5625rem; }
    .ads-brush svg { position: absolute; inset: 0; width: 100%; height: 100%; }
    .ads-brush-sel { position: absolute; top: 0; bottom: 0; border-radius: .25rem; background: rgb(8 102 255 / .12); border-left: 2px solid var(--app-accent, #0866ff); border-right: 2px solid var(--app-accent, #0866ff); pointer-events: none; }
    .ads-range { position: relative; height: 1.5rem; margin-top: -.375rem; }
    .ads-range input { position: absolute; inset: 0; width: 100%; margin: 0; background: none; pointer-events: none; -webkit-appearance: none; appearance: none; }
    .ads-range input::-webkit-slider-runnable-track { height: .25rem; background: transparent; }
    .ads-range input::-moz-range-track { height: .25rem; background: transparent; }
    .ads-range input::-webkit-slider-thumb { -webkit-appearance: none; pointer-events: auto; width: 1.125rem; height: 1.125rem; margin-top: -.4375rem; border-radius: 9999px; background: #fff; border: 2px solid var(--app-accent, #0866ff); box-shadow: 0 1px 3px rgb(0 0 0 / .3); cursor: ew-resize; }
    .ads-range input::-moz-range-thumb { pointer-events: auto; width: .875rem; height: .875rem; border-radius: 9999px; background: #fff; border: 2px solid var(--app-accent, #0866ff); box-shadow: 0 1px 3px rgb(0 0 0 / .3); cursor: ew-resize; }
    .ads-range input:focus-visible::-webkit-slider-thumb { box-shadow: 0 0 0 4px rgb(8 102 255 / .25); }
    .ads-range-track { position: absolute; left: .5625rem; right: .5625rem; top: .625rem; height: .25rem; border-radius: 9999px; background: #e4e6eb; }
    .ads-chipbtn { border-radius: .5rem; border: 1px solid #e4e6eb; background: #fff; padding: .25rem .5rem; font-size: .75rem; font-weight: 500; color: #4b4f56; white-space: nowrap; }
    .ads-chipbtn:hover { border-color: #b8bcc4; color: #1c1e21; }
    .ads-chipbtn.is-current { background: #1c1e21; border-color: #1c1e21; color: #fff; }
    @media (prefers-reduced-motion: reduce) { .ads-busy::after { animation: none; width: 100%; } }
</style>

<div class="ads-bar" x-data="adsBar(@js([
        'here' => $here,
        'range' => $rangeQ,
        'scope' => $scopeQ,
        'days' => $timeline,
        'lo' => $lo,
        'hi' => $hi,
        'lists' => $onAnalysis ? ($picker ?? null) : null,
        'cur' => $cur,
    ]))" x-init="place()" @scroll.window.passive="place()" @resize.window.passive="place()"
     @keydown.escape.window="open = null" @click.outside="open = null">
    <div class="ads-bar-row">
        <nav class="ads-seg" aria-label="Meta ads views">
            <a href="{{ route('admin.ads.index', $rangeQ) }}" @if(! $onAnalysis) aria-current="page" @endif @click="busy = true">Manage</a>
            <a href="{{ route('admin.ads.analysis', $rangeQ + $scopeQ) }}" @if($onAnalysis) aria-current="page" @endif @click="busy = true">Analysis</a>
        </nav>

        {{-- Campaign › ad set › ad. Picking one narrows the whole page to it. --}}
        @if($onAnalysis && ($picker ?? null))
            <div class="ads-picks">
            <template x-for="(level, i) in ['campaign', 'adset', 'ad']" :key="level">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="ads-crumb" x-show="i > 0" aria-hidden="true">›</span>
                    <button type="button" class="ads-pick" :class="{ 'is-set': cur[level], 'is-open': open === level }"
                            @click="toggle(level)" :aria-expanded="open === level" aria-haspopup="listbox">
                        <small x-text="{ campaign: 'Campaign', adset: 'Ad set', ad: 'Ad' }[level]"></small>
                        <span x-text="chosen(level)"></span>
                        <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                    </button>
                </div>
            </template>
            @if($scope)
                <a href="{{ route('admin.ads.analysis', $rangeQ) }}" class="shrink-0 text-xs font-medium text-[var(--app-accent,#0866ff)] hover:underline" @click="busy = true">Clear</a>
            @endif
            </div>
        @endif

        <div class="ml-auto flex items-center gap-2">
            <button type="button" class="ads-pick" :class="{ 'is-open': open === 'dates' }" @click="toggle('dates')" :aria-expanded="open === 'dates'">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                <span>{{ $range->label }}</span>
                <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
            </button>
            <a href="{{ $here.'?'.http_build_query($rangeQ + $scopeQ + ['refresh' => 1]) }}" class="ads-pick" title="Read Meta again now" aria-label="Refresh from Meta" @click="busy = true">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992V4.356M2.985 19.644v-4.992h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182"/></svg>
                <span class="hidden sm:inline">Refresh</span>
            </a>
        </div>
    </div>

    {{-- One level's list, with a search box. --}}
    @if($onAnalysis && ($picker ?? null))
        <div class="ads-panel" x-show="['campaign', 'adset', 'ad'].includes(open)" x-cloak x-transition.opacity.duration.120ms role="listbox">
            <div class="border-b border-ink-100 p-2">
                <label class="sr-only" for="ads-scope-q">Search by name</label>
                <input id="ads-scope-q" type="search" x-model="q" x-ref="q" class="input w-full py-1.5 text-sm" autocomplete="off"
                       :placeholder="'Search ' + ({ campaign: 'campaigns', adset: 'ad sets', ad: 'ads' }[open] || '')"
                       @keydown.enter.prevent="first()">
            </div>
            <div class="ads-panel-list">
                <button type="button" class="ads-opt" :class="{ 'is-current': ! cur[open] }" @click="go(open, null)">
                    <span class="ads-dot" style="visibility: hidden"></span>
                    <span class="min-w-0 flex-1" x-text="'All ' + ({ campaign: 'campaigns', adset: 'ad sets', ad: 'ads' }[open] || '') + (open !== 'campaign' && parentName(open) ? ' in “' + parentName(open) + '”' : '')"></span>
                </button>
                <template x-for="o in options()" :key="o.id">
                    <button type="button" class="ads-opt" :class="{ 'is-current': cur[open] === o.id }" @click="go(open, o.id)">
                        <span class="ads-dot" :class="{ 'is-on': o.status === 'ACTIVE' }" :title="o.status === 'ACTIVE' ? 'Running' : 'Not running'"></span>
                        <template x-if="open === 'ad'">
                            <span style="display: contents"><img x-show="o.thumb" :src="o.thumb" alt="" loading="lazy" referrerpolicy="no-referrer"><span x-show="! o.thumb" class="ads-noimg"></span></span>
                        </template>
                        <span class="min-w-0 flex-1 break-words" x-text="o.name"></span>
                        <span class="shrink-0 text-xs tabular-nums text-ink-700/60" x-text="o.spend > 0 ? '৳' + Number(o.spend).toLocaleString() : '—'" title="Spent in this period, before VAT"></span>
                    </button>
                </template>
                <p class="px-3 py-3 text-xs text-ink-700/60" x-show="options().length === 0">Nothing by that name.</p>
            </div>
        </div>
    @endif

    {{-- Dates: presets, or slide the two handles over the account's spend. --}}
    <div class="ads-panel is-right" x-show="open === 'dates'" x-cloak x-transition.opacity.duration.120ms>
        <div class="p-3">
            <div class="flex flex-wrap gap-1.5">
                @foreach($presets as $key => $label)
                    <button type="button" class="ads-chipbtn {{ $range->key === $key ? 'is-current' : '' }}" @click="preset('{{ $key }}')">{{ $label }}</button>
                @endforeach
            </div>

            <div class="mt-3 flex items-baseline justify-between gap-2">
                <p class="text-xs font-semibold text-ink-900">Custom range</p>
                <p class="text-xs tabular-nums text-ink-700/70"><b class="font-semibold text-ink-900" x-text="label(from) + ' – ' + label(to)"></b> · <span x-text="count + (count === 1 ? ' day' : ' days')"></span> · <span x-text="'৳' + sum.toLocaleString() + ' spent'"></span></p>
            </div>
            <div class="mt-2 ads-brush" aria-hidden="true">
                <svg viewBox="0 0 {{ $n }} 40" preserveAspectRatio="none"><path :d="bars" fill="#bcd4ff"/></svg>
                <div class="ads-brush-sel" :style="'left:' + (lo / days.length * 100) + '%; right:' + ((days.length - 1 - hi) / days.length * 100) + '%'"></div>
            </div>
            <div class="ads-range">
                <div class="ads-range-track"></div>
                <input type="range" min="0" :max="days.length - 1" step="1" x-model.number="a" aria-label="Start of the range" :aria-valuetext="label(from)">
                <input type="range" min="0" :max="days.length - 1" step="1" x-model.number="b" aria-label="End of the range" :aria-valuetext="label(to)">
            </div>
            <div class="flex justify-between text-[10px] tabular-nums text-ink-700/50"><span x-text="label(days[0].d, true)"></span><span>today</span></div>

            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="text-[11px] text-ink-700/60">Up to the right handle:</span>
                @foreach([3, 7, 14, 30, 60, 90] as $len)
                    <button type="button" class="ads-chipbtn" x-show="days.length >= {{ $len }}" @click="last({{ $len }})">{{ $len }} days</button>
                @endforeach
            </div>
            <div class="mt-3 flex flex-wrap items-end gap-2">
                <label class="text-[11px] text-ink-700/60">From<input type="date" class="input mt-0.5 block py-1 text-xs" :value="from" :min="days[0].d" :max="days[days.length - 1].d" @change="pick('a', $event.target.value)"></label>
                <label class="text-[11px] text-ink-700/60">To<input type="date" class="input mt-0.5 block py-1 text-xs" :value="to" :min="days[0].d" :max="days[days.length - 1].d" @change="pick('b', $event.target.value)"></label>
                <button type="button" class="btn-primary ml-auto px-4 py-1.5 text-xs" @click="apply()">Show this range</button>
            </div>
        </div>
    </div>

    <div class="ads-busy" x-show="busy" x-cloak aria-hidden="true"></div>
    <p class="sr-only" role="status" x-text="busy ? 'Reading Meta…' : ''"></p>
</div>

@once
<script>
    window.adsBar = (cfg) => ({
        open: null, q: '', busy: false,
        days: cfg.days, a: cfg.lo, b: cfg.hi,
        lists: cfg.lists, cur: cfg.cur,

        // Sit right under the admin header, whatever height it has just now
        // (on a phone its title row slides away as the page scrolls).
        place() {
            const h = document.querySelector('header.app-header');
            if (h) this.$el.style.setProperty('--ads-top', Math.max(0, Math.round(h.getBoundingClientRect().bottom)) + 'px');
        },
        toggle(what) {
            this.open = this.open === what ? null : what;
            this.q = '';
            if (this.open && this.open !== 'dates') this.$nextTick(() => this.$refs.q && this.$refs.q.focus({ preventScroll: true }));
        },
        visit(params) {
            this.busy = true;
            this.open = null;
            const u = new URL(cfg.here, window.location.origin);
            Object.entries(params).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') u.searchParams.set(k, v); });
            window.location.href = u.toString();
        },

        // ── Campaign › ad set › ad ──
        list(level) { return this.lists ? this.lists[{ campaign: 'campaigns', adset: 'adsets', ad: 'ads' }[level]] : []; },
        find(level, id) { return this.list(level).find((x) => x.id === id) || null; },
        chosen(level) {
            const hit = this.cur[level] ? this.find(level, this.cur[level]) : null;
            return hit ? hit.name : 'All';
        },
        parentName(level) {
            const up = level === 'ad' ? (this.cur.adset ? ['adset', this.cur.adset] : (this.cur.campaign ? ['campaign', this.cur.campaign] : null))
                : (level === 'adset' && this.cur.campaign ? ['campaign', this.cur.campaign] : null);
            const hit = up ? this.find(up[0], up[1]) : null;
            return hit ? hit.name : '';
        },
        options() {
            if (! ['campaign', 'adset', 'ad'].includes(this.open)) return [];
            const q = this.q.trim().toLowerCase();
            return this.list(this.open).filter((x) => {
                if (this.open !== 'campaign' && this.cur.campaign && x.campaign_id !== this.cur.campaign) return false;
                if (this.open === 'ad' && this.cur.adset && x.adset_id !== this.cur.adset) return false;
                return ! q || x.name.toLowerCase().includes(q) || x.id.includes(q);
            });
        },
        first() { const o = this.options()[0]; if (o) this.go(this.open, o.id); },
        go(level, id) {
            // "All" at a level steps back to whatever is chosen above it.
            let scope = {};
            if (id) scope = { level, id };
            else if (level === 'ad' && this.cur.adset) scope = { level: 'adset', id: this.cur.adset };
            else if (level !== 'campaign' && this.cur.campaign) scope = { level: 'campaign', id: this.cur.campaign };
            this.visit({ ...cfg.range, ...scope });
        },

        // ── Dates ──
        get lo() { return Math.min(this.a, this.b); },
        get hi() { return Math.max(this.a, this.b); },
        get from() { return this.days[this.lo].d; },
        get to() { return this.days[this.hi].d; },
        get count() { return this.hi - this.lo + 1; },
        get sum() { let t = 0; for (let i = this.lo; i <= this.hi; i++) t += this.days[i].s; return Math.round(t); },
        get bars() {
            const max = Math.max(1, ...this.days.map((d) => d.s));
            return this.days.map((d, i) => { const h = Math.max(d.s > 0 ? 1 : 0, d.s / max * 38); return 'M' + (i + .1) + ' 40v-' + h.toFixed(1) + 'h.8v' + h.toFixed(1) + 'z'; }).join('');
        },
        label(iso, year = false) {
            const d = new Date(iso + 'T00:00:00');
            return d.toLocaleDateString('en-GB', year ? { day: 'numeric', month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' });
        },
        last(n) { const end = this.hi; this.b = end; this.a = Math.max(0, end - n + 1); },
        pick(which, iso) {
            const i = this.days.findIndex((d) => d.d === iso);
            if (i >= 0) this[which] = i;
        },
        preset(key) { this.visit({ period: key, ...cfg.scope }); },
        apply() { this.visit({ period: 'custom', from: this.from, to: this.to, ...cfg.scope }); },
    });
</script>
@endonce
