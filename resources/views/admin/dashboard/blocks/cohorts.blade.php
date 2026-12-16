@if(is_array($deep['cohorts'] ?? null))
    @php
        $co = $deep['cohorts'];
        $pct = fn ($v) => $v === null ? '—' : $v.'%';
    @endphp
    {{-- Do customers come back, and does it depend on what brought them
         (owner, 2026-12-17)? Customers are phone numbers; a "first order" and
         a "came back" are real orders (not cancelled, returned or held).
         Fixed windows: by month for the last six, by source for anyone whose
         first order was in the last year. A dash is a group too young or too
         small to say. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Do customers come back?</h2>
            <p class="text-[11px] text-ink-700/50">all customers: {{ $pct($co['overall']['back_30']) }} within 30 days · {{ $pct($co['overall']['back_90']) }} within 90</p>
        </div>

        <div class="mt-3 grid gap-4 lg:grid-cols-2">
            <div class="min-w-0">
                <h3 class="mb-1 text-xs sm:text-sm font-semibold">By month of first order</h3>
                @if($co['months'])
                    <table class="w-full text-xs sm:text-sm">
                        <thead class="text-left text-[10px] uppercase tracking-wide text-ink-700/50">
                            <tr><th class="py-1 pr-2">First bought</th><th class="py-1 pl-2 text-right">New</th><th class="py-1 pl-2 text-right">30 days</th><th class="py-1 pl-2 text-right">60</th><th class="py-1 pl-2 text-right">90</th></tr>
                        </thead>
                        <tbody>
                            @foreach($co['months'] as $m)
                                <tr class="border-t border-ink-100">
                                    <td class="py-1.5 pr-2 whitespace-nowrap">{{ $m['month'] }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $m['buyers'] }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $pct($m['back_30']) }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $pct($m['back_60']) }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $pct($m['back_90']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="text-xs text-ink-700/50">No first orders in the last six months.</p>
                @endif
            </div>
            <div class="min-w-0">
                <h3 class="mb-1 text-xs sm:text-sm font-semibold">By what brought the first order</h3>
                @if($co['channels'])
                    <table class="w-full text-xs sm:text-sm">
                        <thead class="text-left text-[10px] uppercase tracking-wide text-ink-700/50">
                            <tr><th class="py-1 pr-2">Source</th><th class="py-1 pl-2 text-right">Customers</th><th class="py-1 pl-2 text-right">Back in 90d</th><th class="py-1 pl-2 text-right">Spent each</th></tr>
                        </thead>
                        <tbody>
                            @foreach($co['channels'] as $c)
                                <tr class="border-t border-ink-100">
                                    <td class="py-1.5 pr-2"><span class="badge {{ \App\Support\TrafficSource::badgeClass($c['channel']) }}">{{ $c['label'] }}</span></td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $c['buyers'] }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums font-medium">{{ $pct($c['back_90'] ?? $c['back_30']) }}@if($c['back_90'] === null && $c['back_30'] !== null)<span class="text-[10px] text-ink-700/45"> (30d)</span>@endif</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">{{ $c['revenue_per_buyer'] === null ? '—' : money($c['revenue_per_buyer']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="mt-1.5 text-[11px] text-ink-700/50">"Spent each" is everything those customers have bought so far. A source with cheap first orders but few returns costs more than it looks.</p>
                @else
                    <p class="text-xs text-ink-700/50">No first orders in the last year.</p>
                @endif
            </div>
        </div>
    </div>
@endif
