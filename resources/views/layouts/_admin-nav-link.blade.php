{{-- One sidebar link. $item = [route, label, icon path, ?extra route prefixes]
     from App\Support\AdminNav — the extras keep a link lit on pages it opens
     onto (the Settings link on every page its cards lead to);
     $navBadges comes from the layout. No aria-label: the label span is the
     link's name, and it stays readable in the folded rail. --}}
@php
    [$route, $label, $icon] = $item;
    $badge = $navBadges[$route] ?? null;
    $badgeShown = $badge && $badge['count'] > 0;
    $navActive = collect([\Illuminate\Support\Str::before($route, '.'), ...($item[3] ?? [])])
        ->contains(fn ($prefix) => request()->routeIs('admin.'.$prefix, 'admin.'.$prefix.'.*'));
@endphp
<a href="{{ route('admin.'.$route) }}"
   class="sb-link flex items-center gap-3 whitespace-nowrap rounded-lg px-3 py-2 text-sm {{ $navActive ? 'is-active text-white' : 'hover:text-white' }}"
   @if($navActive) aria-current="page" @endif
   :title="tip(@js($badgeShown ? $label.' · '.$badge['count'].' '.$badge['title'] : $label))">
    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
    <span class="sb-label">{{ $label }}</span>
    @if($badgeShown)
        <span class="sb-badge ml-auto min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-semibold inline-flex items-center justify-center"
              title="{{ $badge['count'] }} {{ $badge['title'] }}">{{ $badge['count'] > 9 ? '9+' : $badge['count'] }}</span>
    @endif
</a>
