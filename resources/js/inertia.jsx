// React storefront entry (Inertia). Blade pages keep using app.js (Alpine);
// this bundle only loads on routes whose controllers return Inertia::render().
// First: its Back-button listener has to be in place before Inertia's.
import { overlayVisitReplaces } from './Shared/overlay';
import { slidesIn } from './Shared/PageGhost';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

// Meta Pixel PageView for SPA navigations. The pixel snippet in <head> fires
// the initial PageView on script init, so the very first `navigate` event
// (the initial page) must not fire a second one.
//
// Each page carries the id its server PageView went out under (metaPageView,
// from SendMetaPageView), and the Pixel uses it so Meta merges the two. A
// partial reload (a filter, a refreshed total) keeps the page's id and is not
// a new page, so it fires nothing; a page with no id (the server copy off)
// keeps the old behaviour.
let firstNavigate = true;
let lastPageView = null;
// Ids already fired: Back/Forward replays a page's old props, and an event
// must reach Meta once.
const firedEvents = new Set();
router.on('navigate', (event) => {
    const props = event.detail?.page?.props || {};

    // Keep the CSRF <meta> fresh — fetch() helpers read it on every call.
    const token = props.csrf;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (token && meta && meta.content !== token) meta.content = token;

    // Events the server handed back for the browser Pixel (Buy now's
    // AddToCart, sent only when the piece really went in), under the id its
    // own copy went out with.
    (Array.isArray(props.metaEvents) ? props.metaEvents : []).forEach((e) => {
        if (!e?.event || !e?.id || firedEvents.has(e.id) || !window.track) return;
        firedEvents.add(e.id);
        window.track(e.event, e.params || {}, { eventID: e.id });
    });

    const pageViewId = props.metaPageView || null;
    if (firstNavigate) {
        firstNavigate = false;
        lastPageView = pageViewId;
        return;
    }
    if (pageViewId && pageViewId === lastPageView) return;
    lastPageView = pageViewId;
    if (window.track) window.track('PageView', {}, pageViewId ? { eventID: pageViewId } : undefined);
});

// Session recording for the admin's replay screen. Only when the page asks
// for it (<meta name="nc-rec">), and only once the page has fully loaded and
// gone idle: the recorder is its own chunk and never delays the first paint.
const recSample = Number(document.querySelector('meta[name="nc-rec"]')?.content || 0);
if (recSample > 0) {
    const begin = () => import('./Shared/sessionRecorder.js')
        .then((m) => m.startSessionRecording({ sample: recSample, router }))
        .catch(() => {});
    const idle = () => (window.requestIdleCallback ? requestIdleCallback(begin, { timeout: 3000 }) : setTimeout(begin, 1500));
    if (document.readyState === 'complete') idle();
    else window.addEventListener('load', idle, { once: true });
}

// The pages a shopper goes to next, and the checkout form the Buy now pop-up
// opens with: fetched while the browser is idle, so the first tap waits for the
// server's answer only, never for a script as well. Not on Save-Data or 2G.
const warm = () => {
    const c = navigator.connection;
    if (c && (c.saveData || /2g$/.test(c.effectiveType || ''))) return;
    [
        () => import('./Shared/CheckoutForm.jsx'),
        () => import('./Pages/Product.jsx'),
        () => import('./Pages/Catalog.jsx'),
    ].reduce((p, load) => p.then(load).catch(() => {}), Promise.resolve());
};
const whenIdle = () => (window.requestIdleCallback ? requestIdleCallback(warm, { timeout: 4000 }) : setTimeout(warm, 2500));
if (document.readyState === 'complete') whenIdle();
else window.addEventListener('load', whenIdle, { once: true });

// An in-page link ("#reviews") glides; everything else, a new page's jump to
// its top above all, is at once. `scroll-behavior: smooth` on the page itself
// made every new page run up through its own middle first (27 Dec 2026).
document.addEventListener('click', (e) => {
    const a = e.target.closest?.('a[href^="#"]');
    if (!a || a.hash.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.documentElement.style.scrollBehavior = 'smooth';
    setTimeout(() => { document.documentElement.style.scrollBehavior = ''; }, 800);
}, true);

// The server draws the first frame of a landing page (the header, and on a
// product page the photo: partials/first-paint.blade.php). React starts one
// frame late there so the browser can put that frame on screen first. Left to
// itself, a phone that already has the scripts (a second visit, a fast
// connection) ran them the moment the page was parsed and painted nothing
// for one to two seconds, with the photo already downloaded and waiting
// (measured on the live site, 27 Dec 2026: first paint 1.9 s, blank until
// then). A page with no such frame, or a tab nobody is looking at (where
// frames are not drawn at all), starts at once as before.
function afterFirstPaint(start) {
    if (!document.getElementById('first-paint') || document.visibilityState !== 'visible') return start();
    let started = false;
    const go = () => { if (!started) { started = true; start(); } };
    // rAF runs just before the frame is drawn; the timer inside it, just after.
    requestAnimationFrame(() => setTimeout(go, 0));
    // Never held up for long: a frame that does not come is not waited for.
    setTimeout(go, 250);
}

afterFirstPaint(() => createInertiaApp({
    // Lazy, so Vite emits one chunk per page: a first-time visitor downloads
    // the shell plus the page they asked for, not all 23 pages. The shared
    // chrome (Layout, ProductCard…) stays in the entry chunk.
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    defaults: {
        visitOptions: (href, options) => {
            const change = (options.method || 'get').toLowerCase() === 'get'
                && !options.only?.length && !options.except?.length && !options.preserveState;
            return {
                ...options,
                // A new page fades in under a header that stays put (app.css,
                // "App feel"), unless it slides in (PageGhost): one movement
                // is enough. Not a filter, a sort or a refreshed total: those
                // change the page she is on.
                ...(change && !slidesIn(href) ? { viewTransition: true } : {}),
                // Followed from inside the bag or the menu: see overlay.js.
                ...(overlayVisitReplaces() ? { replace: true } : {}),
            };
        },
    },
    // The page-load bar takes the store's own brand colour (set in Admin →
    // Appearance and written to :root by inertia.blade.php).
    progress: {
        color: getComputedStyle(document.documentElement).getPropertyValue('--brand').trim() || '#b6863a',
        delay: 150,
    },
}));
