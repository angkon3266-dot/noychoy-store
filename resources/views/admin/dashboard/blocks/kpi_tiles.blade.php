{{-- The key figures on one sheet (2026-12-27; they were eleven boxes of one
     size, so nothing led). The four that say how the shop is doing come first,
     each with its change on the period before; the rest sit under them, small.
     Values are never truncated: a clipped ৳ figure is a wrong figure.

     Every figure opens what it counts (owner, 2026-12-01: "the cards in the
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
    // [label, value, note, link, change against the period before, colour]
    $change = $stats['change'] ?? [];
    $lead = [
        ['Sales', money($stats['sales_period']), money($stats['revenue_period']).' delivered', $ordersUrl, $change['sales'] ?? null, ''],
        ['Orders', number_format($stats['orders_period']), money($stats['aov']).' average order', $ordersUrl, $change['orders'] ?? null, ''],
        ['Profit', $profitValue, $profitSub, '#block-profit', $change['profit'] ?? null, ($p['profit'] ?? 0) < 0 ? 'text-red-600' : ''],
        ['Visitors', number_format($stats['visitors_period']), number_format($stats['visitors_today']).' today', '#block-traffic_over_time', $change['visitors'] ?? null, ''],
    ];
    $more = [
        ['To process', $stats['pending'] + $stats['processing'], $stats['shipped'].' with the courier', route('admin.orders.index', ['status' => 'pending,processing']), ''],
        ['COD success', $stats['cod_success'] === null ? '—' : $stats['cod_success'].'%', 'of settled parcels, all time', route('admin.orders.index', ['status' => 'delivered']), ''],
        ['Customers', number_format($stats['customers']), $stats['repeat_rate'].'% came back', route('admin.customers.index'), ''],
        ['New customers', number_format($stats['new_customers_period']), $per, route('admin.customers.index', ['sort' => 'recent']), ''],
        ['Low stock', $stats['low_stock'], '≤ '.($stats['low_stock_at'] ?? 3).' left', '#block-low_stock', $stats['low_stock'] > 0 ? 'text-red-600' : ''],
        ['Stock on hand', number_format($stats['stock_units']).' pcs', 'in the shop now', route('admin.products.index', ['sort' => 'stock']), ''],
        ['Stock value', money($stats['stock_cost_value']), 'at cost', route('admin.products.index', ['sort' => 'stock']), ''],
    ];
@endphp
<div class="card overflow-hidden">
    <div class="figs figs-lead">
        @foreach($lead as [$label, $value, $sub, $href, $delta, $color])
            <a href="{{ $href }}">
                <div class="fig-label"><span>{{ $label }}</span><x-admin.change :value="$delta" /></div>
                <div data-countup class="fig-value {{ $color }}">{{ $value }}</div>
                <div class="fig-sub">{{ $sub }}</div>
            </a>
        @endforeach
    </div>
    <div class="figs figs-more border-t border-ink-100">
        @foreach($more as [$label, $value, $sub, $href, $color])
            <a href="{{ $href }}">
                <div class="fig-label"><span>{{ $label }}</span></div>
                <div class="fig-value {{ $color }}">{{ $value }}</div>
                <div class="fig-sub">{{ $sub }}</div>
            </a>
        @endforeach
    </div>
</div>
