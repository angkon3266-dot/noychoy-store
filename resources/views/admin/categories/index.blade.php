@extends('layouts.admin')
@section('title', 'Categories')
@section('heading', 'Categories')

@section('content')
{{-- Phones get the list first: editing is the everyday job, and the add form
     is a screen tall. Its own page is one tap away. --}}
<a href="{{ route('admin.categories.create') }}" class="btn-outline w-full mb-4 lg:hidden">+ Add category</a>
<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit order-2 lg:order-1">
        <h2 class="font-semibold mb-4">Add category</h2>
        @if($errors->any())<div class="rounded bg-red-50 text-red-700 text-sm px-3 py-2 mb-3">{{ $errors->first() }}</div>@endif
        <form action="{{ route('admin.categories.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div><label class="label">Name *</label><input name="name" class="input" required></div>
            <div>
                <label class="label">Parent</label>
                <select name="parent_id" class="input"><option value="">— Top level —</option>
                    @foreach($parents as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select>
            </div>
            <div><label class="label">Description</label><textarea name="description" rows="2" class="input"></textarea></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label">Position</label><input name="position" type="number" value="0" class="input"></div>
                <label class="flex items-center gap-2 text-sm self-end pb-2"><input type="checkbox" name="is_active" value="1" checked> Active</label>
            </div>
            <div><x-media-field name="image" folder="categories" label="Image" /></div>
            <button class="btn-primary w-full">Create</button>
        </form>
    </div>

    {{-- overflow-x-auto, never overflow-hidden: a table wider than its card must
         scroll, or the Edit button at its right edge cannot be reached. --}}
    <div class="lg:col-span-2 card overflow-x-auto order-1 lg:order-2 min-w-0">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr><th class="px-4 py-3">Name</th><th class="px-4 py-3 max-lg:hidden">Parent</th><th class="px-4 py-3 max-lg:hidden">Products</th><th class="px-2 sm:px-4 py-3">Order</th><th class="px-4 py-3 max-lg:hidden">Active</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($categories as $cat)
                    @php $productCount = $productCounts[$cat->id] ?? 0; @endphp
                    <tr class="{{ $cat->parent_id ? 'bg-ink-50/40' : '' }}">
                        <td class="px-4 py-3">
                            <span class="block {{ $cat->parent_id ? 'pl-6 text-ink-700/90' : 'font-medium' }}">
                                @if($cat->parent_id)<span class="text-ink-300 mr-1">└</span>@endif<a href="{{ route('category.show', $cat->slug) }}" target="_blank" rel="noopener" class="hover:text-gold-700 hover:underline" title="Open {{ $cat->name }} on the storefront">{{ $cat->name }}</a>
                            </span>
                            {{-- The columns a phone has no room for. --}}
                            <div class="lg:hidden text-xs text-ink-700/50 mt-0.5 {{ $cat->parent_id ? 'pl-6' : '' }}">
                                {{ $productCount }} {{ Str::plural('product', $productCount) }}@unless($cat->is_active) · <span class="text-red-600">Hidden</span>@endunless
                            </div>
                        </td>
                        <td class="px-4 py-3 text-ink-700/70 max-lg:hidden">{{ $cat->parent->name ?? '—' }}</td>
                        <td class="px-4 py-3 max-lg:hidden">{{ $productCount }}</td>
                        <td class="px-2 sm:px-4 py-3">
                            <div class="flex items-center gap-0.5">
                                <form action="{{ route('admin.categories.move', $cat) }}" method="POST">@csrf<input type="hidden" name="direction" value="up"><button class="px-2 py-2 text-ink-700/60 hover:text-gold-700 hover:bg-gold-50 rounded" title="Move up">▲</button></form>
                                <form action="{{ route('admin.categories.move', $cat) }}" method="POST">@csrf<input type="hidden" name="direction" value="down"><button class="px-2 py-2 text-ink-700/60 hover:text-gold-700 hover:bg-gold-50 rounded" title="Move down">▼</button></form>
                                <span class="max-lg:hidden text-xs text-ink-700/40 ml-1">#{{ $cat->position }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 max-lg:hidden">{!! $cat->is_active ? '<span class="badge bg-green-100 text-green-700">Yes</span>' : '<span class="badge bg-ink-100 text-ink-700">No</span>' !!}</td>
                        <td class="px-2 sm:px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.categories.edit', $cat) }}" class="inline-block px-2 py-2 font-medium text-gold-700 hover:underline">Edit</a>
                            <form action="{{ route('admin.categories.destroy', $cat) }}" method="POST" class="inline" onsubmit="return confirm('Delete category?')">@csrf @method('DELETE')<button class="px-2 py-2 text-red-600 hover:underline">Delete</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-ink-700/50">No categories yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
