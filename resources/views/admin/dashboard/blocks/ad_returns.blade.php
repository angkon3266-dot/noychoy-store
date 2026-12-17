@if(is_array($deep['adReturns'] ?? null))
    @php
        $ar = $deep['adReturns'];
        $t = $ar['totals'];
        $x = fn ($v) => $v === null ? '—' : number_format($v, 2).'×';
        $syncAt = isset($ar['sync']['at']) ? \Illuminate\Support\Carbon::parse($ar['sync']['at']) : null;
    @endphp
    {{-- Ad spend against what the ads brought (owner, 2026-12-17). Spend comes
         from Meta (meta:sync-ad-spend, hourly); orders are matched to an ad by
         the utm_content on their link — the ad's id or its name. Ads Manager
         counts a purchase when it is placed; this card also shows what
         happened to it. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Ad spend &amp; real return</h2>
            <p class="text-[11px] text-ink-700/50">
                {{ $per }}
                @if($syncAt) · Meta synced {{ $syncAt->diffForHumans() }} @endif
                @if(Route::has('admin.ads.index') && auth()->user()?->canAccess('ads')) · <a href="{{ route('admin.ads.index') }}" class="font-medium text-[var(--app-accent,#0866ff)] hover:underline">Open Ads →</a>@endif
            </p>
        </div>

        @if(! $ar['has_spend'])
            <div class="mt-3 rounded-lg bg-ink-50 p-3 text-sm text-ink-700/70">
                @if(($ar['sync']['ok'] ?? null) === false)
                    Meta spend couldn't be read: {{ $ar['sync']['error'] ?? 'unknown error' }}. Check Admin → Marketing → Meta connection.
                @else
                    Ad spend arrives from Meta once an hour — the first sync reads the last {{ \App\Services\Meta\MetaAdSpendSync::BACKFILL_DAYS }} days.
                @endif
            </div>
        @endif

        @if($t['spend'] > 0 || $t['orders'] > 0)
            {{-- The headline: what a taka of ads returned, three ways. --}}
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Spent</div>
                    <div class="text-lg font-semibold tabular-nums">{{ money($t['spend']) }}</div>
                    <div class="text-[11px] text-ink-700/50 tabular-nums">{{ number_format($t['clicks']) }} clicks</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Cost per order</div>
                    <div class="text-lg font-semibold tabular-nums">{{ $t['cost_per_order'] === null ? '—' : money($t['cost_per_order']) }}</div>
                    <div class="text-[11px] text-ink-700/50 tabular-nums">per delivered: {{ $t['cost_per_delivered'] === null ? '—' : money($t['cost_per_delivered']) }}</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Return (expected)</div>
                    <div class="text-lg font-semibold tabular-nums {{ ($t['roas_expected'] ?? 0) >= 2 ? 'text-green-700' : (($t['roas_expected'] ?? 0) > 0 && $t['roas_expected'] < 1 ? 'text-red-600' : '') }}">{{ $x($t['roas_expected']) }}</div>
                    <div class="text-[11px] text-ink-700/50 tabular-nums">placed {{ $x($t['roas_placed']) }} · delivered {{ $x($t['roas_delivered']) }}</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Profit after ads</div>
                    <div class="text-lg font-semibold tabular-nums {{ $t['profit_after_ads'] < 0 ? 'text-red-600' : 'text-green-700' }}">{{ money($t['profit_after_ads']) }}</div>
                    <div class="text-[11px] text-ink-700/50">delivered orders only</div>
                </div>
            </div>

            @if($ar['rows'])
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-xs sm:text-sm">
                        <thead class="text-left text-[10px] sm:text-xs uppercase tracking-wide text-ink-700/50">
                            <tr>
                                <th class="py-1 pr-2">Ad</th>
                                <th class="py-1 pl-2 text-right">Spent</th>
                                <th class="py-1 pl-2 text-right">Orders</th>
                                <th class="hidden sm:table-cell py-1 pl-2 text-right">Meta says</th>
                                <th class="py-1 pl-2 text-right">Delivered</th>
                                <th class="hidden sm:table-cell py-1 pl-2 text-right">Refused</th>
                                <th class="hidden sm:table-cell py-1 pl-2 text-right">Per order</th>
                                <th class="py-1 pl-2 text-right">Return</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($ar['rows'] as $r)
                                <tr class="border-t border-ink-100 {{ $r['spend'] >= 500 && $r['orders'] === 0 ? 'bg-red-50/60' : '' }}">
                                    <td class="py-1.5 pr-2 max-w-0 w-full sm:max-w-[260px]">
                                        <div class="truncate font-medium" title="{{ $r['name'] }}">{{ $r['name'] }}</div>
                                        <div class="truncate text-[11px] text-ink-700/50" title="{{ $r['campaign'] }}">{{ $r['campaign'] ?? '—' }}</div>
                                    </td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">{{ $r['spend'] > 0 ? money($r['spend']) : '—' }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $r['orders'] }}</td>
                                    <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums text-ink-700/55">{{ $r['meta_purchases'] }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums">{{ $r['delivered'] }}@if($r['open'] > 0)<span class="text-ink-700/45 text-[11px]"> +{{ $r['open'] }}</span>@endif</td>
                                    <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums {{ ($r['refused_pct'] ?? 0) >= 30 ? 'text-red-600' : '' }}">{{ $r['refused'] }}@if($r['refused_pct'] !== null)<span class="text-[11px] text-ink-700/45"> · {{ $r['refused_pct'] }}%</span>@endif</td>
                                    <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">{{ $r['cost_per_order'] === null ? '—' : money($r['cost_per_order']) }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums font-medium {{ $r['roas_expected'] !== null && $r['roas_expected'] < 1 ? 'text-red-600' : (($r['roas_expected'] ?? 0) >= 2 ? 'text-green-700' : '') }}">{{ $x($r['roas_expected']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="mt-2 text-[11px] text-ink-700/50 leading-relaxed">
                Return = order value ÷ ad spend. <strong>Expected</strong> counts delivered orders plus the ones still on their way at
                {{ $ar['delivery_rate'] === null ? 'the delivery rate once known' : 'your ads\' '.$ar['delivery_rate'].'% delivery rate' }};
                "+N" are still open. "Meta says" is the purchases Meta credited itself. A red row spent ৳500 or more with no order.
                @if($ar['more'] > 0) {{ $ar['more'] }} smaller ads not shown. @endif
                @if($ar['unmatched_orders'] > 0) {{ $ar['unmatched_orders'] }} tagged orders name no ad Meta knows. @endif
            </p>
        @elseif($ar['has_spend'])
            <p class="mt-3 text-sm text-ink-700/50">No ad spend or ad orders {{ $per }}.</p>
        @endif
    </div>
@endif
