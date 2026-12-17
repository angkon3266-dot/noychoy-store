{{-- A campaign's or ad set's daily budget, editable in place. Lifetime
     budgets are shown but left to Ads Manager. --}}
@if(($node['daily_budget'] ?? 0) > 0)
<div x-data="{ open: false, amount: {{ (int) $node['daily_budget'] }} }" class="inline-block">
    <button type="button" @click="open = !open" class="ads-pill" :aria-expanded="open" title="Change the daily budget">
        {{ money($node['daily_budget']) }}/day
        <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
    </button>
    <form x-show="open" x-cloak method="POST" action="{{ route('admin.ads.budget', request()->only('period', 'from', 'to')) }}"
          class="mt-1.5 flex flex-wrap items-center gap-1.5"
          @submit="if (! confirm('Change the daily budget of ' + @js('“'.$node['name'].'”') + ' from {{ money($node['daily_budget']) }} to ৳' + Number(amount).toLocaleString() + '?')) $event.preventDefault()">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="id" value="{{ $node['id'] }}">
        @foreach([0.8, 1.2, 1.5] as $f)
            <button type="button" @click="amount = {{ (int) (ceil($node['daily_budget'] * $f / 50) * 50) }}" class="ads-chip">{{ $f < 1 ? '−20%' : '+'.round(($f - 1) * 100).'%' }}</button>
        @endforeach
        <label class="sr-only" for="b{{ $node['id'] }}">New daily budget (৳)</label>
        <input id="b{{ $node['id'] }}" type="number" name="amount" x-model="amount" min="{{ \App\Services\Meta\MetaAdsManager::MIN_DAILY }}" max="{{ (int) ($node['daily_budget'] * \App\Services\Meta\MetaAdsManager::MAX_STEP) }}" step="10" class="input w-24 py-1 text-xs tabular-nums">
        <button class="btn-primary px-2.5 py-1 text-xs">Save</button>
    </form>
</div>
@elseif(($node['lifetime_budget'] ?? 0) > 0)
    <span class="ads-pill cursor-default" title="Lifetime budgets are changed in Ads Manager">{{ money($node['lifetime_budget']) }} total</span>
@endif
