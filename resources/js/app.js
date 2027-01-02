import './admin-ajax';
import './admin-product-list';
// Alpine.js is bundled through Vite (no CDN) for fewer external requests and
// reliability. Plugins + components register on the alpine:init listeners below,
// then Alpine.start() at the very end of this file boots everything.
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

window.Alpine = Alpine;
Alpine.plugin(collapse);

// Does a dropped File satisfy an input's `accept` attribute? Supports
// "image/*", "video/mp4,video/webm", ".png,.mp4" and empty (= accept all).
function fileMatchesAccept(file, accept) {
    if (!accept) return true;
    const type = (file.type || '').toLowerCase();
    const name = (file.name || '').toLowerCase();
    return accept.split(',').map((s) => s.trim().toLowerCase()).some((a) => {
        if (!a) return false;
        if (a === '*/*') return true;
        if (a.endsWith('/*')) return type.startsWith(a.slice(0, -1)); // "image/*" → "image/"
        if (a.startsWith('.')) return name.endsWith(a);
        return type === a;
    });
}
window.fileMatchesAccept = fileMatchesAccept;

// Shared Alpine component for product pages: gallery, variant selection,
// quantity, and Meta Pixel AddToCart firing. Used by every product template.
// Prevent double-submits: disable the submit button once a form starts submitting
// (covers Buy now, Place order, Add to cart fallbacks). Add data-no-lock to opt out.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.noLock !== undefined) return;
    const btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn && !btn.disabled) {
        // Let the submit proceed, then lock to block a second click.
        setTimeout(() => { btn.disabled = true; btn.classList.add('opacity-60', 'cursor-wait'); }, 0);
        setTimeout(() => { btn.disabled = false; btn.classList.remove('opacity-60', 'cursor-wait'); }, 5000);
    }
}, true);

document.addEventListener('alpine:init', () => {
    // Whether the phone launcher for the floating contact stack is open
    // (layouts/shop.blade.php); the back-to-top arrow steps aside while it is.
    window.Alpine.store('floats', { open: false });

    // ── Global cart store: optimistic add, toast, slide-over drawer ──────────
    window.Alpine.store('cart', {
        count: Number(window.__cartCount || 0),
        items: [],
        subtotalText: '',
        discountLines: [],
        discountText: '',
        discount: 0,
        // Everything saved, free delivery included. Seeded by the layout so the
        // phone header's badge is right on first paint, before any cart fetch.
        savedText: window.__cartSavedText || '',
        saved: Number(window.__cartSaved || 0),
        hints: [],
        freeShipping: false,
        deliverySavedText: '',
        drawer: false,
        toastMsg: '',
        toastShow: false,
        gift: null,

        _apply(data) {
            this.count = data.count;
            this.items = data.items || [];
            this.subtotalText = data.subtotal_text || '';
            this.discountLines = data.discount_lines || [];
            this.discountText = data.discount_text || '';
            this.discount = data.discount || 0;
            this.savedText = data.saved_text || '';
            this.saved = data.saved || 0;
            this.hints = data.hints || [];
            this.freeShipping = !!data.free_shipping;
            this.deliverySavedText = data.delivery_saved_text || '';
            this.gift = data.gift || null;
        },

        _adding: false,
        async add(form) {
            if (this._adding) return;            // ignore rapid double-clicks → one item
            this._adding = true;
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: new FormData(form),
                });
                if (!res.ok) { form.submit(); return; } // fall back to normal post
                const data = await res.json();
                this._apply(data);
                // Confirm with a toast only; the cart drawer opens solely when the
                // user taps the cart icon (keeps them browsing/adding for conversion).
                this.showToast((data.added ? data.added : 'Item') + ' added to cart ✓');
            } catch (e) {
                form.submit();
            } finally {
                setTimeout(() => { this._adding = false; }, 800);
            }
        },
        async refresh() {
            try {
                const res = await fetch('/cart/mini', { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this._apply(data);
            } catch (e) { /* ignore */ }
        },
        _removing: false,
        async remove(key) {
            if (this._removing) return;
            this._removing = true;
            try {
                const res = await fetch('/cart/remove', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ key }),
                });
                if (res.ok) this._apply(await res.json());
                else this.refresh();
            } catch (e) {
                this.refresh();
            } finally {
                this._removing = false;
            }
        },
        openDrawer() { this.refresh(); this.drawer = true; },
        showToast(msg) {
            this.toastMsg = msg;
            this.toastShow = true;
            clearTimeout(this._t);
            this._t = setTimeout(() => { this.toastShow = false; }, 3000);
        },
    });

    // ── Admin: live notification bell ────────────────────────────────────────
    // Shared hosting gives us no websocket, so the panel polls a small JSON
    // endpoint instead of making the admin reload the page to see a new order.
    //
    // It keeps polling in a background tab (the browser slows it to about once
    // a minute): a new order is announced with a chime and a system pop-up
    // precisely when the admin is looking at something else. Until 6 Oct 2026
    // it only polled a visible tab, so the pop-up could only ever appear on a
    // screen the admin was already watching.
    //
    // It reads the way Facebook's bell does (owner, 27 Dec 2026: "if I open
    // it, things should be marked, I don't need to mark separately"): the red
    // number is what is new since the bell was last opened. Opening it reads
    // everything at once; what was new keeps its blue dot under "New" until
    // the bell is closed, and is under "Earlier" from then on.
    window.Alpine.data('adminAlerts', (config) => ({
        bell: false,
        filter: 'all',
        unread: config.unread || 0,
        items: config.items || [],
        _seen: {},
        latestOrderAt: config.latestOrderAt || 0,
        toast: '',
        toastOrder: false,
        pulse: false,
        busy: false,
        sound: (() => { try { return localStorage.getItem('adminOrderSound') !== 'off'; } catch (e) { return true; } })(),
        canAskDesktop: 'Notification' in window && Notification.permission === 'default',
        _timer: null,
        _audio: null,

        start() {
            this.title();
            this.poll();
            this._timer = setInterval(() => this.poll(), 25000);
            // Catch up immediately when the admin comes back to the tab.
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) this.poll();
            });
            // A browser only lets a page make sound after it has been clicked
            // or typed in, so the chime is unlocked on the first one.
            const unlock = () => this.audio(true);
            document.addEventListener('pointerdown', unlock, { once: true });
            document.addEventListener('keydown', unlock, { once: true });
        },

        csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        },

        post(url, body = {}) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
                keepalive: true,
            });
        },

        async poll() {
            try {
                const res = await fetch(config.feed, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();

                if (data.latestOrder && data.latestOrder.at > this.latestOrderAt) {
                    this.latestOrderAt = data.latestOrder.at;
                    this.announce(data.latestOrder);
                }

                const items = data.items || [];
                // What this page has already read: a poll that set off before
                // that reached the server must not bring the number back.
                let unread = data.unread;
                items.forEach((a) => { if (!a.read && this._seen[a.key]) { a.read = true; unread -= 1; } });
                const was = Object.fromEntries(this.items.filter((a) => a.fresh).map((a) => [a.key, true]));
                if (this.bell) {
                    // Open: whatever arrives is seen as it arrives.
                    const news = items.filter((a) => !a.read);
                    items.forEach((a) => { if (!a.read || was[a.key]) { a.read = true; a.fresh = true; this._seen[a.key] = true; } });
                    unread = 0;
                    if (news.length) { this.flash(); this.post(config.readAll).catch(() => {}); }
                } else if (unread > this.unread) {
                    this.flash();
                }
                this.unread = Math.max(0, unread);
                this.items = items;
                this.title();
            } catch (e) { /* offline, a blip, or a lapsed login — the next tick tries again */ }
        },

        toggleBell() {
            if (this.bell) this.closeBell(); else this.openBell();
        },

        /** Opened is read: the whole list, at once. */
        openBell() {
            this.bell = true;
            this.filter = 'all';
            const news = this.items.filter((a) => !a.read);
            news.forEach((a) => { a.read = true; a.fresh = true; this._seen[a.key] = true; });
            if (news.length || this.unread) this.post(config.readAll).catch(() => {});
            this.unread = 0;
            this.title();
        },

        /** Closed: nothing is new any more. */
        closeBell() {
            if (!this.bell) return;
            this.bell = false;
            this.items.forEach((a) => { a.fresh = false; });
        },

        /** The browser tab says how many are waiting, as "(3) Orders". */
        title() {
            const base = document.title.replace(/^\(\d+\+?\)\s*/, '');
            const next = this.unread > 0 ? `(${this.unread > 99 ? '99+' : this.unread}) ${base}` : base;
            if (next !== document.title) document.title = next;
        },

        /** The list under the chosen tab. */
        get shown() {
            return this.filter === 'all' ? this.items : this.items.filter((a) => a.kind === this.filter);
        },

        get groups() {
            const fresh = this.shown.filter((a) => a.fresh);
            const earlier = this.shown.filter((a) => !a.fresh);
            return [
                { id: 'new', label: 'New', items: fresh },
                { id: 'earlier', label: 'Earlier', items: earlier },
            ].filter((g) => g.items.length);
        },

        /** All, and one for each kind that has something in it. */
        get tabs() {
            const names = { orders: 'Orders', stock: 'Stock', customers: 'Customers', shop: 'Shop' };
            const of = (kind) => this.items.filter((a) => a.kind === kind);
            return [
                { id: 'all', label: 'All', fresh: 0 },
                ...Object.keys(names).filter((k) => of(k).length).map((k) => ({ id: k, label: names[k], fresh: of(k).filter((a) => a.fresh).length })),
            ];
        },

        /** The drawing in a notification's round picture, by what it is about. */
        glyph(kind) {
            return {
                orders: 'M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z',
                stock: 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
                customers: 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
                shop: 'M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z',
            }[kind] || 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0';
        },

        /** Go where the notification points. It was read when the bell opened. */
        open(a) {
            if (!a.read) {
                a.read = true;
                this._seen[a.key] = true;
                this.unread = Math.max(0, this.unread - 1);
                this.post(config.read, { key: a.key }).catch(() => {});
            }
            this.closeBell();
            if (a.url) window.location.href = a.url;
        },

        /** "Remove this notification": off this admin's list. */
        hide(a) {
            this.items = this.items.filter((i) => i.key !== a.key);
            this.post(config.hide, { key: a.key }).catch(() => {});
        },

        /** An answer given in the bell — e.g. draft a sold-out product. */
        async run(a, act) {
            if (this.busy) return;
            this.busy = true;
            try {
                const res = await this.post(act.url);
                if (!res.ok) throw new Error(res.status);
                const data = await res.json().catch(() => ({}));
                this.items = this.items.filter((i) => i.key !== a.key);
                if (!a.read) this.unread = Math.max(0, this.unread - 1);
                this.say(data.message || act.done || 'Done');
                this.poll();
            } catch (e) {
                this.say('That did not go through — open the product and try there.');
            } finally {
                this.busy = false;
            }
        },

        say(text, order = false) {
            this.toast = text;
            this.toastOrder = order;
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => { this.toast = ''; }, 8000);
        },

        /**
         * A new order deserves more than a silent badge — and says which one
         * and when it was placed, because a sleeping tab announces it late.
         */
        announce(order) {
            this.say(`${order.title} · ${order.body}`, order.url);
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => { this.toast = ''; }, 12000);
            this.flash();
            this.chime();
            this.desktop(order);
        },

        /** A system pop-up. Phones only show one through the service worker. */
        async desktop({ title, body, url }) {
            try {
                if (!('Notification' in window) || Notification.permission !== 'granted') return;
                // A device signed up for order alerts (Admin → Notifications)
                // gets the server's push for this order already — one pop-up
                // is enough.
                if (localStorage.getItem('adminPush')) return;
                const options = { body, tag: 'new-order', renotify: true, data: { url } };
                const reg = 'serviceWorker' in navigator ? await navigator.serviceWorker.getRegistration('/') : null;
                if (reg) {
                    await reg.showNotification(title, options);
                } else {
                    new Notification(title, options);
                }
            } catch (e) { /* notifications are a bonus, never a requirement */ }
        },

        async askDesktop() {
            try {
                await Notification.requestPermission();
            } catch (e) {}
            this.canAskDesktop = 'Notification' in window && Notification.permission === 'default';
        },

        toggleSound() {
            this.sound = !this.sound;
            try { localStorage.setItem('adminOrderSound', this.sound ? 'on' : 'off'); } catch (e) {}
            if (this.sound) this.chime();
        },

        audio(resume = false) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return null;
            this._audio = this._audio || new Ctx();
            if (resume && this._audio.state === 'suspended') this._audio.resume().catch(() => {});
            return this._audio;
        },

        /** Two soft rising notes — no sound file to download or cache. */
        chime() {
            if (!this.sound) return;
            try {
                const ctx = this.audio(true);
                if (!ctx) return;
                [880, 1318.5].forEach((freq, i) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    const at = ctx.currentTime + i * 0.18;
                    osc.type = 'sine';
                    osc.frequency.value = freq;
                    gain.gain.setValueAtTime(0.0001, at);
                    gain.gain.exponentialRampToValueAtTime(0.3, at + 0.02);
                    gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.6);
                    osc.connect(gain).connect(ctx.destination);
                    osc.start(at);
                    osc.stop(at + 0.65);
                });
            } catch (e) { /* sound is a bonus too */ }
        },

        flash() {
            this.pulse = true;
            setTimeout(() => { this.pulse = false; }, 1200);
        },
    }));

    // ── Admin: traffic & conversion line chart ──────────────────────────────
    // Hand-drawn SVG rather than a charting library: the admin bundle is served
    // from shared hosting in Bangladesh and a chart library would be the single
    // biggest thing in it, for five polylines.
    //
    // The markup is built as a string and handed to x-html. Building it with
    // <template x-for> instead would mean putting <template> inside <svg>,
    // which the HTML parser does not reliably allow.
    window.Alpine.data('funnelChart', (config) => ({
        rows: config.rows || [],
        series: [
            { key: 'visitors', label: 'Visitors', color: '#2563eb' },
            { key: 'viewed', label: 'Viewed a product', color: '#7c3aed' },
            { key: 'carted', label: 'Added to cart', color: '#d97706' },
            { key: 'checkout', label: 'Started checkout', color: '#db2777' },
            { key: 'orders', label: 'Ordered', color: '#16a34a' },
        ],
        off: {},
        hover: null,

        // Drawing box, in viewBox units. The SVG scales to its container.
        W: 1000, H: 300, padL: 46, padR: 16, padT: 14, padB: 30,
        narrow: false,

        // Owner's call, 17 Sep 2026 (dashboard compacted for phones): the chart
        // used a fixed 1000×300 viewBox inside a fixed-height box. On a 375px
        // phone that scaled every label down to about 3px and left a band of
        // empty card above and below the lines. Now the plot box is measured
        // and the viewBox matches it, so one unit is one CSS pixel — text stays
        // a readable size at any width — with a shorter chart under 640px.
        // Re-measured on resize, debounced; a ResizeObserver also catches the
        // sidebar collapsing, which changes the width without a window resize.
        init() {
            const measure = () => {
                const box = this.$refs.plot || this.$el;
                const w = Math.round(box.clientWidth || 0);
                // Hidden (0 wide) or unchanged: nothing to redraw.
                if (w < 120 || w === this.W) return;
                this.narrow = w < 640;
                this.padL = this.narrow ? 34 : 46;
                this.padB = this.narrow ? 24 : 30;
                this.H = this.narrow ? 200 : 280;
                this.W = w;
            };

            this.$nextTick(measure);

            let timer = null;
            const later = () => {
                clearTimeout(timer);
                timer = setTimeout(measure, 150);
            };
            if ('ResizeObserver' in window) {
                this._resize = new ResizeObserver(later);
                this._resize.observe(this.$el);
            } else {
                window.addEventListener('resize', later);
            }
        },

        destroy() {
            if (this._resize) this._resize.disconnect();
        },

        toggle(key) {
            // Never let the last line be switched off — an empty chart looks broken.
            const on = this.series.filter((s) => !this.off[s.key]);
            if (on.length === 1 && on[0].key === key) return;
            this.off = { ...this.off, [key]: !this.off[key] };
        },

        active() {
            return this.series.filter((s) => !this.off[s.key]);
        },

        total(key) {
            return this.rows.reduce((sum, r) => sum + (Number(r[key]) || 0), 0).toLocaleString();
        },

        /** Round the top of the scale up to something a person would choose. */
        niceMax() {
            let peak = 0;
            for (const s of this.active()) {
                for (const r of this.rows) peak = Math.max(peak, Number(r[s.key]) || 0);
            }
            if (peak <= 0) return 4;
            const pow = Math.pow(10, Math.floor(Math.log10(peak)));
            for (const step of [1, 2, 2.5, 5, 10]) {
                if (peak <= step * pow) return step * pow;
            }
            return 10 * pow;
        },

        x(i) {
            const span = this.W - this.padL - this.padR;
            return this.rows.length < 2 ? this.padL + span / 2 : this.padL + (i * span) / (this.rows.length - 1);
        },

        y(v) {
            const span = this.H - this.padT - this.padB;
            return this.H - this.padB - (Math.max(0, Number(v) || 0) / this.niceMax()) * span;
        },

        svg() {
            if (!this.rows.length) {
                return '<p class="text-sm text-ink-700/50 py-8 text-center">No traffic recorded in this period yet.</p>';
            }

            const max = this.niceMax();
            const esc = (s) => String(s).replace(/[<>&"]/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' }[c]));
            const font = this.narrow ? 10 : 11;
            let out = '';

            // Horizontal grid + value axis.
            for (let g = 0; g <= 4; g++) {
                const v = (max / 4) * g;
                const yy = this.y(v);
                out += `<line x1="${this.padL}" y1="${yy}" x2="${this.W - this.padR}" y2="${yy}" stroke="#e8e6e1" stroke-width="1"/>`;
                out += `<text x="${this.padL - 6}" y="${yy + 4}" text-anchor="end" font-size="${font}" fill="#9c9890">${v >= 1000 ? (v / 1000) + 'k' : v}</text>`;
            }

            // Date axis — thinned so the labels never collide. How many fit is
            // worked out from the real width ("07 Sep" needs ~52px on a phone),
            // capped at ten so a chart that was never measured stays sparse.
            // The last date is always drawn, right-aligned so it cannot run off
            // the edge, and the thinned label nearest it is dropped rather than
            // allowed to overlap it.
            const span = this.W - this.padL - this.padR;
            const last = this.rows.length - 1;
            const fit = Math.max(2, Math.min(10, Math.floor(span / (this.narrow ? 52 : 60))));
            const every = Math.max(1, Math.ceil(this.rows.length / fit));
            this.rows.forEach((r, i) => {
                if (i !== last && (i % every || last - i < every)) return;
                const anchor = last > 0 && i === last ? 'end' : 'middle';
                out += `<text x="${this.x(i)}" y="${this.H - 8}" text-anchor="${anchor}" font-size="${font}" fill="#9c9890">${esc(r.label.split('–')[0])}</text>`;
            });

            // The guide under the cursor, drawn before the lines so it sits behind.
            if (this.hover !== null) {
                const hx = this.x(this.hover);
                out += `<line x1="${hx}" y1="${this.padT}" x2="${hx}" y2="${this.H - this.padB}" stroke="#c9a227" stroke-width="1" stroke-dasharray="3 3"/>`;
            }

            // Dots only when they can be told apart (about 14px between points
            // — thirty days fit on a desktop, not on a phone), plus always on hover.
            const gap = last > 0 ? span / last : Infinity;
            for (const s of this.active()) {
                const pts = this.rows.map((r, i) => `${this.x(i)},${this.y(r[s.key])}`).join(' ');
                out += `<polyline points="${pts}" fill="none" stroke="${s.color}" stroke-width="${this.narrow ? 2 : 2.5}" stroke-linejoin="round" stroke-linecap="round"/>`;

                if (gap >= 14) {
                    this.rows.forEach((r, i) => {
                        out += `<circle cx="${this.x(i)}" cy="${this.y(r[s.key])}" r="3" fill="#fff" stroke="${s.color}" stroke-width="2"/>`;
                    });
                } else if (this.hover !== null) {
                    out += `<circle cx="${this.x(this.hover)}" cy="${this.y(this.rows[this.hover][s.key])}" r="3.5" fill="#fff" stroke="${s.color}" stroke-width="2"/>`;
                }
            }

            return `<svg viewBox="0 0 ${this.W} ${this.H}" class="block w-full h-auto" role="img" aria-label="Traffic and conversion over time">${out}</svg>`;
        },

        /** Snap the cursor to the nearest point. */
        track(event) {
            if (!this.rows.length) return;
            const box = event.currentTarget.getBoundingClientRect();
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const ratio = (clientX - box.left) / box.width;          // 0…1 across the card
            const px = ratio * this.W;                                // back into viewBox units

            let best = 0;
            let bestGap = Infinity;
            this.rows.forEach((r, i) => {
                const gap = Math.abs(this.x(i) - px);
                if (gap < bestGap) { bestGap = gap; best = i; }
            });
            this.hover = best;
            this._ratio = Math.min(0.98, Math.max(0.02, this.x(best) / this.W));
        },

        /** Keep the tooltip inside the card, flipping it before it runs off. */
        tooltipStyle() {
            const pct = (this._ratio || 0.5) * 100;
            // A phone-width card is barely wider than the tooltip itself, so it
            // flips at the midpoint rather than 60% or it spills past the edge.
            const flip = pct > (this.narrow ? 50 : 60);
            return `top:8px; ${flip ? 'right' : 'left'}:${flip ? 100 - pct : pct}%; margin-${flip ? 'right' : 'left'}:10px;`;
        },
    }));

    // ── Admin: who is on the storefront right now ────────────────────────────
    // Polls, for the same reason the notification bell does: shared hosting
    // gives us no websocket. Stops while the tab is hidden. Every instance on
    // the page (the dashboard card, the count beside the title) shares ONE
    // poll: the first to start runs it and each reading is broadcast as a
    // `live-visitors` window event, so a second display costs no request.
    let liveShared = null;
    window.Alpine.data('liveVisitors', (config) => ({
        count: 0,
        window: 5,
        rows: [],
        loaded: false,

        start() {
            const apply = (data) => {
                this.count = data.count || 0;
                this.window = data.window || 5;
                this.rows = data.rows || [];
                this.loaded = true;
            };
            window.addEventListener('live-visitors', (e) => apply(e.detail));
            if (liveShared) {
                if (liveShared.last) apply(liveShared.last);
                return;
            }
            liveShared = { last: null };
            const poll = async () => {
                try {
                    const res = await fetch(config.url, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!res.ok) return;
                    liveShared.last = await res.json();
                } catch (e) { /* offline or a blip — the next tick tries again */ }
                window.dispatchEvent(new CustomEvent('live-visitors', { detail: liveShared.last || {} }));
            };
            poll();
            setInterval(() => { if (!document.hidden) poll(); }, 12000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
        },
        ago(seconds) {
            const s = Number(seconds) || 0;
            return s < 60 ? `${s}s ago` : `${Math.round(s / 60)}m ago`;
        },
    }));

    // ── Admin: amend order amounts (items, adjustments, shipping, discount) ──
    window.Alpine.data('orderAmend', (init) => ({
        editing: false,
        items: init.items || [],
        // Products being added to an order that already exists — "she rang back
        // and wanted the matching earrings too".
        //
        // A line carries the whole chosen product (not just its id), because the
        // catalogue is no longer shipped with the page: it is searched. Each
        // line is { product: {...}|null, variant_id: '', qty, price }.
        newLines: init.newLines || [],
        searchUrl: init.searchUrl || '',
        adjustments: init.adjustments || [],
        shipping: init.shipping || 0,
        discount: init.discount || 0,

        // ── Product search ───────────────────────────────────────────────────
        // One query at a time, keyed by the line being edited. `seq` drops a
        // slow response that lands after a newer one — otherwise typing
        // "ring" fast shows the results for "ri".
        query: {},
        results: {},
        searching: {},
        seq: 0,
        timer: null,

        search(i, term) {
            this.query[i] = term;
            clearTimeout(this.timer);

            // Mirrors the server: two characters of text, or a single digit
            // (a product ID read off a packing slip).
            const t = (term || '').trim();
            if (!t || (t.length < 2 && !/^\d$/.test(t))) {
                this.results[i] = [];
                this.searching[i] = false;
                return;
            }

            this.searching[i] = true;
            const mine = ++this.seq;
            this.timer = setTimeout(async () => {
                try {
                    const res = await fetch(`${this.searchUrl}?q=${encodeURIComponent(term.trim())}`, {
                        headers: { Accept: 'application/json' },
                    });
                    const data = await res.json();
                    if (mine !== this.seq) return;         // a newer keystroke won
                    this.results[i] = data.results || [];
                } catch (e) {
                    this.results[i] = [];
                } finally {
                    if (mine === this.seq) this.searching[i] = false;
                }
            }, 220);
        },

        choose(i, product) {
            const line = this.newLines[i];
            line.product = product;
            // One variation is no choice at all — pick it rather than making
            // her confirm it.
            line.variant_id = product.variants && product.variants.length === 1
                ? product.variants[0].id
                : '';
            this.query[i] = '';
            this.results[i] = [];
        },

        clearChoice(i) {
            this.newLines[i].product = null;
            this.newLines[i].variant_id = '';
            this.results[i] = [];
        },

        /** The variation picked on a line, if any. */
        chosenVariant(line) {
            if (!line.product || !line.variant_id) return null;
            return (line.product.variants || []).find((v) => v.id === Number(line.variant_id)) || null;
        },

        /** Catalogue price for a line — the variation's when one is picked. */
        catalogPrice(line) {
            if (!line.product) return '';
            const v = this.chosenVariant(line);
            return String(v ? v.price : line.product.price);
        },

        /** A variable product with no variation chosen cannot be saved. */
        needsVariant(line) {
            return !!line.product && line.product.variants && line.product.variants.length > 0 && !line.variant_id;
        },
        incomplete() {
            return this.newLines.some((l) => !l.product || this.needsVariant(l));
        },

        money(n) {
            return '৳' + (Math.round((Number(n) || 0) * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
        },
        subtotal() {
            const kept = this.items.reduce((s, it) => s + (Number(it.price) || 0) * (Number(it.quantity) || 0), 0);

            // Added lines count toward the running total too, otherwise the
            // figure on screen disagrees with the one that gets saved.
            const added = this.newLines.reduce((s, l) => {
                const typed = l.price !== '' && l.price !== null && l.price !== undefined;
                const unit = typed ? Number(l.price) : Number(this.catalogPrice(l) || 0);
                return s + unit * (Number(l.qty) || 0);
            }, 0);

            return kept + added;
        },
        adjTotal() {
            return this.adjustments.reduce((s, a) => s + (Number(a.amount) || 0), 0);
        },
        total() {
            return Math.max(0, this.subtotal() - (Number(this.discount) || 0) + (Number(this.shipping) || 0) + this.adjTotal());
        },
    }));

    // ── Landing page countdown ───────────────────────────────────────────────
    window.Alpine.data('countdownBox', (endsAtUnix) => ({
        units: [],
        // A page can be served from the LiteSpeed cache long after it was
        // rendered, so the deadline has to be re-checked in the browser rather
        // than trusted from render time alone.
        expired: false,
        start() {
            const tick = () => {
                const left = Math.max(0, endsAtUnix - Math.floor(Date.now() / 1000));
                this.expired = left <= 0;
                this.units = [
                    { label: 'Days', value: Math.floor(left / 86400) },
                    { label: 'Hours', value: Math.floor(left / 3600) % 24 },
                    { label: 'Mins', value: Math.floor(left / 60) % 60 },
                    { label: 'Secs', value: left % 60 },
                ];
            };
            tick();
            setInterval(tick, 1000);
        },
    }));

    // ── Homepage hero slideshow ──────────────────────────────────────────────
    // Cross-fades the hero panel between the uploaded hero image and the featured
    // products. Advancing pauses while the pointer is over the panel, so nothing
    // slides out from under someone about to click a product.
    window.Alpine.data('heroSlider', (count) => ({
        i: 0,
        timer: null,
        touchX: null,
        start() {
            this.stop();
            if (count > 1) {
                this.timer = setInterval(() => this.go(this.i + 1), 5500);
            }
        },
        stop() {
            clearInterval(this.timer);
            this.timer = null;
        },
        /** Wraps in both directions, so "previous" from the first slide is the last. */
        go(k) {
            this.i = ((k % count) + count) % count;
        },
        swipeStart(e) {
            this.touchX = e.changedTouches[0].clientX;
            this.stop();
        },
        swipeEnd(e) {
            if (this.touchX === null) {
                return;
            }
            const dx = e.changedTouches[0].clientX - this.touchX;
            // Only past a deliberate threshold — a tap on a product must stay a tap.
            if (Math.abs(dx) > 40) {
                this.go(dx < 0 ? this.i + 1 : this.i - 1);
            }
            this.touchX = null;
            this.start();
        },
    }));

    // ── Share button: native sheet on mobile, menu everywhere else ───────────
    window.Alpine.data('shareBox', (url, title) => ({
        open: false,
        copied: false,
        async trigger() {
            // navigator.share is the best experience where it exists (phones):
            // it offers WhatsApp / Messenger / everything the OS knows about.
            if (navigator.share) {
                try {
                    await navigator.share({ title, text: title, url });
                    return;
                } catch (e) {
                    // User dismissed the sheet, or the browser refused — fall
                    // through to our own menu rather than leaving them stuck.
                    if (e && e.name === 'AbortError') return;
                }
            }
            this.open = !this.open;
        },
        async copy() {
            try {
                await navigator.clipboard.writeText(url);
            } catch (e) {
                const t = document.createElement('textarea');
                t.value = url;
                document.body.appendChild(t);
                t.select();
                document.execCommand('copy');
                t.remove();
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; this.open = false; }, 1400);
        },
    }));

    // ── Header search type-ahead ─────────────────────────────────────────────
    window.Alpine.data('searchBox', () => ({
        q: '',
        results: [],
        open: false,
        loading: false,
        _timer: null,
        onInput() {
            clearTimeout(this._timer);
            if (this.q.trim().length < 2) { this.results = []; this.open = false; return; }
            this.loading = true;
            this._timer = setTimeout(() => this.fetch(), 250);
        },
        async fetch() {
            try {
                const res = await fetch('/search/suggest?q=' + encodeURIComponent(this.q));
                this.results = await res.json();
                this.open = true;
            } catch (e) { this.results = []; }
            this.loading = false;
        },
    }));

    // ── Admin: product ID (serial) that saves itself ────────────────────────
    // Blur or Enter writes the number straight away. The server swaps numbers
    // when one is taken, so the field reports back what it swapped with rather
    // than the change happening invisibly.
    window.Alpine.data('serialField', (url, initial) => ({
        busy: false,
        state: 'idle',
        note: '',
        last: initial ?? '',

        async save() {
            const value = this.$refs.input.value.trim();
            if (this.busy || value === this.last) return;

            this.busy = true;
            this.note = '';
            try {
                const body = new FormData();
                body.append('_method', 'PATCH');
                body.append('serial', value);

                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                    },
                    body,
                });
                const data = await res.json().catch(() => ({}));

                if (!res.ok || !data.ok) {
                    this.state = 'error';
                    this.note = data.message || (data.errors?.serial?.[0]) || 'Not saved';
                    return;
                }

                this.last = value;
                this.state = 'saved';
                this.note = data.swapped_with ? data.message : '✓';
                // A swap message is worth reading; a plain tick isn't.
                setTimeout(() => { this.note = ''; this.state = 'idle'; }, data.swapped_with ? 6000 : 1800);

                // The other row's number changed on the server — show that too.
                if (data.swapped_with) this.refreshOthers();
            } catch (e) {
                this.state = 'error';
                this.note = 'Not saved';
            } finally {
                this.busy = false;
            }
        },

        /**
         * Pull the swapped product's new number into its own field. Matched by
         * product id, not row position — sorting by ID reorders the list, so
         * position would copy numbers onto the wrong products.
         */
        async refreshOthers() {
            try {
                const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');

                const fresh = {};
                doc.querySelectorAll('input[data-product-id]').forEach((el) => {
                    fresh[el.dataset.productId] = el.value;
                });

                document.querySelectorAll('input[data-product-id]').forEach((el) => {
                    // Never clobber the field being edited, or one in use.
                    if (el === this.$refs.input || document.activeElement === el) return;
                    if (fresh[el.dataset.productId] !== undefined) el.value = fresh[el.dataset.productId];
                });
            } catch (e) { /* the number is saved either way */ }
        },
    }));

    // ── Admin: search pages and settings (layouts/_admin-search) ───────────
    // Every word typed must appear in the name, its section or its keywords.
    // Names that start with the words come first, then names that contain
    // them, then keyword matches; pages before settings within each.
    window.Alpine.data('adminSearch', (items) => ({
        open: false,
        q: '',
        index: 0,
        items,

        get results() {
            const words = this.q.toLowerCase().split(/\s+/).filter(Boolean);
            if (!words.length) {
                return this.items.filter((r) => r.kind === 'page').slice(0, 40);
            }
            const phrase = words.join(' ');
            return this.items
                .map((r) => {
                    const label = r.label.toLowerCase();
                    const hay = `${label} ${r.where.toLowerCase()} ${r.keywords.toLowerCase()}`;
                    if (!words.every((w) => hay.includes(w))) return null;
                    const rank = label.startsWith(phrase) ? 0 : label.includes(phrase) ? 1 : words.every((w) => label.includes(w)) ? 2 : 3;
                    return { r, rank: rank * 2 + (r.kind === 'setting' ? 1 : 0) };
                })
                .filter(Boolean)
                .sort((a, b) => a.rank - b.rank)
                .slice(0, 30)
                .map((x) => x.r);
        },

        show() {
            this.open = true;
            this.q = '';
            this.index = 0;
            this.$nextTick(() => this.$refs.q.focus());
        },

        close() {
            this.open = false;
        },

        move(step) {
            const n = this.results.length;
            if (!n) return;
            this.index = (this.index + step + n) % n;
            this.$nextTick(() => document.getElementById('admin-search-' + this.index)?.scrollIntoView({ block: 'nearest' }));
        },

        go(r) {
            if (!r) return;
            // Appearance keeps its tabs in localStorage; open the right one.
            if (r.tab) {
                try { localStorage.setItem('appearanceTab', r.tab); } catch (e) { /* private mode */ }
            }
            const target = new URL(r.url, window.location.href);
            const samePage = target.pathname === window.location.pathname && target.search === window.location.search;
            window.location.href = r.url;
            // Only the #hash changed: load the page again so it lands on the setting.
            if (samePage) window.location.reload();
        },
    }));

    // ── Admin: quick-edit a product (or one size/colour) ───────────────────
    // The form in admin/products/_quick-form, on the order page and the orders
    // list's "To prepare" panel. Saves over fetch so the page — and anything
    // typed on it — stays put, then fires a bubbling `product-saved` event
    // with the server's figures so the stock line around it can repaint.
    window.Alpine.data('productQuick', (url) => ({
        busy: false,
        state: 'idle',
        message: '',

        async save(form) {
            if (this.busy || !url) return;
            this.busy = true;
            this.message = '';
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    throw new Error(first || data.message || `Couldn't save (${res.status}).`);
                }
                this.state = 'saved';
                this.message = '✓ Saved';
                this.$dispatch('product-saved', data);
            } catch (e) {
                this.state = 'error';
                // A TypeError is the network itself ("Failed to fetch").
                this.message = (e instanceof TypeError || !e.message)
                    ? "Couldn't reach the store — try again." : e.message;
            } finally {
                this.busy = false;
            }
        },
    }));

    // ── Admin: inline price/stock save on the product list ──────────────────
    // Posts the row's form and patches the margin cell from the response, so
    // editing a price never reloads the page and loses the admin's place.
    window.Alpine.data('quickPrice', (url) => ({
        busy: false,
        state: 'idle',

        async save(form) {
            if (this.busy) return;
            this.busy = true;
            this.state = 'idle';
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                if (!res.ok) throw new Error(res.status);
                const data = await res.json();
                this.paintMargin(form, data);
                this.paintStatus(form, data);
                this.paintPanel(form, data);
                this.state = 'saved';
                setTimeout(() => { if (this.state === 'saved') this.state = 'idle'; }, 2500);
            } catch (e) {
                this.state = 'error';
            } finally {
                this.busy = false;
            }
        },

        /** Margin moves with the price, so repaint it rather than leave it stale. */
        paintMargin(form, data) {
            const cell = form.closest('td')?.nextElementSibling;
            if (!cell || !cell.hasAttribute('data-margin-cell')) return;

            if (data.margin_percent === null || data.margin_percent === undefined) {
                cell.innerHTML = '<span class="text-xs text-ink-700/40">—</span>';
                return;
            }
            const tone = data.margin_percent < 0 ? 'text-danger-600'
                : (data.margin_percent < 20 ? 'text-warning-600' : 'text-success-700');
            cell.innerHTML = `<span class="font-medium ${tone}">${data.margin_percent}%</span>`
                + `<div class="text-xs text-ink-700/50">${data.margin_amount ?? ''}/unit</div>`;
        },

        /**
         * Keep the row's Published/Draft badge and thumbnail honest after a save.
         * Both live outside this component's cell, so they are found from the
         * row rather than bound — the badge is server-rendered on load.
         */
        paintStatus(form, data) {
            const row = form.closest('tr');
            if (!row) return;

            if (data.status) {
                const badge = row.querySelector('[data-status-badge]');
                if (badge) {
                    const on = data.status === 'published';
                    badge.textContent = data.status;
                    badge.className = 'badge capitalize '
                        + (on ? 'bg-success-100 text-success-700' : 'bg-ink-100 text-ink-700');
                }
            }

            if (data.primary_image) {
                const thumb = row.querySelector('[data-row-thumb]');
                if (thumb) thumb.src = data.primary_image;
            }
        },

        /**
         * The quick-edit panel below carries the same price, compare-at, stock
         * and status, server-rendered when the page loaded. Left alone, opening
         * it after a row save and pressing Save would write the old numbers
         * back — so the panel follows the row, except for a box in use.
         */
        paintPanel(form, data) {
            const panel = form.closest('tr')?.nextElementSibling?.querySelector('form');
            if (!panel) return;

            [['price', 'price'], ['compare_at_price', 'compare_at_price'], ['stock_quantity', 'stock_quantity'], ['status', 'status']]
                .forEach(([field, key]) => {
                    const el = panel.querySelector(`[name="${field}"]`);
                    if (!el || el === document.activeElement || data[key] === undefined) return;
                    el.value = data[key] === null ? '' : data[key];
                });
        },
    }));

    /**
     * Admin: the expanded quick-edit panel under a product row.
     *
     * Saves over fetch — including the file inputs, which FormData carries
     * fine — so a full-page reload doesn't throw away the admin's filters, page
     * number and scroll position just to change a price.
     */
    window.Alpine.data('quickPanel', (url) => ({
        busy: false,
        state: 'idle',
        note: '',

        pickPrimary(id) {
            this.$refs.primary.value = id;
            // $root, not $el: called from a button's @click, where Alpine binds
            // $el to that button rather than to the component's root element.
            this.$root.querySelectorAll('[data-primary-pick]').forEach(btn => {
                const on = String(btn.dataset.primaryPick) === String(id);
                btn.classList.toggle('border-gold-600', on);
                btn.classList.toggle('border-transparent', !on);
                btn.querySelector('[data-primary-star]')?.classList.toggle('hidden', !on);
            });
        },

        async save(form) {
            if (this.busy) return;
            this.busy = true;
            this.state = 'idle';
            this.note = '';
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || res.status);

                this.paintRow(form, data);
                // The file inputs keep their selection otherwise, and saving
                // again would upload the same pictures a second time.
                form.querySelectorAll('input[type="file"]').forEach(i => { i.value = ''; });

                this.state = 'saved';
                this.note = data.message || 'Saved.';
                setTimeout(() => { if (this.state === 'saved') { this.state = 'idle'; this.note = ''; } }, 3000);
            } catch (e) {
                this.state = 'error';
                this.note = String(e.message || e).slice(0, 120);
            } finally {
                this.busy = false;
            }
        },

        /** The collapsed row above still shows the old numbers — update it. */
        paintRow(form, data) {
            const row = form.closest('tbody')?.querySelector('tr');
            if (!row) return;

            const badge = row.querySelector('[data-status-badge]');
            if (badge && data.status) {
                const on = data.status === 'published';
                badge.textContent = data.status;
                badge.className = 'badge capitalize ' + (on ? 'bg-success-100 text-success-700' : 'bg-ink-100 text-ink-700');
            }

            const thumb = row.querySelector('[data-row-thumb]');
            if (thumb && data.primary_image) {
                thumb.src = data.primary_image;
                thumb.classList.remove('hidden');
            }

            const price = row.querySelector('input[name="price"]');
            if (price && data.price !== undefined) price.value = data.price;

            // The row carries the compare-at price too, so it must not be left
            // showing the old one and write it back on the next row save.
            const compare = row.querySelector('input[name="compare_at_price"]');
            if (compare && data.compare_at_price !== undefined) {
                compare.value = data.compare_at_price === null ? '' : data.compare_at_price;
            }

            const stock = row.querySelector('input[name="stock_quantity"]');
            if (stock && data.stock_quantity !== undefined) stock.value = data.stock_quantity;

            const cell = row.querySelector('[data-margin-cell]');
            if (cell && data.margin_percent !== undefined) {
                if (data.margin_percent === null) {
                    cell.innerHTML = '<span class="text-xs text-ink-700/40">—</span>';
                } else {
                    const tone = data.margin_percent < 0 ? 'text-danger-600'
                        : (data.margin_percent < 20 ? 'text-warning-600' : 'text-success-700');
                    cell.innerHTML = `<span class="font-medium ${tone}">${data.margin_percent}%</span>`
                        + `<div class="text-xs text-ink-700/50">${data.margin_amount ?? ''}/unit</div>`;
                }
            }
        },
    }));

    /**
     * Admin → Appearance → Hero slider: reorder the saved slides.
     *
     * Drag a row by its ⠿ grip, or nudge it with the ▲/▼ arrows. Either way
     * the rows move on the page and every row's hidden "position" is
     * renumbered; the order is saved with the rest of the form. Rows keep their
     * stored index as the form key, so link edits and removals still land on
     * the right slide.
     *
     * Pointer events rather than HTML5 drag-and-drop, for the same reasons as
     * imageGrid below: Firefox and touch screens. Only the grip starts a drag,
     * so the link box can still be clicked into and selected as normal.
     */
    window.Alpine.data('heroSlideOrder', () => ({
        drag: null,
        from: null,

        init() {
            const list = this.$root;
            list.addEventListener('pointerdown', (e) => this.onDown(e), { passive: false });
            list.addEventListener('pointermove', (e) => this.onMove(e), { passive: false });
            list.addEventListener('pointerup', () => this.onUp());
            list.addEventListener('pointercancel', () => this.onUp());
        },

        rows() {
            return Array.from(this.$root.querySelectorAll(':scope > [data-slide-row]'));
        },

        move(row, dir) {
            const sibling = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
            if (!sibling) return;
            dir < 0 ? sibling.before(row) : sibling.after(row);
            this.renumber();
            row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        },

        renumber() {
            const rows = this.rows();
            rows.forEach((row, n) => {
                row.querySelector('[data-slide-pos]').value = n;
                row.querySelector('[data-slide-up]').disabled = n === 0;
                row.querySelector('[data-slide-down]').disabled = n === rows.length - 1;
            });
        },

        onDown(e) {
            const grip = e.target.closest('[data-slide-grip]');
            if (!grip || (e.pointerType === 'mouse' && e.button !== 0)) return;

            e.preventDefault();
            this.from = { y: e.clientY, row: grip.closest('[data-slide-row]'), id: e.pointerId };
        },

        onMove(e) {
            if (!this.from) return;

            if (!this.drag) {
                if (Math.abs(e.clientY - this.from.y) < 4) return;

                this.drag = this.from.row;
                this.drag.classList.add('opacity-50', 'ring-2', 'ring-gold-500');
                document.body.style.userSelect = 'none';
                try {
                    this.$root.setPointerCapture(this.from.id);
                } catch (err) {
                    // Pointer already released; the drag still works without capture.
                }
            }

            e.preventDefault();

            // Before the first row whose middle sits below the pointer, else last.
            const others = this.rows().filter((row) => row !== this.drag);
            const next = others.find((row) => {
                const box = row.getBoundingClientRect();
                return e.clientY < box.top + box.height / 2;
            });
            if (next) {
                if (next.previousElementSibling !== this.drag) next.before(this.drag);
            } else if (others.length && others[others.length - 1].nextElementSibling !== this.drag) {
                others[others.length - 1].after(this.drag);
            }
        },

        onUp() {
            if (this.drag) {
                this.drag.classList.remove('opacity-50', 'ring-2', 'ring-gold-500');
                this.renumber();
            }
            if (this.from) {
                try {
                    this.$root.releasePointerCapture(this.from.id);
                } catch (err) {
                    // Already gone.
                }
            }
            document.body.style.userSelect = '';
            this.drag = null;
            this.from = null;
        },
    }));

    /**
     * Admin: the product editor's image gallery.
     *
     * Starring or deleting an image used to submit a hidden form, which reloaded
     * the editor and threw away every unsaved change on the rest of the page —
     * the name, price and description someone had just typed. These act over
     * fetch and repaint the affected cards instead.
     */
    window.Alpine.data('imageGrid', () => ({
        busy: null,

        // ── Reordering ──────────────────────────────────────────────────
        //
        // This lived in an inline <script> at the bottom of the product form
        // and stopped working the first time anything on that page was saved:
        // admin-ajax.js swaps <main> with `innerHTML`, which drops the script's
        // element listeners, and a <script> inserted that way never runs again.
        // So dragging worked exactly once per full page load and silently died
        // after the first background save — which is most of the time.
        //
        // Alpine re-initialises components inside swapped markup, so living
        // here means it comes back every time. The listeners are delegated to
        // the grid, so images added or removed after load are draggable too.
        //
        // Pointer events rather than HTML5 drag-and-drop: the old version never
        // called dataTransfer.setData(), so Firefox refused to begin a drag at
        // all, and it had no touch support of any kind.
        drag: null,
        from: null,

        init() {
            const grid = this.$root;

            // passive:false — a touch drag has to be able to preventDefault.
            grid.addEventListener('pointerdown', (e) => this.onDown(e), { passive: false });
            grid.addEventListener('pointermove', (e) => this.onMove(e), { passive: false });
            grid.addEventListener('pointerup', () => this.onUp());
            grid.addEventListener('pointercancel', () => this.onUp());
            grid.addEventListener('keydown', (e) => this.onKey(e));
            grid.addEventListener('change', (e) => {
                if (e.target.classList.contains('img-sel-cb')) this.refreshSelection();
            });
            // Native image dragging would otherwise fight the pointer handlers.
            grid.addEventListener('dragstart', (e) => e.preventDefault());

            this.refreshSelection();
            document.getElementById('imgBulkDelBtn')
                ?.addEventListener('click', () => this.bulkDelete());
        },

        onDown(e) {
            // Buttons, the select checkbox and links keep their own behaviour.
            if (e.target.closest('button, input, label, a')) return;
            if (e.pointerType === 'mouse' && e.button !== 0) return;

            const card = e.target.closest('.img-card');
            if (!card || !this.$root.contains(card)) return;

            this.from = { x: e.clientX, y: e.clientY, card, id: e.pointerId };
        },

        onMove(e) {
            if (!this.from) return;

            if (!this.drag) {
                // A threshold, so a click on a card is still a click.
                const moved = Math.hypot(e.clientX - this.from.x, e.clientY - this.from.y);
                if (moved < (e.pointerType === 'touch' ? 8 : 5)) return;

                this.drag = this.from.card;
                this.drag.classList.add('opacity-50', 'ring-2', 'ring-gold-500');
                document.body.style.userSelect = 'none';

                // Capture keeps the moves coming when the pointer leaves the
                // grid — dragging the last image below the fold, say. It throws
                // if the pointer has already been released, and losing capture
                // is survivable while losing the drag is not.
                try {
                    this.$root.setPointerCapture(this.from.id);
                } catch (err) {
                    // No active pointer to capture; carry on without it.
                }
            }

            e.preventDefault();
            this.placeAt(e.clientX, e.clientY);
        },

        onUp() {
            if (this.drag) {
                this.drag.classList.remove('opacity-50', 'ring-2', 'ring-gold-500');
                this.drag.focus?.();
                this.syncOrder();
            }

            if (this.from) {
                try {
                    this.$root.releasePointerCapture(this.from.id);
                } catch (err) {
                    // The pointer is already gone; nothing to release.
                }
            }

            document.body.style.userSelect = '';
            this.drag = null;
            this.from = null;
        },

        /**
         * Move the dragged card to wherever the pointer is.
         *
         * Nearest card by centre distance, then before or after it depending on
         * which side of its middle the pointer sits. The old version asked "is
         * the pointer past halfway vertically OR horizontally", which in a
         * three-column grid made the top-right of a tile and its bottom-left
         * both count as "after" — so an image jumped a slot or refused to move
         * depending on where inside a tile you happened to be. Centre distance
         * reads a wrapped grid the way a person does.
         */
        placeAt(x, y) {
            const cards = Array.from(this.$root.querySelectorAll('.img-card'))
                .filter((c) => c !== this.drag);

            let best = null;
            let bestDistance = Infinity;

            for (const card of cards) {
                const box = card.getBoundingClientRect();
                const distance = Math.hypot(
                    x - (box.left + box.width / 2),
                    y - (box.top + box.height / 2),
                );

                if (distance < bestDistance) {
                    bestDistance = distance;
                    best = { card, after: x > box.left + box.width / 2 };
                }
            }

            if (!best) return;

            const target = best.after ? best.card.nextSibling : best.card;
            if (target !== this.drag) this.$root.insertBefore(this.drag, target);
        },

        /** Arrow keys move a focused image. A drag is not everyone's pointer. */
        onKey(e) {
            const card = e.target.closest('.img-card');
            if (!card || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;

            e.preventDefault();
            const sibling = e.key === 'ArrowLeft' ? card.previousElementSibling : card.nextElementSibling;
            if (!sibling) return;

            this.$root.insertBefore(
                e.key === 'ArrowLeft' ? card : sibling,
                e.key === 'ArrowLeft' ? sibling : card,
            );
            card.focus();
            this.syncOrder();
        },

        /**
         * Write the order into hidden inputs after every change rather than on
         * submit. The submit listener this replaces was registered by that same
         * dead inline script, so after a background save the form posted no
         * order at all — a drag appeared to work and was then forgotten.
         */
        syncOrder() {
            const out = document.getElementById('imgOrderInputs');
            if (!out) return;

            out.innerHTML = '';
            this.$root.querySelectorAll('.img-card').forEach((card) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'image_order[]';
                input.value = card.dataset.imgId;
                out.appendChild(input);
            });
        },

        // ── Bulk delete ─────────────────────────────────────────────────
        selected() {
            return Array.from(this.$root.querySelectorAll('.img-sel-cb')).filter((c) => c.checked);
        },

        refreshSelection() {
            const n = this.selected().length;
            const count = document.getElementById('imgSelCount');
            const button = document.getElementById('imgBulkDelBtn');

            if (count) count.textContent = n;
            if (button) button.classList.toggle('hidden', n === 0);
        },

        bulkDelete() {
            const ids = this.selected().map((c) => c.value);
            if (!ids.length) return;
            if (! window.confirm('Delete ' + ids.length + ' selected image(s)? This cannot be undone.')) return;

            const form = document.getElementById('img-bulk-del');
            const inputs = document.getElementById('imgBulkInputs');
            if (!form || !inputs) return;

            inputs.innerHTML = '';
            ids.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'image_ids[]';
                input.value = id;
                inputs.appendChild(input);
            });

            // requestSubmit, not submit: the latter bypasses the submit event,
            // and with it admin-ajax's background post.
            form.requestSubmit ? form.requestSubmit() : form.submit();
        },

        async makePrimary(id, url) {
            if (this.busy) return;
            this.busy = id;
            try {
                const res = await this.post(url);
                if (!res.ok) throw new Error(res.status);
                this.paintPrimary(id);
            } catch (e) {
                window.alert('Could not set the primary image. Please try again.');
            } finally {
                this.busy = null;
            }
        },

        async remove(id, url) {
            if (this.busy || !window.confirm('Delete this image?')) return;

            // Held now, deliberately. $root resolves by walking up from the
            // clicked button, and that button lives inside the card about to be
            // removed — once it is detached there is no x-data ancestor left to
            // find, and every later lookup would silently match nothing.
            const root = this.$root;

            this.busy = id;
            try {
                const res = await this.post(url, 'DELETE');
                if (!res.ok) throw new Error(res.status);
                const data = await res.json();

                root.querySelector(`[data-img-id="${id}"]`)?.remove();
                // Deleting the primary promotes the next image server-side;
                // mirror that here so the star doesn't vanish from the grid.
                if (data.primary_id) this.paintPrimary(data.primary_id, root);
            } catch (e) {
                window.alert('Could not delete that image. Please try again.');
            } finally {
                this.busy = null;
            }
        },

        post(url, method = 'POST') {
            const body = new FormData();
            body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
            if (method !== 'POST') body.append('_method', method);

            return fetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
        },

        /**
         * Exactly one card wears the star and the ring.
         *
         * $root, not $el: these run from a card button's @click, and Alpine
         * binds $el to the button that was clicked rather than to the grid.
         * Callers that are about to detach that button pass the root in.
         */
        paintPrimary(id, root = null) {
            (root ?? this.$root).querySelectorAll('.img-card').forEach(card => {
                const on = String(card.dataset.imgId) === String(id);
                card.querySelector('[data-img]')?.classList.toggle('ring-2', on);
                card.querySelector('[data-img]')?.classList.toggle('ring-gold-500', on);
                card.querySelector('[data-star]')?.classList.toggle('hidden', !on);
                card.querySelector('[data-make-primary]')?.classList.toggle('hidden', on);
            });
        },
    }));

    // ── Admin: product editor (simple/variable + multi-attribute variants) ───
    window.Alpine.data('productForm', (config) => ({
        type: config.type || 'simple',
        attributes: config.attributes || [],   // [{ name, values }] (values = comma string)
        variants: config.variants || [],       // [{ attrs:{Size:'7'}, price, stock, sku, image_id }]
        images: config.images || [],           // product gallery [{id, url}] for per-variant images
        offers: config.offers || [],
        // Bound by the "Pre-order item" checkbox, and read by the offer rows to
        // warn when a pre-order-only tier sits on a product that isn't one.
        // Blade has always passed it in the config; without this line the
        // property never existed and every x-model/x-show on it threw.
        isPreorder: !! config.isPreorder,
        /** The variations ticked for pre-order by themselves. */
        get preorderVariants() { return this.type === 'variable' ? this.variants.filter((v) => v.preorder) : []; },
        get takesPreorders() { return this.isPreorder || this.preorderVariants.length > 0; },
        get preorderLabels() { return this.preorderVariants.map((v) => Object.values(v.attrs).join(' / ')).join(', '); },
        price: Number(config.price) || 0,
        cost: Number(config.cost) || 0,
        transport: Number(config.transport) || 0,

        get profit() { return this.price - this.cost - this.transport; },
        get margin() { return this.price > 0 ? (this.profit / this.price * 100) : 0; },
        fmt(n) { return '৳' + Number(n).toLocaleString('en-BD', { maximumFractionDigits: 2 }); },

        // ── Product offers ──────────────────────────────────────────────
        blankOffer(minQty) {
            return { min_qty: minQty, type: 'percent', value: '', title: '', badge: '', highlight: false, preorder_only: false };
        },
        addOffer() {
            const next = this.offers.length ? Number(this.offers[this.offers.length - 1].min_qty || 1) + 1 : 2;
            this.offers.push(this.blankOffer(next));
        },
        /** A plain discount on this product — no bundle required. */
        addFlatOffer() { this.offers.push(this.blankOffer(1)); },
        /** A proven 2/3/5 ladder to start from, sized to this product's price. */
        offerPreset() {
            this.offers = [
                { ...this.blankOffer(2), value: 5 },
                { ...this.blankOffer(3), value: 10, badge: 'MOST POPULAR', highlight: true },
                { ...this.blankOffer(5), value: 15, badge: 'BEST VALUE' },
            ];
        },
        /** Only one tier may be the hero card. */
        setHighlight(i, on) {
            this.offers.forEach((o, j) => { o.highlight = on && i === j; });
        },
        /** The tier's discount as a percent of this product's price. */
        offerPercent(o) {
            const v = Number(o.value) || 0;
            if (v <= 0) return 0;
            if (o.type === 'amount') return this.price > 0 ? Math.min(90, v / this.price * 100) : 0;
            if (o.type === 'unit_price') return this.price > 0 ? Math.max(0, Math.min(90, (1 - v / this.price) * 100)) : 0;
            return Math.min(90, v);
        },
        /** Mirrors Product::autoOfferLabel so the placeholder matches the storefront. */
        autoOfferLabel(o) {
            const q = Number(o.min_qty) || 1;
            const v = Number(o.value) || 0;
            const pre = !!o.preorder_only;
            if (q <= 1) {
                if (o.type === 'amount') return `${pre ? 'Pre-order and save' : 'Save'} ${this.fmt(v)} each`;
                if (o.type === 'unit_price') return `${pre ? 'Pre-order price:' : 'Yours at'} ${this.fmt(v)} each`;
                return `${pre ? 'Pre-order now and get' : 'Get'} ${Math.round(v * 100) / 100}% off`;
            }
            const buy = `${pre ? 'Pre-order' : 'Buy'} ${q}+`;
            if (o.type === 'amount') return `${buy} & save ${this.fmt(v)} each`;
            if (o.type === 'unit_price') return `${buy} at ${this.fmt(v)} each`;
            return `${buy} & get ${Math.round(v * 100) / 100}% off`;
        },
        offerSummary(o) {
            const pct = this.offerPercent(o);
            if (!pct) return 'Enter a value to see what the customer pays.';
            const each = Math.round(this.price * (1 - pct / 100) * 100) / 100;
            const qty = Number(o.min_qty) || 1;
            const margin = ` · you keep ${this.fmt(each - this.cost - this.transport)} margin per unit`;

            return qty <= 1
                ? `${this.fmt(each)} on every order (${Math.round(pct * 10) / 10}% off)${margin}`
                : `${this.fmt(each)} each (${Math.round(pct * 10) / 10}% off) · ${qty} for ${this.fmt(each * qty)}${margin}`;
        },

        addAttribute() { this.attributes.push({ name: '', values: '' }); },
        removeAttribute(i) { this.attributes.splice(i, 1); this.generate(); },

        keyOf(attrs) { return Object.keys(attrs).sort().map(k => k + ':' + attrs[k]).join('|'); },
        label(attrs) { return Object.entries(attrs).map(([k, v]) => k + ': ' + v).join(' · '); },
        attrNames(v) { return Object.keys(v.attrs); },
        imageThumb(id) { const im = this.images.find(x => Number(x.id) === Number(id)); return im ? im.url : null; },

        /** Rebuild the variant matrix as the cartesian product of attribute values. */
        generate() {
            const defs = this.attributes
                .map(a => ({ name: (a.name || '').trim(), vals: (a.values || '').split(',').map(s => s.trim()).filter(Boolean) }))
                .filter(a => a.name && a.vals.length);
            if (!defs.length) { this.variants = []; return; }

            let combos = [[]];
            for (const d of defs) {
                const next = [];
                for (const c of combos) for (const v of d.vals) next.push([...c, [d.name, v]]);
                combos = next;
            }
            const prev = {};
            for (const v of this.variants) prev[this.keyOf(v.attrs)] = v;

            this.variants = combos.map(combo => {
                const attrs = {};
                combo.forEach(([n, v]) => { attrs[n] = v; });
                const old = prev[this.keyOf(attrs)];
                return { attrs, price: old ? old.price : '', compare: old ? old.compare : '', stock: old ? old.stock : 0, preorder: old ? !!old.preorder : false, sku: old ? old.sku : '', image_id: old ? (old.image_id || '') : '' };
            });
        },
    }));

    // ── Admin: smart-collection rule builder ─────────────────────────────────
    // Mirrors the segment builder's job for customers: pick conditions, see the
    // match count update live before anything is saved.
    window.Alpine.data('collectionBuilder', (cfg) => ({
        rules: cfg.rules || [],
        fields: cfg.fields || {},
        operatorLabels: cfg.operatorLabels || {},
        match: cfg.match || 'all',
        type: cfg.type || 'smart',
        count: cfg.count || 0,
        ignored: 0,
        previewUrl: cfg.previewUrl,
        collectionId: cfg.collectionId || null,

        firstField() { return Object.keys(this.fields)[0] || 'tag'; },

        addRule() {
            const field = this.firstField();
            this.rules.push({ field, operator: this.fields[field].operators[0], value: '' });
        },

        // Switching field can strand an operator the new field does not accept
        // (price "is at least" -> in stock). Snap to the first valid one.
        onFieldChange(r) {
            const ops = this.fields[r.field]?.operators || [];
            if (!ops.includes(r.operator)) r.operator = ops[0];
            if (['boolean', 'collection'].includes(this.fields[r.field]?.type)) r.value = '';
            this.preview();
        },

        needsTypedValue(r) {
            const type = this.fields[r.field]?.type;
            return type !== 'boolean' && type !== 'select' && type !== 'collection';
        },

        placeholderFor(r) {
            const type = this.fields[r.field]?.type;
            if (type === 'number') return 'e.g. 2000';
            if (type === 'date') return 'days, e.g. 30';
            return r.field === 'tag' ? 'e.g. gift' : 'value';
        },

        preview() {
            if (!this.previewUrl) return;
            clearTimeout(this._t);
            this._t = setTimeout(async () => {
                try {
                    const res = await fetch(this.previewUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=\"csrf-token\"]')?.content || '',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ rules: this.rules, match: this.match, collection_id: this.collectionId }),
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    this.count = data.count;
                    this.ignored = data.submitted_rules - data.usable_rules;
                } catch (e) { /* leave the last good count on screen */ }
            }, 250);
        },
    }));

    // ── Admin: a collection's / category's own shopper filters ───────────────
    // One row per filter the pieces can offer (App\Services\CollectionFilters):
    // switch, order, rename, and for Collection / Category / Price which
    // choices it offers. The whole state posts as one JSON field.
    window.Alpine.data('shopperFilters', (cfg) => ({
        enabled: !!cfg.enabled,
        facets: (cfg.facets || []).map((f) => ({
            ...f,
            categories: [...(f.categories || [])],
            collections: [...(f.collections || [])],
            rangesText: (f.ranges || []).map((r) => (r[1] === null ? `${r[0]}+` : `${r[0]}-${r[1]}`)).join('\n'),
        })),

        move(i, delta) {
            const j = i + delta;
            if (j < 0 || j >= this.facets.length) return;
            const list = [...this.facets];
            [list[i], list[j]] = [list[j], list[i]];
            this.facets = list;
        },

        toggle(f, field, id) {
            f[field] = f[field].includes(id) ? f[field].filter((x) => x !== id) : [...f[field], id];
        },

        onCount() { return this.facets.filter((f) => f.on && f.available).length; },

        json() {
            return JSON.stringify({
                enabled: this.enabled,
                facets: this.facets.map((f) => {
                    const row = { key: f.key, label: f.label, on: f.on };
                    if (f.key === 'category') row.categories = f.categories;
                    if (f.key === 'collections') row.collections = f.collections;
                    if (f.key === 'price') row.ranges = f.rangesText;
                    return row;
                }),
            });
        },
    }));

    // ── Admin: "Show these first" on a collection / category ─────────────────
    // The owner's picks, in order, posted whole as first_products_json
    // (App\Support\ShowFirstPicker). Drag to reorder, or ▲▼ on a phone.
    window.Alpine.data('showFirstPicker', (cfg) => ({
        options: cfg.options || [],
        chosen: cfg.chosen || [],
        max: cfg.max || 20,
        q: '',
        dragging: null,
        over: null,

        matches() {
            const q = this.q.trim().toLowerCase();
            if (!q) return [];
            const taken = new Set(this.chosen.map((p) => p.id));
            return this.options
                .filter((p) => !taken.has(p.id) && `${p.name} ${p.sku || ''}`.toLowerCase().includes(q))
                .slice(0, 10);
        },

        // The collection form warns before its Remove buttons reload the page
        // with unsaved edits; it listens for change events, which clicks here
        // would not otherwise send.
        changed() {
            this.$root.dispatchEvent(new Event('change', { bubbles: true }));
        },

        add(p) {
            if (this.chosen.length >= this.max || this.chosen.some((c) => c.id === p.id)) return;
            this.chosen = [...this.chosen, p];
            this.q = '';
            this.changed();
        },

        remove(i) {
            this.chosen = this.chosen.filter((_, n) => n !== i);
            this.changed();
        },

        move(i, delta) {
            const j = i + delta;
            if (j < 0 || j >= this.chosen.length) return;
            const list = [...this.chosen];
            [list[i], list[j]] = [list[j], list[i]];
            this.chosen = list;
            this.changed();
        },

        dragStart(i, e) {
            this.dragging = i;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(i));
        },

        drop(i) {
            if (this.dragging === null || this.dragging === i) {
                this.dragging = null;
                this.over = null;
                return;
            }
            const list = [...this.chosen];
            const [row] = list.splice(this.dragging, 1);
            list.splice(i, 0, row);
            this.chosen = list;
            this.dragging = null;
            this.over = null;
            this.changed();
        },

        json() {
            return JSON.stringify(this.chosen.map((p) => p.id));
        },
    }));

    // ── Admin: mega-menu builder ─────────────────────────────────────────────
    window.Alpine.data('menuBuilder', (initial, collections) => ({
        items: initial || [],
        collections: collections || [],
        open: null,
        blank() { return { label: 'New item', type: 'link', url: '#', target: 'custom', collection_id: '', new_tab: false, badge: '', icon: null, view_all_mobile: true, children: [], columns: [] }; },
        // Point an entry at a collection: copy its URL in, and adopt its name
        // when the label is still the placeholder.
        applyTarget(o) {
            if (o.target !== 'collection') { o.collection_id = ''; return; }
            const c = this.collections.find((x) => String(x.id) === String(o.collection_id));
            if (!c) return;
            o.url = c.url;
            if (!o.label || o.label === 'New item' || o.label === '') o.label = c.name;
        },
        add() { this.items.push(this.blank()); this.open = this.items.length - 1; },
        remove(i) { this.items.splice(i, 1); this.open = null; },
        // Every list in the editor moves the same way: the menu, a dropdown's
        // links, the columns and their links. An open item stays open.
        shift(list, i, d) {
            const j = i + d;
            if (j < 0 || j >= list.length) return;
            list.splice(j, 0, list.splice(i, 1)[0]);
            if (list === this.items) this.open = this.open === i ? j : (this.open === j ? i : this.open);
        },
        toggle(i) { this.open = this.open === i ? null : i; },
        addChild(it) { it.children.push({ label: '', url: '#', target: 'custom', collection_id: '', new_tab: false }); },
        removeChild(it, j) { it.children.splice(j, 1); },
        addColumn(it) { it.columns.push({ heading: 'New column', links: [{ label: '', url: '#', new_tab: false }] }); },
        removeColumn(it, k) { it.columns.splice(k, 1); },
        addLink(col) { col.links.push({ label: '', url: '#', target: 'custom', collection_id: '', new_tab: false }); },
        removeLink(col, l) { col.links.splice(l, 1); },
        get json() { return JSON.stringify(this.items); },
    }));

    // ── Admin: find a product and open its reviews ──────────────────────────
    //
    // Filters the page's own product list as the owner types — every word has
    // to appear in the name, SKU or "#ID", the same all-words rule the server
    // search applies when Enter is pressed instead. Arrow keys move, Enter
    // opens the highlighted product, and with nothing highlighted Enter just
    // submits the form for the server's fuller search.
    window.Alpine.data('reviewProductPicker', (products, baseUrl, initial) => ({
        products: products || [],
        q: initial || '',
        open: false,
        active: -1,
        get results() {
            const words = this.q.toLowerCase().replace(/#/g, ' ').split(/[\s,]+/).filter(Boolean);
            if (!words.length) return [];
            return this.products
                .filter((p) => {
                    const hay = [p.name, p.sku || '', p.serial ? String(p.serial) : ''].join(' ').toLowerCase();
                    return words.every((w) => hay.includes(w));
                })
                .slice(0, 12);
        },
        urlFor(p) {
            return baseUrl + (baseUrl.includes('?') ? '&' : '?') + 'product=' + encodeURIComponent(p.id);
        },
        move(step) {
            const n = this.results.length;
            if (!n) return;
            this.open = true;
            this.active = this.active < 0
                ? (step > 0 ? 0 : n - 1)
                : (this.active + step + n) % n;
            // The list scrolls; Enter must never open a row the owner cannot see.
            this.$nextTick(() => this.$root.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }));
        },
        choose(e) {
            const pick = this.results[this.active];
            if (this.open && pick) {
                e.preventDefault();
                window.location.href = this.urlFor(pick);
            }
        },
    }));

    // ── Admin: typing in a batch of reviews that arrived in Messenger ────────
    //
    // Rows are keyed by a made-up id rather than their position, so adding or
    // removing one never re-labels the file input a row already holds.
    window.Alpine.data('reviewBatch', (oldRows, today) => {
        let seq = 0;
        const blank = () => ({
            id: 'r' + (seq++), author_name: '', reviewed_on: today, rating: '5',
            phone: '', title: '', body: '', is_verified_buyer: false,
        });

        return {
            open: false,
            rows: (oldRows || []).length
                ? oldRows.map((r) => Object.assign(blank(), r, {
                    rating: String(r.rating || 5),
                    is_verified_buyer: r.is_verified_buyer === '1' || r.is_verified_buyer === true,
                }))
                : [blank()],
            // A batch is usually one conversation's worth of messages, so a new
            // row starts on the date the row above it carries.
            addRow() {
                const last = this.rows[this.rows.length - 1];
                this.rows.push(Object.assign(blank(), { reviewed_on: last ? last.reviewed_on : today }));
            },
        };
    });

    // ── Admin: homepage section/block builder ───────────────────────────────
    window.Alpine.data('homeBuilder', (init) => ({
        blocks: (init && init.blocks) || [],
        newType: 'product_carousel',
        blankCta() { return { image: '', eyebrow: '', heading: '', subheading: '', button_text: '', button_link: '', align: 'center', height: 'md' }; },
        add() {
            this.blocks.push({ type: this.newType, enabled: true, title: '', layout: 'single',
                images: [], videos: [], source: 'new', category_id: '', limit: 10, view_all_link: '', banner: { image: '', link: '' }, cta: this.blankCta(), html: '', review_ids: [] });
        },
        remove(i) { this.blocks.splice(i, 1); },
        move(i, d) { const j = i + d; if (j < 0 || j >= this.blocks.length) return; [this.blocks[i], this.blocks[j]] = [this.blocks[j], this.blocks[i]]; },
        addImage(b) { if (!b.images) b.images = []; b.images.push({ image: '', link: '' }); },
        addVideo(b) { if (!b.videos) b.videos = []; b.videos.push({ title: '', url: '' }); },
        addFaq(b) { if (!b.faqs) b.faqs = []; b.faqs.push({ q: '', a: '' }); },
        ensure(b) { b.images = b.images || []; b.videos = b.videos || []; b.faqs = b.faqs || []; b.banner = b.banner || { image: '', link: '' }; b.cta = b.cta || this.blankCta(); b.review_ids = (b.review_ids || []).map(Number); return ''; },
    }));

    // ── Admin: the homepage builder (Appearance → Homepage, 2026-10-24) ──
    // One list of every homepage section in page order — built-in sections
    // (server-rendered panels) and custom sections (homeBlock below) mixed.
    // Order is simply the DOM order: each panel carries a hidden
    // section_order[] input, so the form posts the tokens top to bottom.
    // Drag by the ⠿ grip or use ▲/▼.
    window.Alpine.data('homeSections', () => ({
        drag: null,
        from: null,
        newType: 'product_carousel',

        init() {
            const list = this.$refs.list;
            list.addEventListener('pointerdown', (e) => this.onDown(e), { passive: false });
            list.addEventListener('pointermove', (e) => this.onMove(e), { passive: false });
            list.addEventListener('pointerup', () => this.onUp());
            list.addEventListener('pointercancel', () => this.onUp());
            this.renumber();
        },

        rows() {
            return Array.from(this.$refs.list.querySelectorAll(':scope > [data-section-row]'));
        },

        move(row, dir) {
            const sibling = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
            if (!sibling) return;
            dir < 0 ? sibling.before(row) : sibling.after(row);
            this.renumber();
            row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        },

        renumber() {
            const rows = this.rows();
            rows.forEach((row, n) => {
                const up = row.querySelector('[data-section-up]');
                const down = row.querySelector('[data-section-down]');
                if (up) up.disabled = n === 0;
                if (down) down.disabled = n === rows.length - 1;
                const num = row.querySelector('[data-section-num]');
                if (num) num.textContent = String(n + 1).padStart(2, '0');
            });
        },

        // A new custom section: clone the hidden panel template, give it its
        // block data, and put it at the bottom. Alpine starts it on insert.
        add() {
            const id = 'b' + Math.random().toString(36).slice(2, 10);
            const node = this.$refs.blockTpl.content.firstElementChild.cloneNode(true);
            node.setAttribute('x-data', `homeBlock(${JSON.stringify({ id, type: this.newType, enabled: true, title: '' })}, true)`);
            this.$refs.list.appendChild(node);
            this.$nextTick(() => {
                this.renumber();
                node.scrollIntoView({ block: 'center', behavior: 'smooth' });
            });
        },

        onDown(e) {
            const grip = e.target.closest('[data-section-grip]');
            if (!grip || (e.pointerType === 'mouse' && e.button !== 0)) return;
            e.preventDefault();
            this.from = { y: e.clientY, row: grip.closest('[data-section-row]'), id: e.pointerId };
        },

        onMove(e) {
            if (!this.from) return;
            if (!this.drag) {
                if (Math.abs(e.clientY - this.from.y) < 4) return;
                this.drag = this.from.row;
                this.drag.classList.add('opacity-60', 'ring-2', 'ring-gold-500');
                document.body.style.userSelect = 'none';
                try { this.$refs.list.setPointerCapture(this.from.id); } catch (err) { /* released already */ }
            }
            e.preventDefault();
            const others = this.rows().filter((row) => row !== this.drag);
            const next = others.find((row) => {
                const box = row.getBoundingClientRect();
                return e.clientY < box.top + Math.min(box.height, 64) / 2;
            });
            if (next) {
                if (next.previousElementSibling !== this.drag) next.before(this.drag);
            } else if (others.length && others[others.length - 1].nextElementSibling !== this.drag) {
                others[others.length - 1].after(this.drag);
            }
        },

        onUp() {
            if (this.drag) {
                this.drag.classList.remove('opacity-60', 'ring-2', 'ring-gold-500');
                this.renumber();
            }
            if (this.from) {
                try { this.$refs.list.releasePointerCapture(this.from.id); } catch (err) { /* gone */ }
            }
            document.body.style.userSelect = '';
            this.drag = null;
            this.from = null;
        },
    }));

    // The builder's live preview (owner, 2026-10-24): the homepage as the
    // form stands, before Save. Any edit inside the builder posts the form —
    // without file uploads, which only arrive with a real save — to
    // /admin/appearance/preview, which keeps the draft under a private token;
    // the frame then reloads that draft, holding its scroll position, and
    // opening a section scrolls the frame to it. Desktop or phone width.
    window.Alpine.data('homePreview', (cfg) => ({
        device: 'desktop',
        status: 'live',         // live | pending | updating | error
        src: cfg.homeUrl,
        focusKey: null,
        open: false,            // the full-screen preview below the xl breakpoint
        timer: null,
        seq: 0,
        keep: 0,
        scale: 1,
        frameW: 1280,
        frameH: 800,

        init() {
            const scope = document.getElementById('home-builder');
            const kick = (e) => {
                if (e && e.target && e.target.type === 'file') return;   // uploads show after Save
                this.schedule();
            };
            scope.addEventListener('input', kick);
            scope.addEventListener('change', kick);
            // Reordering, adding and removing rows change the DOM, not a value.
            setTimeout(() => {
                const list = scope.querySelector('[x-ref="list"]');
                if (list) new MutationObserver(() => this.schedule()).observe(list, { childList: true });
                scope.querySelectorAll('[data-slide-row]').forEach((row) => new MutationObserver(() => this.schedule()).observe(row.parentElement, { childList: true }));
            }, 1000);
            window.addEventListener('home-focus', (e) => { this.focusKey = e.detail; this.scrollToFocus(); });
            window.addEventListener('resize', () => this.fit());
            this.$watch('device', () => this.$nextTick(() => this.fit()));
            this.$watch('open', () => this.$nextTick(() => this.fit()));
            this.$nextTick(() => this.fit());
        },

        schedule() {
            clearTimeout(this.timer);
            this.status = 'pending';
            this.timer = setTimeout(() => this.refresh(), 700);
        },

        async refresh() {
            const form = this.$root.closest('form');
            const lean = new FormData();
            for (const [k, v] of new FormData(form).entries()) {
                if (!(v instanceof File)) lean.append(k, v);
            }
            const n = ++this.seq;
            this.status = 'updating';
            try {
                const res = await fetch(cfg.previewUrl, { method: 'POST', body: lean, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (n !== this.seq) return;           // a newer edit is on its way
                if (!res.ok) { this.status = 'error'; return; }
                const { url } = await res.json();
                this.keep = this.frameScroll();
                this.src = url;
            } catch (err) {
                if (n === this.seq) this.status = 'error';
            }
        },

        frameDoc() {
            try { return this.$refs.frame.contentDocument; } catch (err) { return null; }
        },

        frameScroll() {
            try { return this.$refs.frame.contentWindow.scrollY || 0; } catch (err) { return 0; }
        },

        loaded() {
            const doc = this.frameDoc();
            if (doc) {
                // Inside the preview every section shows at once (no fade-in on scroll),
                // and links stay put so the owner does not wander off the draft.
                const style = doc.createElement('style');
                style.textContent = '.reveal-init{opacity:1!important;animation:none!important} html{scroll-behavior:auto!important}';
                doc.head.appendChild(style);
                doc.addEventListener('click', (e) => { if (e.target.closest('a')) e.preventDefault(); }, true);
            }
            // The page draws after its script runs; give it a beat, then put
            // the reader back where they were.
            setTimeout(() => {
                try { this.$refs.frame.contentWindow.scrollTo(0, this.keep); } catch (err) { /* cross-origin never */ }
                if (this.status !== 'pending') this.status = 'live';
            }, 350);
        },

        scrollToFocus() {
            const doc = this.frameDoc();
            if (!doc || !this.focusKey) return;
            const el = doc.querySelector(`[data-home-section="${CSS.escape(this.focusKey)}"]`);
            if (!el) return;
            const win = this.$refs.frame.contentWindow;
            const header = doc.querySelector('header');
            win.scrollTo({ top: el.getBoundingClientRect().top + win.scrollY - (header ? header.offsetHeight : 0), behavior: 'smooth' });
            el.style.transition = 'box-shadow .4s';
            el.style.boxShadow = 'inset 0 0 0 3px rgba(242,140,26,.85)';
            setTimeout(() => { el.style.boxShadow = ''; }, 1400);
        },

        // The frame renders at a real device width and is scaled to fit the panel.
        fit() {
            const box = this.$refs.box;
            if (!box) return;
            const w = box.clientWidth || 1;
            const h = box.clientHeight || 1;
            this.frameW = this.device === 'phone' ? 390 : 1280;
            this.scale = Math.min(1, w / this.frameW);
            this.frameH = Math.round(h / this.scale);
        },
    }));

    // One custom section inside the builder. Its whole shape posts as JSON in
    // home_blocks[<id>]; image uploads post as block_image[<id>][n],
    // block_banner[<id>] and block_cta[<id>].
    window.Alpine.data('homeBlock', (init, isNew = false) => ({
        open: !!isNew,
        b: (() => {
            const b = { enabled: true, title: '', layout: 'single', images: [], videos: [], faqs: [], source: 'new', category_id: '', limit: 10, view_all_link: '', banner: { image: '', link: '' }, cta: { image: '', eyebrow: '', heading: '', subheading: '', button_text: '', button_link: '', align: 'center', height: 'md' }, html: '', review_ids: [], ...(init || {}) };
            b.images = b.images || []; b.videos = b.videos || []; b.faqs = b.faqs || [];
            b.banner = b.banner || { image: '', link: '' };
            b.cta = { image: '', eyebrow: '', heading: '', subheading: '', button_text: '', button_link: '', align: 'center', height: 'md', ...(b.cta || {}) };
            b.review_ids = (b.review_ids || []).map(Number);
            return b;
        })(),
        labels: { banner: 'Promo banner(s)', cta_banner: 'Image banner with text', product_carousel: 'Product row', banner_carousel: 'Banner + products', video: 'Videos', faq: 'Questions & answers', reviews: 'Customer reviews (hand-picked)', richtext: 'Text / HTML' },
        get label() { return this.labels[this.b.type] || 'Custom section'; },
        src(p) { return !p ? '' : (p.startsWith('http') || p.startsWith('/') ? p : '/storage/' + p); },
        addImage() { this.b.images.push({ image: '', link: '' }); },
        addVideo() { this.b.videos.push({ title: '', url: '' }); },
        addFaq() { this.b.faqs.push({ q: '', a: '' }); },
        // Not "destroy": Alpine calls a method by that name itself whenever a
        // component leaves the page.
        removeSection() {
            if (!confirm('Delete this section? It is removed when you save.')) return;
            const row = this.$root;
            const list = row.parentElement;
            row.remove();
            list?.dispatchEvent(new CustomEvent('section-removed', { bubbles: true }));
        },
    }));

    // ── Admin: landing page builder (homepage blocks + landing-only blocks) ──
    window.Alpine.data('landingBuilder', (init) => ({
        blocks: (init && init.blocks) || [],
        products: (init && init.products) || [],
        newType: 'hero_cta',
        blank(type) {
            return {
                type, enabled: true, title: '', layout: 'single', images: [], videos: [],
                source: 'attached', category_id: '', limit: 8, html: '', review_ids: [],
                cta_label: 'Add to cart',
                hero: { image: '', eyebrow: '', heading: '', subheading: '', cta_text: '', cta_link: '', cta2_text: '', cta2_link: '', note: '', dark: true },
                benefits: [], faqs: [],
                countdown: { title: '', ends_at: '', cta_text: '', cta_link: '' },
                sticky: { text: '', button: '', link: '' },
                cta: { image: '', eyebrow: '', heading: '', subheading: '', button_text: '', button_link: '', align: 'center', height: 'md' },
                banner: { image: '', link: '' },
            };
        },
        add() { this.blocks.push(this.blank(this.newType)); },
        remove(i) { this.blocks.splice(i, 1); },
        move(i, d) { const j = i + d; if (j < 0 || j >= this.blocks.length) return; [this.blocks[i], this.blocks[j]] = [this.blocks[j], this.blocks[i]]; },
        ensure(b) {
            const d = this.blank(b.type);
            for (const k of Object.keys(d)) if (b[k] === undefined || b[k] === null) b[k] = d[k];
            return '';
        },
        // A conversion-tested skeleton the user can edit rather than start blank.
        preset() {
            const mk = (type, over) => Object.assign(this.blank(type), over);
            this.blocks = [
                mk('hero_cta', { hero: Object.assign(this.blank('hero_cta').hero, {
                    eyebrow: 'Limited collection', heading: 'Jewelry she\'ll never take off',
                    subheading: 'Handpicked pieces, delivered across Bangladesh.',
                    cta_text: 'Order now', cta_link: '#buy', note: 'Cash on delivery — pay when it arrives',
                }) }),
                mk('benefits', { title: 'Why customers choose us', benefits: [
                    { icon: '🚚', title: 'Cash on delivery', text: 'Pay only when the parcel is in your hands.' },
                    { icon: '💎', title: 'Quality checked', text: 'Every piece inspected before it ships.' },
                    { icon: '🇧🇩', title: 'Nationwide delivery', text: 'Delivered anywhere in Bangladesh.' },
                ] }),
                mk('buy_box', { title: 'Pick yours' }),
                mk('reviews', { title: 'What they\'re saying' }),
                mk('faq', { title: 'Questions, answered', faqs: [
                    { q: 'How do I pay?', a: 'Cash on delivery — you pay the courier when it arrives.' },
                    { q: 'How long is delivery?', a: 'Delivered via Steadfast courier nationwide.' },
                ] }),
                mk('sticky_cta', { sticky: { text: 'Cash on delivery · nationwide', button: 'Order now', link: '#buy' } }),
            ];
        },
    }));

    // ── Admin: Discover page tile builder (image + name + link) ─────────────
    window.Alpine.data('discoverBuilder', (init) => ({
        tiles: (init && init.tiles) || [],
        add() { this.tiles.push({ image: '', name: '', link: '' }); },
        remove(i) { this.tiles.splice(i, 1); },
        move(i, d) { const j = i + d; if (j < 0 || j >= this.tiles.length) return; [this.tiles[i], this.tiles[j]] = [this.tiles[j], this.tiles[i]]; },
    }));

    // ── Admin: searchable related-product picker (upsell / cross-sell) ───────
    // Multi-tick: the list stays open while products are checked on/off, so a
    // whole set can be attached in one pass instead of one search per product.
    window.Alpine.data('relatedPicker', (all, selected, field) => ({
        all: all || [],
        selected: (selected || []).map(Number),
        field,
        q: '',
        open: false,
        get results() {
            const term = this.q.trim().toLowerCase();
            const matches = this.all.filter(p => term === '' || p.name.toLowerCase().includes(term));
            // Show everything while searching; cap only the initial (no-term) list.
            return term === '' ? matches.slice(0, 100) : matches;
        },
        get chosen() {
            return this.selected.map(id => this.all.find(p => p.id === id)).filter(Boolean);
        },
        has(id) { return this.selected.includes(id); },
        toggle(id) { this.has(id) ? this.remove(id) : this.selected.push(id); },
        remove(id) { this.selected = this.selected.filter(x => x !== id); },
    }));

    // Editorial "story sections" builder — used on the product form and in the
    // content-template manager. Manages an array of
    // {media,image,heading,body,layout}, where media is 'auto' (the product's
    // own video / Nth photo — App\Support\Storefront\StorySections), 'image'
    // (uploaded) or 'none'. Sections saved before that choice existed read as
    // image / none, the same rule ContentTemplate::cleanSections applies.
    const storySection = (s) => ({ ...s, media: s.media || (s.image ? 'image' : 'none') });

    const isVideoUrl = (url) => /\.(mp4|webm|mov|m4v)(\?.*)?$/i.test(url || '');

    window.Alpine.data('sectionBuilder', (initial, opts) => ({
        sections: Array.isArray(initial) ? initial.map(storySection) : [],
        uploadUrl: opts.uploadUrl,
        videoUploadUrl: opts.videoUploadUrl,
        saveUrl: opts.saveUrl || null,
        csrf: opts.csrf,
        // The product's own media, gallery order: what 'auto' rows show. Empty
        // on the content-templates page, which has no product.
        photos: opts.photos || [],
        video: opts.video || null,
        over: null,        // index of the box a file is being dragged over
        uploading: null,   // index of the box whose file is uploading
        add() {
            // Picture first, then alternating — the storefront's rhythm.
            this.sections.push({ media: 'auto', image: '', heading: '', body: '', layout: this.sections.length % 2 ? 'right' : 'left' });
        },
        // What an 'auto' section will show, when there is nothing to preview.
        autoLabel(i) {
            return i === 0 ? 'Product video (or 1st photo)' : `Product photo ${i + 1}`;
        },
        // What the box shows: {type: 'image'|'video', src}, or null for a label.
        // Mirrors StorySections: row 1 the product video, row N photo N, else photo 1.
        preview(i) {
            const s = this.sections[i];
            if (s.media === 'image' && s.image) return { type: isVideoUrl(s.image) ? 'video' : 'image', src: s.image };
            if (s.media !== 'auto') return null;
            if (i === 0 && this.video) return { type: 'video', src: this.video };
            const src = this.photos[i] || this.photos[0];
            return src ? { type: 'image', src } : null;
        },
        remove(i) { this.sections.splice(i, 1); },
        move(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.sections.length) return;
            const s = this.sections;
            [s[i], s[j]] = [s[j], s[i]];
        },
        upload(i, e) {
            const file = e.target.files[0];
            e.target.value = '';
            if (file) this.uploadFile(i, file);
        },
        // A file or a link dropped on a section's picture box.
        drop(i, e) {
            this.over = null;
            const file = e.dataTransfer?.files?.[0];
            if (file) return this.uploadFile(i, file);
            const url = (e.dataTransfer?.getData('text/uri-list') || e.dataTransfer?.getData('text/plain') || '').split('\n')[0].trim();
            if (/^https?:\/\//i.test(url)) Object.assign(this.sections[i], { image: url, media: 'image' });
        },
        async uploadFile(i, file) {
            const isVideo = file.type.startsWith('video/') || isVideoUrl(file.name);
            if (!isVideo && !file.type.startsWith('image/')) {
                alert('Drop an image or a video (MP4, WebM, MOV).');
                return;
            }
            const fd = new FormData();
            fd.append(isVideo ? 'video' : 'image', file);
            fd.append('_token', this.csrf);
            this.uploading = i;
            try {
                const r = await fetch(isVideo ? this.videoUploadUrl : this.uploadUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
                const d = await r.json().catch(() => ({}));
                if (r.ok && d.url) {
                    Object.assign(this.sections[i], { image: d.url, media: 'image' });
                } else {
                    const why = d.errors ? Object.values(d.errors).flat()[0] : (r.status === 413 ? 'The file is too large for this server.' : d.message);
                    alert(`${isVideo ? 'Video' : 'Image'} upload failed${why ? ': ' + why : '.'}`);
                }
            } catch (_) {
                alert(`${isVideo ? 'Video' : 'Image'} upload failed.`);
            } finally {
                this.uploading = null;
            }
        },
        // Pick this section's image from the shared media library instead of uploading.
        pickLibrary(i) {
            this.$store.mediaLib.openWith((url) => { Object.assign(this.sections[i], { image: url, media: 'image' }); }, 'sections', { accept: 'any' });
        },
        applyTemplate(e) {
            const raw = e.target.selectedOptions[0] && e.target.selectedOptions[0].dataset.sections;
            if (raw && confirm('Replace the current sections with this template?')) {
                this.sections = JSON.parse(raw).map(storySection);
            }
            e.target.value = '';
        },
        async saveAsTemplate() {
            if (!this.saveUrl) return;
            const name = prompt('Save these sections as a template. Name:');
            if (!name) return;
            const fd = new FormData();
            fd.append('_token', this.csrf);
            fd.append('name', name);
            fd.append('content_sections_json', this.json);
            try {
                const r = await fetch(this.saveUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
                alert(r.ok ? 'Saved as template.' : 'Could not save template.');
            } catch (_) { alert('Could not save template.'); }
        },
        get json() { return JSON.stringify(this.sections); },
    }));

    // ── Shared media picker ──────────────────────────────────────────────────
    // One global modal (included in the admin layout) lets any field pick an
    // existing image from the library or upload a new one from the device.
    // window.MEDIA = { picker, upload, csrf } is set by the modal partial.
    window.Alpine.store('mediaLib', {
        open: false,
        loading: false,
        uploading: false,
        tab: 'library',        // 'library' | 'device'
        items: [],
        folders: [],
        q: '',
        folder: '',            // upload target folder (where new uploads go)
        browseFolder: '',      // library filter ('' = show ALL folders)
        multi: false,          // multi-select mode (add several at once)
        selected: [],          // chosen urls while in multi mode
        dragOver: false,       // a file is being dragged over the modal
        accept: 'image',       // what the field can take: 'image' | 'video' | 'any'
        kind: 'image',         // library filter: 'all' | 'image' | 'video'
        _cb: null,
        // opts: { multi: bool, accept: 'image' (default) | 'video' | 'any' }
        openWith(cb, folder, opts) {
            this._cb = cb;
            this.folder = folder || '';
            this.browseFolder = '';        // browse everything by default
            this.multi = !!(opts && opts.multi);
            this.accept = ['video', 'any'].includes(opts && opts.accept) ? opts.accept : 'image';
            // Open on what the field takes; the filter can still show the rest.
            this.kind = this.accept === 'any' ? 'all' : this.accept;
            this.selected = [];
            this.tab = 'library';
            this.q = '';
            this.open = true;
            this.load();
        },
        close() { this.open = false; this._cb = null; this.multi = false; this.selected = []; },
        setKind(k) { this.kind = k; this.load(); },
        // Can this field take the item? A picture field still shows videos (so
        // they can be found and watched) but cannot pick one, and vice versa.
        canPick(m) { return this.accept === 'any' || m.type === this.accept; },
        get acceptLabel() { return this.accept === 'video' ? 'a video' : this.accept === 'any' ? 'a picture or a video' : 'a picture'; },
        get fileAccept() {
            const video = 'video/mp4,video/webm,video/quicktime,video/x-m4v';
            return this.accept === 'video' ? video : this.accept === 'any' ? 'image/*,' + video : 'image/*';
        },
        isSelected(url) { return this.selected.includes(url); },
        toggle(url) {
            const i = this.selected.indexOf(url);
            if (i === -1) this.selected.push(url); else this.selected.splice(i, 1);
        },
        // Tile click: toggle in multi mode, pick-and-close in single mode.
        pick(m) {
            if (typeof m === 'string') m = { url: m, type: this.accept === 'video' ? 'video' : 'image' };
            if (!this.canPick(m)) return;
            if (this.multi) this.toggle(m.url); else this.choose(m.url);
        },
        // Confirm a multi selection: hand the whole array to the callback once.
        confirm() {
            if (this._cb && this.selected.length) this._cb(this.selected.slice());
            this.close();
        },
        async load() {
            if (!window.MEDIA) return;
            this.loading = true;
            try {
                const url = new URL(window.MEDIA.picker, window.location.origin);
                if (this.q) url.searchParams.set('q', this.q);
                if (this.browseFolder) url.searchParams.set('folder', this.browseFolder);
                url.searchParams.set('type', this.kind);
                const r = await fetch(url, { headers: { Accept: 'application/json' } });
                const d = await r.json();
                this.items = d.items || [];
                this.folders = d.folders || [];
            } catch (_) { this.items = []; }
            this.loading = false;
        },
        choose(url) { if (this._cb) this._cb(url); this.close(); },
        // File picker <input> change handler — delegates to uploadFiles().
        // Snapshot into a real array FIRST: e.target.files is a live FileList,
        // and resetting e.target.value = '' empties it, so reading it after the
        // reset would hand uploadFiles() zero files (silent no-op).
        uploadDevice(e) {
            const files = Array.from(e.target.files || []);
            e.target.value = '';
            return this.uploadFiles(files);
        },
        // Upload one or more files the field can take (from the picker OR a
        // drag-and-drop), add them to the library, then select/return them
        // like a device upload. Pictures are shrunk to WebP; videos kept as-is.
        async uploadFiles(fileList) {
            const kindOf = (f) => ((f.type || '').startsWith('video/') || /\.(mp4|webm|mov|m4v)$/i.test(f.name || '') ? 'video'
                : (f.type || '').startsWith('image/') ? 'image' : null);
            let files = Array.from(fileList || []).filter((f) => kindOf(f) && this.canPick({ type: kindOf(f) }));
            if (!this.multi) files = files.slice(0, 1);   // single-pick: first file only
            this.dragOver = false;
            if (!files.length) { alert(`Choose ${this.acceptLabel} for this spot.`); return; }
            if (!window.MEDIA) return;

            this.uploading = true;
            const urls = [];
            let why = '';
            for (const file of files) {
                const fd = new FormData();
                fd.append(kindOf(file), file);
                fd.append('_token', window.MEDIA.csrf);
                if (this.folder) fd.append('folder', this.folder);
                try {
                    const r = await fetch(window.MEDIA.upload, { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
                    const d = await r.json().catch(() => ({}));
                    if (d.url) urls.push(d.url);
                    else why = d.errors ? Object.values(d.errors).flat()[0] : (r.status === 413 ? 'The file is too large for this server.' : (d.message || ''));
                } catch (_) { /* keep going with the rest */ }
            }
            this.uploading = false;

            if (!urls.length) { alert('Upload failed' + (why ? ': ' + why : '.')); return; }

            if (this.multi) {
                // Add the uploads to the selection and return to the library grid.
                urls.forEach((u) => { if (!this.selected.includes(u)) this.selected.push(u); });
                this.tab = 'library';
                this.load();
            } else {
                this.choose(urls[0]);
            }
        },
    });

    // Reusable single-image field: device upload OR media-library pick. Backend
    // reads an uploaded file `name` first, else the picked/remote URL `name_url`
    // (see resolve_media()). Rendered by the <x-media-field> Blade component.
    window.Alpine.data('mediaField', (initial, folder, accept) => ({
        value: initial || '',   // library / remote URL (posted as name_url)
        deviceName: '',         // filename chosen from device (file posts via name)
        cleared: false,         // user removed an existing file (posted as name_cleared)
        folder: folder || 'uploads',
        accept: accept === 'video' ? 'video' : 'image',
        _localPreview: '',
        get preview() { return this.value || this._localPreview || ''; },
        // A video's first frame: ask for a moment in, which also makes Safari draw it.
        get previewSrc() { return this.preview && !this.preview.startsWith('blob:') && !this.preview.includes('#') ? this.preview + '#t=0.1' : this.preview; },
        accepts(file) { return (file.type || '').startsWith(this.accept + '/'); },
        pickLibrary() {
            this.$store.mediaLib.openWith((url) => {
                this.value = url;
                this.deviceName = '';
                this._localPreview = '';
                this.cleared = false;
                this.$refs.file.value = '';       // library pick wins over any stale file
            }, this.folder, { accept: this.accept });
        },
        chooseDevice() { this.$refs.file.click(); },
        onDevice(e) {
            const file = e.target.files[0];
            if (!file) return;
            this.value = '';                       // device upload wins; clear the URL
            this.deviceName = file.name;
            this._localPreview = URL.createObjectURL(file);
            this.cleared = false;
        },
        // Drag-and-drop a file straight onto the field.
        over: false,
        onDrop(e) {
            this.over = false;
            const file = Array.from(e.dataTransfer?.files || []).find((f) => this.accepts(f));
            if (!file) return;
            const dt = new DataTransfer();          // route it through the file input so it submits
            dt.items.add(file);
            this.$refs.file.files = dt.files;
            this.value = '';
            this.deviceName = file.name;
            this._localPreview = URL.createObjectURL(file);
            this.cleared = false;
        },
        clear() {
            this.value = '';
            this.deviceName = '';
            this._localPreview = '';
            this.cleared = true;
            this.$refs.file.value = '';
        },
    }));

    // Reusable drag-and-drop for a native <input type="file" x-ref="input">.
    // Dropped files that match the input's `accept` are assigned to the input
    // (merged for multiple, replaced for single) and a change event fires, so
    // they upload with the form exactly like a normal file-picker selection.
    // Shows instant thumbnails for pending files.
    window.Alpine.data('fileDrop', () => ({
        over: false,
        previews: [],
        init() { this.sync(); },
        sync() {
            const input = this.$refs.input;
            this.previews = Array.from(input?.files || []).map((f) => ({
                name: f.name,
                isImage: (f.type || '').startsWith('image/'),
                url: (f.type || '').startsWith('image/') ? URL.createObjectURL(f) : '',
            }));
        },
        drop(e) {
            this.over = false;
            const input = this.$refs.input;
            const dropped = Array.from(e.dataTransfer?.files || []).filter((f) => fileMatchesAccept(f, input?.accept));
            if (!input || !dropped.length) return;

            const dt = new DataTransfer();
            if (input.multiple) {
                Array.from(input.files || []).forEach((f) => dt.items.add(f));   // keep existing selection
                dropped.forEach((f) => dt.items.add(f));
            } else {
                dt.items.add(dropped[0]);
            }
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            this.sync();
        },
    }));

    // ── Mobile off-canvas drawer ─────────────────────────────────────────────
    // Global open state + body scroll-lock (compensating scrollbar width so
    // there is no layout shift). The header trigger and the drawer (which lives
    // at the top level of the layout, outside any backdrop-filter ancestor) both
    // talk to this store.
    window.Alpine.store('mobileNav', {
        open: false,
        show() {
            this.open = true;
            const sw = window.innerWidth - document.documentElement.clientWidth;
            document.body.style.overflow = 'hidden';
            if (sw > 0) document.body.style.paddingRight = sw + 'px';
        },
        close() {
            this.open = false;
            document.body.style.overflow = '';
            document.body.style.paddingRight = '';
        },
        toggle() { this.open ? this.close() : this.show(); },
    });

    // Drawer behaviour: swipe-left to close + a lightweight focus trap.
    window.Alpine.data('mobileDrawer', () => ({
        _x: null,
        init() {
            // Move focus into the panel when it opens (accessibility).
            this.$watch('$store.mobileNav.open', (v) => {
                if (v) this.$nextTick(() => this.$refs.panel?.focus());
            });
        },
        onStart(e) { this._x = e.changedTouches[0].clientX; },
        onMove(e) {
            if (this._x === null) return;
            if (e.changedTouches[0].clientX - this._x < -60) { this.$store.mobileNav.close(); this._x = null; }
        },
        onEnd() { this._x = null; },
        trap(e) {
            if (e.key !== 'Tab') return;
            const f = this.$refs.panel.querySelectorAll('a[href],button:not([disabled]),input,select,textarea,[tabindex]:not([tabindex="-1"])');
            if (!f.length) return;
            const first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        },
    }));

    // Meta Integration Debug page — runs the independent Graph API testers.
    // Registered here (not inline) so it's guaranteed available at alpine:init.
    window.Alpine.data('metaDebug', () => ({
        running: '',
        result: null,
        graphPath: 'me',
        get csrf() { return document.querySelector('meta[name="csrf-token"]')?.content || ''; },
        async run(what, extra = {}) {
            this.running = what;
            this.result = null;
            try {
                const res = await fetch('/admin/meta/debug/test/' + what, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf, Accept: 'application/json' },
                    body: JSON.stringify(extra),
                });
                this.result = await res.json();
            } catch (e) {
                this.result = { ok: false, what, notes: ['Request failed: ' + e.message], calls: [] };
            }
            this.running = '';
        },
        pretty(o) { try { return JSON.stringify(o, null, 2); } catch (_) { return String(o); } },
        copy(o) { navigator.clipboard.writeText(typeof o === 'string' ? o : this.pretty(o)); },
    }));

    // The `productPage` Alpine component lived here. Its only consumers were
    // the Blade product templates (showcase / minimal / luxe / sticky / classic),
    // which have been deleted — CatalogController has rendered the React product
    // page unconditionally since the migration. It had already drifted, building
    // a Meta content id of "prod-{id}" where both MetaProductMapper and
    // Product.jsx emit "prod-{id}-var-{variantId}" for a variant.


});

// Boot Alpine after all stores/components/plugins are registered above.
Alpine.start();

// ── Admin: land on a setting found by the search (#find=<heading words>) ──
// Scrolls to the heading whose words match, lights up its card for a moment,
// and drops the marker from the address so a reload does not do it again.
(() => {
    const hash = window.location.hash;
    if (!hash.startsWith('#find=')) return;
    let want = '';
    try { want = decodeURIComponent(hash.slice(6)).trim().toLowerCase(); } catch (e) { return; }
    if (!want) return;

    const land = () => {
        const heads = [...document.querySelectorAll('main h2, main h3, main legend')];
        const visible = (el) => el.offsetParent !== null;
        const text = (el) => el.textContent.replace(/\s+/g, ' ').trim().toLowerCase();
        const el = heads.find((h) => visible(h) && text(h).startsWith(want))
            || heads.find((h) => visible(h) && text(h).includes(want));
        if (!el) return;
        el.scrollIntoView({ block: 'center' });
        const box = el.closest('.card') || el;
        box.classList.add('ring-2', 'ring-gold-400', 'ring-offset-2');
        setTimeout(() => box.classList.remove('ring-2', 'ring-gold-400', 'ring-offset-2'), 2600);
        history.replaceState(null, '', window.location.pathname + window.location.search);
    };
    // After Alpine has shown the right tab.
    window.addEventListener('load', () => setTimeout(land, 120));
})();

// ── Storefront scroll-reveal (premium motion) ────────────────────────────────
// Sections fade-up as they enter the viewport; cards inside a section stagger.
// Gated to the storefront ([data-shop]) so the admin stays instant, and skipped
// entirely for reduced-motion users. Content is untouched when JS doesn't run.
(function () {
    if (!document.body.hasAttribute('data-shop')) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    if (!('IntersectionObserver' in window)) return;

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('reveal-in');
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

    // Above-the-fold elements animate immediately — they are never put in a
    // hidden state that depends on observer callbacks firing. Only below-fold
    // elements wait to be revealed (observer, plus the scroll sweep below as a
    // fallback for environments that throttle IntersectionObserver).
    const activate = (el, delay) => {
        if (delay) el.style.setProperty('--reveal-delay', delay);
        el.classList.add('reveal-init');
        if (el.getBoundingClientRect().top < window.innerHeight - 20) {
            el.classList.add('reveal-in');
        } else {
            observer.observe(el);
        }
    };

    document.querySelectorAll('main section').forEach((el) => activate(el, ''));
    // Stagger cards in reading order, restarting every row-ish group of 4.
    document.querySelectorAll('main .group.relative.block, main .card')
        .forEach((el, i) => activate(el, `${(i % 4) * 0.08}s`));

    const sweep = () => {
        document.querySelectorAll('.reveal-init:not(.reveal-in)').forEach((el) => {
            const r = el.getBoundingClientRect();
            if (r.top < window.innerHeight + 80 && r.bottom > -80) el.classList.add('reveal-in');
        });
    };
    window.addEventListener('scroll', sweep, { passive: true });
    setTimeout(sweep, 2000);
})();
