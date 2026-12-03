// Session recording for the admin's replay screen (Admin → Orders → Session
// recordings). Records the page as DOM changes with rrweb — not video — and
// uploads them a few seconds at a time to POST /rec/{id}/{seq}
// (SessionRecordingController).
//
// Privacy: every input is masked in the browser (maskAllInputs) and the
// replay shows asterisks — except the checkout's name, phone and address,
// which sit inside [data-rec-show] (owner, 4 Dec 2026: the same details the
// lead capture already stores, and the replay is admin-only and pruned).
// A password field is masked even there. Anything marked data-private is
// masked as text too, and nothing is recorded on /account pages.
//
// Loaded lazily from inertia.jsx after the page has finished loading, so it
// never competes with the first paint.
import { record } from '@rrweb/record';

const KEY = 'nc_rec';
const FLUSH_MS = 8000;
const EARLY_FLUSH_EVENTS = 400;
// Events held while the browser has not reported in yet (visit-seen); a
// client that never does is not a shopper and is not recorded.
const MAX_UNCONFIRMED = 4000;
const KEEPALIVE_LIMIT = 60000;

let stopFn = null;
let state = null;
let buffer = [];
let pending = [];
let sending = false;
let timer = null;
let off = false;

const seenCookie = () => /(?:^|;\s*)visitor_seen=/.test(document.cookie);
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
const isPrivatePath = (path) => /^\/account(\/|$)/.test(path);

function newId() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    const b = window.crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

function save() {
    try {
        sessionStorage.setItem(KEY, JSON.stringify(state));
    } catch (e) {}
}

function load(sample) {
    try {
        const s = JSON.parse(sessionStorage.getItem(KEY) || 'null');
        if (s && typeof s === 'object' && (s.off || (s.id && Number.isInteger(s.seq)))) return s;
    } catch (e) {}
    // Decided once per tab: a shopper is either recorded for her whole visit or not at all.
    return Math.random() * 100 < sample ? { id: newId(), seq: 0 } : { off: true };
}

function stopForGood() {
    off = true;
    state = { off: true };
    save();
    buffer = [];
    pending = [];
    if (stopFn) stopFn();
    stopFn = null;
    if (timer) clearInterval(timer);
}

async function gzip(text) {
    if (typeof CompressionStream === 'undefined') return text;
    try {
        const stream = new Blob([text]).stream().pipeThrough(new CompressionStream('gzip'));
        return await new Response(stream).arrayBuffer();
    } catch (e) {
        return text;
    }
}

function cut() {
    if (!buffer.length) return;
    pending.push({ seq: state.seq++, events: buffer });
    buffer = [];
    save();
}

function url(seq) {
    const q = new URLSearchParams({ p: location.pathname, w: String(window.innerWidth), h: String(window.innerHeight) });
    return `/rec/${state.id}/${seq}?${q}`;
}

async function send(leaving = false) {
    if (off || sending || !state?.id) return;
    if (!seenCookie()) {
        if (buffer.length + pending.reduce((n, c) => n + c.events.length, 0) > MAX_UNCONFIRMED) stopForGood();
        return;
    }
    cut();
    if (!pending.length) return;
    sending = true;
    try {
        while (pending.length && !off) {
            const chunk = pending[0];
            const json = JSON.stringify(chunk.events);
            // On the way out of the page there is no time to compress: a
            // keepalive request must be queued before the page is gone.
            const body = leaving ? json : await gzip(json);
            const size = typeof body === 'string' ? body.length : body.byteLength;
            let res;
            try {
                res = await fetch(url(chunk.seq), {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    keepalive: size < KEEPALIVE_LIMIT,
                    headers: {
                        'Content-Type': typeof body === 'string' ? 'application/json' : 'application/octet-stream',
                        'X-CSRF-TOKEN': csrf(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
            } catch (e) {
                break; // offline or leaving: keep it and try on the next tick
            }
            if (res.status === 204 || res.status === 422) {
                pending.shift(); // stored, or unusable — either way never resend it
            } else if (res.status === 409 || res.status === 429 || res.status >= 500) {
                break; // not yet / busy: try again later
            } else {
                stopForGood(); // 410 off or full, 419 session expired, anything else
            }
        }
    } finally {
        sending = false;
    }
}

function start() {
    if (stopFn || off) return;
    stopFn = record({
        emit(event) {
            buffer.push(event);
            if (buffer.length >= EARLY_FLUSH_EVENTS) send();
        },
        maskAllInputs: true,
        maskInputFn: (text, el) => (
            el?.closest?.('[data-rec-show]') && el.type !== 'password'
                ? text
                : '*'.repeat(text.length)
        ),
        maskTextSelector: '[data-private]',
        blockSelector: '[data-rec-block]',
        slimDOMOptions: 'all',
        recordCanvas: false,
        collectFonts: false,
        sampling: { mousemove: 100, scroll: 150, media: 800, input: 'last' },
    });
}

function stop() {
    if (stopFn) stopFn();
    stopFn = null;
}

/**
 * @param {{ sample: number, router: import('@inertiajs/core').Router }} opts
 */
export function startSessionRecording({ sample, router }) {
    try {
        if (!window.fetch || !window.MutationObserver || navigator.connection?.saveData) return;
        state = load(sample);
        save();
        if (state.off) return;

        if (!isPrivatePath(location.pathname)) start();

        router.on('navigate', (event) => {
            if (off) return;
            const path = new URL(event.detail?.page?.url || location.href, location.origin).pathname;
            if (isPrivatePath(path)) {
                stop();
                return;
            }
            if (!stopFn) start(); // a fresh full snapshot after an /account page
            else record.addCustomEvent('nav', { path });
        });

        timer = setInterval(() => send(), FLUSH_MS);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') send(true);
        });
        window.addEventListener('pagehide', () => send(true));
    } catch (e) {
        // A recorder must never break the shop.
    }
}
