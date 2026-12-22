{{-- Age × gender (owner, 2026-12-23: "can't see the ROAS, conversion value,
     spent here — make it visible"). Every group shows all its figures at once;
     "Colour by" only changes which one is large and tinted. Pick a group for
     its whole path from view to purchase against everyone and the period
     before. Expects $m (AdsAnalysis::matrix), $th, $kept, $totals. --}}
@php
    $x2 = fn ($v) => $v === null ? '—' : number_format($v, 2).'×';
    $tk = fn ($v) => $v === null ? '—' : money($v);
    $pc = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $all = $m['all'];
    $flat = collect($m['cells'])->flatMap(fn ($c) => array_values($c));
    $tint = ['good' => '#d3f0dc', 'ok' => '#fff1c7', 'bad' => '#fbd3d3', 'none' => '#f7f8fa',
        'early' => 'repeating-linear-gradient(135deg, #f3f4f6 0 6px, #fafbfc 6px 12px)'];
    // Plain amounts have no good or bad: a deeper blue is simply more.
    $deep = fn ($v, $max) => 'rgb(8 102 255 / '.round(0.05 + ($max > 0 ? $v / $max : 0) * 0.27, 3).')';
    $max = ['spend' => $flat->max('spend'), 'value' => $flat->max('value'), 'purchases' => $flat->max('purchases')];
    $vars = fn (array $c) => "--roas: {$tint[$c['tone']['roas']]}; --cpp: {$tint[$c['tone']['cpp']]}; --spend: {$deep($c['spend'], $max['spend'])}; --value: {$deep($c['value'], $max['value'])}; --purchases: {$deep($c['purchases'], $max['purchases'])}";
    // Up or down on the period before, only when both had enough purchases.
    $move = function (array $c, string $k, bool $upIsGood) {
        $b = $c['before'];
        if (! $b || $b['purchases'] < 3 || $c['purchases'] < 3 || ! $b[$k] || $c[$k] === null) return null;
        $d = (int) round(($c[$k] - $b[$k]) / $b[$k] * 100);

        return abs($d) < 5 ? null : ['t' => ($d > 0 ? '▲' : '▼').abs($d).'%', 'good' => ($d > 0) === $upIsGood];
    };
    $says = ['Scale' => 'Sells well', 'Keep' => 'Fine', 'Pause' => 'Too dear', 'Too early' => 'Too early to say'];
    $names = fn (array $g) => implode(', ', array_slice($g, 0, 3)).(count($g) > 3 ? ' +'.(count($g) - 3).' more' : '');
    $bar = $m['bar'];

    // One group in full, against the period before and against everyone.
    $lines = [['Spent', 'spend', $tk, null], ['Sales Meta counted', 'value', $tk, null, 'net_value'], ['Return', 'roas', $x2, true, 'net_roas'],
        ['Purchases', 'purchases', fn ($v) => $v === null ? '—' : number_format($v), null, 'net_purchases', fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.')],
        ['Cost per purchase', 'cost_per_purchase', $tk, false, 'net_cpp'], ['Average order', 'aov', $tk, true],
        ['Views', 'impressions', fn ($v) => $v === null ? '—' : number_format($v), null], ['Cost per 1,000 views', 'cpm', $tk, false],
        ['Click the ad', 'ctr', fn ($v) => $v === null ? '—' : number_format($v, 2).'%', true], ['Then add to cart', 'atc_rate', $pc, true],
        ['Then start checkout', 'checkout_rate', $pc, true], ['Then buy', 'purchase_rate', $pc, true]];
    $full = [];
    foreach ($flat->concat($m['by_age'])->concat($m['by_gender'])->when($all, fn ($c) => $c->push($all)) as $c) {
        $rows = [];
        foreach ($lines as $l) {
            [$label, $k, $f, $up] = $l;
            $sum = in_array($k, ['spend', 'value', 'purchases', 'impressions'], true);
            $ratio = ! $sum && $c[$k] !== null && ($all[$k] ?? null) ? $c[$k] / $all[$k] : null;
            $rows[] = ['l' => $label, 'v' => $f($c[$k]),
                'n' => isset($l[4]) && $c[$l[4]] !== null && $c['purchases'] > 0 ? ($l[5] ?? $f)($c[$l[4]]) : null,
                'b' => $c['before'] ? $f($c['before'][$k]) : '—',
                // An amount against everyone is its share; a rate is compared.
                'a' => $c['key'] === 'all' ? '' : ($sum ? (($all[$k] ?? 0) > 0 ? $pc(round($c[$k] / $all[$k] * 100, 1)).' of all' : '—') : $f($all[$k])),
                't' => $ratio === null || $up === null || $c['key'] === 'all' || abs($ratio - 1) < 0.1 ? '' : (($ratio > 1) === $up ? 'good' : 'bad')];
        }
        $full[$c['key']] = ['label' => $c['label'], 'verdict' => $says[$c['verdict'][0]], 'cls' => $verdictCls[$c['verdict'][0]], 'why' => $c['verdict'][1],
            'weak' => $c['weak'] ? 'Falls behind most at '.$c['weak']['label'].': '.$pc($c['weak']['own']).' against '.$pc($c['weak']['all']).' for everyone.' : null, 'rows' => $rows];
    }
@endphp
<div x-data="{ by: 'roas', view: 'grid', pick: null, full: @js($full),
        init() { try { this.by = localStorage.getItem('ads.groups.by') || 'roas'; } catch (e) {} this.$watch('by', (v) => { try { localStorage.setItem('ads.groups.by', v); } catch (e) {} }); },
        open(k) { this.pick = this.pick === k ? null : k; if (this.pick) this.$nextTick(() => this.$refs.full?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })); } }">

    {{-- What stands out. --}}
    @if($m['notes'])
        <div class="ag-notes mt-3">
            @foreach([
                'best' => ['Best return', '#15803d', fn ($n) => $x2($n['roas']).' · '.$tk($n['cost_per_purchase']).' a purchase'],
                'grow' => ['Sells more than its share of the money', '#15803d', fn ($n) => $pc($n['spend_share']).' of the money brings '.$pc($n['value_share']).' of the sales'],
                'dear' => [$bar['breakeven'] ? 'Below break-even' : 'Weakest return', '#b91c1c', fn ($n) => $tk($n['spend']).' ('.$pc($n['spend_share']).' of the money) for '.$tk($n['value']).' in sales · '.$x2($n['roas'])],
            ] as $k => [$title, $color, $say])
                @if($n = $m['notes'][$k] ?? null)
                    <div class="ag-note" style="border-left-color: {{ $color }}">
                        <div class="text-[11px] text-ink-700/60">{{ $title }}</div>
                        <div class="text-sm font-semibold text-ink-900" title="{{ implode(', ', $n['groups']) }}">{{ $names($n['groups']) }}</div>
                        <div class="text-xs text-ink-700/80 tabular-nums">{{ $say($n) }}</div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
        <div class="flex min-w-0 items-center gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" x-show="view === 'grid'" role="group" aria-label="Colour by">
            <span class="shrink-0 text-[11px] text-ink-700/60">Colour by</span>
            @foreach(['roas' => 'Return', 'cpp' => 'Cost per purchase', 'value' => 'Sales', 'spend' => 'Spent', 'purchases' => 'Purchases'] as $k => $l)
                <button type="button" class="an-tab" :class="{ 'is-on': by === '{{ $k }}' }" :aria-pressed="by === '{{ $k }}'" @click="by = '{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
        <div class="ml-auto flex gap-1.5">
            <button type="button" class="an-tab" :class="{ 'is-on': view === 'grid' }" @click="view = 'grid'">Grid</button>
            <button type="button" class="an-tab" :class="{ 'is-on': view === 'table' }" @click="view = 'table'">Table</button>
        </div>
    </div>

    <div x-show="view === 'grid'">
        <table class="ag mt-2" data-by="roas" :data-by="by">
            <colgroup><col class="ag-c-age">@foreach($m['genders'] as $gl)<col>@endforeach<col class="ag-both"></colgroup>
            <thead><tr>
                <th scope="col" class="text-left">Age</th>
                @foreach($m['genders'] as $gl)<th scope="col">{{ $gl }}</th>@endforeach
                <th scope="col" class="ag-both">Both</th>
            </tr></thead>
            <tbody>
                @foreach($m['ages'] as $age)
                    @if(isset($m['by_age'][$age]))
                        <tr>
                            <th scope="row" class="text-left">{{ $age }}</th>
                            @foreach($m['genders'] as $g => $gl)
                                <td>@include('admin.ads._group_cell', ['c' => $m['cells'][$g][$age] ?? null, 'plain' => false])</td>
                            @endforeach
                            <td class="ag-both">@include('admin.ads._group_cell', ['c' => $m['by_age'][$age], 'plain' => true])</td>
                        </tr>
                    @endif
                @endforeach
                <tr>
                    <th scope="row" class="text-left">All ages</th>
                    @foreach($m['genders'] as $g => $gl)
                        <td>@include('admin.ads._group_cell', ['c' => $m['by_gender'][$g] ?? null, 'plain' => true])</td>
                    @endforeach
                    <td class="ag-both">@include('admin.ads._group_cell', ['c' => $all, 'plain' => true])</td>
                </tr>
            </tbody>
        </table>

        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-ink-700/70">
            @if($bar['limit'])
                <span x-show="by === 'cpp'" x-cloak class="flex flex-wrap gap-x-3 gap-y-1">
                    <span><i class="ag-key" style="background: {{ $tint['good'] }}"></i>{{ $tk($bar['good']) }} or less</span>
                    <span><i class="ag-key" style="background: {{ $tint['ok'] }}"></i>up to {{ $tk($bar['limit']) }}{{ $bar['breakeven'] ? ' (break-even)' : '' }}</span>
                    <span><i class="ag-key" style="background: {{ $tint['bad'] }}"></i>over it, or no purchase</span>
                </span>
            @endif
            <span x-show="by === 'roas'" class="flex flex-wrap gap-x-3 gap-y-1">
                <span><i class="ag-key" style="background: {{ $tint['good'] }}"></i>{{ $x2($bar['roas_good']) }} or more</span>
                <span><i class="ag-key" style="background: {{ $tint['ok'] }}"></i>from {{ $x2($bar['roas']) }} ({{ $bar['breakeven'] ? 'break-even' : 'a little under average' }})</span>
                <span><i class="ag-key" style="background: {{ $tint['bad'] }}"></i>under it, or no purchase</span>
            </span>
            <span x-show="by === 'roas' || by === 'cpp'"><i class="ag-key" style="background: {{ $tint['early'] }}"></i>too few purchases to say</span>
            <span x-show="by !== 'roas' && by !== 'cpp'" x-cloak><i class="ag-key" style="background: rgb(8 102 255 / .3)"></i>deeper is more</span>
            <span class="key-net">after cancellations{{ $bar['net'] ? ' — the colours go by this one' : '' }}</span>
            <span class="ag-moves">▲▼ against the period before</span>
        </div>
    </div>

    <div x-show="view === 'table'" x-cloak>
        @include('admin.ads._breakdown', ['bare' => true, 'col' => 'Group', 'rows' => $flat->sortByDesc('spend')->values()->all(), 'total' => $all, 'sub' => null])
    </div>

    {{-- One group in full. --}}
    <div x-ref="full" x-show="pick && view === 'grid'" x-cloak class="ag-full mt-3" aria-live="polite">
        <template x-if="full[pick]">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-semibold text-ink-900" x-text="full[pick].label"></h3>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="full[pick].cls" x-text="full[pick].verdict"></span>
                    <span class="text-xs text-ink-700/70" x-text="full[pick].why"></span>
                    <button type="button" class="ml-auto an-tab" @click="pick = null">Close</button>
                </div>
                <p class="mt-1 text-xs font-medium text-red-700" x-show="full[pick].weak" x-text="full[pick].weak"></p>
                <div class="overflow-x-auto">
                    <table class="mt-2 w-full text-xs tabular-nums" style="max-width: 46rem">
                        <thead><tr class="text-right text-ink-700/60">
                            <th class="py-1 pr-2 text-left font-medium"><span class="sr-only">Figure</span></th><th class="px-2 py-1 font-medium">This group</th>
                            <th class="px-2 py-1 font-medium">Period before</th><th class="py-1 pl-2 font-medium" x-show="pick !== 'all'">Everyone</th>
                        </tr></thead>
                        <tbody class="divide-y divide-ink-100">
                            <template x-for="r in full[pick].rows" :key="r.l">
                                <tr class="text-right">
                                    <th class="py-1.5 pr-2 text-left font-normal text-ink-700/80" x-text="r.l"></th>
                                    <td class="px-2 py-1.5"><span class="dv"><b :class="{ 'text-green-700': r.t === 'good', 'text-red-700': r.t === 'bad' }" x-text="r.v"></b><i x-show="r.n" x-text="r.n" title="After cancellations"></i></span></td>
                                    <td class="px-2 py-1.5 text-ink-700/70" x-text="r.b"></td>
                                    <td class="py-1.5 pl-2 text-ink-700/70" x-show="pick !== 'all'" x-text="r.a"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>

    <p class="mt-2 text-[11px] text-ink-700/60">
        <span x-show="view === 'grid'">Pick a group to see its path from view to purchase.</span>
        @if($m['other']) {{ $tk($m['other']['spend']) }} and {{ $m['other']['purchases'] }} {{ \Illuminate\Support\Str::plural('purchase', $m['other']['purchases']) }} are not here: Meta didn't know the person's age or gender. @endif
        To move money between groups: a value rule on the ad set (bid more on the green, less on the red), or a minimum age under Audience controls.
    </p>
</div>
