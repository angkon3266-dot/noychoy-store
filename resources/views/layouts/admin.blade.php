<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin') — {{ store_name() }} Admin</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if($fav = theme_asset(theme('favicon')))<link rel="icon" href="{{ $fav }}">@else<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any"><link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">@endif
    {{-- Installable admin app — iOS only delivers push to a Home-Screen install. --}}
    <link rel="manifest" href="{{ url('/site.webmanifest?admin=1') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    {{-- A white status bar over the white app header, as in the Facebook app. --}}
    <meta name="theme-color" content="#ffffff">
    <meta name="apple-mobile-web-app-title" content="{{ store_name() }} Admin">
    @if($appleIcon = theme_asset(theme('favicon')))
        <link rel="apple-touch-icon" href="{{ $appleIcon }}">
    @endif
    {{-- Sidebar state, applied before the first paint.

         The owner, 2026-09-17: "The side bar in admin panel — add option to
         collapse and show it — right now when it's open I have to press
         something to close it." On a desktop the sidebar now folds down to an
         icon rail, and that choice is remembered per browser. Reading it has
         to happen here, in <head>, synchronously and before the stylesheet:
         Alpine boots from a deferred module, so a choice restored by Alpine
         would paint the full sidebar first and snap it shut on every page load.

         `sb-js` says JavaScript is running, so the controls that need it can
         hide when it isn't — without JS the sidebar is simply open, as it
         always was. localStorage sits inside a try because it THROWS outright
         when site data is blocked; `sb-js` is set before the read so that
         browser still gets working toggles, just with nothing remembered. --}}
    <script>
        (function (root) {
            root.classList.add('sb-js');
            try {
                if (localStorage.getItem('adminSidebarCollapsed') === '1') root.classList.add('sb-collapsed');
            } catch (e) {}
        })(document.documentElement);
    </script>
    {{-- The drawer and the rail are plain CSS keyed off two classes — `sb-collapsed`
         on <html> (set by the script above, long before Alpine exists) and
         `sb-open` on <body> (Alpine's phone drawer) — rather than Tailwind
         classes swapped by Alpine. Two reasons. A stylesheet in the view cannot
         be left behind by a forgotten `npm run build`, so the fold works on the
         first deploy. And these rules are unlayered, so they beat Tailwind's
         utilities (which live in @layer utilities) outright: no `md:ml-60`
         against `ml-16` ordering to get wrong, and no !important. The
         breakpoints are written the way Tailwind v4 writes `md`, so the rail
         and `md:ml-60` switch at the same pixel.

         [x-cloak] lives here too, not at the foot of <body>: a browser paints
         while it parses, and a rule that arrives after the page has been
         painted lets every cloaked panel flash first. --}}
    <style>
        [x-cloak] { display: none !important; }

        /* Only worth showing when Alpine is there to answer the click. */
        html:not(.sb-js) .sb-needs-js { display: none; }

        /* Only the folded rail shows these. */
        .sb-mark, .sb-foot-icon { display: none; }
        .sb-backdrop { display: none; }

        /* The bell's panel is 22rem, wider than a phone once the gutters are in. */
        .sb-pop { max-width: calc(100vw - 2rem); }

        /* Phone: the sidebar is a drawer over the page. */
        @media (width < 48rem) {
            /* Closed from the first paint, so a phone no longer sees the drawer
               cover the page and then slide away on every load. `visibility`
               also takes the off-screen links out of the Tab order; its change
               waits for the slide to finish on the way out. Gated on sb-js:
               with JavaScript off the drawer stays where it always was, or the
               menu would be unreachable. */
            html.sb-js .sb-aside {
                translate: -100% 0;
                visibility: hidden;
                transition: translate 200ms cubic-bezier(.4, 0, .2, 1), visibility 0s linear 200ms;
            }
            html.sb-js body.sb-open .sb-aside {
                translate: none;
                visibility: visible;
                transition: translate 200ms cubic-bezier(.4, 0, .2, 1);
            }

            /* Tapping anywhere off the open drawer closes it. */
            .sb-backdrop {
                display: block;
                opacity: 0;
                visibility: hidden;
                pointer-events: none;
                background-color: rgb(22 22 24 / .55);
                transition: opacity 200ms ease, visibility 0s linear 200ms;
            }
            body.sb-open .sb-backdrop {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
                transition: opacity 200ms ease;
            }

            /* The page behind an open drawer stays put. */
            body.sb-open { overflow: hidden; }
        }

        /* Desktop: always there, optionally folded to a 4rem icon rail. */
        @media (width >= 48rem) {
            .sb-aside { transition: width 200ms cubic-bezier(.4, 0, .2, 1); }
            .sb-main { transition: margin-left 200ms cubic-bezier(.4, 0, .2, 1); }
            .sb-toggle-icon { transition: rotate 200ms cubic-bezier(.4, 0, .2, 1); }
            /* Labels clip while the width animates, instead of wrapping. */
            .sb-nav { overflow-x: hidden; }

            html.sb-collapsed .sb-aside { width: 4rem; }
            html.sb-collapsed .sb-main { margin-left: 4rem; }
            /* « folds, » unfolds. */
            html.sb-collapsed .sb-toggle-icon { rotate: 180deg; }

            /* Labels leave the screen, not the page: each link keeps its name
               for a screen reader, and the rail's hover tooltip says it too. */
            html.sb-collapsed .sb-label {
                position: absolute;
                width: 1px;
                height: 1px;
                padding: 0;
                margin: -1px;
                overflow: hidden;
                clip-path: inset(50%);
                white-space: nowrap;
                border: 0;
            }
            html.sb-collapsed .sb-brand,
            html.sb-collapsed .sb-link,
            html.sb-collapsed .sb-foot-link { position: relative; }

            html.sb-collapsed .sb-head { justify-content: center; padding-left: 0; padding-right: 0; }
            html.sb-collapsed .sb-mark { display: grid; }

            /* 10px of side padding plus the links' own 12px puts a 20px icon
               dead centre in the 64px rail — at exactly the x it has in the wide
               sidebar, so the icons hold still while the width animates. */
            html.sb-collapsed .sb-nav,
            html.sb-collapsed .sb-foot { padding-left: .625rem; padding-right: .625rem; }
            /* A classic scrollbar would eat a quarter of the rail. The list
               still scrolls with the wheel and the keyboard. */
            html.sb-collapsed .sb-nav { scrollbar-width: none; }
            html.sb-collapsed .sb-nav::-webkit-scrollbar { display: none; }

            /* A count with no room beside its label sits on the icon's corner. */
            html.sb-collapsed .sb-badge {
                position: absolute;
                top: .25rem;
                left: 1.75rem;
                margin: 0;
                min-width: 1rem;
                height: 1rem;
                padding: 0 .1875rem;
                font-size: 9px;
            }

            html.sb-collapsed .sb-foot-link { display: flex; align-items: center; padding-top: .5rem; padding-bottom: .5rem; }
            html.sb-collapsed .sb-foot-icon { display: block; }

            /* The folded rail has no room for section names: every icon shows. */
            html.sb-collapsed .sb-group-head { display: none; }
            html.sb-collapsed .sb-group-items { display: block !important; }
            html.sb-collapsed .sb-search { border-color: transparent; }
        }


        /* ── Calmer, lighter look (2026-12-05) ──────────────────────────────
           The owner: "the full admin panel feels a bit clumsy … make this
           fluid, modern, sleek". Unlayered and scoped to [data-admin], so it
           restyles the shared admin components (.card, .input, .btn-*) without
           a rebuild, beats Tailwind's layered utilities, and cannot leak into
           the storefront. Colours stay the shop's own ink and gold. */
        [data-admin] { background-color: #f7f6f3; -webkit-font-smoothing: antialiased; }
        [data-admin] h1, [data-admin] h2, [data-admin] h3, [data-admin] .font-display {
            font-family: var(--font-sans);
            letter-spacing: -0.012em;
        }
        [data-admin] .card {
            border-radius: 14px;
            border-color: rgb(22 22 24 / .07);
            box-shadow: 0 1px 2px rgb(22 22 24 / .04), 0 4px 16px -8px rgb(22 22 24 / .08);
        }
        [data-admin] .input {
            border-radius: 10px;
            border-color: rgb(22 22 24 / .12);
            box-shadow: none;
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }
        [data-admin] .input:hover { border-color: rgb(22 22 24 / .22); }
        [data-admin] .btn, [data-admin] .btn-primary, [data-admin] .btn-dark, [data-admin] .btn-outline {
            border-radius: 10px;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 150ms ease, box-shadow 150ms ease;
        }
        [data-admin] .btn-primary { box-shadow: 0 1px 2px rgb(122 83 38 / .25), inset 0 1px 0 rgb(255 255 255 / .12); }
        [data-admin] .btn-primary:active, [data-admin] .btn-dark:active, [data-admin] .btn-outline:active { transform: translateY(1px); }
        [data-admin] .badge { font-weight: 600; letter-spacing: .01em; }
        [data-admin] table tbody tr { transition: background-color 120ms ease; }
        [data-admin] table tbody tr:hover { background-color: rgb(22 22 24 / .018); }

        /* Header: frosted, with a hairline instead of a hard border. */
        .sb-header {
            background-color: rgb(255 255 255 / .82);
            backdrop-filter: saturate(1.4) blur(12px);
            -webkit-backdrop-filter: saturate(1.4) blur(12px);
            border-bottom-color: rgb(22 22 24 / .06);
        }

        /* Flash messages read as part of the page, not stamped on it. */
        #admin-flash > div { border-radius: 12px; }

        /* Page to page without the white flash: the browser cross-fades the
           new page in (Chrome, Edge, Safari 18+; others just navigate). The
           sidebar is its own layer, so it stays put while the content fades. */
        @view-transition { navigation: auto; }
        .sb-aside { view-transition-name: admin-sidebar; }
        .sb-header { view-transition-name: admin-header; }
        ::view-transition-old(root), ::view-transition-new(root) { animation-duration: 160ms; }

        @media (prefers-reduced-motion: reduce) {
            .sb-aside, .sb-main, .sb-backdrop, .sb-toggle-icon { transition: none !important; }
            @view-transition { navigation: none; }
        }
    </style>
    @include('layouts._admin-motion')
    @php
        // The app tabs (layouts/_admin-app + _admin-tabs): [route, label, icon,
        // route prefixes that light it]. A tab the user may not open is left out.
        $appTabs = collect([
            // Home in the middle (owner, 2026-12-17).
            ['orders.index', 'Orders', 'M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007zM8.625 10.5a.375.375 0 11-.75 0 .375.375 0 01.75 0zm7.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z', ['orders']],
            ['products.index', 'Products', 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9', ['products', 'categories', 'collections']],
            ['dashboard', 'Home', 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25', ['dashboard']],
            ['customers.index', 'Customers', 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z', ['customers']],
            // Fifth tab, so Home sits in the middle (owner, 2026-12-17). Ads for
            // whoever may use it (owner, 2026-12-18); anyone else gets Abandoned
            // carts there. Notifications is the bell in the header.
            ['ads.index', 'Ads', 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 018.835 2.535M10.34 6.66a23.847 23.847 0 008.835-2.535m0 0A23.74 23.74 0 0018.795 3m.38 1.125a23.91 23.91 0 011.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 001.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 010 3.46', ['ads']],
            ['abandoned.index', 'Abandoned carts', 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z', ['abandoned']],
        ])->filter(fn ($t) => \App\Support\AdminNav::allowed(auth()->user(), $t[0]))->values();
        if ($appTabs->contains(fn ($t) => $t[0] === 'ads.index')) {
            $appTabs = $appTabs->reject(fn ($t) => $t[0] === 'abandoned.index')->values();
        }
        $appTabs = $appTabs->all();
        $appTabIndex = collect($appTabs)->search(fn ($t) => collect($t[3])
            ->contains(fn ($p) => request()->routeIs('admin.'.$p, 'admin.'.$p.'.*')));
        $appTabIndex = $appTabIndex === false ? -1 : $appTabIndex;
    @endphp
    @include('layouts._admin-app')
    {{-- The next page is fetched while the pointer rests on its sidebar link,
         so a click opens it almost at once. Prefetch only — never prerender:
         a prerendered admin page would run its scripts (the bell's poll, the
         live visitors card) for a page nobody has opened. Browsers without
         speculation rules ignore the tag. --}}
    <script type="speculationrules">
        {"prefetch": [{"where": {"selector_matches": ".sb-nav a, .sb-foot a[href*='/admin']"}, "eagerness": "moderate"}]}
    </script>
    {{-- The storefront's Inter, so the admin reads the same on every device. --}}
    @fonts(['inter'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- The admin's look, last so it has the final word. Served as it stands
         (public/css/admin.css), so a change to it needs no `npm run build`. --}}
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
    {{-- Alpine is bundled via Vite (resources/js/app.js) — no CDN. --}}
</head>
{{-- `sidebar` is the phone drawer; `rail` is the folded desktop sidebar. They
     are separate on purpose: opening the drawer on a phone must not fold the
     sidebar on the owner's laptop, and only the rail is worth remembering.

     tip() gives the rail its hover tooltips. In the wide sidebar every label is
     already on screen, and a tooltip repeating it is noise. --}}
<body data-admin class="bg-ink-50 text-ink-800"
      x-data="{
          sidebar: false,
          rail: document.documentElement.classList.contains('sb-collapsed'),
          openDrawer() {
              this.sidebar = true;
              this.$nextTick(() => this.$refs.sidebarClose?.focus({ preventScroll: true }));
          },
          closeDrawer() {
              if (! this.sidebar) return;
              this.sidebar = false;
              // The Menu tab lives inside the header's own component, so it is
              // found by attribute rather than by an x-ref of this one.
              if (this.$refs.sidebar?.contains(document.activeElement)) document.querySelector('[data-menu-button]')?.focus({ preventScroll: true });
          },
          setRail(on) {
              this.rail = on;
              document.documentElement.classList.toggle('sb-collapsed', on);
          },
          toggleRail() {
              this.setRail(! this.rail);
              try { localStorage.setItem('adminSidebarCollapsed', this.rail ? '1' : '0'); } catch (e) {}
          },
          tip(label) {
              return this.rail ? label : null;
          },
          // Which sidebar sections are open, remembered per browser. Orders
          // starts open: it is where the day is spent.
          navOpen(key) {
              try { return !! (JSON.parse(localStorage.getItem('adminNavOpen') || '{}')[key] ?? key === 'orders'); } catch (e) { return key === 'orders'; }
          },
          setNavOpen(key, open) {
              try {
                  const s = JSON.parse(localStorage.getItem('adminNavOpen') || '{}');
                  s[key] = open;
                  localStorage.setItem('adminNavOpen', JSON.stringify(s));
              } catch (e) {}
          },
      }"
      :class="{ 'sb-open': sidebar }"
      @keydown.escape.window="closeDrawer()"
      x-on:storage.window="$event.key === 'adminSidebarCollapsed' && setRail($event.newValue === '1')">
<div class="min-h-screen flex">
    {{-- Phone only. Before this, an open drawer covered the very button that
         opened it, and the only way out was to pick a page. It sits under the
         drawer (same z, earlier in the page) and over the sticky header (z-30). --}}
    <div class="sb-backdrop fixed inset-0 z-40" data-sidebar-backdrop @click="closeDrawer()" aria-hidden="true"></div>

    <!-- Sidebar -->
    <aside id="admin-sidebar" x-ref="sidebar" class="sb-aside fixed inset-y-0 left-0 z-40 w-60 flex flex-col">
        <div class="sb-head flex items-center justify-between gap-2 px-4 shrink-0">
            {{-- The rail has no room for the name, so it shows the first letter
                 in its place; the name stays in the link for screen readers. --}}
            <a href="{{ route('admin.dashboard') }}" class="sb-brand min-w-0 flex items-center gap-2 font-display font-bold" :title="tip(@js(store_name()))">
                <span class="sb-logo" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(store_name(), 0, 1)) }}</span>
                <span class="sb-label block truncate">{{ store_name() }}</span>
                <span class="sb-mark h-9 w-9 place-items-center rounded-lg text-lg" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(store_name(), 0, 1)) }}</span>
            </a>

            <button type="button" x-ref="sidebarClose" @click="closeDrawer()"
                    class="sb-needs-js md:hidden grid h-9 w-9 shrink-0 place-items-center rounded-lg text-ink-700/70 hover:text-ink-900 hover:bg-ink-100 transition"
                    aria-label="Close menu" aria-controls="admin-sidebar">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        {{-- Sections instead of one long list (owner, 2026-11-30; regrouped
             2026-12-05 with one Settings door at the foot):
             the sections, their links and their icons live in App\Support\AdminNav,
             along with what the search can find. --}}
        @php $navGroups = \App\Support\AdminNav::visibleGroups(auth()->user()); @endphp
        @php
            // Counts that need someone's attention, keyed by the nav route they
            // sit on. Left uncached deliberately: both columns are indexed
            // (contact_messages.is_read, and orders' [status, created_at]), so
            // these are two cheap COUNTs — and a badge that lags a minute behind
            // the order you just moved to Processing is worse than the query.
            $navBadges = [
                'dashboard' => [
                    'count' => \App\Models\ContactMessage::where('is_read', false)->count(),
                    'title' => 'unread message(s)',
                ],
                'orders.index' => [
                    'count' => \App\Models\Order::where('status', 'processing')->count(),
                    'title' => 'order(s) being processed',
                ],
                // Held by the BDCourier check (App\Support\OrderScreening);
                // the link itself is the administrator's alone.
                'orders.held' => [
                    'count' => auth()->user()?->isAdmin() ? \App\Models\Order::awaitingApproval()->count() : 0,
                    'title' => 'order(s) waiting for your approval',
                ],
                // Leads nobody has chased yet. Covered by the (recovered,
                // contacted) index so this stays a cheap count on every render.
                'abandoned.index' => [
                    'count' => \App\Models\AbandonedCart::open()->count(),
                    'title' => 'abandoned cart(s) waiting for follow-up',
                ],
            ];
        @endphp
        <nav class="sb-nav p-3 flex-1 overflow-y-auto min-h-0" aria-label="Admin">
            {{-- Every page and the settings inside them, by name (Ctrl+K anywhere). --}}
            <button type="button" @click="$dispatch('admin-search')"
                    class="sb-link sb-search mb-2 flex w-full items-center whitespace-nowrap"
                    :title="tip('Search (Ctrl+K)')">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                <span class="sb-label flex-1 text-left">Search…</span>
                <kbd class="sb-label rounded border px-1.5 font-sans text-[10px]">Ctrl K</kbd>
            </button>

            @foreach($navGroups as $g)
                @php
                    $groupActive = collect($g['items'])->contains(fn ($i) => collect([\Illuminate\Support\Str::before($i[0], '.'), ...($i[3] ?? [])])
                        ->contains(fn ($prefix) => request()->routeIs('admin.'.$prefix, 'admin.'.$prefix.'.*')));
                    $groupBadge = collect($g['items'])->sum(fn ($i) => $navBadges[$i[0]]['count'] ?? 0);
                @endphp
                @if($g['label'] === null)
                    {{-- Unnamed groups: Dashboard at the top, Settings at the foot. --}}
                    <div class="space-y-0.5 {{ $loop->first ? '' : 'sb-rule mt-3 pt-3 border-t' }}">
                        @foreach($g['items'] as $item)
                            @include('layouts._admin-nav-link', ['item' => $item])
                        @endforeach
                    </div>
                @else
                    {{-- A section opens by itself when you are inside it, and
                         otherwise stays as you last left it. --}}
                    <div class="sb-group{{ $groupActive ? ' is-here' : '' }}" x-data="{ key: @js($g['key']), open: @js($groupActive) || navOpen(@js($g['key'])) }"
                         x-init="$watch('open', v => setNavOpen(key, v))">
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-expanded="{{ $groupActive ? 'true' : 'false' }}" aria-controls="nav-{{ $g['key'] }}" class="sb-group-head">
                            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $g['icon'] ?? $g['items'][0][2] }}"/></svg>
                            <span class="flex-1 truncate">{{ $g['label'] }}</span>
                            @if($groupBadge > 0)
                                <span x-show="!open" @if($groupActive) x-cloak @endif class="sb-count">{{ $groupBadge > 99 ? '99+' : $groupBadge }}</span>
                            @endif
                            <svg class="sb-caret" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div id="nav-{{ $g['key'] }}" class="sb-group-items space-y-0.5" x-show="open" @unless($groupActive) x-cloak @endunless>
                            @foreach($g['items'] as $item)
                                @include('layouts._admin-nav-link', ['item' => $item])
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </nav>
        {{-- The wide sidebar keeps its text links; the rail swaps them for icons. --}}
        <div class="sb-foot shrink-0 p-3 whitespace-nowrap overflow-hidden">
            <a href="{{ route('home') }}" target="_blank" class="sb-foot-link block rounded-lg" :title="tip('View store')">
                <svg class="sb-foot-icon w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                <span class="sb-label"><span aria-hidden="true">↗</span> View store</span>
            </a>
            {{-- Here rather than under Settings, so managers and staff — who
                 have no Settings page — can still change their password. --}}
            <a href="{{ route('admin.profile') }}" class="sb-foot-link block rounded-lg" :title="tip('My profile')">
                <svg class="sb-foot-icon w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="sb-label">My profile <span class="text-ink-500">· {{ auth()->user()->name ?? '' }}</span></span>
            </a>
            <form action="{{ route('admin.logout') }}" method="POST">@csrf<button class="sb-foot-link w-full text-left rounded-lg" :title="tip('Log out')">
                <svg class="sb-foot-icon w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/></svg>
                <span class="sb-label">Log out</span>
            </button></form>
        </div>
    </aside>

    <div class="sb-main flex-1 min-w-0 md:ml-60">
        {{-- Exactly one <header> holding exactly one <h1>: admin-ajax.js finds
             the page title as `header h1` when it swaps a page in place.
             z-[35]: above in-page sticky strips and popovers (z-30), which used
             to paint over the bell and its panel, but under the phone drawer
             and its backdrop (z-40), which come earlier in the page. --}}
        @php
            $alertList = app(\App\Services\AdminAlerts::class)->for(auth()->user());
            $alertUnread = $alertList->reject(fn ($a) => $a['read'])->count();
        @endphp
        {{-- The header is the bell's component (adminAlerts) as a whole, so the
             phone's Notifications tab and the desktop's bell button open the
             same single panel — one instance only, a second would poll the feed
             twice. The app tabs are layouts/_admin-tabs, the look and the
             scroll behaviour layouts/_admin-app. --}}
        <header class="sb-header app-header sticky top-0 z-[35]"
                x-data="adminAlerts({ feed: '{{ route('admin.alerts.feed') }}', read: '{{ route('admin.alerts.read') }}', readAll: '{{ route('admin.alerts.read-all') }}', hide: '{{ route('admin.alerts.hide') }}', unread: {{ $alertUnread }}, items: @js(\App\Services\AdminAlerts::present($alertList)), latestOrderAt: {{ app(\App\Services\AdminAlerts::class)->latestOrderEvent(auth()->user())['at'] ?? 0 }} })"
                x-init="start()"
                x-effect="document.body.classList.toggle('app-sheet-open', bell)"
                @click.outside="closeBell()" @keydown.escape.window="closeBell()">
          <div class="app-bar">
            <div class="app-bar-start">
                {{-- Desktop fold/unfold. The icon's direction comes from the
                     <html> class, so it is right from the first paint; the label
                     follows once Alpine is up. On a phone the Menu tab opens
                     the drawer instead. --}}
                <button type="button" data-sidebar-toggle @click="toggleRail()"
                        class="sb-needs-js hidden md:grid h-9 w-9 shrink-0 place-items-center rounded-lg text-ink-700/60 hover:text-ink-900 hover:bg-ink-50 transition"
                        aria-controls="admin-sidebar"
                        aria-label="Collapse sidebar" :aria-label="rail ? 'Expand sidebar' : 'Collapse sidebar'"
                        title="Collapse sidebar" :title="rail ? 'Expand sidebar' : 'Collapse sidebar'">
                    <svg class="sb-toggle-icon w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5"/></svg>
                </button>
                {{-- Phone: the drawer opens from here, beside the title, so the
                     tab row is five and Home sits in its middle. --}}
                @php $menuWaiting = $navBadges['orders.held']['count'] ?? 0; @endphp
                <button type="button" data-menu-button @click="closeBell(); openDrawer()" class="app-circle app-menu-btn sb-needs-js"
                        aria-label="Open menu" title="Menu" aria-controls="admin-sidebar" aria-expanded="false" :aria-expanded="sidebar">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
                    @if($menuWaiting > 0)<span class="app-tab-dot" aria-hidden="true"></span>@endif
                </button>
                <h1 id="admin-title" class="min-w-0 truncate text-lg">@yield('heading', '')</h1>
                @yield('heading_after')
            </div>

            @include('layouts._admin-tabs')

            <div class="app-bar-end">
                @if(\App\Support\AdminNav::allowed(auth()->user(), 'orders.create'))
                    <a href="{{ route('admin.orders.create') }}" class="app-new" aria-label="New order" title="Take an order by phone or Messenger">
                        <x-admin.icon name="plus" /><span class="app-new-word">New order</span>
                    </a>
                @endif
                <button type="button" @click="closeBell(); $dispatch('admin-search')" class="app-circle sb-needs-js" aria-label="Search pages and settings" title="Search (Ctrl+K)">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                </button>

                {{-- Everything wanting attention, in one place, and it works the
                     way Facebook's does (owner, 27 Dec 2026: "if I open it,
                     things should be marked, I don't need to mark
                     separately"): the red number is what is new since the bell
                     was last opened; opening it reads the lot, and what was
                     new stays under "New" with its blue dot until the bell is
                     closed. Alerts are derived from live data, so one leaves
                     by itself once it is dealt with; × takes one off this
                     admin's list before that. --}}
                <div class="app-bell-wrap relative shrink-0">
                    <button type="button" @click="toggleBell()"
                            class="app-bell-btn app-circle relative" :class="bell && 'is-open'"
                            :aria-expanded="bell" aria-label="Notifications">
                        <svg :class="pulse && 'mx-ring'" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
                        </svg>
                        <span x-show="unread > 0" x-cloak
                              class="nb-badge" :class="pulse && 'animate-ping-once'"
                              x-text="unread > 9 ? '9+' : unread"></span>
                    </button>

                    <div x-show="bell" x-cloak x-transition:enter="mx-pop-enter" x-transition:enter-start="mx-pop-from" x-transition:enter-end="mx-pop-to" x-transition:leave="mx-pop-leave" x-transition:leave-start="mx-pop-to" x-transition:leave-end="mx-pop-from"
                         class="sb-pop app-sheet nb absolute right-0 top-12 z-50 rounded-xl border border-ink-100 bg-white text-ink-900 shadow-2xl" role="dialog" aria-label="Your notifications">
                        <div class="nb-head">
                            <div class="nb-head-row">
                                <span class="app-sheet-title">Notifications</span>
                                {{-- New orders chime unless this is switched off
                                     (kept per browser). --}}
                                <button type="button" @click="toggleSound()" class="nb-sound" :aria-pressed="sound"
                                        :title="sound ? 'New-order sound is on' : 'New-order sound is off'">
                                    <svg x-show="sound" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"/></svg>
                                    <svg x-show="!sound" x-cloak fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z"/></svg>
                                    <span x-text="sound ? 'Sound on' : 'Sound off'"></span>
                                </button>
                            </div>
                            {{-- All, or one kind. A kind with nothing in it has no tab. --}}
                            <div class="nb-tabs" x-show="tabs.length > 2" x-cloak>
                                <template x-for="t in tabs" :key="t.id">
                                    <button type="button" class="nb-tab" :class="filter === t.id && 'is-on'" @click="filter = t.id" :aria-pressed="filter === t.id">
                                        <span x-text="t.label"></span><span class="nb-tab-n" x-show="t.fresh" x-text="t.fresh"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Desktop pop-ups need the browser's permission, and
                             asking has to come from a click. --}}
                        <button type="button" x-show="canAskDesktop" x-cloak @click="askDesktop()" class="nb-ask">
                            Show new orders as pop-ups on this computer →
                        </button>

                        <template x-for="group in groups" :key="group.id">
                            <section>
                                <h3 class="nb-group" x-text="group.label"></h3>
                                <template x-for="a in group.items" :key="a.key">
                                    <div class="nb-row" :class="a.fresh && 'is-new'">
                                        <button type="button" @click="open(a)" class="nb-main">
                                            <span class="nb-pic" :class="'nb-' + a.kind">
                                                <template x-if="a.image"><img :src="a.image" alt="" loading="lazy"></template>
                                                <template x-if="!a.image"><svg fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" :d="glyph(a.kind)"/></svg></template>
                                                <i class="nb-level" :class="'nb-' + a.level" aria-hidden="true"></i>
                                            </span>
                                            <span class="nb-text">
                                                <span class="nb-title" x-text="a.title"></span>
                                                <span class="nb-body" x-text="a.body"></span>
                                                <span class="nb-at" x-text="a.at"></span>
                                            </span>
                                            <span class="nb-dot" x-show="a.fresh" aria-label="New"></span>
                                        </button>
                                        <button type="button" class="nb-x" @click.stop="hide(a)" title="Remove this notification" aria-label="Remove this notification">&times;</button>
                                        {{-- Answered right here, e.g. a sold-out product:
                                             draft it, or take pre-orders. --}}
                                        <template x-if="a.actions && a.actions.length">
                                            <div class="nb-acts">
                                                <template x-for="(act, n) in a.actions" :key="act.url">
                                                    <button type="button" @click="run(a, act)" :disabled="busy" class="nb-act" :class="n === 0 && 'is-first'" x-text="act.label"></button>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </section>
                        </template>

                        <div x-show="!shown.length" class="nb-empty">
                            <svg fill="none" stroke="currentColor" stroke-width="1.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                            <p x-text="items.length ? 'Nothing of this kind right now.' : 'You are all caught up.'"></p>
                        </div>
                    </div>

                    {{-- New-order toast: appears the moment the poll sees an id
                         higher than the one this page was rendered with. Also
                         says how an answer given in the bell went. --}}
                    <div x-show="toast" x-cloak x-transition:enter="mx-pop-enter" x-transition:enter-start="mx-pop-from" x-transition:enter-end="mx-pop-to" x-transition:leave="mx-pop-leave" x-transition:leave-start="mx-pop-to" x-transition:leave-end="mx-pop-from"
                         class="sb-pop app-toast absolute right-0 top-12 z-[60] w-72 rounded-xl bg-ink-900 text-white shadow-2xl px-4 py-3 flex items-start gap-3">
                        <span class="text-xl leading-none" x-text="toastOrder ? '🛎️' : '✓'"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold" x-text="toast"></p>
                            <a x-show="toastOrder" :href="toastOrder || '#'" class="text-xs text-gold-300 hover:underline">Open it →</a>
                        </div>
                        <button type="button" @click="toast = ''" class="text-white/50 hover:text-white leading-none">&times;</button>
                    </div>
                </div>

                <a href="{{ route('admin.profile') }}" class="app-avatar app-desktop-only" title="{{ auth()->user()->name ?? 'My profile' }}" aria-label="My profile">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name ?? 'A', 0, 1)) }}</a>
            </div>
          </div>
        </header>

        {{-- Wrapped so admin-ajax.js can swap it after a background submit
             without reloading the page. --}}
        <div id="admin-flash">
        @if(session('success'))<div class="m-4 rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-3 text-sm">{{ session('success') }}</div>@endif
        @if(session('warning'))<div class="m-4 rounded-md bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">{{ session('warning') }}</div>@endif
        @if(session('error'))<div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">{{ session('error') }}</div>@endif
        {{-- Why a save was refused. A page that words its own puts it in a
             `flash` section; every other page gets this list, because a form
             that fails validation and says nothing reads as "it isn't
             saving". Some pages print their errors inside the page instead:
             only what the page has not already shown is listed here, so
             nothing is silent and nothing is said twice. --}}
        @hasSection('flash')
            @yield('flash')
        @elseif(isset($errors) && $errors->any())
            @php
                $pageHtml = $__env->yieldContent('content');
                $unshownErrors = array_values(array_filter($errors->all(), fn ($message) => ! str_contains($pageHtml, e($message))));
            @endphp
            @if($unshownErrors)
                <div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
                    <p class="font-medium">Not saved — please fix {{ count($unshownErrors) === 1 ? 'this' : 'these' }} and try again:</p>
                    <ul class="mt-1 list-disc pl-5 space-y-0.5">
                        @foreach($unshownErrors as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                </div>
            @endif
        @endif
        @if(session('import_errors') && count(session('import_errors')))
            <div class="m-4 rounded-md bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                <p class="font-medium mb-1">Some rows were skipped:</p>
                <ul class="list-disc pl-5 space-y-0.5">
                    @foreach(session('import_errors') as $importError)<li>{{ $importError }}</li>@endforeach
                </ul>
            </div>
        @endif
        </div>

        <main class="p-4 sm:p-6">@yield('content')</main>
    </div>
</div>
@include('admin.partials.media-picker')
@include('layouts._admin-search')
@include('layouts._admin-float-save')
@stack('scripts')
</body>
</html>
