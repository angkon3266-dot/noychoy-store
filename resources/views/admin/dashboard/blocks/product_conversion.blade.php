@if(is_array($deep['productConversion'] ?? null))
    @php $pc = $deep['productConversion']; $sh = $pc['shop']; @endphp
    {{-- Views → cart → order for every piece with real traffic (owner,
         2026-12-17). "Viewed but never bought" only lists the zero-sale ones;
         this shows the ones that sell, but far worse than they should. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Product page conversion</h2>
            <p class="text-[11px] text-ink-700/50">{{ $per }} · shop average: {{ $sh['view_to_cart'] ?? '—' }}% add to cart · {{ $sh['view_to_order'] ?? '—' }}% order</p>
        </div>

        @if($pc['rows'])
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-xs sm:text-sm">
                    <thead class="text-left text-[10px] sm:text-xs uppercase tracking-wide text-ink-700/50">
                        <tr>
                            <th class="py-1 pr-2">Piece</th>
                            <th class="py-1 pl-2 text-right">Viewers</th>
                            <th class="py-1 pl-2 text-right">To cart</th>
                            <th class="hidden sm:table-cell py-1 pl-2 text-right">Cart → order</th>
                            <th class="py-1 pl-2 text-right">Orders</th>
                            <th class="py-1 pl-2 text-right">Convert</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pc['rows'] as $r)
                            <tr class="border-t border-ink-100 {{ $r['leak'] ? 'bg-amber-50/70' : '' }}">
                                <td class="py-1.5 pr-2 max-w-0 w-full sm:max-w-[280px]">
                                    <a href="{{ route('admin.products.edit', $r['id']) }}" class="block truncate hover:underline" title="{{ $r['name'] }}">{{ $r['name'] }}</a>
                                    @if($r['leak'])<span class="text-[10px] font-semibold text-amber-700">Lots of looks, few orders</span>@endif
                                </td>
                                <td class="py-1.5 pl-2 text-right tabular-nums">{{ number_format($r['viewers']) }}</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums">{{ $r['view_to_cart'] === null ? '—' : $r['view_to_cart'].'%' }}</td>
                                <td class="hidden sm:table-cell py-1.5 pl-2 text-right tabular-nums">{{ $r['cart_to_order'] === null ? '—' : $r['cart_to_order'].'%' }}</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums">{{ $r['orders'] }}</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums font-medium {{ $r['leak'] ? 'text-amber-700' : '' }}">{{ $r['view_to_order'] === null ? '—' : $r['view_to_order'].'%' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-[11px] text-ink-700/50">
                The {{ count($pc['rows']) }} most-viewed of {{ $pc['products_viewed'] }} pieces people opened. Shaded: 30+ viewers but under half
                the shop's order rate — check its photos, price and description first.
            </p>
        @else
            <p class="mt-3 text-sm text-ink-700/50">No piece had 10 or more viewers {{ $per }}.</p>
        @endif
    </div>
@endif
