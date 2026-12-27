{{-- One sidebar link. $item = [route, label, icon path, ?extra route prefixes]
     from App\Support\AdminNav — the extras keep a link lit on pages it opens
     onto (the Settings link on every page its cards lead to);
     $navBadges comes from the layout. No aria-label: the label span is the
     link's name, and it stays readable in the folded rail. --}}
@php
    [$route, $label, $icon] = $item;
    $badge = $navBadges[$route] ?? null;
    $badgeShown = $badge && $badge['count'] > 0;
    // A page that has a sidebar link of its own lights that link and no other:
    // "Waiting for approval" lives under orders.*, and must not light Orders too.
    $navOwn = request()->attributes->get('admin_nav_own');
    if ($navOwn === null) {
        $navOwn = collect(\App\Support\AdminNav::groups())->flatMap(fn ($g) => $g['items'])->pluck(0)
            ->first(fn ($r) => request()->routeIs('admin.'.$r))
            // A page with no link of its own (New order, an order) lights the
            // first link of its family, not every link that shares the prefix.
            ?? collect(\App\Support\AdminNav::groups())->flatMap(fn ($g) => $g['items'])->pluck(0)
                ->first(fn ($r) => request()->routeIs('admin.'.\Illuminate\Support\Str::before($r, '.').'.*'))
            ?? '';
        request()->attributes->set('admin_nav_own', $navOwn);
    }
    $navActive = $navOwn !== ''
        ? $navOwn === $route
        : collect([\Illuminate\Support\Str::before($route, '.'), ...($item[3] ?? [])])
            ->contains(fn ($prefix) => request()->routeIs('admin.'.$prefix, 'admin.'.$prefix.'.*'));
    // The gliding pill (layouts/_admin-motion) is a view-transition name, and a
    // name used twice on one page cancels the whole transition. Only the first
    // lit link on the page carries it, should two ever light up together.
    $pillFirst = $navActive && ! request()->attributes->get('admin_nav_pill');
    if ($pillFirst) request()->attributes->set('admin_nav_pill', true);
@endphp
<a href="{{ route('admin.'.$route) }}"
   class="sb-link flex items-center whitespace-nowrap {{ $navActive ? 'is-active' : '' }}"
   @if($navActive) aria-current="page" @endif
   :title="tip(@js($badgeShown ? $label.' · '.$badge['count'].' '.$badge['title'] : $label))">
    @if($navActive)<span class="sb-pill{{ $pillFirst ? ' is-first' : '' }}" aria-hidden="true"></span>@endif
    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
    <span class="sb-label">{{ $label }}</span>
    @if($badgeShown)
        <span class="sb-badge ml-auto px-1 font-semibold inline-flex items-center justify-center"
              title="{{ $badge['count'] }} {{ $badge['title'] }}">{{ $badge['count'] > 99 ? '99+' : $badge['count'] }}</span>
    @endif
</a>
