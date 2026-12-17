{{-- The button on a suggestion or an AI move: pause / switch on, or a new
     daily budget (editable before it is sent). Always asks first. --}}
@php $q = request()->only('period', 'from', 'to'); @endphp
@if(($a['kind'] ?? null) === 'status')
    <form method="POST" action="{{ route('admin.ads.status', $q) }}" x-data
          @submit="if (! confirm(@js(($a['status'] === 'PAUSED' ? 'Pause' : 'Switch on').' “'.$a['name'].'” on Meta?'))) $event.preventDefault()">
        @csrf
        <input type="hidden" name="type" value="{{ $a['type'] }}">
        <input type="hidden" name="id" value="{{ $a['id'] }}">
        <input type="hidden" name="status" value="{{ $a['status'] }}">
        <input type="hidden" name="source" value="{{ $source }}">
        <button class="{{ $a['status'] === 'PAUSED' ? 'btn-outline' : 'btn-primary' }} px-3 py-1.5 text-xs whitespace-nowrap">{{ $a['label'] }}</button>
    </form>
@elseif(($a['kind'] ?? null) === 'budget')
    <form method="POST" action="{{ route('admin.ads.budget', $q) }}" class="flex items-center gap-1.5" x-data="{ amount: {{ (int) $a['amount'] }} }"
          @submit="if (! confirm('Change the daily budget of ' + @js('“'.$a['name'].'”') + ' from {{ money($a['from']) }} to ৳' + Number(amount).toLocaleString() + '?')) $event.preventDefault()">
        @csrf
        <input type="hidden" name="type" value="{{ $a['type'] }}">
        <input type="hidden" name="id" value="{{ $a['id'] }}">
        <input type="hidden" name="source" value="{{ $source }}">
        <label class="sr-only" for="sa{{ $a['id'] }}{{ $source }}">New daily budget (৳)</label>
        <input id="sa{{ $a['id'] }}{{ $source }}" type="number" name="amount" x-model="amount" step="10" class="input w-24 py-1 text-xs tabular-nums">
        <button class="btn-primary px-3 py-1.5 text-xs whitespace-nowrap">Set /day</button>
    </form>
@endif
