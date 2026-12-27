{{-- An order's status as a pill with a dot, one colour per status wherever it
     is shown (2026-12-27; every status used to be the same gold). --}}
@props(['status'])
<span {{ $attributes->merge(['class' => 'st st-'.$status]) }}>{{ \App\Models\Order::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status)) }}</span>
