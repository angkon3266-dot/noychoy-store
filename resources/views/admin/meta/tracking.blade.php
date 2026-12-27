@extends('layouts.admin')
@section('title', 'Meta Tracking')
@section('heading', 'Marketing')

@php
    $pixelId = $snapshot['pixel_id'] ?? null;
    $badge = fn ($on) => $on ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700';
    $dedupActive = $pixelEnabled && $capiEnabled;
@endphp

@section('content')
<div class="max-w-5xl space-y-6"
     x-data="metaTracking({
        testBase: @js(url('admin/meta/tracking/test')),
        diagnosticsUrl: @js(route('admin.meta.tracking.diagnostics')),
        validateUrl: @js(route('admin.meta.tracking.validate-token')),
        liveUrl: @js(route('admin.meta.tracking.live')),
        pixelId: @js($pixelId),
        pixelEnabled: @js($pixelEnabled),
        recent: @js($recent),
     })">
    @include('admin.meta._nav')

    {{-- ── Delivery failure ────────────────────────────────────────────────────
         While the last send failed and nothing has gone through since. The
         cards below only say the API is switched on, which stays true through
         an expired token. --}}
    @if($capiFailure && $capiFailure['ongoing'])
        <div class="rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm space-y-1.5">
            <p><strong>Server events are not reaching Meta.</strong>
                The last one failed {{ $capiFailure['at']->diffForHumans() }} —
                {{ $capiFailure['event'] }}, {{ $capiFailure['status'] ? 'HTTP '.$capiFailure['status'] : 'no answer from Meta' }}:
                <span class="break-words">{{ $capiFailure['error'] }}</span></p>
            <p>{{ $capiFailure['advice'] }}</p>
            <p class="text-xs">
                {{ $lastEventSent ? 'The last event Meta accepted was '.\Illuminate\Support\Carbon::parse($lastEventSent)->diffForHumans().'.' : 'Meta has not accepted an event yet.' }}
                Every failure is logged in <code>storage/logs/meta-debug-{{ $capiFailure['at']->format('Y-m-d') }}.log</code>@if($capiFailure['fbtrace_id']) · fbtrace_id <code>{{ $capiFailure['fbtrace_id'] }}</code>@endif
            </p>
        </div>
    @endif

    {{-- ── Status cards ─────────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="card p-4">
            <div class="text-xs text-ink-700/50">Browser Pixel</div>
            <div class="mt-1"><span class="badge {{ $badge($pixelEnabled) }}">{{ $pixelEnabled ? 'Active' : 'Off' }}</span></div>
            <div class="text-xs text-ink-700/40 mt-1">{{ $pixelId ?: 'No Pixel ID' }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-ink-700/50">Conversions API</div>
            <div class="mt-1"><span class="badge {{ $badge($capiEnabled) }}">{{ $capiEnabled ? 'Active' : 'Off' }}</span></div>
            <div class="text-xs text-ink-700/40 mt-1">{{ ($snapshot['has_capi_token'] ?? false) ? 'Dedicated token' : 'System-user token' }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-ink-700/50">Deduplication</div>
            <div class="mt-1"><span class="badge {{ $badge($dedupActive) }}">{{ $dedupActive ? 'Active' : 'Inactive' }}</span></div>
            <div class="text-xs text-ink-700/40 mt-1">Shared <code>event_id</code></div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-ink-700/50">Last event sent</div>
            <div class="text-lg font-semibold mt-1">{{ $lastEventSent ? \Illuminate\Support\Carbon::parse($lastEventSent)->diffForHumans(null, true) : '—' }}</div>
            @if($capiFailure)
                <div class="text-xs mt-1 {{ $capiFailure['ongoing'] ? 'text-red-700' : 'text-ink-700/40' }}">Last failure {{ $capiFailure['at']->diffForHumans() }}</div>
            @endif
        </div>
    </div>

    {{-- ── What Meta received ──────────────────────────────────────────────────
         The only view of the storefront Pixel this admin has: the Pixel runs in
         shoppers' browsers and reports straight to Meta, so these are Meta's own
         counts, fetched after the page loads (see MetaReceivedEvents). --}}
    <div class="card p-5">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-2">
            <h3 class="font-semibold">What Meta received from the store — last 24 hours</h3>
            <span class="text-xs text-ink-700/50" x-show="live && live.ok">Meta’s own figures · checked <span x-text="live && new Date(live.fetched_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })"></span></span>
        </div>
        <p x-show="liveLoading" class="text-sm text-ink-700/50">Asking Meta…</p>
        <p x-show="live && !live.ok" class="text-sm text-amber-700" x-text="live && live.error"></p>
        <template x-if="live && live.ok">
            <div>
                <p x-show="live.browser_total > 0" class="text-sm text-green-700 mb-3">
                    <x-admin.icon name="check" /> The browser Pixel is reaching Meta. Latest hour with browser events:
                    <span class="font-medium" x-text="hourRange(live.last_browser_hour)"></span>.
                </p>
                <p x-show="live.browser_total === 0" class="text-sm text-red-700 mb-3">
                    <x-admin.icon name="cross" /> Meta received no browser Pixel events in the last 24 hours<span x-show="live.server_total > 0"> — only the server’s copies</span>.
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-ink-700/50 border-b border-ink-100">
                            <tr><th class="py-1.5 pr-3">Event</th><th class="pr-3">From shoppers’ browsers (Pixel)</th><th class="pr-3">From the server (Conversions API)</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="row in live.events" :key="row.event">
                                <tr class="border-b border-ink-50">
                                    <td class="py-1.5 pr-3 font-medium" x-text="row.event"></td>
                                    <td class="pr-3" x-text="row.browser.toLocaleString()"></td>
                                    <td class="pr-3" x-text="row.server.toLocaleString()"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-ink-700/50 mt-2">Meta publishes each hour about an hour late. Most events arrive from both sides and Meta merges each pair on its event ID, so the columns count copies received, not separate shoppers. The server sends its own copy of PageView too (since 25 Oct 2026), under the Pixel’s event ID. It never sends Search, so the few server copies Meta shows for Search reach it through Meta’s own forwarding, not from here.</p>
            </div>
        </template>
    </div>

    {{-- ── Settings ─────────────────────────────────────────────────────────── --}}
    <form method="POST" action="{{ route('admin.meta.tracking.save') }}" class="card p-5 space-y-5">
        @csrf

        <div>
            <h3 class="font-semibold mb-1">Browser Pixel</h3>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pixel_enabled" value="1" @checked($snapshot['pixel_enabled'] ?? true)> Enable browser Pixel</label>
            <div class="grid sm:grid-cols-2 gap-3 mt-3">
                <div><label class="label">Pixel ID</label><input name="pixel_id" value="{{ old('pixel_id', $pixelId) }}" class="input" placeholder="e.g. 1111111111"></div>
                <label class="flex items-center gap-2 text-sm mt-6"><input type="checkbox" name="advanced_matching" value="1" @checked($advancedMatching)> Advanced Matching</label>
            </div>
            <p class="label mt-3">Events</p>
            <div class="grid sm:grid-cols-3 gap-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="track_pageview" value="1" @checked($snapshot['track_pageview'] ?? true)> PageView</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="track_viewcontent" value="1" @checked($snapshot['track_viewcontent'] ?? true)> ViewContent</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="track_search" value="1" @checked($snapshot['track_search'] ?? true)> Search</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="track_addtocart" value="1" @checked($snapshot['track_addtocart'] ?? true)> AddToCart</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="track_initiatecheckout" value="1" @checked($snapshot['track_initiatecheckout'] ?? true)> InitiateCheckout</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="track_purchase" value="1" @checked($snapshot['track_purchase'] ?? true)> Purchase</label>
            </div>
        </div>

        <div class="border-t border-ink-100 pt-4">
            <h3 class="font-semibold mb-1">Conversions API</h3>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="capi_enabled" value="1" @checked($capiEnabled)> Enable Conversions API (server-side)</label>
            <div class="grid sm:grid-cols-2 gap-3 mt-3">
                <div>
                    <label class="label">CAPI Access Token</label>
                    <input type="password" name="capi_token" class="input" autocomplete="off"
                           placeholder="{{ ($snapshot['has_capi_token'] ?? false) ? '•••••••• (saved — leave blank to keep)' : 'Leave blank to reuse the System User token' }}">
                    <p class="text-xs text-ink-700/50 mt-1">Stored encrypted (AES-256). Blank reuses the System User token.</p>
                </div>
                <div><label class="label">Test Event Code <span class="text-ink-700/40">(needed by the Test events panel — copy it from Events Manager → Test events)</span></label><input name="test_event_code" value="{{ old('test_event_code', $testEventCode) }}" class="input" placeholder="TEST12345"></div>
                <div>
                    <label class="label">Store country <span class="text-ink-700/40">(optional)</span></label>
                    <select name="country" class="input">
                        <option value="">— Don’t send —</option>
                        @foreach($countries as $code => $label)
                            <option value="{{ $code }}" @selected(old('country', $country) === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-ink-700/50 mt-1">Sent as <code>user_data.country</code> on server events, which lifts match quality on orders. Leave unset if your buyers aren’t in one country — a wrong country matches nobody.</p>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-3">
                <button type="button" @click="validate()" class="btn-outline text-sm" :disabled="tokenLoading">
                    <span x-show="!tokenLoading">Validate token</span><span x-show="tokenLoading">Validating…</span>
                </button>
                <template x-if="tokenInfo">
                    <span class="text-sm" :class="tokenInfo.valid ? 'text-green-700' : 'text-red-700'">
                        <span x-show="tokenInfo.valid"><x-admin.icon name="check" /> Valid<span x-show="tokenInfo.expires_at"> · expires <span x-text="new Date(tokenInfo.expires_at*1000).toISOString().slice(0,10)"></span></span></span>
                        <span x-show="!tokenInfo.valid"><x-admin.icon name="cross" /> <span x-text="tokenInfo.error || 'Invalid'"></span></span>
                    </span>
                </template>
            </div>
        </div>

        <div class="border-t border-ink-100 pt-3">
            <button class="btn-primary">Save tracking settings</button>
        </div>
    </form>

    {{-- ── Deduplication strategy ───────────────────────────────────────────── --}}
    <div class="card p-5 text-sm space-y-1.5">
        <h3 class="font-semibold mb-1">Deduplication</h3>
        <p>Browser Pixel: <span class="badge {{ $badge($pixelEnabled) }}">{{ $pixelEnabled ? 'On' : 'Off' }}</span></p>
        <p>Conversions API: <span class="badge {{ $badge($capiEnabled) }}">{{ $capiEnabled ? 'On' : 'Off' }}</span></p>
        <p>Deduplication: <span class="badge {{ $badge($dedupActive) }}">{{ $dedupActive ? 'Active' : 'Inactive' }}</span></p>
        <p class="text-ink-700/60 mt-2">Event ID strategy: a single <code>event_id</code> is generated server-side (or in JS for AddToCart) and sent by <strong>both</strong> the browser Pixel (<code>fbq(..., {eventID})</code>) and the Conversions API. <code>content_ids</code> use the catalog <code>retailer_id</code> (<code>prod-&lt;id&gt;</code>). Meta collapses the two into one event.</p>
    </div>

    {{-- ── Test events ──────────────────────────────────────────────────────── --}}
    <div class="card p-5">
        <h3 class="font-semibold mb-1">Test events</h3>
        <p class="text-xs text-ink-700/50 mb-3">Sends one sample Conversions API event carrying your Test Event Code, so it lands in Events Manager → Test events and never in the real dataset. Nothing is fired from this browser: a Pixel event cannot be marked as a test, and a sample purchase from here would count as a real sale — Meta then reports "all Purchase events send the same price" and drops the fake product from the catalogue match rate.</p>
        <div class="flex flex-wrap gap-2">
            @foreach(['PageView','ViewContent','Search','AddToCart','InitiateCheckout','Purchase'] as $ev)
                <button type="button" @click="test('{{ $ev }}')" class="btn-outline text-sm" :disabled="busy==='{{ $ev }}'">
                    <span x-show="busy!=='{{ $ev }}'">Send {{ $ev }}</span><span x-show="busy==='{{ $ev }}'">Sending…</span>
                </button>
            @endforeach
        </div>

        <template x-if="result">
            <div class="mt-4 rounded-lg border p-3 text-sm" :class="result.ok ? 'border-green-300 bg-green-50' : 'border-red-300 bg-red-50'">
                <div class="grid sm:grid-cols-2 gap-x-6 gap-y-1">
                    <div>Event: <span class="font-medium" x-text="result.event"></span></div>
                    <div>HTTP Status: <span class="font-medium" x-text="result.status"></span></div>
                    <div class="sm:col-span-2 break-all">Event ID: <code x-text="result.event_id"></code></div>
                    <div>Channel: Conversions API, test code only</div>
                    <div>Response time: <span x-text="result.ms + ' ms'"></span></div>
                    <div x-show="result.test_event_code">Test code: <span x-text="result.test_event_code"></span></div>
                    <div x-show="result.error" class="sm:col-span-2 text-red-700">Error: <span x-text="result.error"></span></div>
                </div>
                <details class="mt-2"><summary class="cursor-pointer text-ink-700/60">Meta response</summary>
                    <pre class="mt-1 text-xs bg-white/70 rounded p-2 overflow-x-auto" x-text="JSON.stringify(result.body, null, 2)"></pre>
                </details>
            </div>
        </template>
    </div>

    {{-- ── Test event log ──────────────────────────────────────────────────────
         Only the samples sent from the panel above. It had Pixel and Dedup
         columns from when this page also fired the browser Pixel; since that
         stopped (2026-09-08) they could never tick, and on 2026-09-27 the owner
         read them as the storefront Pixel being dead. --}}
    <div class="card p-5">
        <div class="flex items-center justify-between gap-3 flex-wrap mb-1">
            <h3 class="font-semibold">Test event log</h3>
            <div class="flex gap-2 text-sm">
                <select x-model="filterEvent" class="input py-1 text-sm">
                    <option value="">All events</option>
                    @foreach(['PageView','ViewContent','Search','AddToCart','InitiateCheckout','Purchase'] as $ev)<option>{{ $ev }}</option>@endforeach
                </select>
                <select x-model="filterStatus" class="input py-1 text-sm">
                    <option value="">Any status</option>
                    <option value="ok">Success</option>
                    <option value="fail">Failed</option>
                </select>
            </div>
        </div>
        <p class="text-xs text-ink-700/50 mb-3">Samples sent from the Test events panel above, from the server only. Nothing is fired from this browser, so this log says nothing about the Pixel on your store — for that, see “What Meta received” at the top.</p>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-ink-700/50 border-b border-ink-100">
                    <tr><th class="py-1.5 pr-3">Event</th><th class="pr-3">Event ID</th><th class="pr-3">SKU</th><th class="pr-3">Sent to Meta</th><th class="pr-3">HTTP</th><th class="pr-3">When</th></tr>
                </thead>
                <tbody>
                    <template x-for="(e, i) in filteredRecent" :key="i">
                        <tr class="border-b border-ink-50">
                            <td class="py-1.5 pr-3 font-medium" x-text="e.event"></td>
                            <td class="pr-3"><code class="text-[11px]" x-text="(e.event_id||'').slice(0,18)+'…'"></code></td>
                            <td class="pr-3" x-text="e.sku"></td>
                            <td class="pr-3" x-text="e.ok ? '✅' : '❌'"></td>
                            <td class="pr-3" x-text="e.status"></td>
                            <td class="pr-3 text-ink-700/50" x-text="new Date(e.at).toLocaleString()"></td>
                        </tr>
                    </template>
                    <template x-if="!filteredRecent.length"><tr><td colspan="6" class="py-3 text-ink-700/40">No test events sent yet.</td></tr></template>
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Diagnostics + health score ───────────────────────────────────────── --}}
    <div class="card p-5">
        <div class="flex items-center justify-between gap-3 mb-3">
            <h3 class="font-semibold">Meta diagnostics</h3>
            <button type="button" @click="runDiagnostics()" class="btn-primary text-sm" :disabled="diagLoading">
                <span x-show="!diagLoading">Run diagnostics</span><span x-show="diagLoading">Running…</span>
            </button>
        </div>

        <template x-if="diag">
            <div>
                <div class="flex items-center gap-3 mb-3">
                    <div class="text-3xl font-bold" :class="diag.score>=80 ? 'text-green-600' : (diag.score>=50 ? 'text-amber-600' : 'text-red-600')" x-text="diag.score + '%'"></div>
                    <div class="flex-1 h-2 rounded-full bg-ink-100 overflow-hidden">
                        <div class="h-full rounded-full" :class="diag.score>=80 ? 'bg-green-500' : (diag.score>=50 ? 'bg-amber-500' : 'bg-red-500')" :style="`width:${diag.score}%`"></div>
                    </div>
                    <div class="text-xs text-ink-700/50">API <span x-text="diag.api_version"></span></div>
                </div>
                <ul class="space-y-1.5 text-sm">
                    <template x-for="c in diag.checks" :key="c.key">
                        <li class="flex items-start gap-2">
                            <span x-text="c.ok===true ? '🟢' : (c.ok===false ? '🔴' : '⚪')"></span>
                            <div>
                                <span class="font-medium" x-text="c.label"></span>
                                <span class="text-ink-700/50" x-show="c.detail"> — <span x-text="c.detail"></span></span>
                                <div class="text-xs text-amber-700" x-show="c.ok===false && c.fix" x-text="'Fix: ' + c.fix"></div>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
        <p x-show="!diag" class="text-sm text-ink-700/50">Click <strong>Run diagnostics</strong> to test Graph API, Catalog, Feed, Pixel, CAPI, Queue, Token and Webhook live.</p>
    </div>
</div>

{{-- No Pixel loader on this page: the admin panel must never be an event source. --}}

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('metaTracking', (cfg) => ({
            ...cfg,
            csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
            busy: '',
            result: null,
            recent: cfg.recent || [],
            filterEvent: '',
            filterStatus: '',
            tokenInfo: null,
            tokenLoading: false,
            diag: null,
            diagLoading: false,
            live: null,
            liveLoading: false,

            init() { this.loadLive(); },

            async loadLive() {
                this.liveLoading = true;
                try { const r = await fetch(this.liveUrl, { headers: { Accept: 'application/json' } }); this.live = await r.json(); }
                catch (e) { this.live = { ok: false, error: 'Could not load Meta’s figures: ' + e }; }
                this.liveLoading = false;
            },

            // "8–9 PM" in the viewer's own clock, for an hour Meta reports.
            hourRange(iso) {
                if (!iso) return '';
                const from = new Date(iso), to = new Date(from.getTime() + 3600e3);
                const t = (d) => d.toLocaleTimeString([], { hour: 'numeric' });
                return from.toLocaleDateString([], { day: 'numeric', month: 'short' }) + ', ' + t(from) + '–' + t(to);
            },

            get filteredRecent() {
                return this.recent.filter((e) => {
                    if (this.filterEvent && e.event !== this.filterEvent) return false;
                    if (this.filterStatus === 'ok' && !e.ok) return false;
                    if (this.filterStatus === 'fail' && e.ok) return false;
                    return true;
                });
            },

            // Server-side only, on purpose. This page used to fire the same
            // sample through the browser Pixel too, to demonstrate
            // deduplication — but a Pixel event cannot carry a test code, so
            // every click was a real ৳1 Purchase for a product that does not
            // exist. That is exactly what Events Manager flagged.
            async test(event) {
                this.busy = event;
                const eventId = event + '.' + ((self.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now() + '-' + Math.random().toString(16).slice(2)));
                try {
                    const res = await fetch(this.testBase + '/' + event, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                        body: JSON.stringify({ event_id: eventId }),
                    });
                    const d = await res.json();
                    this.result = d;
                    this.recent.unshift({ event: d.event, event_id: d.event_id, sku: d.sku || 'prod-test', ok: d.ok, status: d.status, ms: d.ms, error: d.error, browser_sent: d.browser_sent, deduplicated: d.deduplicated, at: new Date().toISOString() });
                } catch (e) {
                    this.result = { ok: false, event, status: 0, ms: 0, error: String(e), event_id: eventId, body: null };
                }
                this.busy = '';
            },

            async validate() {
                this.tokenLoading = true;
                try { const r = await fetch(this.validateUrl, { headers: { Accept: 'application/json' } }); this.tokenInfo = await r.json(); }
                catch (e) { this.tokenInfo = { valid: false, error: String(e) }; }
                this.tokenLoading = false;
            },

            async runDiagnostics() {
                this.diagLoading = true;
                try { const r = await fetch(this.diagnosticsUrl, { headers: { Accept: 'application/json' } }); this.diag = await r.json(); }
                catch (e) { this.diag = { checks: [], score: 0, api_version: '' }; }
                this.diagLoading = false;
            },
        }));
    });
</script>
@endsection
