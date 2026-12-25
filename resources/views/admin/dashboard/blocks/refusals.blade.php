@if(is_array($deep['refusals'] ?? null))
    @php $rf = $deep['refusals']; $s = $rf['shop']; @endphp
    {{-- Which pieces and which order sizes get refused (owner, 2026-12-17).
         Counted on orders placed in the window that have settled. "Came back"
         is the Returns list's rule (GrowthInsights::outcome): the courier
         reported it, or the order is marked Returned. --}}
    <div class="card p-3 sm:p-5">
        <h2 class="font-semibold text-sm sm:text-base">What gets refused</h2>
        <p class="text-[11px] text-ink-700/50 mt-0.5">Orders placed {{ $per }} that have settled</p>

        @if($s['resolved'] === 0)
            <p class="mt-3 text-sm text-ink-700/50">Nothing has settled yet for this window.</p>
        @else
            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-lg bg-ink-50 p-2">
                    <div class="text-lg font-semibold tabular-nums {{ ($s['refused_pct'] ?? 0) >= 25 ? 'text-red-600' : '' }}">{{ $s['refused_pct'] === null ? '—' : $s['refused_pct'].'%' }}</div>
                    <div class="text-[11px] text-ink-700/60">refused</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2">
                    <div class="text-lg font-semibold tabular-nums">{{ $s['came_back'] }}</div>
                    <div class="text-[11px] text-ink-700/60">came back from courier</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2">
                    <div class="text-lg font-semibold tabular-nums">{{ $s['cancelled'] }}</div>
                    <div class="text-[11px] text-ink-700/60">cancelled, no return</div>
                </div>
            </div>
            <p class="mt-1.5 text-[11px] text-ink-700/50 tabular-nums">{{ money($s['value_lost']) }} of orders refused · {{ $s['resolved'] }} settled</p>

            <h3 class="mt-4 mb-1 text-xs sm:text-sm font-semibold">By order size</h3>
            <div class="space-y-1">
                @foreach($rf['bands'] as $b)
                    @continue($b['resolved'] === 0)
                    <div class="flex items-center gap-2 text-xs sm:text-sm">
                        <span class="w-28 shrink-0 text-ink-700/70">{{ $b['label'] }}</span>
                        <span class="relative h-2 flex-1 overflow-hidden rounded-full bg-ink-100">
                            <span class="absolute inset-y-0 left-0 rounded-full {{ ($b['refused_pct'] ?? 0) >= 30 ? 'bg-red-500' : 'bg-amber-400' }}" style="width: {{ min(100, $b['refused_pct'] ?? 0) }}%"></span>
                        </span>
                        <span class="w-20 shrink-0 text-right tabular-nums">{{ $b['refused_pct'] === null ? '—' : $b['refused_pct'].'%' }} <span class="text-[11px] text-ink-700/45">of {{ $b['resolved'] }}</span></span>
                    </div>
                @endforeach
            </div>

            <h3 class="mt-4 mb-1 text-xs sm:text-sm font-semibold">Pieces refused most</h3>
            @if($rf['products'])
                <table class="w-full text-xs sm:text-sm">
                    <thead class="text-left text-[10px] uppercase tracking-wide text-ink-700/50">
                        <tr><th class="py-1 pr-2">Piece</th><th class="py-1 pl-2 text-right">Refused</th><th class="py-1 pl-2 text-right">Came back</th><th class="py-1 pl-2 text-right">Settled</th></tr>
                    </thead>
                    <tbody>
                        @foreach($rf['products'] as $p)
                            <tr class="border-t border-ink-100">
                                <td class="py-1.5 pr-2 max-w-0 w-full">
                                    <a href="{{ route('admin.products.edit', $p['id']) }}" class="block truncate hover:underline" title="{{ $p['name'] }}">{{ $p['name'] }}</a>
                                </td>
                                <td class="py-1.5 pl-2 text-right tabular-nums font-medium {{ ($p['refused_pct'] ?? 0) >= 30 ? 'text-red-600' : '' }}">{{ $p['refused_pct'] }}%</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums">{{ $p['came_back'] }}</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums text-ink-700/55">{{ $p['resolved'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="text-xs text-ink-700/50">No piece has 5 settled orders in this window yet — try a longer one.</p>
            @endif
            @if(auth()->user()?->canAccess('products'))
                <a href="{{ route('admin.products.returns') }}" class="mt-3 inline-block text-xs text-gold-700 hover:underline">Returns for every product →</a>
            @endif
        @endif
    </div>
@endif
