@if(is_array($deep['boughtTogether'] ?? null))
    @php $bt = $deep['boughtTogether']; @endphp
    {{-- Pairs bought in one order (owner, 2026-12-17) — ideas for bundles,
         "complete the look" and offers. A fixed 180 days: pairs need more
         orders than one week holds. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Bought together</h2>
            <p class="text-[11px] text-ink-700/50">last {{ $bt['days'] }} days · {{ $bt['multi_piece_pct'] ?? 0 }}% of {{ number_format($bt['orders']) }} orders had 2+ pieces</p>
        </div>

        @if($bt['pairs'])
            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach($bt['pairs'] as $p)
                    <li class="flex items-center gap-3 rounded-lg bg-ink-50 px-3 py-2">
                        <div class="min-w-0 flex-1 text-xs sm:text-sm">
                            <a href="{{ route('admin.products.edit', $p['a']['id']) }}" class="block truncate font-medium hover:underline" title="{{ $p['a']['name'] }}">{{ $p['a']['name'] }}</a>
                            <span class="block truncate text-ink-700/70" title="{{ $p['b']['name'] }}">+ <a href="{{ route('admin.products.edit', $p['b']['id']) }}" class="hover:underline">{{ $p['b']['name'] }}</a></span>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="text-sm font-semibold tabular-nums">{{ $p['orders'] }}×</div>
                            @if($p['attach_pct'] !== null)<div class="text-[10px] text-ink-700/50 tabular-nums">{{ $p['attach_pct'] }}% attach</div>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-[11px] text-ink-700/50">"Attach": of the orders with the less-bought piece of the pair, how many also had the other. A high one is a ready-made bundle.</p>
        @else
            <p class="mt-3 text-sm text-ink-700/50">No two pieces have been bought together twice yet.</p>
        @endif
    </div>
@endif
