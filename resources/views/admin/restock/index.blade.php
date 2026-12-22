@extends('layouts.admin')
@section('title', 'Restock list')
@section('heading', 'Restock list')

@section('content')
<p class="text-sm text-ink-700/70 mb-4 max-w-3xl">
    Products put aside to reorder. Add them with <strong>+ Restock</strong> on the dashboard's low stock card, or tick them on the
    <a href="{{ route('admin.products.index', ['sort' => 'stock']) }}" class="text-gold-700 hover:underline">product list</a>.
    Once a product is on a purchase order it moves to "On order", and it leaves this list when that order is marked received.
</p>

{{-- The tick boxes belong to the "create" form by id: each row also holds its
     own Remove form, and forms cannot nest. --}}
<form id="restock-create" method="GET" action="{{ route('admin.purchase-orders.create') }}"></form>

<div class="card overflow-hidden mb-6" x-data="{ ids: @js($waiting->pluck('product_id')), sel: @js($waiting->pluck('product_id')) }">
    <div class="flex flex-wrap items-center gap-3 px-4 py-3 border-b border-ink-100">
        <h2 class="font-semibold">To order <span class="text-ink-700/50 font-normal">({{ $waiting->count() }})</span></h2>
        @if($waiting->isNotEmpty())
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" :checked="sel.length === ids.length" @change="sel = $event.target.checked ? [...ids] : []"> Select all
            </label>
            <button form="restock-create" class="btn-primary text-sm py-1.5 ml-auto disabled:opacity-50" :disabled="!sel.length"
                    x-text="sel.length ? 'Create purchase order (' + sel.length + ')' : 'Tick products to order'">Create purchase order</button>
        @endif
    </div>
    <ul class="divide-y divide-ink-100">
        @forelse($waiting as $row)
            @php $p = $row->product; @endphp
            <li class="flex items-center gap-3 px-4 py-2.5 text-sm">
                <input type="checkbox" form="restock-create" name="products[]" value="{{ $p->id }}" x-model.number="sel" aria-label="Order {{ $p->name }}">
                <x-admin.thumb :src="$thumbs[$p->id] ?? null" />
                <div class="min-w-0 flex-1">
                    <a href="{{ route('admin.products.edit', $p) }}" class="block truncate font-medium text-gold-700 hover:underline">{{ $p->name }}</a>
                    <span class="block truncate text-xs text-ink-700/50">{{ $p->sku ? $p->sku.' · ' : '' }}{{ (int) ($sold[$p->id] ?? 0) }} sold in 30 days · added {{ store_time($row->created_at)->format('j M') }}</span>
                </div>
                @if($p->manage_stock)
                    <span class="badge shrink-0 {{ $p->stock_quantity <= 0 ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $p->stock_quantity }} left</span>
                @endif
                <form method="POST" action="{{ route('admin.restock.destroy', $row) }}">
                    @csrf @method('DELETE')
                    <button class="text-xs text-red-600 hover:underline" aria-label="Remove {{ $p->name }}">Remove</button>
                </form>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-sm text-ink-700/60">Nothing waiting to be ordered.</li>
        @endforelse
    </ul>
</div>

@if($ordered->isNotEmpty())
    <div class="card overflow-hidden">
        <h2 class="font-semibold px-4 py-3 border-b border-ink-100">On order <span class="text-ink-700/50 font-normal">({{ $ordered->count() }})</span></h2>
        <ul class="divide-y divide-ink-100">
            @foreach($ordered as $row)
                @php $p = $row->product; @endphp
                <li class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <x-admin.thumb :src="$thumbs[$p->id] ?? null" />
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.products.edit', $p) }}" class="block truncate font-medium text-gold-700 hover:underline">{{ $p->name }}</a>
                        <span class="block truncate text-xs text-ink-700/50">On <a href="{{ route('admin.purchase-orders.show', $row->purchaseOrder) }}" class="text-gold-700 hover:underline">{{ $row->purchaseOrder->po_number }}</a> · {{ $row->purchaseOrder->statusLabel() }}</span>
                    </div>
                    @if($p->manage_stock)<span class="badge shrink-0 bg-ink-100 text-ink-700">{{ $p->stock_quantity }} left</span>@endif
                    <form method="POST" action="{{ route('admin.restock.destroy', $row) }}">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-600 hover:underline" aria-label="Remove {{ $p->name }}">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </div>
@endif
@endsection
