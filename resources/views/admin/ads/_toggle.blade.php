{{-- On/off switch for a campaign, ad set or ad. Shows the object's own
     status (an ad can be "on" and still not deliver because its campaign is
     paused — the chip beside it says so). Asks before it sends. --}}
@php $on = ($node['status'] ?? null) === 'ACTIVE'; @endphp
@if(in_array($node['status'] ?? null, ['ACTIVE', 'PAUSED'], true))
<form method="POST" action="{{ route('admin.ads.status', request()->only('period', 'from', 'to')) }}" class="shrink-0"
      x-data @submit="if (! confirm(@js(($on ? 'Pause' : 'Switch on').' “'.$node['name'].'” on Meta?'))) $event.preventDefault()">
    @csrf
    <input type="hidden" name="type" value="{{ $type }}">
    <input type="hidden" name="id" value="{{ $node['id'] }}">
    <input type="hidden" name="status" value="{{ $on ? 'PAUSED' : 'ACTIVE' }}">
    <button type="submit" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}"
            aria-label="{{ $on ? 'Pause' : 'Switch on' }} {{ $node['name'] }}" title="{{ $on ? 'On — tap to pause' : 'Off — tap to switch on' }}"
            class="ads-switch {{ $on ? 'is-on' : '' }}"><span></span></button>
</form>
@endif
