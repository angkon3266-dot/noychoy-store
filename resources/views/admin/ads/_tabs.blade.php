{{-- Ads ⇄ Analysis, carrying the chosen period across. --}}
@php $tq = request()->only('period', 'from', 'to'); @endphp
<nav class="mb-3 flex gap-1 border-b border-ink-100" aria-label="Meta ads views">
    @foreach(['admin.ads.index' => 'Manage', 'admin.ads.analysis' => 'Analysis'] as $route => $label)
        <a href="{{ route($route, $tq) }}" @if(request()->routeIs($route)) aria-current="page" @endif
           style="margin-bottom: -1px" class="border-b-2 px-3 py-2 text-sm font-medium transition {{ request()->routeIs($route) ? 'border-ink-900 text-ink-900' : 'border-transparent text-ink-700/60 hover:text-ink-900' }}">{{ $label }}</a>
    @endforeach
</nav>
