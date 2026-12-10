{{-- Admin motion layer (owner, 2026-12-10: "add some next level motions, UI UX
     improvement to look this sick and cool").

     Plain CSS and a small script in the page, like the sidebar rules above it,
     so it needs no `npm run build` to ship and cannot be left behind by a
     forgotten one. Unlayered and scoped to [data-admin] / the admin's own
     classes, so it never reaches the storefront.

     Ground rules, because the admin is a working tool used all day:
       · Motion only on opacity and transforms, nothing that re-lays out.
       · Every animation lives inside prefers-reduced-motion: no-preference.
         With "reduce" set, the page simply appears, as before.
       · The entrance plays once per page load. After it, <html> gets
         .mx-settled and nothing replays: admin-ajax.js swaps <main> after
         every save, and a page that danced in again after each status change
         would be a nuisance by the tenth order.
       · Anything that contains a position:fixed element (the PO form's
         floating bar, the product form's save button, modals) gets opacity
         only. A transform on an ancestor would make that bar position against
         the card for the length of the animation and then jump. --}}
<style>
    /* ── Always on (no motion involved) ─────────────────────────────────── */
    [data-admin] ::selection { background-color: rgb(201 162 90 / .28); }
    [data-admin] .sb-link { position: relative; }

    /* The page you are on: a pill behind the link instead of a background on
       it, so the pill can glide from the old link to the new one (see the view
       transition below). z-index -1 puts it under the link's icon and text but
       still above the sidebar's own background: the sidebar is a stacking
       context (fixed + z-40), and a context paints its own background first. */
    .sb-link.is-active { background-color: transparent; box-shadow: none; }
    .sb-pill {
        position: absolute;
        inset: 0;
        z-index: -1;
        border-radius: inherit;
        pointer-events: none;
        background: linear-gradient(90deg, rgb(201 162 90 / .16), rgb(255 255 255 / .05) 70%);
        box-shadow: inset 2px 0 0 var(--color-gold-400), inset 0 0 0 1px rgb(255 255 255 / .04);
    }
    .sb-pill.is-first { view-transition-name: sb-pill; }

    /* A warm light in the sidebar's top corner, and the store name in gold
       foil rather than flat gold. */
    .sb-aside {
        background:
            radial-gradient(120% 38% at 0% 0%, rgb(201 162 90 / .13), transparent 62%),
            radial-gradient(90% 30% at 100% 100%, rgb(201 162 90 / .06), transparent 70%),
            linear-gradient(180deg, #1a1a1d 0%, #141416 100%);
    }
    .sb-brand .sb-label {
        background: linear-gradient(100deg, var(--color-gold-300) 0%, #f6e7c1 22%, var(--color-gold-400) 44%, var(--color-gold-300) 100%);
        background-size: 220% 100%;
        background-position: 100% 0;
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    /* The dashboard's chosen period: named so it can slide to the next one. */
    [data-admin] main [data-range-current] { view-transition-name: dash-range; }

    /* Navigation progress: a thin gold line across the top of the screen
       while the next page (or a background save) is on its way. */
    #mx-progress {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        z-index: 100;
        height: 2px;
        pointer-events: none;
        transform-origin: 0 50%;
        transform: scaleX(0);
        opacity: 0;
        background: linear-gradient(90deg, var(--color-gold-300), var(--color-gold-500) 60%, #fff4d6);
        box-shadow: 0 0 10px rgb(201 162 90 / .7);
        view-transition-name: mx-progress;
    }
    #mx-progress.is-on { opacity: 1; }

    /* Links that open something: a soft gold light follows the pointer across
       the card. Painted as the card's own background image, so there is no
       extra element and nothing changes position. */
    @property --mx-glow { syntax: '<number>'; inherits: false; initial-value: 0; }
    [data-admin] main a.card {
        background-image: radial-gradient(260px circle at var(--mx, 50%) var(--my, 50%), rgb(201 162 90 / calc(.14 * var(--mx-glow))), transparent 70%);
    }
    [data-admin] main a.card:hover { --mx-glow: 1; }

    /* Table rows: a gold edge on the row under the pointer. */
    [data-admin] main tbody tr:hover > td:first-child,
    [data-admin] main tbody tr:hover > th:first-child { box-shadow: inset 2px 0 0 var(--color-gold-400); }

    /* Thin, quiet scrollbars in the panels that scroll. */
    [data-admin] .sb-nav, [data-admin] main .overflow-y-auto, [data-admin] main .overflow-auto, [data-admin] main .overflow-x-auto {
        scrollbar-width: thin;
        scrollbar-color: rgb(22 22 24 / .18) transparent;
    }
    [data-admin] .sb-nav { scrollbar-color: rgb(255 255 255 / .14) transparent; }

    /* Search palette: frosted backdrop. */
    [data-admin] .mx-palette-backdrop { backdrop-filter: blur(6px) saturate(1.2); -webkit-backdrop-filter: blur(6px) saturate(1.2); }

    @media (prefers-reduced-motion: no-preference) {
        /* ── Page entrance: once per load ─────────────────────────────── */
        @keyframes mx-rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        @keyframes mx-fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes mx-pop {
            from { opacity: 0; transform: translateY(14px) scale(.985); }
            to { opacity: 1; transform: none; }
        }
        @keyframes mx-row { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

        html:not(.mx-settled) [data-admin] main > * {
            animation: mx-rise 460ms cubic-bezier(.2, .8, .2, 1) both;
        }
        html:not(.mx-settled) [data-admin] main > :nth-child(2) { animation-delay: 50ms; }
        html:not(.mx-settled) [data-admin] main > :nth-child(3) { animation-delay: 100ms; }
        html:not(.mx-settled) [data-admin] main > :nth-child(4) { animation-delay: 150ms; }
        html:not(.mx-settled) [data-admin] main > :nth-child(n+5) { animation-delay: 200ms; }

        /* Cards and dashboard blocks in a grid cascade in, one after another. */
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card) {
            animation: mx-pop 520ms cubic-bezier(.2, .8, .2, 1) both;
            animation-delay: 80ms;
        }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(2) { animation-delay: 120ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(3) { animation-delay: 160ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(4) { animation-delay: 200ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(5) { animation-delay: 240ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(6) { animation-delay: 280ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(7) { animation-delay: 320ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(8) { animation-delay: 360ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(9) { animation-delay: 400ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(10) { animation-delay: 430ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(11) { animation-delay: 460ms; }
        html:not(.mx-settled) [data-admin] main .grid > :is(section, .card):nth-child(n+12) { animation-delay: 490ms; }

        /* Table rows: the first screenful ripples down. */
        html:not(.mx-settled) [data-admin] main tbody > tr:nth-child(-n+16) {
            animation: mx-row 380ms cubic-bezier(.2, .8, .2, 1) both;
            animation-delay: calc(140ms + var(--mx-i, 0) * 28ms);
        }
        @for($i = 2; $i <= 16; $i++)
        html:not(.mx-settled) [data-admin] main tbody > tr:nth-child({{ $i }}) { --mx-i: {{ $i - 1 }}; }
        @endfor

        /* Never move anything that holds a fixed-position element. */
        html:not(.mx-settled) [data-admin] main :has(.fixed) { animation-name: mx-fade !important; }

        /* Flash messages drop in — also after a background save. */
        @keyframes mx-drop {
            0% { opacity: 0; transform: translateY(-10px) scale(.98); }
            60% { opacity: 1; transform: translateY(2px) scale(1.005); }
            100% { opacity: 1; transform: none; }
        }
        #admin-flash > div { animation: mx-drop 520ms cubic-bezier(.2, .8, .2, 1) both; }

        /* ── Sidebar ──────────────────────────────────────────────────── */
        .sb-link svg { transition: transform 220ms cubic-bezier(.2, .8, .2, 1), color 150ms ease; }
        .sb-link:hover svg { transform: translateX(2px) scale(1.08); }
        .sb-link .sb-label { transition: transform 220ms cubic-bezier(.2, .8, .2, 1); }
        .sb-link:not(.is-active):hover .sb-label { transform: translateX(2px); }
        .sb-link:active { transform: scale(.98); transition: transform 80ms ease; }

        /* Sections open and close with height, not a snap — where the browser
           can animate to `auto` (Chrome/Edge 129+); elsewhere they snap as
           before. Only after the page has settled, so the section you are in
           is simply open on arrival rather than unfolding on every page. */
        html.mx-settled .sb-group-items {
            interpolate-size: allow-keywords;
            overflow: clip;
            transition: height 280ms cubic-bezier(.2, .8, .2, 1), opacity 200ms ease, display 280ms allow-discrete;
        }
        html.mx-settled .sb-group-items[style*="display: none"] { height: 0; opacity: 0; }
        @starting-style {
            html.mx-settled .sb-group-items { height: 0; opacity: 0; }
            html.mx-settled .sb-group-items > .sb-link { opacity: 0; transform: translateX(-6px); }
        }
        html.mx-settled .sb-group-items > .sb-link { transition: opacity 260ms ease, transform 300ms cubic-bezier(.2, .8, .2, 1), background-color 150ms ease, color 150ms ease; }
        html.mx-settled .sb-group-items > .sb-link:nth-child(2) { transition-delay: 30ms; }
        html.mx-settled .sb-group-items > .sb-link:nth-child(3) { transition-delay: 60ms; }
        html.mx-settled .sb-group-items > .sb-link:nth-child(n+4) { transition-delay: 90ms; }
        .sb-group-head svg { transition: transform 260ms cubic-bezier(.2, .8, .2, 1), rotate 260ms cubic-bezier(.2, .8, .2, 1); }

        /* The store name catches the light as the page opens. */
        @keyframes mx-foil { from { background-position: 100% 0; } to { background-position: 0% 0; } }
        html:not(.mx-settled) .sb-brand .sb-label { animation: mx-foil 1.4s cubic-bezier(.4, 0, .2, 1) 200ms both; }
        html.mx-settled .sb-brand .sb-label { background-position: 0% 0; }
        .sb-brand:hover .sb-label { animation: mx-foil 1.2s cubic-bezier(.4, 0, .2, 1) both; }

        /* A badge with something waiting breathes, gently. */
        @keyframes mx-breathe { 0%, 100% { box-shadow: 0 0 0 0 rgb(220 38 38 / .45); } 50% { box-shadow: 0 0 0 4px rgb(220 38 38 / 0); } }
        .sb-badge { animation: mx-breathe 2.6s ease-in-out infinite; }
        html.sb-collapsed .sb-badge { animation: none; }

        /* ── Header ───────────────────────────────────────────────────── */
        /* The header lifts off the page once you scroll, driven by the scroll
           position itself (no listener). */
        @supports (animation-timeline: scroll()) {
            @keyframes mx-head-lift {
                from { box-shadow: 0 0 0 0 rgb(22 22 24 / 0); }
                to { box-shadow: 0 8px 24px -14px rgb(22 22 24 / .22); background-color: rgb(255 255 255 / .9); }
            }
            .sb-header { animation: mx-head-lift linear both; animation-timeline: scroll(root block); animation-range: 0 96px; }
        }

        /* The bell rings when a new order lands. */
        @keyframes mx-ring {
            0%, 100% { transform: rotate(0); }
            15% { transform: rotate(14deg); } 30% { transform: rotate(-12deg); }
            45% { transform: rotate(9deg); } 60% { transform: rotate(-6deg); } 75% { transform: rotate(3deg); }
        }
        .mx-ring { animation: mx-ring 900ms ease-in-out; transform-origin: 50% 10%; }

        /* Pop-overs (bell panel, new-order toast) and the search palette:
           a quick spring instead of a flat fade. */
        .mx-pop-enter, .mx-pop-leave { transform-origin: top right; }
        .mx-pop-enter { transition: opacity 180ms ease, transform 320ms cubic-bezier(.2, 1.1, .3, 1); }
        .mx-pop-leave { transition: opacity 120ms ease, transform 120ms ease; }
        .mx-pop-from { opacity: 0; transform: translateY(-6px) scale(.96); }
        .mx-pop-to { opacity: 1; transform: none; }

        @keyframes mx-palette-in { from { opacity: 0; transform: translateY(-10px) scale(.97); } to { opacity: 1; transform: none; } }
        .mx-palette-panel { animation: mx-palette-in 280ms cubic-bezier(.2, 1.1, .3, 1) both; }
        .mx-palette-backdrop { animation: mx-fade 200ms ease both; }
        #admin-search-results li { animation: mx-fade 160ms ease both; }

        /* ── Buttons and cards ────────────────────────────────────────── */
        /* A light sweep across the gold button on hover. A background image,
           not a pseudo-element, so no button needs position or overflow set. */
        [data-admin] .btn-primary {
            background-image: linear-gradient(110deg, transparent 35%, rgb(255 255 255 / .26) 50%, transparent 65%);
            background-size: 250% 100%;
            background-repeat: no-repeat;
            background-position: 160% 0;
            transition: background-color 150ms ease, background-position 0s, transform 150ms ease, box-shadow 150ms ease;
        }
        [data-admin] .btn-primary:hover {
            background-position: -60% 0;
            transition: background-color 150ms ease, background-position 750ms cubic-bezier(.2, .8, .2, 1), transform 150ms ease, box-shadow 150ms ease;
        }
        [data-admin] :is(.btn, .btn-primary, .btn-dark, .btn-outline):active { transform: scale(.97); }

        /* Link cards lift toward the pointer. `translate`, so it never fights
           the entrance animation's `transform`. */
        [data-admin] main a.card {
            transition: translate 260ms cubic-bezier(.2, .8, .2, 1), box-shadow 260ms ease, --mx-glow 300ms ease, border-color 150ms ease;
        }
        [data-admin] main a.card:hover {
            translate: 0 -2px;
            box-shadow: 0 2px 4px rgb(22 22 24 / .04), 0 14px 30px -14px rgb(122 83 38 / .28);
        }

        /* Focus rings settle into place instead of snapping on. */
        [data-admin] :is(a, button, input, select, textarea):focus-visible {
            transition: box-shadow 160ms ease, outline-offset 160ms ease;
        }

        /* ── Page to page ─────────────────────────────────────────────── */
        /* The page content cross-fades (the existing @view-transition rule);
           on top of that the gold pill glides from the link you left to the
           link you opened, and the page title slides over. */
        ::view-transition-group(sb-pill) { animation-duration: 340ms; animation-timing-function: cubic-bezier(.2, .8, .2, 1); }
        ::view-transition-old(admin-title) { animation: 160ms ease-in both mx-title-out; }
        ::view-transition-new(admin-title) { animation: 300ms cubic-bezier(.2, .8, .2, 1) 60ms both mx-title-in; }
        ::view-transition-old(admin-title), ::view-transition-new(admin-title) {
            height: 100%; width: auto; object-fit: none; object-position: left center;
        }
        ::view-transition-group(admin-title) { animation: none; }
        ::view-transition-group(dash-range) { animation-duration: 320ms; animation-timing-function: cubic-bezier(.2, .8, .2, 1); }
        @keyframes mx-title-out { to { opacity: 0; transform: translateY(-8px); } }
        @keyframes mx-title-in { from { opacity: 0; transform: translateY(10px); } }
        ::view-transition-old(root) { animation: 140ms ease-in both mx-vt-out; }
        ::view-transition-new(root) { animation: 220ms ease-out both mx-fade; }
        @keyframes mx-vt-out { to { opacity: 0; } }
        #admin-title { view-transition-name: admin-title; }
    }

    @media (prefers-reduced-motion: reduce) {
        #mx-progress { display: none; }
    }
</style>
<script>
(function () {
    var root = document.documentElement;
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* The entrance plays once. Long enough for the last cascaded row to land. */
    function settle() { root.classList.add('mx-settled'); }
    if (still) settle();
    else document.addEventListener('DOMContentLoaded', function () { setTimeout(settle, 1300); });
    /* Back/forward from the cache shows the page as it was left. */
    window.addEventListener('pageshow', function (e) { if (e.persisted) { settle(); progress.done(true); } });

    /* ── Progress line ─────────────────────────────────────────────────── */
    var progress = (function () {
        var bar, value = 0, timer = null, safety = null;
        function el() {
            if (!bar) {
                bar = document.createElement('div');
                bar.id = 'mx-progress';
                bar.setAttribute('aria-hidden', 'true');
                document.body.appendChild(bar);
            }
            return bar;
        }
        function paint() { el().style.transform = 'scaleX(' + value + ')'; }
        return {
            start: function () {
                if (!document.body) return;
                clearTimeout(safety);
                clearInterval(timer);
                var b = el();
                b.style.transition = 'none';
                value = 0.08;
                paint();
                b.classList.add('is-on');
                b.offsetWidth; // commit the reset before easing on
                b.style.transition = 'transform 400ms cubic-bezier(.2,.8,.2,1), opacity 300ms ease';
                // Creep toward, never reach, the end while we wait.
                timer = setInterval(function () { value += (0.9 - value) * 0.12; paint(); }, 220);
                // A link that turned out to be a download never unloads the page.
                safety = setTimeout(function () { progress.done(); }, 9000);
            },
            done: function (instant) {
                if (!bar) return;
                clearInterval(timer);
                clearTimeout(safety);
                if (instant) { bar.classList.remove('is-on'); value = 0; paint(); return; }
                value = 1;
                paint();
                setTimeout(function () { bar.classList.remove('is-on'); }, 260);
                setTimeout(function () { if (!bar.classList.contains('is-on')) { bar.style.transition = 'none'; value = 0; paint(); } }, 600);
            },
        };
    })();
    window.adminProgress = progress;

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        if (/\.(csv|xlsx?|pdf|zip)$/i.test(url.pathname) || /export|download|print|label/i.test(url.pathname)) return;
        // Wait a tick: a click handler further in (Alpine, admin-ajax) may
        // still take the click over and stay on the page.
        setTimeout(function () { if (!e.defaultPrevented) progress.start(); }, 0);
    });

    // A form that really submits (a GET filter, or one admin-ajax.js leaves to
    // the browser). The ones admin-ajax.js takes over are posted with fetch,
    // and the hook below covers those.
    document.addEventListener('submit', function (e) {
        if (e.target.getAttribute('target') === '_blank') return;
        setTimeout(function () { if (!e.defaultPrevented) progress.start(); }, 0);
    });

    // Background saves. GETs are left alone: the bell and the live-visitors
    // card poll every few seconds and would keep the line flickering.
    if (window.fetch) {
        var realFetch = window.fetch, inflight = 0;
        window.fetch = function (input, init) {
            var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
            var tracked = method !== 'GET' && method !== 'HEAD';
            if (tracked) { inflight++; if (inflight === 1) progress.start(); }
            var p = realFetch.apply(this, arguments);
            if (tracked) {
                var end = function () { inflight = Math.max(0, inflight - 1); if (!inflight) setTimeout(function () { if (!inflight) progress.done(); }, 250); };
                p.then(end, end);
            }
            return p;
        };
    }
    window.addEventListener('pagehide', function () { progress.done(true); });

    if (still) return;

    /* ── Numbers count up ──────────────────────────────────────────────── */
    // On an element marked data-countup: the first number in its text runs
    // from zero to its value, keeping the ৳, the commas and the suffix.
    function countUp(node) {
        var text = node.textContent;
        var m = text.match(/-?\d[\d,]*(\.\d+)?/);
        if (!m) return;
        var target = parseFloat(m[0].replace(/,/g, ''));
        if (!isFinite(target) || Math.abs(target) < 2) return;
        var decimals = m[1] ? m[1].length - 1 : 0;
        var commas = m[0].indexOf(',') !== -1 || Math.abs(target) >= 1000;
        var before = text.slice(0, m.index), after = text.slice(m.index + m[0].length);
        var fmt = function (v) {
            var s = commas
                ? v.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
                : v.toFixed(decimals);
            return before + s + after;
        };
        var t0 = null, dur = Math.min(1100, 600 + Math.log10(Math.abs(target)) * 120);
        // The figure keeps its final width from the start, so nothing beside it jumps.
        node.style.minWidth = node.getBoundingClientRect().width + 'px';
        function frame(ts) {
            if (t0 === null) t0 = ts;
            var k = Math.min(1, (ts - t0) / dur);
            var eased = 1 - Math.pow(1 - k, 4);
            node.textContent = k < 1 ? fmt(target * eased) : text;
            if (k < 1) requestAnimationFrame(frame);
            else node.style.minWidth = '';
        }
        node.textContent = fmt(0);
        requestAnimationFrame(frame);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var nodes = document.querySelectorAll('[data-admin] main [data-countup]');
        if (!nodes.length) return;
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) { io.unobserve(en.target); countUp(en.target); }
                });
            }, { threshold: 0.4 });
            nodes.forEach(function (n) { io.observe(n); });
        } else {
            nodes.forEach(countUp);
        }
    });

    /* ── Pointer light on link cards ───────────────────────────────────── */
    var lit = null, raf = 0, px = 0, py = 0;
    document.addEventListener('pointermove', function (e) {
        if (e.pointerType !== 'mouse') return;
        var card = e.target.closest && e.target.closest('[data-admin] main a.card');
        if (!card) return;
        lit = card; px = e.clientX; py = e.clientY;
        if (raf) return;
        raf = requestAnimationFrame(function () {
            raf = 0;
            var r = lit.getBoundingClientRect();
            lit.style.setProperty('--mx', (px - r.left) + 'px');
            lit.style.setProperty('--my', (py - r.top) + 'px');
        });
    }, { passive: true });
})();
</script>
