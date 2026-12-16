@if(is_array($deep['areas'] ?? null))
    @php
        $ab = $deep['areas'];
        $max = max(1, collect($ab['rows'])->max('orders') ?? 1);
    @endphp
    {{-- Where orders go and where they come back from (owner, 2026-12-17).
         Checkout asks for one address and an inside/outside-Dhaka switch, so
         the place is read from the address text (App\Support\BdPlaces): a
         Dhaka neighbourhood, else a district, else the switch. --}}
    <div class="card p-3 sm:p-5">
        <h2 class="font-semibold text-sm sm:text-base">Orders by area</h2>
        <p class="text-[11px] text-ink-700/50 mt-0.5">{{ $per }} · place named in {{ $ab['placed_pct'] ?? 0 }}% of addresses</p>

        @if($ab['orders'] > 0)
            <div class="mt-3 grid grid-cols-2 gap-2">
                @foreach(['dhaka' => 'Dhaka city', 'outside' => 'Outside Dhaka'] as $key => $label)
                    @php $g = $ab['regions'][$key]; @endphp
                    <div class="rounded-lg bg-ink-50 p-2.5">
                        <div class="text-[11px] text-ink-700/60">{{ $label }}</div>
                        <div class="text-lg font-semibold tabular-nums">{{ $g['orders'] }} <span class="text-xs font-normal text-ink-700/50">orders</span></div>
                        <div class="text-[11px] tabular-nums {{ ($g['refused_pct'] ?? 0) >= 25 ? 'text-red-600' : 'text-ink-700/55' }}">{{ $g['refused_pct'] === null ? 'too few settled' : $g['refused_pct'].'% refused' }}</div>
                    </div>
                @endforeach
            </div>

            <ul class="mt-3 space-y-1.5">
                @foreach($ab['rows'] as $r)
                    <li class="text-xs sm:text-sm">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="min-w-0 truncate {{ str_contains($r['place'], 'not named') || $r['place'] === \App\Support\BdPlaces::UNKNOWN ? 'text-ink-700/55 italic' : '' }}">{{ $r['place'] }}</span>
                            <span class="shrink-0 tabular-nums">
                                {{ $r['orders'] }}
                                <span class="text-[11px] {{ ($r['refused_pct'] ?? 0) >= 30 ? 'text-red-600 font-semibold' : 'text-ink-700/45' }}">· {{ $r['refused_pct'] === null ? '—' : $r['refused_pct'].'% refused' }}</span>
                            </span>
                        </div>
                        <div class="mt-0.5 h-1.5 overflow-hidden rounded-full bg-ink-100">
                            <div class="h-full rounded-full {{ $r['region'] === 'dhaka' ? 'bg-sky-500' : 'bg-gold-400' }}" style="width: {{ round($r['orders'] / $max * 100) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-[11px] text-ink-700/50">
                <span class="inline-block h-2 w-2 rounded-full bg-sky-500"></span> Dhaka city
                <span class="ml-2 inline-block h-2 w-2 rounded-full bg-gold-400"></span> outside.
                @if($ab['more'] > 0) {{ $ab['more'] }} more places not shown. @endif
            </p>
        @else
            <p class="mt-3 text-sm text-ink-700/50">No orders {{ $per }}.</p>
        @endif
    </div>
@endif
