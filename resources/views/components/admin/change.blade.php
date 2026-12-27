{{-- "▲ 12%" against the period before. Nothing at all when there is nothing
     to compare with: "0%" would claim the figure had held still. --}}
@props(['value' => null])
@if($value !== null)
    <span {{ $attributes->merge(['class' => 'chg '.($value > 0 ? 'is-up' : ($value < 0 ? 'is-down' : ''))]) }} title="Compared with the period before, up to the same point">
        @if($value != 0)<x-admin.icon :name="$value > 0 ? 'up' : 'down'" />@endif{{ number_format(abs($value)) }}%<span class="sr-only">{{ $value > 0 ? 'up' : ($value < 0 ? 'down' : 'no change') }} on the period before</span>
    </span>
@endif
