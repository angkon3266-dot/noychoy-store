{{-- One group: every figure, always. $plain cells are totals, left untinted. --}}
@if($c && $c['spend'] > 0)
    @php $sold = $c['purchases'] > 0; $mr = $move($c, 'roas', true); $mc = $move($c, 'cost_per_purchase', false); @endphp
    <button type="button" class="ag-cell {{ $plain ? 'is-plain' : '' }}" @unless($plain) style="{{ $vars($c) }}" @endunless
            :class="{ 'is-picked': pick === '{{ $c['key'] }}' }" :aria-pressed="pick === '{{ $c['key'] }}'" @click="open('{{ $c['key'] }}')" aria-label="{{ $c['label'] }}: {{ $x2($c['roas']) }} return, {{ $tk($c['cost_per_purchase']) }} per purchase, {{ $tk($c['spend']) }} spent, {{ $tk($c['value']) }} sales, {{ $c['purchases'] }} purchases. Show in full">
        <span class="ag-figs">
            <span class="ag-f f-roas"><small>Return</small>
                <span><b>{{ $sold ? $x2($c['roas']) : '0×' }}</b>@if($mr)<em class="{{ $mr['good'] ? 'text-green-700' : 'text-red-700' }}">{{ $mr['t'] }}</em>@endif</span>
                @if($sold)<i>{{ $x2($c['net_roas']) }}</i>@endif</span>
            <span class="ag-f f-cpp"><small>Per purchase</small>
                <span><b>{{ $sold ? $tk($c['cost_per_purchase']) : 'none yet' }}</b>@if($mc)<em class="{{ $mc['good'] ? 'text-green-700' : 'text-red-700' }}">{{ $mc['t'] }}</em>@endif</span>
                @if($sold)<i>{{ $tk($c['net_cpp']) }}</i>@endif</span>
            <span class="ag-f f-spend"><small>Spent</small><b>{{ $tk($c['spend']) }}</b><u>{{ $pc($c['spend_share']) }}</u></span>
            <span class="ag-f f-value"><small>Sales</small><b>{{ $tk($c['value']) }}</b><u>{{ $pc($c['value_share'] ?? 0) }}</u></span>
            <span class="ag-f f-purchases"><small>Purchases</small><b>{{ $c['purchases'] }}</b><u>{{ $pc($c['purchase_share'] ?? 0) }}</u></span>
        </span>
    </button>
@else
    <span class="ag-cell is-none">nothing spent</span>
@endif
