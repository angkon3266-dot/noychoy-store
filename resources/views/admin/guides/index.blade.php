@extends('layouts.admin')
@section('title', 'Guides')
@section('heading', 'Buying guides')

@section('content')
<div class="flex items-center justify-between gap-4 mb-4">
    <p class="text-sm text-ink-700/70 max-w-2xl">
        Pages that answer what shoppers ask before they buy. They bring people in from Google and
        AI assistants, and link on to your products. Each one is linked from its category's page.
    </p>
    <a href="{{ route('admin.guides.create') }}" class="btn-primary whitespace-nowrap">+ New guide</a>
</div>

<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
            <tr>
                <th class="px-4 py-3">Guide</th>
                <th class="px-4 py-3">Category</th>
                <th class="px-4 py-3">Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($guides as $g)
                <tr class="border-b border-ink-100 hover:bg-ink-50">
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.guides.edit', $g) }}" class="font-medium hover:text-gold-700">{{ $g->title }}</a>
                        <div><a href="{{ $g->url() }}" target="_blank" class="text-xs text-gold-700 hover:underline">/guides/{{ $g->slug }}</a></div>
                    </td>
                    <td class="px-4 py-3 text-ink-700/70">{{ $g->category?->name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="badge {{ $g->is_published ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-600' }}">{{ $g->is_published ? 'Live' : 'Draft' }}</span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <form action="{{ route('admin.guides.destroy', $g) }}" method="POST" class="inline"
                              onsubmit="return confirm('Delete this guide? This cannot be undone.')">
                            @csrf @method('DELETE')
                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-12 text-center text-ink-700/50">No guides yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
