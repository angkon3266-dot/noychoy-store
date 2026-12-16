@if(is_array($deep['checkoutDropoff'] ?? null))
    @php $cd = $deep['checkoutDropoff']; @endphp
    {{-- From cart to delivered, step by step (owner, 2026-12-17). The first
         two steps count browsers, the rest people (distinct phone numbers), so
         the bars are a shape, not exact hand-offs. A typed phone is a lead (Abandoned
         carts) or an order that came without one. --}}
    <div class="card p-3 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-semibold text-sm sm:text-base">Where checkout loses people</h2>
            <p class="text-[11px] text-ink-700/50">{{ $per }}</p>
        </div>

        <ol class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
            @foreach($cd['steps'] as $s)
                <li class="rounded-lg bg-ink-50 p-2.5">
                    <div class="text-[11px] text-ink-700/60 leading-tight min-h-[2em]">{{ $s['label'] }}</div>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span class="text-lg font-semibold tabular-nums">{{ number_format($s['n']) }}</span>
                        @if($s['kept'] !== null)
                            <span class="text-[11px] tabular-nums {{ $s['kept'] < 50 ? 'text-red-600 font-semibold' : 'text-ink-700/50' }}">{{ $s['kept'] }}% kept</span>
                        @endif
                    </div>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-ink-100">
                        <div class="h-full rounded-full bg-[color:var(--app-accent,#0866ff)]" style="width: {{ min(100, $s['pct'] ?? 0) }}%"></div>
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-ink-700/55">
            <span>
                @if($cd['biggest_drop'])Biggest drop: <strong class="text-ink-800">{{ $cd['biggest_drop'] }}</strong>.@endif
                "Kept" is the share of the step before that made it to this one.
            </span>
            @if(($cd['recordings_left'] ?? 0) > 0 && Route::has('admin.recordings.index') && auth()->user()?->isAdmin())
                <a href="{{ route('admin.recordings.index', ['outcome' => 'checkout']) }}" class="font-semibold text-[color:var(--app-accent,#0866ff)] hover:underline">Watch {{ $cd['recordings_left'] }} who left at checkout →</a>
            @endif
        </div>
    </div>
@endif
