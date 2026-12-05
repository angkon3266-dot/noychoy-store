@extends('layouts.admin')
@section('title', 'Settings')
@section('heading', 'Settings')

{{-- One door to everything set up once and rarely touched (2026-12-05), so the
     sidebar can stay the day-to-day work. The cards come from
     App\Support\AdminNav::settingsCards(), filtered by what this person may open. --}}
@section('content')
<div class="max-w-5xl">
    <p class="mb-5 text-sm text-ink-700/60">Store details, connections and accounts. Press <kbd class="rounded border border-ink-200 bg-white px-1.5 text-[11px]">Ctrl K</kbd> to jump straight to any setting.</p>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($cards as $card)
            <a href="{{ $card['url'] }}"
               class="card group flex items-start gap-3 p-4 transition hover:-translate-y-0.5 hover:border-gold-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-400/50">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-ink-50 text-ink-700 transition group-hover:bg-gold-50 group-hover:text-gold-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $card['icon'] }}"/></svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-ink-900">{{ $card['title'] }}</span>
                    <span class="mt-0.5 block text-xs leading-relaxed text-ink-700/60">{{ $card['blurb'] }}</span>
                </span>
            </a>
        @endforeach
    </div>
</div>
@endsection
