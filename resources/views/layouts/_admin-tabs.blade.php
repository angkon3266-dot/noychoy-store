{{-- The app tabs (layouts/_admin-app). $appTabs and $appTabIndex come from the
     layout's <head>; $navBadges from the sidebar. Rendered inside the header's
     adminAlerts component, so the Notifications tab opens the one bell there
     is — it is labelled "Open notifications" because the bell's own button
     keeps the name "Notifications". Notifications is phone-only (from md up the
     bell sits in the corner); a tab marked 'desktop' is the reverse. The Menu
     button sits beside the title (layouts/admin). --}}
<nav class="app-tabs" aria-label="Sections">
    @foreach($appTabs as $i => $t)
        @php
            $on = $i === $appTabIndex;
            $count = $navBadges[$t[0]]['count'] ?? 0;
        @endphp
        <a href="{{ route('admin.'.$t[0]) }}" class="app-tab{{ $on ? ' is-active' : '' }}{{ ($t[4] ?? null) === 'desktop' ? ' app-tab-desktop' : '' }}"
           @if($on) aria-current="page" @endif aria-label="{{ $t[1] }}" title="{{ $t[1] }}">
            <span class="app-tab-icon">
                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $t[2] }}"/></svg>
                @if($count > 0)<span class="app-tab-badge" aria-hidden="true">{{ $count > 9 ? '9+' : $count }}</span>@endif
            </span>
            @if($on)<span class="app-tab-bar" aria-hidden="true"></span>@endif
        </a>
    @endforeach

    <button type="button" @click="bell = !bell" class="app-tab app-tab-phone sb-needs-js" :class="bell && 'is-open'"
            aria-label="Open notifications" title="Notifications" aria-expanded="false" :aria-expanded="bell">
        <span class="app-tab-icon">
            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true" :class="pulse && 'mx-ring'"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
            <span x-show="unread > 0" x-cloak class="app-tab-badge" aria-hidden="true" x-text="unread > 9 ? '9+' : unread"></span>
        </span>
    </button>

</nav>
