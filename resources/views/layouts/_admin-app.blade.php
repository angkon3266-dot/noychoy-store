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

    /* Notifications, the way Facebook's panel reads: a round picture with a
       small coloured mark, bold while new, a blue dot at the right, "New"
       above "Earlier". Read ones keep their full ink: at 55% they were hard
       to read at all. */
    .nb-badge {
        position: absolute; top: -.25rem; right: -.25rem;
        min-width: 1.1875rem; height: 1.1875rem; padding: 0 .3125rem; border-radius: 999px;
        background-color: var(--app-red); color: #fff; font: 700 11px/1.1875rem var(--app-font); text-align: center;
        box-shadow: 0 0 0 2px #fff;
    }
    .nb { width: 23.5rem; max-width: calc(100vw - 1.5rem); max-height: min(78vh, 44rem); overflow-y: auto; overscroll-behavior: contain; padding-bottom: .5rem; }
    .nb-head { position: sticky; top: 0; z-index: 2; background: #fff; padding: .875rem 1rem .5rem; }
    .nb-head-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
    .nb .app-sheet-title { font-size: 1.375rem; font-weight: 800; letter-spacing: -.02em; }
    .nb-sound { display: inline-flex; align-items: center; gap: .375rem; padding: .3125rem .625rem; border-radius: 999px; background: var(--app-chip); color: #1c1e21; font: 600 12px/1 var(--app-font); }
    .nb-sound:hover { background: var(--app-chip-hover); }
    .nb-sound svg { width: 1rem; height: 1rem; }
    .nb-tabs { display: flex; gap: .375rem; margin-top: .75rem; overflow-x: auto; scrollbar-width: none; }
    .nb-tabs::-webkit-scrollbar { display: none; }
    .nb-tab { display: inline-flex; align-items: center; gap: .375rem; flex: none; padding: .4375rem .75rem; border-radius: 999px; color: #1c1e21; font: 600 13.5px/1 var(--app-font); }
    .nb-tab:hover { background: var(--app-chip); }
    .nb-tab.is-on { background: var(--app-accent-soft); color: var(--app-accent); }
    .nb-tab-n { min-width: 1.125rem; height: 1.125rem; padding: 0 .25rem; border-radius: 999px; background: var(--app-accent); color: #fff; font: 700 10.5px/1.125rem var(--app-font); text-align: center; }
    .nb-ask { display: block; width: calc(100% - 1rem); margin: 0 .5rem .25rem; padding: .625rem .75rem; border-radius: .625rem; background: var(--app-accent-soft); color: var(--app-accent); font: 600 12.5px/1.3 var(--app-font); text-align: left; }
    .nb-group { padding: .625rem 1rem .25rem; color: #1c1e21; font: 700 15px/1.2 var(--app-font); }
    .nb-row { position: relative; margin: 0 .5rem; border-radius: .625rem; }
    .nb-row:hover, .nb-row:focus-within { background: #f2f2f2; }
    .nb-main { display: flex; align-items: flex-start; gap: .75rem; width: 100%; padding: .5rem 2.25rem .5rem .5rem; text-align: left; border-radius: .625rem; }
    .nb-pic { position: relative; flex: none; display: grid; place-items: center; width: 3.25rem; height: 3.25rem; border-radius: 999px; background: var(--app-chip); color: #1c1e21; }
    .nb-pic > img { width: 100%; height: 100%; border-radius: 999px; object-fit: cover; }
    .nb-pic > svg { width: 1.5rem; height: 1.5rem; }
    .nb-pic.nb-orders { background: #e7f0ff; color: #0866ff; }
    .nb-pic.nb-stock { background: #fff1dc; color: #b45309; }
    .nb-pic.nb-customers { background: #e3f6ea; color: #15803d; }
    .nb-pic.nb-shop { background: #efe9fb; color: #6d28d9; }
    .nb-level { position: absolute; right: -.125rem; bottom: -.125rem; width: 1.125rem; height: 1.125rem; border-radius: 999px; border: 2.5px solid #fff; background: #0ea5e9; }
    .nb-level.nb-urgent { background: var(--app-red); }
    .nb-level.nb-warning { background: #f59e0b; }
    .nb-text { min-width: 0; flex: 1; }
    .nb-title { display: block; color: #1c1e21; font: 500 14.5px/1.3 var(--app-font); }
    .nb-body { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; margin-top: .125rem; color: var(--app-muted); font: 400 13px/1.35 var(--app-font); }
    .nb-at { display: block; margin-top: .1875rem; color: var(--app-muted); font: 400 12px/1.2 var(--app-font); }
    .nb-row.is-new .nb-title { font-weight: 700; }
    .nb-row.is-new .nb-at { color: var(--app-accent); font-weight: 700; }
    .nb-dot { position: absolute; right: .75rem; top: 50%; width: .75rem; height: .75rem; margin-top: -.375rem; border-radius: 999px; background: var(--app-accent); }
    .nb-x { position: absolute; right: .375rem; top: .375rem; display: grid; place-items: center; width: 1.75rem; height: 1.75rem; border-radius: 999px; background: #fff; color: var(--app-muted); font: 400 1.125rem/1 var(--app-font); box-shadow: 0 1px 3px rgb(0 0 0 / .2); opacity: 0; }
    .nb-row:hover .nb-x, .nb-row:focus-within .nb-x { opacity: 1; }
    .nb-x:hover { color: #1c1e21; background: var(--app-chip); }
    .nb-row.is-new:hover .nb-dot { opacity: 0; }
    .nb-acts { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0 .5rem .625rem 4.5rem; }
    .nb-act { padding: .4375rem .875rem; border-radius: .5rem; background: var(--app-chip); color: #1c1e21; font: 600 13px/1 var(--app-font); }
    .nb-act:hover { background: var(--app-chip-hover); }
    .nb-act.is-first { background: var(--app-accent); color: #fff; }
    .nb-act.is-first:hover { filter: brightness(.95); }
    .nb-act:disabled { opacity: .5; }
    .nb-empty { display: grid; justify-items: center; gap: .5rem; padding: 2.5rem 1rem 3rem; color: var(--app-muted); font: 500 14px/1.3 var(--app-font); text-align: center; }
    .nb-empty svg { width: 2.5rem; height: 2.5rem; opacity: .5; }
    /* A finger has no hover: the × is always there, small, and the dot moves in beside it. */
    @media (hover: none) {
        .nb-x { opacity: 1; box-shadow: none; background: transparent; }
        .nb-row.is-new .nb-dot { right: 2.5rem; top: 1.25rem; margin-top: 0; }
        .nb-row.is-new:hover .nb-dot { opacity: 1; }
        .nb-row.is-new .nb-main { padding-right: 3.75rem; }
    }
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

        /* The bell stays in the corner on a phone too; its sheet hangs from
           the header, full width. */
        .app-desktop-only { display: none !important; }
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
