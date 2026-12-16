{{-- Admin app shell (owner, 2026-12-17: "The UI feels pretty generic, I want
     Meta/facebook type interface, animation and transition. Home (Dashboard),
     notification, Orders etc on the top … so it feels like an app").

     What it adds, modelled on the Facebook app:
       · a tab row of icons — Home, Orders, Products, Customers, Notifications,
         Menu — under the title on a phone, and in the middle of the header
         from lg up (Notifications and Menu stay in their own places there);
       · the title row slides away while you scroll down and comes back the
         moment you scroll up; the tabs stay;
       · Notifications opens as a full-screen sheet under the tabs on a phone;
       · moving between tabs slides the page left or right, opening something
         inside a tab pushes it in from the right, and Back slides it out;
       · pull down at the top of a page to refresh it (an installed app has
         no browser pull-to-refresh of its own);
       · system font, Facebook's grey canvas, white cards, round icon buttons.

     Like the motion layer above it, it is plain CSS and a small script in the
     page — no `npm run build` — unlayered and scoped to [data-admin] and the
     shell's own classes so it never reaches the storefront. The accent is one
     variable (--app-accent). The tabs themselves are layouts/_admin-tabs. --}}
<style>
    [data-admin] {
        --app-accent: #0866ff;
        --app-accent-soft: #ebf5ff;
        --app-muted: #65676b;
        --app-chip: #e4e6eb;
        --app-chip-hover: #d8dadf;
        --app-bg: #f0f2f5;
        --app-red: #e41e3f;
        --app-font: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans Bengali", sans-serif;
        font-family: var(--app-font);
        background-color: var(--app-bg);
        -webkit-tap-highlight-color: transparent;
    }
    [data-admin] :is(h1, h2, h3, .font-display):not(.sb-brand) { font-family: var(--app-font); }
    [data-admin] .card {
        border-radius: 12px;
        border-color: rgb(0 0 0 / .045);
        box-shadow: 0 1px 2px rgb(0 0 0 / .1);
    }

    /* ── Header ─────────────────────────────────────────────────────────── */
    .app-header { background-color: rgb(255 255 255 / .94); border-bottom: 1px solid rgb(0 0 0 / .08); }
    .app-bar { display: flex; align-items: center; gap: .5rem; min-height: 4rem; padding: 0 1rem; }
    .app-bar-start { flex: 1 1 0; min-width: 0; display: flex; align-items: center; gap: .5rem; }
    .app-bar-end { flex: 0 0 auto; display: flex; align-items: center; justify-content: flex-end; gap: .5rem; }
    .app-header h1 { font-weight: 700; letter-spacing: -.02em; color: #050505; }

    /* The phone's Menu button (beside the title). .app-circle would show it
       everywhere — md:hidden loses to it — so it is hidden here and shown
       in the phone block below. */
    .app-circle.app-menu-btn { display: none; }

    /* Visitors on the website now, beside the dashboard's title. */
    .app-live-pill {
        display: inline-flex;
        align-items: center;
        gap: .375rem;
        flex-shrink: 0;
        height: 1.75rem;
        padding: 0 .625rem;
        border-radius: 999px;
        background-color: var(--app-chip);
        color: var(--app-muted);
        font-size: .8125rem;
        font-weight: 600;
        transition: background-color 200ms ease, color 200ms ease;
    }
    .app-live-pill.is-live { background-color: #e6f4ea; color: #137333; }
    .app-live-dot { position: relative; width: .5rem; height: .5rem; border-radius: 999px; background-color: currentColor; }
    .app-live-pill.is-live .app-live-dot::after {
        content: '';
        position: absolute;
        inset: 0;
        border-radius: 999px;
        background-color: currentColor;
        animation: app-live-ping 1.8s cubic-bezier(0, 0, .2, 1) infinite;
    }
    @keyframes app-live-ping { to { transform: scale(2.6); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .app-live-pill.is-live .app-live-dot::after { animation: none; } }
    /* Round grey icon buttons, as in Facebook's top bar. */
    .app-circle {
        display: grid;
        place-items: center;
        flex-shrink: 0;
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 999px;
        background-color: var(--app-chip);
        color: #050505;
        transition: background-color 150ms ease, color 150ms ease, transform 150ms ease;
    }
    .app-circle:hover { background-color: var(--app-chip-hover); }
    .app-circle:active { transform: scale(.92); }
    .app-circle.is-open { background-color: var(--app-accent-soft); color: var(--app-accent); }
    .app-circle svg { width: 1.25rem; height: 1.25rem; }
    .app-avatar {
        display: grid;
        place-items: center;
        flex-shrink: 0;
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 999px;
        background: linear-gradient(135deg, var(--color-gold-300), var(--color-gold-600));
        color: #fff;
        font-weight: 700;
        box-shadow: inset 0 0 0 1px rgb(0 0 0 / .06);
        transition: transform 150ms ease, filter 150ms ease;
    }
    .app-avatar:hover { filter: brightness(.95); }
    .app-avatar:active { transform: scale(.92); }

    /* ── Tabs ───────────────────────────────────────────────────────────── */
    .app-tabs { display: none; }
    .app-tab {
        position: relative;
        display: grid;
        place-items: center;
        color: var(--app-muted);
        transition: color 150ms ease;
    }
    /* The grey press/hover patch sits inside the tab, rounded, like Facebook's. */
    .app-tab::before {
        content: '';
        position: absolute;
        inset: .3125rem .1875rem;
        border-radius: 10px;
        background-color: rgb(0 0 0 / .05);
        opacity: 0;
        transition: opacity 150ms ease;
    }
    @media (hover: hover) { .app-tab:hover::before { opacity: 1; } }
    .app-tab:active::before { opacity: 1; background-color: rgb(0 0 0 / .08); }
    .app-tab-icon { position: relative; display: inline-grid; }
    .app-tab svg { width: 1.625rem; height: 1.625rem; transition: transform 300ms cubic-bezier(.2, 1.4, .3, 1); }
    .app-tab:active svg { transform: scale(.84); transition-duration: 90ms; }
    .app-tab.is-active, .app-tab.is-open { color: var(--app-accent); }
    .app-tab.is-active svg, .app-tab.is-open svg { stroke-width: 2.1; }
    .app-tab-bar, .app-tab.is-open::after {
        position: absolute;
        left: .375rem;
        right: .375rem;
        bottom: 0;
        height: 3px;
        border-radius: 3px 3px 0 0;
        background-color: var(--app-accent);
    }
    .app-tab.is-open::after { content: ''; }
    .app-tab-bar { view-transition-name: app-tab-bar; }
    /* With the notifications sheet open, that tab is the one you are on. */
    .app-tabs:has(.is-open) .app-tab.is-active { color: var(--app-muted); }
    .app-tabs:has(.is-open) .app-tab.is-active svg { stroke-width: 1.5; }
    .app-tabs:has(.is-open) .app-tab-bar { opacity: 0; }
    .app-tab-badge {
        position: absolute;
        top: -.4375rem;
        left: .875rem;
        min-width: 1.1875rem;
        height: 1.1875rem;
        padding: 0 .3125rem;
        border-radius: 999px;
        background-color: var(--app-red);
        color: #fff;
        font: 600 11px/1.1875rem var(--app-font);
        text-align: center;
        box-shadow: 0 0 0 2px #fff;
    }
    .app-tab-dot {
        position: absolute;
        top: -.125rem;
        right: -.1875rem;
        width: .625rem;
        height: .625rem;
        border-radius: 999px;
        background-color: var(--app-red);
        box-shadow: 0 0 0 2px #fff;
    }

    /* Notifications: unread ones on Facebook's pale blue. */
    .app-sheet .app-unread { background-color: var(--app-accent-soft); }
    .app-sheet .app-read { opacity: .55; }
    .app-link { color: var(--app-accent); }
    .app-sheet-title { font-size: 1rem; font-weight: 700; letter-spacing: -.01em; }

    /* Dashboard period chips: grey pills, the chosen one in pale blue. */
    [data-admin] .app-chip {
        border-color: transparent;
        border-radius: 999px;
        background-color: var(--app-chip);
        color: #050505;
        font-weight: 600;
        transition: background-color 150ms ease, color 150ms ease, transform 150ms ease;
    }
    [data-admin] .app-chip:hover { background-color: var(--app-chip-hover); border-color: transparent; }
    [data-admin] .app-chip[data-current] { background-color: var(--app-accent-soft); color: var(--app-accent); }
    [data-admin] .app-chip:active { transform: scale(.95); }

    /* Pull to refresh. */
    #app-ptr {
        position: fixed;
        top: 0;
        left: 50%;
        z-index: 34;
        display: grid;
        place-items: center;
        width: 2.5rem;
        height: 2.5rem;
        margin-left: -1.25rem;
        border-radius: 999px;
        background: #fff;
        color: var(--app-accent);
        box-shadow: 0 2px 10px rgb(0 0 0 / .18);
        opacity: 0;
        pointer-events: none;
        transform: translateY(-3rem);
    }
    #app-ptr svg { width: 1.375rem; height: 1.375rem; }
    @keyframes app-spin { to { transform: rotate(360deg); } }
    #app-ptr.is-spinning svg { animation: app-spin 700ms linear infinite; }

    /* ── Phone ─────────────────────────────────────────────────────────── */
    @media (width < 48rem) {
        html:has(body[data-admin]) { overscroll-behavior-y: contain; }
        .app-header { background-color: #fff; transition: transform 260ms cubic-bezier(.2, .8, .2, 1); }
        html.app-head-hidden .app-header { transform: translateY(-3.5rem); }
        .app-bar { flex-wrap: wrap; gap: 0; min-height: 0; padding: 0; }
        .app-bar-start { height: 3.5rem; padding-left: .75rem; }
        .app-bar-end { height: 3.5rem; padding-right: .75rem; }
        .app-header h1 { font-size: 1.5rem; line-height: 1.2; }
        .app-tabs {
            display: flex;
            order: 3;
            flex: 0 0 100%;
            height: 3.25rem;
            border-top: 1px solid rgb(0 0 0 / .06);
        }
        .app-tab { flex: 1 1 0; }
        .app-tab-desktop { display: none; }
        .app-circle.app-menu-btn { display: grid; position: relative; }
        .app-menu-btn .app-tab-dot { top: .25rem; right: .25rem; }

        /* One bell for the whole page: the tab opens it, the corner button is
           the desktop's. The sheet hangs from the header, full width. */
        .app-bell-btn, .app-desktop-only { display: none !important; }
        .app-bell-wrap { position: static; }
        .app-bell-wrap > .app-sheet {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            width: auto;
            max-width: none;
            height: calc(100dvh - 6.75rem);
            max-height: none;
            border: 0;
            border-radius: 0;
            box-shadow: none;
            overscroll-behavior: contain;
        }
        .app-bell-wrap > .app-sheet .app-sheet-title { font-size: 1.5rem; }
        .app-bell-wrap > .app-toast { position: absolute; top: calc(100% + .5rem); left: .75rem; right: .75rem; width: auto; }
        body.app-sheet-open { overflow: hidden; }

        /* An in-page strip that sticks under the old 4rem header. */
        [data-admin] main .top-\[4\.5rem\] { top: 7.25rem; }

        .app-circle, .app-avatar { width: 2.25rem; height: 2.25rem; }
        .app-bar-end { gap: .5rem; }
    }

    /* ── Desktop ───────────────────────────────────────────────────────── */
    @media (width >= 64rem) {
        .app-bar-end { flex: 1 1 0; }
        .app-tabs { display: flex; align-self: stretch; gap: .25rem; }
        .app-tab { width: 6.5rem; }
        .app-tab-phone { display: none; }
        .app-header h1 { font-size: 1.25rem; }
    }

    @media (prefers-reduced-motion: no-preference) {
        /* The tab underline glides to the tab you opened. */
        ::view-transition-group(app-tab-bar) { animation-duration: 320ms; animation-timing-function: cubic-bezier(.2, .8, .2, 1); }

        /* Tab to tab: the page slides the way you moved along the tabs. */
        @keyframes app-out-left { to { opacity: 0; transform: translateX(-2.5rem); } }
        @keyframes app-out-right { to { opacity: 0; transform: translateX(2.5rem); } }
        @keyframes app-in-right { from { opacity: 0; transform: translateX(2.5rem); } }
        @keyframes app-in-left { from { opacity: 0; transform: translateX(-2.5rem); } }
        html:active-view-transition-type(tab-fwd)::view-transition-old(root) { animation: 180ms cubic-bezier(.4, 0, 1, 1) both app-out-left; }
        html:active-view-transition-type(tab-fwd)::view-transition-new(root) { animation: 280ms cubic-bezier(0, 0, .2, 1) 40ms both app-in-right; }
        html:active-view-transition-type(tab-back)::view-transition-old(root) { animation: 180ms cubic-bezier(.4, 0, 1, 1) both app-out-right; }
        html:active-view-transition-type(tab-back)::view-transition-new(root) { animation: 280ms cubic-bezier(0, 0, .2, 1) 40ms both app-in-left; }

        /* Inside a tab, on a phone: a page you open pushes in over the list,
           and Back slides it away again. */
        @media (width < 48rem) {
            @keyframes app-push-in { from { transform: translateX(100%); } }
            @keyframes app-push-under { to { transform: translateX(-28%); filter: brightness(.82); } }
            @keyframes app-pop-out { to { transform: translateX(100%); } }
            @keyframes app-pop-under { from { transform: translateX(-28%); filter: brightness(.82); } }
            html:active-view-transition-type(push)::view-transition-old(root) { animation: 320ms cubic-bezier(.2, .8, .2, 1) both app-push-under; }
            html:active-view-transition-type(push)::view-transition-new(root) { animation: 320ms cubic-bezier(.2, .8, .2, 1) both app-push-in; box-shadow: -8px 0 24px rgb(0 0 0 / .12); }
            html:active-view-transition-type(pop)::view-transition-old(root) { animation: 300ms cubic-bezier(.2, .8, .2, 1) both app-pop-out; z-index: 1; }
            html:active-view-transition-type(pop)::view-transition-new(root) { animation: 300ms cubic-bezier(.2, .8, .2, 1) both app-pop-under; }

            /* The notifications sheet drops down from the tabs. */
            .app-bell-wrap > .app-sheet.mx-pop-enter { transition: opacity 160ms ease, transform 300ms cubic-bezier(.2, .8, .2, 1); }
            .app-bell-wrap > .app-sheet.mx-pop-from { transform: translateY(-.75rem); }
            .app-bell-wrap > :is(.app-sheet, .app-toast) { transform-origin: top center; }
        }

        /* A new count pops in. */
        @keyframes app-badge-pop { 0% { transform: scale(0); } 60% { transform: scale(1.18); } 100% { transform: none; } }
        .app-tab-badge, .app-tab-dot { animation: app-badge-pop 420ms cubic-bezier(.2, 1.2, .3, 1) 250ms both; }

        /* Cards give under a finger. */
        [data-admin] main a.card:active { scale: .985; transition: scale 90ms ease; }
    }
</style>
<script>
(function () {
    var cur = {{ (int) $appTabIndex }};

    /* Which way to slide: read where we came from, record where we are. */
    function sync(e) {
        var path = location.pathname, prevTab = null, prevPath = null;
        try {
            prevTab = sessionStorage.getItem('adminTab');
            prevPath = sessionStorage.getItem('adminPath');
            sessionStorage.setItem('adminTab', String(cur));
            sessionStorage.setItem('adminPath', path);
        } catch (err) {}
        var vt = e && e.viewTransition;
        if (!vt || !vt.types || prevPath === null) return;
        prevTab = parseInt(prevTab, 10);
        var type = null;
        if (cur >= 0 && prevTab >= 0 && cur !== prevTab) {
            type = cur > prevTab ? 'tab-fwd' : 'tab-back';
        } else if (prevPath !== path) {
            if (path.indexOf(prevPath.replace(/\/$/, '') + '/') === 0) type = 'push';
            else if (prevPath.indexOf(path.replace(/\/$/, '') + '/') === 0) type = 'pop';
        }
        if (type) vt.types.add(type);
    }
    if ('onpagereveal' in window) window.addEventListener('pagereveal', sync);
    else window.addEventListener('pageshow', function () { sync(null); });

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.documentElement, body = document.body;
        var head = document.querySelector('.app-header');
        var phone = window.matchMedia('(width < 48rem)');
        if (!head) return;

        function busy() {
            return body.classList.contains('app-sheet-open') || body.classList.contains('sb-open')
                || document.querySelector('.mx-palette-panel') !== null && document.querySelector('.mx-palette-panel').offsetParent !== null;
        }

        /* ── Title row hides on the way down, returns on the way up ────── */
        var anchor = window.scrollY, hidden = false, ticking = false;
        function setHidden(on) {
            if (on === hidden) return;
            hidden = on;
            root.classList.toggle('app-head-hidden', on);
        }
        function onScroll() {
            ticking = false;
            var y = Math.max(0, window.scrollY);
            if (!phone.matches || busy() || y < 64) { setHidden(false); anchor = y; return; }
            if (hidden) {
                if (y > anchor) anchor = y;
                else if (anchor - y > 12) { setHidden(false); anchor = y; }
            } else {
                if (y < anchor) anchor = y;
                else if (y - anchor > 12) { setHidden(true); anchor = y; }
            }
        }
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(onScroll); }
        }, { passive: true });
        new MutationObserver(function () { if (busy()) setHidden(false); })
            .observe(body, { attributes: true, attributeFilter: ['class'] });

        /* ── Pull to refresh ──────────────────────────────────────────── */
        if (!('ontouchstart' in window)) return;
        var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var ptr = document.createElement('div');
        ptr.id = 'app-ptr';
        ptr.setAttribute('aria-hidden', 'true');
        ptr.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M20 12a8 8 0 1 1-2.34-5.66"/><path d="M20 4v4.5h-4.5"/></svg>';
        body.appendChild(ptr);
        var icon = ptr.firstChild;

        var startX = 0, startY = 0, pull = 0, tracking = false, refreshing = false, TRIGGER = 72;
        function paint(p, animate) {
            ptr.style.transition = animate ? 'transform 260ms cubic-bezier(.2,.8,.2,1), opacity 200ms ease' : 'none';
            ptr.style.transform = 'translateY(' + (p - 48) + 'px)';
            ptr.style.opacity = Math.min(1, p / 40);
            if (!still) icon.style.transform = 'rotate(' + (p * 3.2) + 'deg)';
            ptr.style.color = p >= TRIGGER ? 'var(--app-accent)' : 'var(--app-muted)';
        }
        function scrolledInside(el) {
            for (; el && el !== body; el = el.parentElement) {
                if (el.scrollTop > 0) return true;
            }
            return false;
        }
        document.addEventListener('touchstart', function (e) {
            if (refreshing || !phone.matches || busy() || e.touches.length !== 1 || window.scrollY > 0) return;
            if (scrolledInside(e.target)) return;
            tracking = true;
            pull = 0;
            startX = e.touches[0].clientX;
            startY = e.touches[0].clientY;
            ptr.style.top = Math.max(0, head.getBoundingClientRect().bottom - 8) + 'px';
        }, { passive: true });
        document.addEventListener('touchmove', function (e) {
            if (!tracking) return;
            var dx = e.touches[0].clientX - startX, dy = e.touches[0].clientY - startY;
            if (window.scrollY > 0 || (pull === 0 && Math.abs(dx) > Math.abs(dy))) { tracking = false; paint(0, true); return; }
            pull = dy > 0 ? Math.min(120, dy * 0.5) : 0;
            paint(pull, false);
        }, { passive: true });
        function end() {
            if (!tracking) return;
            tracking = false;
            if (pull >= TRIGGER) {
                refreshing = true;
                paint(60, true);
                ptr.classList.add('is-spinning');
                icon.style.transform = '';
                if (window.adminProgress) window.adminProgress.start();
                setTimeout(function () { location.reload(); }, 150);
            } else {
                paint(0, true);
            }
            pull = 0;
        }
        document.addEventListener('touchend', end, { passive: true });
        document.addEventListener('touchcancel', end, { passive: true });
    });
})();
</script>
