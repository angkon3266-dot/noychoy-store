{{-- Low stock, the fast sellers first (owner, 2026-12-01): each row says how
     many sold in the last 7 days, so a piece that is selling and nearly gone
     is the first one to reorder. --}}
<div class="card p-3 sm:p-5">
    <div class="flex items-baseline justify-between gap-2 mb-1 sm:mb-3">
        <h2 class="font-semibold text-sm sm:text-base">Low stock alerts</h2>
        <span class="text-[11px] sm:text-xs text-ink-700/50">sold in 7 days · left</span>
    </div>
    @forelse($lowStockProducts as $p)
        <div class="flex items-center justify-between gap-2 py-1.5 sm:py-2 border-b border-ink-50 last:border-0 text-[13px] sm:text-sm">
            <a href="{{ route('admin.products.edit', $p) }}" class="min-w-0 flex items-center gap-2 pr-1 text-gold-700 hover:underline">
                <x-admin.thumb :src="$thumbs[$p->id] ?? null" />
                <span class="truncate">{{ $p->name }}</span>
            </a>
            <span class="shrink-0 flex items-center gap-2 tabular-nums">
                @if(($p->sold7 ?? 0) > 0)
                    <span class="text-[11px] sm:text-xs font-medium text-green-700" title="Sold in the last 7 days">{{ $p->sold7 }} sold</span>
                @else
                    <span class="text-[11px] sm:text-xs text-ink-700/40" title="Sold in the last 7 days">0 sold</span>
                @endif
                <span class="badge {{ $p->stock_quantity == 0 ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $p->stock_quantity }} left</span>
            </span>
        </div>
    @empty
        <p class="text-sm text-ink-700/50">Everything's well stocked. 🎉</p>
    @endforelse
</div>
