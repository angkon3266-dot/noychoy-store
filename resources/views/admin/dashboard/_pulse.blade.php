{{-- The summary row above every block (owner, 2026-12-17: "show above a
     short summary — total add to cart, checkout, order. Also balance in
     courier, money with courier, total ad spend today so far"). Not a block:
     it cannot be moved or hidden, it is the first thing read.

     Cart, checkout and orders follow the chosen period (the funnel's own
     figures: distinct browsers, then real orders). The courier and the ads
     are "right now" and "today" whatever the period, and say so. The
     courier balance arrives with the live poll (DashboardController::live),
     because Steadfast can be slow to answer. --}}
@if(is_array($pulse))
    @php
        $c = $pulse['courier'];
        $ads = $pulse['ads'];
        $adsAt = $ads && $ads['at'] ? \Illuminate\Support\Carbon::parse($ads['at']) : null;
        $kept = fn ($a, $b) => $b > 0 ? round(min($a, $b) / $b * 100) : null;
    @endphp
    <div class="mb-3 sm:mb-4 grid grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3" data-pulse
         x-data="{ balance: @js($c['balance'] ?? null) }"
         @live-visitors.window="if ($event.detail && 'courier_balance' in $event.detail) balance = $event.detail.courier_balance">
        @foreach([
            ['Added to cart', $pulse['carts'], null, null],
            ['Checkout', $pulse['checkouts'], $kept($pulse['checkouts'], $pulse['carts']), 'of carts'],
            ['Orders', $pulse['orders'], $kept($pulse['orders'], $pulse['checkouts']), 'of checkouts'],
        ] as [$label, $n, $pct, $of])
            <div class="card px-3 py-2.5 sm:p-4">
                <div class="text-[11px] sm:text-xs text-ink-700/60 truncate">{{ $label }}</div>
                <div class="mt-0.5 text-xl sm:text-2xl font-semibold tabular-nums leading-tight">{{ number_format($n) }}</div>
                <div class="text-[10px] sm:text-[11px] text-ink-700/50 truncate">
                    @if($pct !== null)<span class="font-medium text-ink-700/70">{{ $pct }}%</span> {{ $of }} @else {{ $per }} @endif
                </div>
            </div>
        @endforeach

        @if($c)
            <a href="{{ route('admin.orders.index', ['status' => 'shipped']) }}" class="card px-3 py-2.5 sm:p-4 hover:ring-1 hover:ring-ink-200 transition">
                <div class="text-[11px] sm:text-xs text-ink-700/60 truncate">With courier</div>
                <div class="mt-0.5 text-xl sm:text-2xl font-semibold tabular-nums leading-tight whitespace-nowrap">{{ money($c['amount']) }}</div>
                <div class="text-[10px] sm:text-[11px] text-ink-700/50 truncate">{{ $c['count'] }} {{ \Illuminate\Support\Str::plural('parcel', $c['count']) }}</div>
            </a>
            <div class="card px-3 py-2.5 sm:p-4">
                <div class="text-[11px] sm:text-xs text-ink-700/60 truncate">Courier balance</div>
                <div class="mt-0.5 text-xl sm:text-2xl font-semibold tabular-nums leading-tight whitespace-nowrap"
                     x-text="balance === null ? '—' : '৳' + Math.round(balance).toLocaleString('en-US')">{{ $c['balance'] === null ? '—' : money($c['balance']) }}</div>
                <div class="text-[10px] sm:text-[11px] text-ink-700/50 truncate">{{ $c['balance_available'] ? 'Steadfast' : 'not connected' }}</div>
            </div>
        @endif

        @if($ads)
            <div class="card px-3 py-2.5 sm:p-4">
                <div class="text-[11px] sm:text-xs text-ink-700/60 truncate">Ad spend today</div>
                <div class="mt-0.5 text-xl sm:text-2xl font-semibold tabular-nums leading-tight whitespace-nowrap">{{ $ads['synced'] ? money($ads['today']) : '—' }}</div>
                <div class="text-[10px] sm:text-[11px] text-ink-700/50 truncate">
                    @if($ads['synced'] && $adsAt) incl. VAT · Meta, {{ $adsAt->diffForHumans(short: true) }} @elseif($adsAt) Meta sync failed @else not synced yet @endif
                </div>
            </div>
        @endif
    </div>
@endif
