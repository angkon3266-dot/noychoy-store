{{-- One of Meta's breakdowns as a table: the money's share against the
     purchases' share, so overfed and underfed rows stand out. Meta can't say
     which group's orders were cancelled, so these are Meta's own numbers.
     $bare leaves the card and its title to the caller. --}}
@php
    $rows = $rows ?? null;
    $bare = $bare ?? false;
    $best = collect($rows ?? [])->filter(fn ($x) => $x['cost_per_purchase'] !== null && $x['purchases'] >= 2)->min('cost_per_purchase');
@endphp
@unless($bare)<section class="card p-3 sm:p-5 min-w-0" aria-label="{{ $title }}">
    <h2 class="font-semibold text-sm sm:text-base">{{ $title }}</h2>@endunless
    @if($sub ?? null)<p class="text-[11px] text-ink-700/50">{{ $sub }}</p>@endif
    @if($rows === null)
        <p class="mt-3 text-sm text-ink-700/60">Meta didn't return this one just now.</p>
    @elseif($rows === [])
        <p class="mt-3 text-sm text-ink-700/60">Nothing spent in this period.</p>
    @else
        <div class="mt-2 overflow-x-auto">
            <table class="w-full text-xs tabular-nums">
                <thead><tr class="text-left text-ink-700/50">
                    <th class="py-1.5 pr-2 font-medium">{{ $col }}</th>
                    <th class="py-1.5 px-2 font-medium text-right">Spent</th>
                    <th class="py-1.5 px-2 font-medium" title="Grey: share of the money. Blue: share of the purchases.">Money vs purchases</th>
                    <th class="py-1.5 px-2 font-medium text-right">CTR</th>
                    <th class="py-1.5 px-2 font-medium text-right" title="Cost per 1,000 views">CPM</th>
                    <th class="py-1.5 px-2 font-medium text-right">Purchases</th>
                    <th class="py-1.5 px-2 font-medium text-right">Per purchase</th>
                    <th class="py-1.5 pl-2 font-medium text-right" title="Purchase value Meta counted ÷ spend with VAT">Return</th>
                </tr></thead>
                <tbody class="divide-y divide-ink-100">
                    @foreach(array_slice($rows, 0, $limit ?? 15) as $row)
                        <tr>
                            <td class="py-1.5 pr-2 whitespace-nowrap">{{ $row['label'] }}</td>
                            <td class="py-1.5 px-2 text-right">{{ money($row['spend']) }}</td>
                            <td class="py-1.5 px-2" style="min-width: 7rem" title="{{ $row['spend_share'] }}% of the money · {{ $row['purchase_share'] ?? 0 }}% of the purchases">
                                <span class="an-bar"><span class="an-fill" style="width: {{ min(100, $row['spend_share'] ?? 0) }}%; background: #cfd3da"></span></span>
                                <span class="an-bar mt-0.5"><span class="an-fill" style="width: {{ min(100, $row['purchase_share'] ?? 0) }}%"></span></span>
                            </td>
                            <td class="py-1.5 px-2 text-right">{{ $row['ctr'] !== null ? $row['ctr'].'%' : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $row['cpm'] !== null ? money($row['cpm']) : '—' }}</td>
                            <td class="py-1.5 px-2 text-right">{{ $row['purchases'] }}</td>
                            <td class="py-1.5 px-2 text-right {{ $best !== null && $row['cost_per_purchase'] === $best ? 'font-semibold text-green-700' : '' }}">{{ $row['cost_per_purchase'] !== null ? money($row['cost_per_purchase']) : '—' }}</td>
                            <td class="py-1.5 pl-2 text-right">{{ $row['roas'] !== null ? number_format($row['roas'], 2).'×' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@unless($bare)</section>@endunless
