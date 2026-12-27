{{-- Promotional message composer (owner, 2026-12-12). One per page.

     One customer: a row or the customer page opens it with
       $dispatch('outreach', OutreachController::customerDetail($customer))
     Pick a template, attach products / collections / categories / any link,
     check the text, then WhatsApp (opens the owner's own WhatsApp with the
     text filled in — she presses send) or SMS (sent through the gateway).

     Several customers (the "send queue"): the list's selection bar opens it with
       $dispatch('outreach-queue', { ids })
     and the page passes $outreachRows (customerDetail for every row). The
     template, attachments and text are set once — fill-ins such as
     {first_name} stay in the text and change per customer — then she steps
     through the customers one by one: each WhatsApp still opens her own app
     for her to press send. Anyone messaged in the last 7 days is held back
     unless she asks to include them.

     Every send is logged, and `outreach-logged` tells the page who was just
     messaged so the row can say so without a reload. --}}
<div x-data="outreachComposer(@js(\App\Http\Controllers\Admin\OutreachController::composerData()), @js($outreachRows ?? []))"
     @outreach.window="start($event.detail)" @outreach-queue.window="startQueue($event.detail)"
     @keydown.escape.window="open && close()"
     x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" style="display:none">
    <div class="absolute inset-0 bg-black/50" @click="close()"></div>

    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="outreach-title">
        <div class="px-5 py-3 border-b border-ink-100">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 id="outreach-title" class="font-semibold">
                        <template x-if="mode === 'queue' && !done && queue.length">
                            <span>Message <span x-text="(qi + 1) + ' of ' + queue.length"></span> · <span x-text="c.name || 'customer'"></span></span>
                        </template>
                        <template x-if="mode === 'queue' && (done || !queue.length)">
                            <span x-text="done ? 'Send queue finished' : 'Send queue'"></span>
                        </template>
                        <template x-if="mode === 'single'">
                            <span>Message <span x-text="c.name || 'customer'"></span></span>
                        </template>
                    </h3>
                    <div class="text-xs text-ink-700/55" x-show="!done && c.phone"><span x-text="c.phone"></span><span x-show="c.walletBalance" class="text-green-700"> · 💳 <span x-text="c.walletBalance"></span> wallet credit — the message opens with it</span></div>
                </div>
                <button type="button" @click="close()" class="text-ink-700/50 hover:text-ink-900 text-xl leading-none" aria-label="Close">&times;</button>
            </div>
            <div x-show="mode === 'queue' && queue.length" class="mt-2 h-1.5 rounded-full bg-ink-100 overflow-hidden">
                <div class="h-full bg-[#25D366] transition-all" :style="'width:' + Math.round((done ? queue.length : qi) / Math.max(queue.length, 1) * 100) + '%'"></div>
            </div>
        </div>

        {{-- Queue finished: what happened --}}
        <div x-show="done" class="flex-1 min-h-0 overflow-y-auto px-5 py-6 space-y-3 text-sm">
            <p class="text-base font-medium">Done — <span x-text="queue.length"></span> customers.</p>
            <ul class="space-y-1 text-ink-700">
                <li x-show="tally.whatsapp"><x-admin.icon name="chat" /> WhatsApp opened for <strong x-text="tally.whatsapp"></strong></li>
                <li x-show="tally.sms"><x-admin.icon name="phone" /> SMS sent to <strong x-text="tally.sms"></strong></li>
                <li x-show="tally.skipped">⏭ Skipped <strong x-text="tally.skipped"></strong></li>
            </ul>
            <p class="text-xs text-ink-700/50">Each WhatsApp is logged when it opens — check WhatsApp that you pressed send on every chat.</p>
        </div>

        <div x-show="!done" class="flex-1 min-h-0 overflow-y-auto px-5 py-4 space-y-4">
            {{-- Queue: who was left out, and why --}}
            <div x-show="mode === 'queue' && (held.length || noPhone)" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 space-y-1">
                <div x-show="held.length" class="flex flex-wrap items-center gap-2">
                    <span><span x-text="held.length"></span> left out — messaged in the last 7 days (<span x-text="held.map(h => h.name || h.phone).slice(0, 4).join(', ') + (held.length > 4 ? '…' : '')"></span>).</span>
                    <button type="button" @click="includeHeld()" class="font-medium underline">Include them</button>
                </div>
                <div x-show="noPhone"><span x-text="noPhone"></span> selected without a phone number — left out.</div>
            </div>
            <p x-show="mode === 'queue' && !queue.length" class="text-sm text-ink-700/60">Nobody left to message in this selection.</p>

            {{-- 1. Template --}}
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="outreach-template" class="text-xs font-medium uppercase tracking-wide text-ink-700/55">Template</label>
                    <a :href="cfg.templatesUrl" class="text-xs text-gold-700 hover:underline">Edit templates</a>
                </div>
                <select id="outreach-template" x-model="templateId" @change="onTemplate()" class="input py-2 w-full">
                    <option value="">No template — just the links</option>
                    <template x-for="t in cfg.templates" :key="t.id">
                        <option :value="String(t.id)" x-text="t.name"></option>
                    </template>
                </select>
            </div>

            {{-- 2. Attach --}}
            <div>
                <div class="text-xs font-medium uppercase tracking-wide text-ink-700/55 mb-1">Attach</div>
                <div class="flex flex-wrap gap-1 mb-2">
                    <template x-for="[key, label] in [['product','Products'],['collection','Collections'],['category','Categories'],['custom','Link']]" :key="key">
                        <button type="button" @click="tab = key; $nextTick(() => $refs['q_' + key]?.focus())"
                                :class="tab === key ? 'bg-ink-900 text-white' : 'text-ink-700 hover:bg-ink-50 border border-ink-200'"
                                class="px-3 py-1.5 rounded-lg text-sm" x-text="label"></button>
                    </template>
                </div>

                <div x-show="tab === 'product'">
                    <input x-ref="q_product" x-model="q" @input.debounce.300ms="search()" class="input py-2 w-full"
                           placeholder="Search products by name, SKU or number…">
                    <div class="mt-1 max-h-52 overflow-y-auto rounded-lg border border-ink-100 divide-y divide-ink-100" x-show="results.length || searching || (q.length > 1 && !results.length)">
                        <div x-show="searching" class="px-3 py-2 text-xs text-ink-700/50">Searching…</div>
                        <div x-show="!searching && q.length > 1 && !results.length" class="px-3 py-2 text-xs text-ink-700/50">No published product matches.</div>
                        <template x-for="r in results" :key="r.id">
                            <button type="button" @click="toggle(r)" class="flex w-full items-center gap-3 px-3 py-2 text-left text-sm hover:bg-ink-50">
                                <img :src="r.thumbnail" x-show="r.thumbnail" class="w-9 h-9 rounded object-cover bg-ink-50" alt="">
                                <span class="flex-1 min-w-0"><span class="block truncate" x-text="r.label"></span><span class="block text-xs text-ink-700/50" x-text="r.sub"></span></span>
                                <span class="text-xs font-medium" :class="has(r) ? 'text-green-700' : 'text-gold-700'" x-text="has(r) ? '✓ Added' : '+ Add'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <template x-for="kind in ['collection', 'category']" :key="kind">
                    <div x-show="tab === kind">
                        <input x-model="filter" class="input py-2 w-full" :placeholder="'Filter ' + (kind === 'collection' ? 'collections' : 'categories') + '…'">
                        <div class="mt-1 max-h-52 overflow-y-auto rounded-lg border border-ink-100 divide-y divide-ink-100">
                            <template x-for="r in listed(kind)" :key="r.id">
                                <button type="button" @click="toggle(r)" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-ink-50">
                                    <span class="truncate" x-text="r.label"></span>
                                    <span class="text-xs font-medium" :class="has(r) ? 'text-green-700' : 'text-gold-700'" x-text="has(r) ? '✓ Added' : '+ Add'"></span>
                                </button>
                            </template>
                            <div x-show="!listed(kind).length" class="px-3 py-2 text-xs text-ink-700/50">Nothing active matches.</div>
                        </div>
                    </div>
                </template>

                <div x-show="tab === 'custom'" class="grid sm:grid-cols-[1fr_12rem_auto] gap-2">
                    <input x-ref="q_custom" x-model="customUrl" @keydown.enter.prevent="addCustom()" class="input py-2" :placeholder="cfg.home + '…'">
                    <input x-model="customLabel" @keydown.enter.prevent="addCustom()" class="input py-2" placeholder="Name (optional)">
                    <button type="button" @click="addCustom()" class="btn-outline py-2 text-sm">Add link</button>
                    <p x-show="customError" x-text="customError" class="sm:col-span-3 text-xs text-red-600"></p>
                </div>

                {{-- What is attached, in message order --}}
                <div class="mt-2 flex flex-wrap gap-1.5" x-show="links.length">
                    <template x-for="(l, i) in links" :key="l.type + ':' + (l.id ?? l.url)">
                        <span class="inline-flex items-center gap-1 rounded-full border border-gold-200 bg-gold-50 pl-2.5 pr-1 py-0.5 text-xs text-gold-800">
                            <span class="opacity-60" x-text="{product: 'Product', collection: 'Collection', category: 'Category', custom: 'Link'}[l.type] + ':'"></span>
                            <span class="max-w-[14rem] truncate" x-text="l.label"></span>
                            <button type="button" @click="remove(i)" class="ml-0.5 rounded-full px-1 hover:bg-gold-100" :aria-label="'Remove ' + l.label">&times;</button>
                        </span>
                    </template>
                </div>
            </div>

            {{-- 3a. One customer: the finished text, editable --}}
            <div x-show="mode === 'single'">
                <div class="flex items-center justify-between mb-1">
                    <label for="outreach-body" class="text-xs font-medium uppercase tracking-wide text-ink-700/55">Message</label>
                    <span class="text-[11px] text-ink-700/45">Edit freely — changing the template or attachments rewrites it.</span>
                </div>
                <textarea id="outreach-body" x-model="message" rows="8" class="input w-full text-sm leading-relaxed"></textarea>
            </div>

            {{-- 3b. Queue: one text for everyone, fill-ins kept, and a preview --}}
            <div x-show="mode === 'queue' && queue.length" class="space-y-2">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="outreach-draft" class="text-xs font-medium uppercase tracking-wide text-ink-700/55">Message for everyone</label>
                        <span class="text-[11px] text-ink-700/45">{first_name}, {name} and {link} are filled in per customer; wallet credit opens the message for anyone who has some.</span>
                    </div>
                    <textarea id="outreach-draft" x-model="draft" @input="refresh()" rows="5" class="input w-full text-sm leading-relaxed"></textarea>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase tracking-wide text-ink-700/55 mb-1">What <span x-text="c.name || 'this customer'"></span> gets</div>
                    <div class="whitespace-pre-line rounded-lg border border-ink-100 bg-ink-50 p-3 text-sm text-ink-800 max-h-48 overflow-y-auto" x-text="message"></div>
                </div>
            </div>

            <div x-show="mode === 'single' || queue.length" class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-ink-700/50">
                <span x-text="message.length + ' characters'"></span>
                <span x-text="smsCost"></span>
            </div>

            <p x-show="note" x-text="note" :class="noteOk ? 'text-green-700' : 'text-red-600'" class="text-sm"></p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 px-5 py-3 border-t border-ink-100">
            <template x-if="done">
                <button type="button" @click="close()" class="btn-primary text-sm">Close</button>
            </template>
            <template x-if="!done">
                <span class="contents">
                    <span class="mr-auto text-xs" :class="c.recent ? 'text-amber-700' : 'text-ink-700/45'" x-show="c.last" x-text="'Last messaged: ' + c.last"></span>
                    <span class="mr-auto" x-show="!c.last"></span>
                    <button type="button" x-show="mode === 'queue' && qi > 0" @click="back()" class="btn-outline text-sm">← Back</button>
                    <button type="button" x-show="mode === 'queue' && queue.length" @click="advance('skipped')" class="btn-outline text-sm">Skip</button>
                    <button type="button" @click="sms()" x-show="mode === 'single' || queue.length" :disabled="busy || !message.trim()" class="btn-outline text-sm disabled:opacity-50">
                        <span x-text="busy ? 'Sending…' : 'Send SMS'"></span>
                    </button>
                    <button type="button" @click="whatsapp()" x-show="mode === 'single' || queue.length" :disabled="!message.trim()"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-[#25D366] px-4 py-2 text-sm font-semibold text-white hover:brightness-95 disabled:opacity-50">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.12-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 01-4.8-1.31l-.34-.2-3.57.94.95-3.48-.22-.36a9.42 9.42 0 01-1.44-5.02c0-5.2 4.23-9.43 9.44-9.43a9.4 9.4 0 016.67 2.77 9.37 9.37 0 012.76 6.67c0 5.2-4.23 9.43-9.44 9.43zm8.03-17.46A11.3 11.3 0 0012.05.7C5.79.7.7 5.79.7 12.04c0 2 .52 3.95 1.52 5.67L.6 23.3l5.73-1.5a11.33 11.33 0 005.72 1.46h.01c6.25 0 11.34-5.09 11.34-11.34 0-3.03-1.18-5.88-3.32-8.02z"/></svg>
                        <span x-text="mode === 'queue' ? (qi + 1 < queue.length ? 'Open WhatsApp → next' : 'Open WhatsApp → finish') : 'Open WhatsApp'"></span>
                    </button>
                </span>
            </template>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('outreachComposer', (cfg, rows) => ({
            cfg,
            rows,
            open: false,
            mode: 'single',
            c: {},
            templateId: '',
            links: [],
            tab: 'product',
            q: '',
            results: [],
            searching: false,
            filter: '',
            customUrl: '',
            customLabel: '',
            customError: '',
            draft: '',
            message: '',
            busy: false,
            _touched: false,
            note: '',
            noteOk: true,
            // Send queue
            queue: [],
            qi: 0,
            held: [],
            noPhone: 0,
            done: false,
            outcome: {},   // customer id → whatsapp | sms | skipped
            picked: [],

            get tally() {
                const t = { whatsapp: 0, sms: 0, skipped: 0 };
                Object.values(this.outcome).forEach((k) => t[k]++);
                return t;
            },

            reset() {
                this.links = [];
                this.q = ''; this.results = []; this.filter = '';
                this.customUrl = ''; this.customLabel = ''; this.customError = '';
                this.note = ''; this.busy = false; this.done = false;
                // The last template used stays picked: messaging twenty people
                // about the same drop should not mean choosing it twenty times.
                if (this.templateId === '' && cfg.templates.length && ! this._touched) this.templateId = String(cfg.templates[0].id);
                this._touched = true;
            },
            start(detail) {
                this.mode = 'single';
                this.queue = []; this.held = []; this.noPhone = 0;
                this.c = { ...detail };
                this.reset();
                this.onTemplate();
                this.open = true;
                this.$nextTick(() => this.$refs.q_product?.focus());
            },
            startQueue({ ids }) {
                const wanted = new Set((ids || []).map(Number));
                // Page order, not the order the boxes were ticked in.
                const picked = this.rows.filter((r) => wanted.has(Number(r.id)));
                this.picked = picked.filter((r) => r.wa);
                this.noPhone = picked.length - this.picked.length;
                this.held = this.picked.filter((r) => r.recent);
                this.queue = this.picked.filter((r) => ! r.recent).map((r) => ({ ...r }));
                this.mode = 'queue';
                this.qi = 0;
                this.outcome = {};
                this.reset();
                this.c = this.queue[0] || {};
                this.onTemplate();
                this.open = true;
            },
            includeHeld() {
                // Rebuild in page order; whoever was already handled stays handled.
                const handled = new Set(this.queue.slice(0, this.qi).map((r) => r.id));
                const before = this.queue.slice(0, this.qi);
                const rest = this.picked.filter((r) => ! handled.has(r.id)).map((r) => ({ ...r }));
                this.queue = before.concat(rest);
                this.held = [];
                this.c = this.queue[this.qi] || {};
                this.refresh();
            },
            advance(kind) {
                if (! this.queue.length || this.done) return;
                this.outcome[this.c.id] = kind;
                this.note = '';
                if (this.qi + 1 >= this.queue.length) {
                    this.done = true;
                    window.dispatchEvent(new CustomEvent('outreach-queue-done'));
                    return;
                }
                this.qi++;
                this.c = this.queue[this.qi];
                this.refresh();
            },
            back() {
                if (this.qi === 0) return;
                this.qi--;
                this.c = this.queue[this.qi];
                this.note = '';
                this.refresh();
            },
            close() {
                if (this.mode === 'queue' && ! this.done && this.queue.length && this.qi > 0
                    && ! confirm('Stop the send queue? ' + (this.queue.length - this.qi) + ' customer(s) are not messaged yet.')) return;
                this.open = false;
            },

            listed(kind) {
                const f = this.filter.trim().toLowerCase();
                const all = kind === 'collection' ? cfg.collections : cfg.categories;
                return f ? all.filter((r) => r.label.toLowerCase().includes(f)) : all;
            },
            key(r) { return r.type + ':' + (r.id ?? r.url); },
            has(r) { return this.links.some((l) => this.key(l) === this.key(r)); },
            toggle(r) {
                const k = this.key(r);
                const i = this.links.findIndex((l) => this.key(l) === k);
                if (i >= 0) this.links.splice(i, 1);
                else this.links.push({ type: r.type, id: r.id ?? null, label: r.label, url: r.url });
                this.refresh();
            },
            remove(i) { this.links.splice(i, 1); this.refresh(); },
            addCustom() {
                let url = this.customUrl.trim();
                this.customError = '';
                if (! url) return;
                if (! /^https?:\/\//i.test(url)) url = 'https://' + url.replace(/^\/+/, '');
                try { new URL(url); } catch (e) { this.customError = 'That does not look like a web address.'; return; }
                this.links.push({ type: 'custom', id: null, label: this.customLabel.trim() || url.replace(/^https?:\/\//i, ''), url });
                this.customUrl = ''; this.customLabel = '';
                this.refresh();
            },

            async search() {
                const q = this.q.trim();
                if (q.length < 2 && ! /^\d+$/.test(q)) { this.results = []; return; }
                this.searching = true;
                try {
                    const res = await fetch(cfg.searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                    const data = res.ok ? await res.json() : { results: [] };
                    if (q === this.q.trim()) this.results = data.results || [];
                } catch (e) { this.results = []; }
                this.searching = false;
            },

            templateBody() {
                const t = cfg.templates.find((x) => String(x.id) === String(this.templateId));
                return t ? t.body : '{link}';
            },
            /** Template text + customer + attachments → what the customer reads. */
            render(body, c) {
                const name = (c.name || '').trim();
                const first = name.split(/\s+/)[0] || '';
                const linkText = this.links.length === 0 ? ''
                    : this.links.length === 1 ? this.links[0].url
                    : this.links.map((l) => '• ' + l.label + '\n' + l.url).join('\n\n');
                if (linkText && ! body.includes('{link}')) body = body.trimEnd() + '\n\n{link}';
                // Templates typed in a browser come with \r\n; one kind of line break
                // lets an empty fill-in collapse cleanly below.
                body = body.replace(/\r\n?/g, "\n");
                // Wallet credit leads the message, like a promotion, for anyone who
                // has some (owner, 2026-12-13: "if anybody have any wallet, it should
                // come first like an promotional message then the rest"). Wherever
                // {wallet} / {wallet_bn} sit in the template they only pick the
                // language; with neither, a Bangla template gets the Bangla line.
                // No credit: no line, and the message reads as before.
                const bangla = body.includes('{wallet_bn}')
                    || (! body.includes('{wallet}') && /[\u0980-\u09FF]/.test(body));
                const walletLine = (bangla ? c.walletBn : c.wallet) || '';
                // {wallet_balance} first: it also starts with {wallet.
                body = body.split('{wallet_balance}').join(c.walletBalance || '')
                    .split('{wallet_bn}').join('')
                    .split('{wallet}').join('');
                if (walletLine) body = walletLine + '\n\n' + body.trimStart();
                const out = body.split('{name}').join(name)
                    .split('{first_name}').join(first)
                    .split('{store}').join(cfg.store)
                    .split('{link}').join(linkText);
                // A blank name or no links should not leave "Hi !" or a gap.
                return out.replace(/[ \t]+([,!।?])/g, '$1').replace(/[ \t]{2,}/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
            },
            onTemplate() { this.draft = this.templateBody(); this.refresh(); },
            refresh() {
                // One customer: the text is rewritten from the template. The
                // queue keeps her edited draft, fill-ins and all.
                this.message = this.render(this.mode === 'queue' ? this.draft : this.templateBody(), this.c);
            },

            get smsCost() {
                const n = this.message.length;
                if (! n) return '';
                const unicode = /[^\x00-\x7F]/.test(this.message);
                const parts = n <= (unicode ? 70 : 160) ? 1 : Math.ceil(n / (unicode ? 67 : 153));
                return 'As SMS: ' + parts + ' part' + (parts === 1 ? '' : 's') + (unicode ? ' (Bangla/emoji = unicode)' : '');
            },

            payload() {
                return { body: this.message, template_id: this.templateId ? Number(this.templateId) : null, links: this.links.map((l) => ({ ...l })) };
            },
            async post(url, payload) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify(payload),
                });
                let data = {};
                try { data = await res.json(); } catch (e) {}
                return { ok: res.ok && data.ok !== false, data };
            },
            logged(target, label, ok = true) {
                target.last = label;
                if (ok) target.recent = true;
                window.dispatchEvent(new CustomEvent('outreach-logged', { detail: { id: target.id, label } }));
            },

            whatsapp() {
                // Captured before the queue moves on to the next customer.
                const target = this.c;
                const payload = this.payload();
                // Opened inside the click itself, or the browser treats it as a pop-up.
                window.open('https://wa.me/' + target.wa + '?text=' + encodeURIComponent(this.message), '_blank', 'noopener');
                const failed = 'WhatsApp opened for ' + (target.name || target.phone) + ', but the send could not be logged.';
                this.post(target.whatsappUrl, payload).then(({ ok, data }) => {
                    if (ok) {
                        this.logged(target, data.last);
                        if (this.mode === 'single') { this.note = 'WhatsApp opened — press send there. Logged.'; this.noteOk = true; }
                    } else { this.note = data.message || failed; this.noteOk = false; }
                }).catch(() => { this.note = failed; this.noteOk = false; });
                if (this.mode === 'queue') this.advance('whatsapp');
            },
            async sms() {
                const target = this.c;
                if (this.mode === 'single' && ! confirm('Send this as an SMS to ' + target.phone + '? ' + this.smsCost + '.')) return;
                this.busy = true; this.note = '';
                try {
                    const { ok, data } = await this.post(target.smsUrl, this.payload());
                    if (data.last) this.logged(target, data.last, ok);
                    if (ok && this.mode === 'queue') { this.busy = false; this.advance('sms'); return; }
                    this.note = data.message || (ok ? 'SMS sent.' : 'SMS failed.');
                    this.noteOk = ok;
                } catch (e) { this.note = 'SMS failed — no answer from the server.'; this.noteOk = false; }
                this.busy = false;
            },
        }));
    });
</script>
@endpush
