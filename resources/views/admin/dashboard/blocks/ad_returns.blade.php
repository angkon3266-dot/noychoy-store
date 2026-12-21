@if(is_array($deep['adReturns'] ?? null))
    @php
        $ar = $deep['adReturns'];
        $t = $ar['totals'];
        $lim = $ar['limits'] ?? [];
        $kept = $ar['kept'] ?? [];
        $x = fn ($v) => $v === null ? '—' : number_format($v, 2).'×';
        $n1 = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
        $syncAt = isset($ar['sync']['at']) ? \Illuminate\Support\Carbon::parse($ar['sync']['at']) : null;
        // Days synced before the purchases' value was kept have none yet.
        $hasValue = ($t['value'] ?? 0) > 0;
        // Judged on the after-cancellations figure, against break-even.
        $cppTone = function ($cpp) use ($lim) {
            if ($cpp === null || empty($lim['net_limit'])) {
                return '';
            }

            return $cpp > $lim['net_limit'] ? 'text-red-600' : ($cpp <= ($lim['net_good'] ?? 0) ? 'text-green-700' : '');
        };
        $dot = '<span class="inline-block h-1.5 w-1.5 rounded-full align-middle" style="background:#0b3d91" aria-hidden="true"></span>';
    @endphp
    {{-- Ad spend against what the ads brought. Meta's purchase count is the
         number of orders (owner, 2026-12-22: it also credits the orders staff
         type in); beside each figure sits the same after cancellations —
         the two versions the Meta ads page shows, from the hourly spend
         sync, so the dashboard never waits on Meta. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Ad spend &amp; real return</h2>
            <p class="text-[11px] text-ink-700/50">
                {{ $per }}
                @if($syncAt) · Meta synced {{ $syncAt->diffForHumans() }} @endif
                @if(Route::has('admin.ads.index') && auth()->user()?->canAccess('ads')) · <a href="{{ route('admin.ads.index') }}" class="font-medium text-[var(--app-accent,#0866ff)] hover:underline">Open Meta ads →</a>@endif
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

        @if($t['spend'] > 0 || $t['purchases'] > 0)
            {{-- The headline: as Meta counts it, and after cancellations. --}}
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Spent <span class="text-ink-700/40">(with VAT)</span></div>
                    <div class="text-lg font-semibold tabular-nums">{{ money($t['spend']) }}</div>
                    <div class="text-[11px] text-ink-700/50 tabular-nums">{{ number_format($t['clicks']) }} clicks</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Purchases <span class="text-ink-700/40">(Meta)</span></div>
                    <div class="text-lg font-semibold tabular-nums">{{ number_format($t['purchases']) }}</div>
                    <div class="text-[11px] text-ink-700/60 tabular-nums">{!! $dot !!} {{ $n1($t['net_purchases']) }} after cancellations</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Cost per purchase</div>
                    <div class="text-lg font-semibold tabular-nums">{{ $t['cost_per_purchase'] === null ? '—' : money($t['cost_per_purchase']) }}</div>
                    <div class="text-[11px] tabular-nums {{ $cppTone($t['net_cpp']) ?: 'text-ink-700/60' }}">{!! $dot !!} {{ $t['net_cpp'] === null ? '—' : money($t['net_cpp']) }} after cancellations</div>
                </div>
                <div class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60">Return</div>
                    <div class="text-lg font-semibold tabular-nums">{{ $x($hasValue ? $t['meta_roas'] : null) }}</div>
                    <div class="text-[11px] tabular-nums {{ $hasValue && ! empty($lim['net_roas']) ? ($t['net_roas'] < $lim['net_roas'] ? 'text-red-600' : 'text-green-700') : 'text-ink-700/60' }}">{!! $dot !!} {{ $x($hasValue ? $t['net_roas'] : null) }} after cancellations</div>
                </div>
            </div>

            @if(($kept['kept_pct'] ?? null) !== null)
                <p class="mt-2 text-[11px] sm:text-xs text-ink-700/70">
                    <strong>{{ $n1($kept['kept_pct']) }}%</strong> of the {{ number_format($kept['orders']) }} orders placed {{ $per }} are kept
                    @if(! empty($lim['limit']) && ($lim['basis'] ?? null) === 'breakeven')
                        · a purchase breaks even at {{ money($lim['limit']) }}, {{ money($lim['net_limit']) }} after cancellations
                    @endif
                </p>
            @endif

            @if($ar['rows'])
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-xs sm:text-sm">
                        <thead class="text-left text-[10px] sm:text-xs uppercase tracking-wide text-ink-700/50">
                            <tr>
                                <th class="py-1 pr-2">Ad</th>
                                <th class="py-1 pl-2 text-right">Spent</th>
                                <th class="py-1 pl-2 text-right">Purchases</th>
                                <th class="hidden sm:table-cell py-1 pl-2 text-right">Kept</th>
                                <th class="hidden sm:table-cell py-1 pl-2 text-right whitespace-nowrap">Per purchase</th>
                                <th class="py-1 pl-2 text-right">Return</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($ar['rows'] as $r)
                                @php $rv = $r['value'] > 0; @endphp
                                <tr class="border-t border-ink-100 align-top {{ $r['spend'] >= 500 && $r['purchases'] === 0 ? 'bg-red-50/60' : '' }}">
                                    <td class="py-1.5 pr-2 max-w-0 w-full sm:max-w-[260px]">
                                        <div class="truncate font-medium" title="{{ $r['name'] }}">{{ $r['name'] }}</div>
                                        <div class="truncate text-[11px] text-ink-700/50" title="{{ $r['campaign'] }}">{{ $r['campaign'] ?? '—' }}</div>
                                    </td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">{{ $r['spend'] > 0 ? money($r['spend']) : '—' }}</td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">
                                        <div>{{ $r['purchases'] }}</div>
                                        @if($r['purchases'] > 0)<div class="text-[11px] text-ink-700/60">{!! $dot !!} {{ $n1($r['net_purchases']) }}</div>@endif
                                    </td>
                                    <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums whitespace-nowrap {{ $r['kept_basis'] === 'own' && $r['kept_pct'] !== null && $r['kept_pct'] < 60 ? 'text-red-600' : '' }}"
                                        title="{{ $r['kept_basis'] === 'own' ? 'From this ad\'s own '.$r['orders'].' tagged orders' : 'Too few tagged orders of its own — the shop\'s share' }}">
                                        {{ $r['purchases'] > 0 && $r['kept_pct'] !== null ? $n1($r['kept_pct']).'%' : '—' }}@if($r['purchases'] > 0 && $r['kept_basis'] !== 'own')<span class="text-ink-700/40">*</span>@endif
                                    </td>
                                    <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums whitespace-nowrap">
                                        <div>{{ $r['cost_per_purchase'] === null ? '—' : money($r['cost_per_purchase']) }}</div>
                                        @if($r['net_cpp'] !== null)<div class="text-[11px] {{ $cppTone($r['net_cpp']) ?: 'text-ink-700/60' }}">{!! $dot !!} {{ money($r['net_cpp']) }}</div>@endif
                                    </td>
                                    <td class="py-1.5 pl-2 text-right tabular-nums whitespace-nowrap font-medium">
                                        <div>{{ $x($rv ? $r['meta_roas'] : null) }}</div>
                                        @if($rv)<div class="text-[11px] font-normal {{ ! empty($lim['net_roas']) ? ($r['net_roas'] < $lim['net_roas'] ? 'text-red-600' : 'text-green-700') : 'text-ink-700/60' }}">{!! $dot !!} {{ $x($r['net_roas']) }}</div>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="mt-2 text-[11px] text-ink-700/50 leading-relaxed">
                Purchases are Meta's count — it also credits orders your staff type in and buyers who came back without the ad's link.
                {!! $dot !!} is the same <strong>after cancellations</strong>: only the share of your own orders that is kept — delivered, plus those on their way at
                {{ ($kept['rate_pct'] ?? null) === null ? 'your delivery rate once known' : 'your '.$n1($kept['rate_pct']).'% delivery rate' }};
                cancelled, returned and partly delivered orders are not. An ad uses its own orders once it has five; * means it borrows the shop's share.
                A red row spent ৳500 or more with no purchase.
                @if(! $hasValue && $t['purchases'] > 0) Return appears after the next hourly sync. @endif
                @if($ar['more'] > 0) {{ $ar['more'] }} smaller ads not shown. @endif
            </p>
        @elseif($ar['has_spend'])
            <p class="mt-3 text-sm text-ink-700/50">No ad spend or purchases {{ $per }}.</p>
        @endif
    </div>
@endif
