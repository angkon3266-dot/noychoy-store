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
    <div class="card figs figs-pulse mb-3 sm:mb-6" data-pulse
         x-data="{ balance: @js($c['balance'] ?? null) }"
         @live-visitors.window="if ($event.detail && 'courier_balance' in $event.detail) balance = $event.detail.courier_balance">
        @foreach([
            ['Added to cart', $pulse['carts'], null, null],
            ['Checkout', $pulse['checkouts'], $kept($pulse['checkouts'], $pulse['carts']), 'of carts'],
            ['Orders', $pulse['orders'], $kept($pulse['orders'], $pulse['checkouts']), 'of checkouts'],
        ] as [$label, $n, $pct, $of])
            <div>
                <div class="fig-label truncate">{{ $label }}</div>
                <div class="fig-value">{{ number_format($n) }}</div>
                <div class="fig-sub truncate">
                    @if($pct !== null)<span class="font-medium text-ink-700/70">{{ $pct }}%</span> {{ $of }} @else {{ $per }} @endif
                </div>
            </div>
        @endforeach

        @if($c)
            <a href="{{ route('admin.orders.index', ['status' => 'shipped']) }}">
                <div class="fig-label truncate">With courier</div>
                <div class="fig-value whitespace-nowrap">{{ money($c['amount']) }}</div>
                <div class="fig-sub truncate">{{ $c['count'] }} {{ \Illuminate\Support\Str::plural('parcel', $c['count']) }}</div>
            </a>
            <div>
                <div class="fig-label truncate">Courier balance</div>
                <div class="fig-value whitespace-nowrap"
                     x-text="balance === null ? '—' : '৳' + Math.round(balance).toLocaleString('en-US')">{{ $c['balance'] === null ? '—' : money($c['balance']) }}</div>
                <div class="fig-sub truncate">{{ $c['balance_available'] ? 'Steadfast' : 'not connected' }}</div>
            </div>
        @endif

        @if($ads)
            <div>
                <div class="fig-label truncate">Ad spend today</div>
                <div class="fig-value whitespace-nowrap">{{ $ads['synced'] ? money($ads['today']) : '—' }}</div>
                <div class="fig-sub truncate">
                    @if($ads['synced'] && $adsAt) incl. VAT · Meta, {{ $adsAt->diffForHumans(short: true) }} @elseif($adsAt) Meta sync failed @else not synced yet @endif
                </div>
            </div>
        @endif
    </div>
@endif
