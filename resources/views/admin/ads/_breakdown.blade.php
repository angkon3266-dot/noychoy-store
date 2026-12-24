{{-- One of Meta's breakdowns as a table: what each row cost, what it sold and
     what came back, each with its after-cancellations twin, and the money's
     share against the sales' share so overfed and underfed rows stand out.
     Any heading sorts. $bare leaves the card and its title to the caller;
     $total adds the row for everything together. $unsplit: Meta doesn't split
     purchases this way, so only cost and clicks are shown, never a false 0. --}}
@php
    $rows = $rows ?? null;
    $bare = $bare ?? false;
    $total = $total ?? null;
    $unsplit = $unsplit ?? false;
    $x2 = fn ($v) => $v === null ? '—' : number_format($v, 2).'×';
    $tk = fn ($v) => $v === null ? '—' : money($v);
    $n1 = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $toneText = ['good' => 'text-green-700', 'ok' => 'text-amber-700', 'bad' => 'text-red-700'];
    $says = ['Scale' => 'Sells well', 'Keep' => 'Fine', 'Pause' => 'Too dear', 'Too early' => 'Too early'];
    $heads = ['spend' => 'Spent', 'value' => 'Sales', 'roas' => 'Return', 'purchases' => 'Purchases', 'cpp' => 'Per purchase'];
    if ($unsplit) {
        $heads = ['spend' => 'Spent'];
    }
@endphp
@unless($bare)<section class="card p-3 sm:p-5 min-w-0" aria-label="{{ $title }}">
    <h2 class="font-semibold text-sm sm:text-base">{{ $title }}</h2>@endunless
    @if($sub ?? null)<p class="mt-2 text-[11px] text-ink-700/60">{{ $sub }}</p>@endif
    @if($unsplit)<p class="mt-2 text-xs text-ink-700/80">Meta doesn't say which of these its purchases came from, so sales and return can't be shown here.</p>@endif
    @if($rows === null)
        <p class="mt-3 text-sm text-ink-700/60">Meta didn't return this one just now.</p>
    @elseif($rows === [])
        <p class="mt-3 text-sm text-ink-700/60">Nothing spent in this period.</p>
    @else
        <div class="mt-2 overflow-x-auto" x-data="{ sort(e) {
                const th = e.currentTarget.closest('th'), k = th.dataset.key, dir = th.dataset.dir === 'desc' ? 'asc' : 'desc', box = this.$refs.rows;
                th.closest('tr').querySelectorAll('[data-key]').forEach((x) => x.removeAttribute('data-dir')); th.dataset.dir = dir;
                const val = (r) => r.dataset[k] === '' ? null : Number(r.dataset[k]);
                [...box.children].sort((x, y) => { const a = val(x), b = val(y); if (a === null) return 1; if (b === null) return -1; return (a - b) * (dir === 'asc' ? 1 : -1); }).forEach((r) => box.appendChild(r)); } }">
            <table class="w-full text-xs tabular-nums">
                <thead><tr class="text-left text-ink-700/60">
                    <th class="an-sticky py-1.5 pr-2 font-medium">{{ $col }}</th>
                    @foreach($heads as $k => $l)<th class="px-2 py-1.5 text-right font-medium an-sort" data-key="{{ $k }}"><button type="button" @click="sort($event)">{{ $l }}</button></th>@endforeach
                    <th class="px-2 py-1.5 font-medium" @unless($unsplit) title="Grey: share of the money. Blue: share of the sales." @endunless>{{ $unsplit ? 'Share of the money' : 'Money vs sales' }}</th>
                    @unless($unsplit)<th class="px-2 py-1.5 text-right font-medium an-sort" data-key="aov"><button type="button" @click="sort($event)">Avg order</button></th>@endunless
                    <th class="px-2 py-1.5 text-right font-medium an-sort" data-key="ctr"><button type="button" @click="sort($event)">CTR</button></th>
                    <th class="py-1.5 pl-2 text-right font-medium an-sort" data-key="cpm" title="Cost per 1,000 views"><button type="button" @click="sort($event)">CPM</button></th>
                </tr></thead>
                @foreach([['rows', array_slice($rows, 0, $limit ?? 15)], ['total', $total ? [$total] : []]] as [$part, $list])
                    @if($list)
                        <{{ $part === 'rows' ? 'tbody x-ref=rows' : 'tfoot' }} class="divide-y divide-ink-100 {{ $part === 'total' ? 'border-t-2 border-ink-200 font-semibold' : '' }}">
                            @foreach($list as $row)
                                @php $sold = $row['purchases'] > 0; @endphp
                                <tr data-spend="{{ $row['spend'] }}" data-value="{{ $row['value'] }}" data-roas="{{ $row['roas'] }}" data-purchases="{{ $row['purchases'] }}" data-cpp="{{ $row['cost_per_purchase'] }}" data-aov="{{ $row['aov'] }}" data-ctr="{{ $row['ctr'] }}" data-cpm="{{ $row['cpm'] }}">
                                    <th scope="row" class="an-sticky py-1.5 pr-2 text-left font-medium text-ink-900">
                                        <span class="block whitespace-nowrap">{{ $part === 'total' ? 'Everything' : $row['label'] }}</span>
                                        @if($part === 'rows' && ! $unsplit)<span class="inline-block rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $verdictCls[$row['verdict'][0]] }}" title="{{ $row['verdict'][1] }}">{{ $says[$row['verdict'][0]] }}</span>@endif
                                    </th>
                                    <td class="px-2 py-1.5 text-right">{{ $tk($row['spend']) }}</td>
                                    @unless($unsplit)
                                    <td class="px-2 py-1.5 text-right">{{ $dual($tk($row['value']), $sold ? $tk($row['net_value']) : null) }}</td>
                                    <td class="px-2 py-1.5 text-right">{{ $dual($sold ? $x2($row['roas']) : '0×', $sold ? $x2($row['net_roas']) : null, $toneText[$row['tone']['roas']] ?? '') }}</td>
                                    <td class="px-2 py-1.5 text-right">{{ $dual((string) $row['purchases'], $sold ? $n1($row['net_purchases']) : null) }}</td>
                                    <td class="px-2 py-1.5 text-right">{{ $dual($tk($row['cost_per_purchase']), $sold ? $tk($row['net_cpp']) : null, $toneText[$row['tone']['cpp']] ?? '') }}</td>
                                    @endunless
                                    <td class="px-2 py-1.5" style="min-width: 8rem">
                                        @if($part === 'rows')
                                            <span class="flex items-center gap-1.5"><span class="an-bar flex-1"><span class="an-fill" style="width: {{ min(100, $row['spend_share'] ?? 0) }}%; background: #a9afb9"></span></span><small class="w-9 text-right text-[10px] text-ink-700/60">{{ $n1($row['spend_share'] ?? 0) }}%</small></span>
                                            @unless($unsplit)<span class="flex items-center gap-1.5"><span class="an-bar flex-1"><span class="an-fill" style="width: {{ min(100, $row['value_share'] ?? 0) }}%"></span></span><small class="w-9 text-right text-[10px] text-ink-700/60">{{ $n1($row['value_share'] ?? 0) }}%</small></span>@endunless
                                        @endif
                                    </td>
                                    @unless($unsplit)<td class="px-2 py-1.5 text-right">{{ $tk($row['aov']) }}</td>@endunless
                                    <td class="px-2 py-1.5 text-right">{{ $row['ctr'] !== null ? $row['ctr'].'%' : '—' }}</td>
                                    <td class="py-1.5 pl-2 text-right">{{ $tk($row['cpm']) }}</td>
                                </tr>
                            @endforeach
                        </{{ $part === 'rows' ? 'tbody' : 'tfoot' }}>
                    @endif
                @endforeach
            </table>
        </div>
    @endif
@unless($bare)</section>@endunless
