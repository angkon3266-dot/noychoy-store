{{-- Up and down for one row of a list inside the menu editor. $list, $index: Alpine expressions. --}}
<span class="{{ $class ?? '' }} inline-flex shrink-0 rounded-md border border-ink-100 bg-white text-ink-700 divide-x divide-ink-100">
    <button type="button" @click="shift({{ $list }}, {{ $index }}, -1)" :disabled="{{ $index }} === 0" class="grid h-9 w-9 place-items-center hover:bg-ink-50 disabled:opacity-25" aria-label="Move up">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
    </button>
    <button type="button" @click="shift({{ $list }}, {{ $index }}, 1)" :disabled="{{ $index }} === {{ $list }}.length - 1" class="grid h-9 w-9 place-items-center hover:bg-ink-50 disabled:opacity-25" aria-label="Move down">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
    </button>
</span>
