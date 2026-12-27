{{-- Sales over the window, against the window before it (2026-12-27; it was
     one gold bar a day, and "Today" a single bar the width of the card). The
     figures are App\Support\DashboardTrend, the drawing is `trendChart` in
     admin/dashboard. Hover, a tap or the arrow keys read out any point, and
     the same figures are a table for a screen reader. --}}
@if(! empty($trend['points']))
<div class="card p-3 sm:p-5" x-data="trendChart(@js($trend['points']))">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 mb-3 sm:mb-4">
        <h2 class="font-semibold text-sm sm:text-base">Sales <span class="font-normal text-ink-500">· {{ $range->label }}</span></h2>
        <div class="seg" role="group" aria-label="What the chart shows">
            <button type="button" class="app-chip text-xs" @click="metric = 'sales'" :aria-pressed="metric === 'sales'" :data-current="metric === 'sales'" data-current>Sales</button>
            <button type="button" class="app-chip text-xs" @click="metric = 'orders'" :aria-pressed="metric === 'orders'" :data-current="metric === 'orders'">Orders</button>
        </div>
    </div>
    <div class="trend" x-ref="plot" tabindex="0" role="img" aria-label="Sales, {{ $range->label }}. The figures follow in a table."
         @pointermove="at($event)" @pointerdown="at($event)" @pointerleave="pick = null" @blur="pick = null"
         @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)" @keydown.escape="pick = null">
        <svg x-html="svg" aria-hidden="true"></svg>
        <div class="trend-tip" x-show="pick !== null" x-cloak :style="tip" aria-live="polite">
            <template x-if="pick !== null">
                <div style="display:block">
                    <div x-show="points[pick][metric] !== null"><span x-text="points[pick].label"></span><b x-text="points[pick][metric] === null ? '' : money(points[pick][metric])"></b></div>
                    <div x-show="points[pick][before] !== null" style="opacity:.7"><span x-text="points[pick].was"></span><span x-text="points[pick][before] === null ? '' : money(points[pick][before])"></span></div>
                </div>
            </template>
        </div>
    </div>
    @if($trend['compared'])
        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
            <span class="trend-key">{{ $range->label }}</span>
            <span class="trend-key is-before">{{ $range->key === 'today' ? 'Yesterday' : ($range->key === 'yesterday' ? 'The day before' : 'The period before') }}</span>
        </div>
    @endif
    <table class="sr-only">
        <caption>Sales, {{ $range->label }}</caption>
        <tr><th>When</th><th>Sales</th><th>Orders</th>@if($trend['compared'])<th>Sales, period before</th>@endif</tr>
        @foreach($trend['points'] as $pt)
            @if($pt['sales'] !== null)
                <tr><td>{{ $pt['label'] }}</td><td>{{ money($pt['sales']) }}</td><td>{{ $pt['orders'] }}</td>@if($trend['compared'])<td>{{ money($pt['prevSales']) }}</td>@endif</tr>
            @endif
        @endforeach
    </table>
</div>
@endif
