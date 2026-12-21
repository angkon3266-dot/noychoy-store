{{-- A small day-by-day chart. $values: one number (or null) per day in
     $dates; $kind 'bar' or 'line'; $show formats a value for the labels. --}}
@php
    $vals = array_map(fn ($v) => $v === null ? null : (float) $v, $values);
    $real = array_values(array_filter($vals, fn ($v) => $v !== null));
    $max = $real ? max($real) : 0;
    $min = $real ? min($real) : 0;
    $n = max(1, count($vals));
    $w = 300; $h = 70; $bw = $w / $n;
    $last = null;
    foreach (array_reverse($vals) as $v) { if ($v !== null) { $last = $v; break; } }
    $y = fn ($v) => round($h - ($max > 0 ? $v / $max : 0) * ($h - 6), 1);
    $avg = $real ? array_sum($real) / count($real) : null;
@endphp
<div class="min-w-0 rounded-lg border border-ink-100 p-2.5">
    <div class="flex items-baseline justify-between gap-2">
        <p class="text-[11px] text-ink-700/60 truncate">{{ $title }}</p>
        <p class="text-xs font-semibold text-ink-900 tabular-nums">{{ $last === null ? '—' : $show($last) }}</p>
    </div>
    @if(count($real) > 1)
        <svg viewBox="0 0 {{ $w }} {{ $h }}" class="mt-1 w-full h-auto" role="img" aria-label="{{ $title }}, day by day">
            @if($kind === 'bar')
                @foreach($vals as $i => $v)
                    @if($v !== null && $v > 0)
                        <rect x="{{ round($i * $bw + $bw * .15, 1) }}" y="{{ $y($v) }}" width="{{ round(max(1, $bw * .7), 1) }}" height="{{ round($h - $y($v), 1) }}" rx="1.5" fill="{{ $color ?? '#bcd4ff' }}"><title>{{ \Illuminate\Support\Carbon::parse($dates[$i])->format('D j M') }}: {{ $show($v) }}</title></rect>
                    @endif
                @endforeach
            @else
                @php
                    $pts = collect($vals)->map(fn ($v, $i) => $v === null ? null : round($i * $bw + $bw / 2, 1).','.$y($v))->filter()->implode(' ');
                @endphp
                @if($avg !== null)<line x1="0" x2="{{ $w }}" y1="{{ $y($avg) }}" y2="{{ $y($avg) }}" stroke="#cfd3da" stroke-dasharray="3 3" stroke-width="1"/>@endif
                <polyline fill="none" stroke="{{ $color ?? 'var(--app-accent, #0866ff)' }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="{{ $pts }}"/>
                @foreach($vals as $i => $v)
                    @if($v !== null)<circle cx="{{ round($i * $bw + $bw / 2, 1) }}" cy="{{ $y($v) }}" r="5" fill="transparent"><title>{{ \Illuminate\Support\Carbon::parse($dates[$i])->format('D j M') }}: {{ $show($v) }}</title></circle>@endif
                @endforeach
            @endif
        </svg>
        <p class="mt-0.5 flex justify-between text-[10px] text-ink-700/40 tabular-nums">
            <span>low {{ $show($min) }}</span>@if($avg !== null)<span>avg {{ $show($avg) }}</span>@endif<span>high {{ $show($max) }}</span>
        </p>
    @else
        <p class="mt-2 text-[11px] text-ink-700/50">Not enough days yet.</p>
    @endif
</div>
