{{-- Low stock, the fast sellers first (owner, 2026-12-01): each row says how
     many sold in the last 7 days, so a piece that is selling and nearly gone
     is the first one to reorder. "+ Restock" puts it on the restock list
     (owner, 2026-12-23), to be picked onto a purchase order later. --}}
<div class="card p-3 sm:p-5" x-data="{
        all: false,
        async add(btn, id) {
            btn.disabled = true;
            try {
                const r = await fetch(@js(route('admin.restock.store')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ product_id: id }),
                });
                if (!r.ok) throw new Error();
                btn.hidden = true;
                btn.nextElementSibling.hidden = false;
            } catch (e) { btn.disabled = false; btn.textContent = 'Try again'; }
        },
     }">
    <div class="flex items-baseline justify-between gap-2 mb-1 sm:mb-3">
        <h2 class="font-semibold text-sm sm:text-base">Low stock alerts</h2>
        <span class="text-[11px] sm:text-xs text-ink-700/50">sold in 7 days · left @if($restock !== null)· <a href="{{ route('admin.restock.index') }}" class="text-gold-700 hover:underline">Restock list ›</a>@endif</span>
    </div>
    @forelse($lowStockProducts as $p)
        <div @if($loop->index >= 8) x-show="all" x-cloak @endif class="flex items-center justify-between gap-2 py-1.5 sm:py-2 border-b border-ink-50 last:border-0 text-[13px] sm:text-sm">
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
                @if($restock !== null)
                    @php $onList = $restock->get($p->id); @endphp
                    @unless($onList)
                        <button type="button" @click="add($el, {{ $p->id }})" class="btn-outline py-1 px-2 text-xs whitespace-nowrap" title="Add to restock list" aria-label="Add {{ $p->name }} to the restock list">+<span class="hidden sm:inline"> Restock</span></button>
                    @endunless
                    <a href="{{ $onList?->purchaseOrder ? route('admin.purchase-orders.show', $onList->purchaseOrder) : route('admin.restock.index') }}" @if(! $onList) hidden @endif
                       class="text-xs text-green-700 hover:underline whitespace-nowrap" @if($onList?->purchaseOrder) title="On {{ $onList->purchaseOrder->po_number }}" @endif aria-label="{{ $onList?->purchaseOrder ? 'Ordered' : 'On the restock list' }}">✓<span class="hidden sm:inline"> {{ $onList?->purchaseOrder ? 'Ordered' : 'On list' }}</span></a>
                @endif
            </span>
        </div>
    @empty
        <p class="text-sm text-ink-700/50">Everything's well stocked. 🎉</p>
    @endforelse
    @if($lowStockProducts->count() > 8)
        <button type="button" @click="all = !all" class="mt-2 text-xs text-gold-700 hover:underline"
                x-text="all ? 'Show fewer' : 'Show all {{ $lowStockProducts->count() }}'">Show all {{ $lowStockProducts->count() }}</button>
    @endif
</div>
