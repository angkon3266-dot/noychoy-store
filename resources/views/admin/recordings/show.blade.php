@extends('layouts.admin')
@section('title', 'Session recording')
@section('heading', 'Session recording')

@section('content')
@php [$label, $badge] = $recording->outcome(); $tz = config('store.timezone', 'Asia/Dhaka'); @endphp

{{-- Next / previous walk the list she came from, filters and all. Swipe
     left or right anywhere outside the player, or use the arrow keys. --}}
<div class="flex items-center gap-2 mb-3">
    <a href="{{ $listUrl }}" class="btn-outline py-2 text-sm">← All recordings</a>
    <div class="ml-auto flex gap-2">
        @if($previousUrl)
            <a href="{{ $previousUrl }}" data-rec-prev class="btn-outline py-2 text-sm" title="Newer recording (← key or swipe right)">‹ Previous</a>
        @else
            <span class="btn-outline py-2 text-sm opacity-40 pointer-events-none">‹ Previous</span>
        @endif
        @if($nextUrl)
            <a href="{{ $nextUrl }}" data-rec-next class="btn-primary py-2 text-sm" title="Older recording (→ key or swipe left)">Next ›</a>
        @else
            <span class="btn-outline py-2 text-sm opacity-40 pointer-events-none">Next ›</span>
        @endif
    </div>
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    <span class="inline-flex rounded-full px-2.5 py-1 text-xs ring-1 {{ $badge }}">{{ $label }}</span>
    <span class="text-sm text-ink-700/70">
        {{ $recording->started_at?->timezone($tz)->format('j M Y, g:i a') }} ·
        {{ $recording->durationLabel() }} ·
        {{ ucfirst($recording->device ?? 'unknown device') }}, {{ $recording->browser ?? 'unknown browser' }}{{ $recording->os ? ' on '.$recording->os : '' }}
        @if($recording->viewport_w) · {{ $recording->viewport_w }}×{{ $recording->viewport_h }} @endif
        @if($recording->source) · from {{ \Illuminate\Support\Str::headline($recording->source) }} @endif
    </span>
    <div class="ml-auto flex gap-2">
        <form method="POST" action="{{ route('admin.recordings.star', $recording) }}">
            @csrf
            <button class="btn-outline py-2 text-sm">{{ $recording->starred ? '★ Starred — kept' : '☆ Star to keep it' }}</button>
        </form>
        <form method="POST" action="{{ route('admin.recordings.unwatch', $recording) }}">
            @csrf
            <button class="btn-outline py-2 text-sm" title="Opening a recording marks it as watched">Mark as not watched</button>
        </form>
        <form method="POST" action="{{ route('admin.recordings.destroy', $recording) }}" onsubmit="return confirm('Delete this recording? This cannot be undone.')">
            @csrf @method('DELETE')
            <button class="btn-outline py-2 text-sm text-rose-700">Delete</button>
        </form>
    </div>
</div>

<div class="grid lg:grid-cols-[1fr_18rem] gap-5 items-start">
    <div class="card p-3 overflow-hidden">
        <p id="replay-status" class="text-sm text-ink-700/60 p-3">Loading the recording…</p>
        <div id="replay" class="w-full" data-events="{{ route('admin.recordings.events', $recording) }}" data-first-ms="{{ $recording->first_event_ms }}"></div>
        <p class="text-[11px] text-ink-700/50 px-2 pt-2">
            Name, phone and address on the checkout are shown as typed; anything else typed shows as ****. Long idle gaps are skipped automatically; the red trail is the finger or mouse.
            @if($deletesAt)
                <span class="text-rose-700">Watched — it will be deleted {{ $deletesAt->isFuture() ? 'on '.$deletesAt->copy()->timezone($tz)->format('j M \a\t g:i a') : 'within the hour' }} unless you star it.</span>
            @endif
        </p>
    </div>

    <aside class="space-y-4">
        <div class="card p-4">
            <h2 class="font-semibold text-sm mb-2">Pages, in order</h2>
            <ol class="space-y-1 text-sm">
                @foreach($recording->paths ?? [] as $step)
                    <li class="flex gap-2">
                        <a href="#" data-jump="{{ (int) $step['t'] }}" class="tabular-nums text-xs text-gold-700 hover:underline w-12 shrink-0 pt-0.5">{{ sprintf('%d:%02d', intdiv((int) $step['t'], 60), (int) $step['t'] % 60) }}</a>
                        <span class="break-all">{{ $step['p'] }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="text-xs text-ink-700/50 mt-3">{{ number_format($recording->clicks) }} taps/clicks
                @if($recording->rage_clicks) · <span class="text-rose-700">{{ $recording->rage_clicks }} rage-tap burst{{ $recording->rage_clicks > 1 ? 's' : '' }}</span>@endif
            </p>
        </div>

        @if($order)
            <div class="card p-4 text-sm">
                <h2 class="font-semibold mb-1">Order</h2>
                <a href="{{ route('admin.orders.show', $order) }}" class="text-gold-700 hover:underline">#{{ $order->order_number }}</a>
                · {{ money($order->total) }} · {{ ucfirst(str_replace('_', ' ', $order->status)) }}
            </div>
        @endif

        @if($lead)
            <div class="card p-4 text-sm">
                <h2 class="font-semibold mb-1">Checkout lead from this browser</h2>
                <a href="{{ route('admin.abandoned.show', $lead) }}" class="text-gold-700 hover:underline">{{ $lead->name ?: 'No name' }} · {{ $lead->phone }}</a>
                <p class="text-xs text-ink-700/60 mt-1">{{ $lead->itemSummary() }} · {{ money($lead->subtotal) }}
                    · {{ $lead->recovered ? 'ordered' : 'not ordered' }}</p>
            </div>
        @endif

        @if($others->isNotEmpty())
            <div class="card p-4 text-sm">
                <h2 class="font-semibold mb-2">Other visits by this shopper</h2>
                <ul class="space-y-1">
                    @foreach($others as $other)
                        @php [$otherLabel] = $other->outcome(); @endphp
                        <li><a href="{{ route('admin.recordings.show', $other) }}" class="text-gold-700 hover:underline">{{ $other->started_at?->timezone($tz)->format('j M, g:i a') }}</a>
                            <span class="text-ink-700/60">· {{ $otherLabel }} · {{ $other->durationLabel() }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </aside>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/admin-replay.js'])
    <script>
        // Swipe left = next, swipe right = previous (owner, 2026-12-01), and
        // the arrow keys on a computer. Not on the player itself: dragging its
        // timeline must not leave the page.
        (() => {
            const go = (sel) => { const a = document.querySelector(sel); if (a) location.href = a.href; };
            let x = null, y = null;
            document.addEventListener('touchstart', (e) => {
                if (e.target.closest('#replay, input, select, textarea')) { x = null; return; }
                x = e.changedTouches[0].clientX; y = e.changedTouches[0].clientY;
            }, { passive: true });
            document.addEventListener('touchend', (e) => {
                if (x === null) return;
                const dx = e.changedTouches[0].clientX - x, dy = e.changedTouches[0].clientY - y;
                x = null;
                if (Math.abs(dx) > 70 && Math.abs(dx) > Math.abs(dy) * 1.5) go(dx < 0 ? '[data-rec-next]' : '[data-rec-prev]');
            }, { passive: true });
            document.addEventListener('keydown', (e) => {
                if (e.target.closest('input, select, textarea') || e.metaKey || e.ctrlKey || e.altKey) return;
                if (e.key === 'ArrowRight') go('[data-rec-next]');
                if (e.key === 'ArrowLeft') go('[data-rec-prev]');
            });
        })();
    </script>
@endpush
