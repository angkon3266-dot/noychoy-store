{{-- One line of Online store → Text size: a label, then a phone slider and a
     computer slider. $r = ['name' => 'pages.product', 'phone' => 100,
     'desktop' => 100, 'px' => [26.4, 37.6] | null]. --}}
@php
    $field = fn (string $side) => collect(explode('.', $r['name']))->map(fn ($part, $i) => $i ? "[$part]" : $part)->implode('')."[$side]";
    $min = \App\Support\Storefront\TextSizes::MIN;
    $max = \App\Support\Storefront\TextSizes::MAX;
@endphp
<div class="grid gap-x-6 gap-y-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)] lg:items-center"
     x-data="{ phone: {{ $r['phone'] }}, desktop: {{ $r['desktop'] }}, px: @js($r['px']),
               real(base, pct) { return base ? (Math.round(base * pct) / 100).toFixed(1).replace(/\.0$/, '') + 'px' : '' } }">
    <div class="min-w-0">
        <p class="text-sm font-medium text-ink-900">{{ $label }}</p>
        <p class="text-xs text-ink-700/60 mt-0.5">{{ $help }}</p>
    </div>
    <div class="grid grid-cols-2 gap-4">
        @foreach(['phone' => 'Phone', 'desktop' => 'Computer'] as $side => $sideLabel)
            <label class="block min-w-0">
                <span class="flex items-baseline justify-between gap-2 text-xs text-ink-700/70">
                    <span>{{ $sideLabel }}</span>
                    <span class="tabular-nums text-ink-700/50" x-show="px" x-text="real(px ? px[{{ $side === 'phone' ? 0 : 1 }}] : 0, {{ $side }})"></span>
                </span>
                <span class="mt-1 flex items-center gap-2">
                    <input type="range" min="{{ $min }}" max="{{ $max }}" step="1" x-model.number="{{ $side }}" class="min-w-0 flex-1 accent-ink-900" aria-label="{{ $label }}, {{ $sideLabel }}">
                    <span class="relative shrink-0">
                        <input type="number" name="{{ $field($side) }}" min="{{ $min }}" max="{{ $max }}" step="1" x-model.number="{{ $side }}" class="input !w-[5.75rem] !pr-7 text-right tabular-nums" aria-label="{{ $label }}, {{ $sideLabel }}, percent">
                        <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-xs text-ink-700/50">%</span>
                    </span>
                </span>
            </label>
        @endforeach
    </div>
</div>
