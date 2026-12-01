@if($deep['topSellers'] !== null)
    @php
        // Top sellers over the last 7 days, against the 7 before (owner,
        // 2026-12-01: "show a top performing product list based on last 7 days
        // sales trend"). Fixed to the week whatever the dashboard's window is:
        // it answers "what is selling right now".
        $ts = $deep['topSellers'];
        $rows = $ts['rows'] ?? [];
        $max = max(1, collect($rows)->max('units') ?? 1);
        $weekChange = ($ts['prev_total_units'] ?? 0) > 0
            ? (int) round((($ts['total_units'] ?? 0) - $ts['prev_total_units']) / $ts['prev_total_units'] * 100) : null;
    @endphp
    <div class="card p-3 sm:p-5">
        <div class="flex items-baseline justify-between gap-2 mb-1 sm:mb-3">
            <h2 class="min-w-0 truncate font-semibold text-sm sm:text-base">Top sellers · last 7 days</h2>
            <span class="shrink-0 text-[11px] sm:text-xs text-ink-700/60 tabular-nums">
                {{ $ts['total_units'] ?? 0 }} pcs
                @if($weekChange !== null)
                    <span class="{{ $weekChange >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ $weekChange >= 0 ? '▲' : '▼' }} {{ abs($weekChange) }}%</span> vs week before
                @endif
            </span>
        </div>

        @if(empty($rows))
            <p class="text-sm text-ink-700/50">Nothing sold in the last 7 days.</p>
        @else
            <div class="md:grid md:grid-cols-2 md:gap-x-8">
            @foreach($rows as $r)
                <div class="py-1.5 sm:py-2 border-b border-ink-50 last:border-0 text-[13px] sm:text-sm">
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="min-w-0 flex items-center gap-2">
                            <span class="w-4 shrink-0 text-right text-[11px] text-ink-700/40 tabular-nums">{{ $loop->iteration }}</span>
                            <x-admin.thumb :src="$thumbs[$r['id']] ?? null" />
                            @if($r['slug'])
                                <a href="{{ route('admin.products.edit', $r['slug']) }}" class="min-w-0 truncate hover:text-gold-700">{{ $r['name'] }}</a>
                            @else
                                <span class="min-w-0 truncate text-ink-700/70">{{ $r['name'] }}</span>
                            @endif
                        </span>
                        <span class="shrink-0 flex items-center gap-2 tabular-nums whitespace-nowrap">
                            <span class="font-semibold">{{ $r['units'] }} {{ $r['units'] === 1 ? 'pc' : 'pcs' }}</span>
                            @if($r['change'] === null)
                                <span class="badge bg-sky-50 text-sky-700 text-[10px]" title="None sold the week before">new</span>
                            @elseif($r['change'] > 0)
                                <span class="text-[11px] sm:text-xs text-green-700" title="{{ $r['prev_units'] }} the week before">▲ {{ $r['change'] }}%</span>
                            @elseif($r['change'] < 0)
                                <span class="text-[11px] sm:text-xs text-red-600" title="{{ $r['prev_units'] }} the week before">▼ {{ abs($r['change']) }}%</span>
                            @else
                                <span class="text-[11px] sm:text-xs text-ink-700/50" title="Same as the week before">=</span>
                            @endif
                        </span>
                    </div>
                    <div class="mt-1 ml-6 flex items-center gap-2">
                        <span class="flex-1 h-1.5 rounded-full bg-ink-50"><span class="block h-full rounded-full bg-gold-400" style="width: {{ max(4, round($r['units'] / $max * 100)) }}%"></span></span>
                        <span class="shrink-0 text-[11px] text-ink-700/50 tabular-nums">
                            {{ money($r['revenue']) }} · {{ $r['orders'] }} {{ \Illuminate\Support\Str::plural('order', $r['orders']) }}
                            @if($r['stock_left'] !== null)
                                · <span class="{{ $r['stock_left'] <= 3 ? 'text-red-600 font-medium' : '' }}">{{ $r['stock_left'] }} left</span>
                            @endif
                        </span>
                    </div>
                </div>
            @endforeach
            </div>
        @endif
    </div>
@endif
