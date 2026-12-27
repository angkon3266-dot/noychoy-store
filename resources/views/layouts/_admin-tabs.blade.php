{{-- The app tabs (layouts/_admin-app). $appTabs and $appTabIndex come from the
     layout's <head>; $navBadges from the sidebar. Rendered inside the header's
     adminAlerts component. Notifications is the bell in the header's corner
     on every screen (2026-12-18, when Ads took the fifth tab); a tab marked
     'desktop' is hidden on a phone. The Menu button sits beside the title
     (layouts/admin). --}}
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
                @if($count > 0)<span class="app-tab-badge" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>@endif
            </span>
            <span class="app-tab-label" aria-hidden="true">{{ $t[1] === 'Abandoned carts' ? 'Carts' : $t[1] }}</span>
            @if($on)<span class="app-tab-bar" aria-hidden="true"></span>@endif
        </a>
    @endforeach


</nav>
