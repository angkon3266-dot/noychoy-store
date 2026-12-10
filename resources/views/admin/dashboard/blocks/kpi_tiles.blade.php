{{-- KPI cards. Two across on a phone, three on a tablet, four from lg; the
     Profit card is two wide, so eleven cards fill whole rows at every width.
     Values are never truncated (a clipped ৳ figure is a wrong figure); a very
     long one wraps inside its card instead of spilling out.

     Every card opens what it counts (owner, 2026-12-01: "the cards in the
     dashboard should be clickable"): the orders behind Orders and Sales for
     the same window, the queue behind To process, the panel lower down for
     figures that live on this page. --}}
@php
    $window = $range->queryParams();
    $soldStatuses = implode(',', array_diff(array_keys(\App\Models\Order::STATUSES), \App\Models\Order::NOT_SALES));
    $ordersUrl = route('admin.orders.index', ['status' => $soldStatuses] + $window);
    $p = $stats['profit']['current'] ?? null;
    $profitValue = $p ? money($p['profit']) : '—';
    // Cancelled, returned and partly delivered orders are never in it; the
    // second figure is the part already delivered, as the Sales card shows.
    $profitSub = $p
        ? ($stats['profit_delivered'] !== null ? money($stats['profit_delivered']).' delivered · ' : '').($p['margin'] !== null ? $p['margin'].'% margin' : '')
        : 'could not be worked out';
    $cards = [
        ['Visitors', number_format($stats['visitors_period']), 'text-ink-800', number_format($stats['visitors_today']).' today', '#block-traffic_over_time', ''],
        ['Orders', $stats['orders_period'], 'text-gold-700', $per, $ordersUrl, ''],
        ['To process', $stats['pending'] + $stats['processing'], 'text-amber-600', $stats['shipped'].' shipped · now', route('admin.orders.index', ['status' => 'pending,processing']), ''],
        ['Sales', money($stats['sales_period']), 'text-ink-800', money($stats['revenue_period']).' delivered', $ordersUrl, ''],
        ['Profit', $profitValue, ($p['profit'] ?? 0) < 0 ? 'text-red-600' : 'text-green-700', $profitSub, '#block-profit', 'col-span-2'],
        ['Avg. order value', money($stats['aov']), 'text-ink-800', $per, $ordersUrl, ''],
        ['COD success', $stats['cod_success'] === null ? '—' : $stats['cod_success'].'%', 'text-green-700', 'delivered / booked & settled · all time', route('admin.orders.index', ['status' => 'delivered']), ''],
        ['Customers', $stats['customers'], 'text-ink-800', $stats['repeat_rate'].'% repeat', route('admin.customers.index'), ''],
        ['New customers', $stats['new_customers_period'], 'text-ink-800', $per, route('admin.customers.index', ['sort' => 'recent']), ''],
        ['Low stock', $stats['low_stock'], 'text-red-600', '≤ '.($stats['low_stock_at'] ?? 3).' left · now', '#block-low_stock', ''],
        ['Stock on hand', number_format($stats['stock_units']).' pcs', 'text-ink-800', money($stats['stock_cost_value']).' at cost', route('admin.products.index', ['sort' => 'stock']), ''],
    ];
@endphp
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2 sm:gap-3 xl:gap-4">
    @foreach($cards as [$label, $value, $color, $sub, $href, $span])
        <a href="{{ $href }}" class="card group block min-w-0 p-3 sm:p-4 xl:p-5 transition hover:ring-2 hover:ring-gold-200 focus-visible:ring-2 focus-visible:ring-gold-400 {{ $span }}">
            <div class="flex items-center justify-between gap-1 text-[11px] sm:text-sm text-ink-700/60">
                <span class="truncate" title="{{ $label }}">{{ $label }}</span>
                <span aria-hidden="true" class="shrink-0 text-ink-700/30 transition group-hover:translate-x-0.5 group-hover:text-gold-700">›</span>
            </div>
            <div data-countup class="mt-0.5 sm:mt-1 text-lg sm:text-xl xl:text-2xl leading-tight font-semibold tabular-nums [overflow-wrap:anywhere] {{ $color }}">{{ $value }}</div>
            <div class="mt-0.5 text-[11px] sm:text-xs leading-snug text-ink-700/40">{{ $sub }}</div>
        </a>
    @endforeach
</div>
