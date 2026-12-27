@extends('layouts.admin')
@section('title', 'Session recordings')
@section('heading', 'Session recordings')

@section('content')
<p class="text-sm text-ink-700/70 mb-4 max-w-3xl">
    Replays of what shoppers actually did on the site — where they tapped, how far they scrolled, where they
    stopped. Start with <strong>Left at checkout</strong>: those are people who saw the total and walked away.
    The name, phone and address typed on the checkout show as typed; anything else a shopper types is hidden as
    <span class="font-mono">****</span> before it leaves their phone, and nothing is recorded on account pages.
</p>

<div class="stats grid grid-cols-2 lg:grid-cols-6 gap-3 mb-5">
    @foreach([
        ['all', 'Recorded visits', $summary['total'], ''],
        ['checkout', 'Left at checkout', $summary['checkout'], 'text-rose-700'],
        ['cart', 'Left at cart', $summary['cart'], 'text-amber-700'],
        ['ordered', 'Bought', $summary['ordered'], 'text-emerald-700'],
        ['rage', 'Rage clicks', $summary['rage'], 'text-ink-800'],
        ['unwatched', 'Not watched yet', $summary['unwatched'], 'text-gold-700'],
    ] as [$key, $label, $count, $tone])
        <a href="{{ route('admin.recordings.index', array_filter(['outcome' => $key === 'all' ? null : $key, 'days' => $days ?: null, 'device' => $device])) }}"
           class="card p-4 hover:ring-2 hover:ring-gold-200 {{ $outcome === $key ? 'ring-2 ring-gold-400' : '' }}">
            <p class="text-xs uppercase tracking-wide text-ink-700/50">{{ $label }}</p>
            <p class="text-2xl font-semibold mt-1 {{ $tone }}">{{ number_format($count) }}</p>
            <p class="text-[11px] text-ink-700/45 mt-0.5">{{ $days ? 'last '.$days.' day'.($days > 1 ? 's' : '') : 'all recordings' }}</p>
        </a>
    @endforeach
</div>

<form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
    <label class="text-sm">
        <span class="block text-xs text-ink-700/60 mb-1">Showing</span>
        <select name="outcome" class="input py-2">
            @foreach(\App\Http\Controllers\Admin\SessionRecordingController::OUTCOMES as $key => $label)
                <option value="{{ $key }}" @selected($outcome === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">
        <span class="block text-xs text-ink-700/60 mb-1">Period</span>
        <select name="days" class="input py-2">
            @foreach([0 => 'All time', 1 => 'Today + yesterday', 3 => '3 days', 7 => '7 days', 14 => '14 days', 30 => '30 days', 90 => '90 days'] as $d => $label)
                <option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">
        <span class="block text-xs text-ink-700/60 mb-1">Device</span>
        <select name="device" class="input py-2">
            <option value="">Any</option>
            @foreach(['mobile' => 'Phone', 'tablet' => 'Tablet', 'desktop' => 'Computer'] as $key => $label)
                <option value="{{ $key }}" @selected($device === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">
        <span class="block text-xs text-ink-700/60 mb-1">Came from</span>
        <select name="source" class="input py-2">
            <option value="">Anywhere</option>
            @foreach($sources as $source)
                <option value="{{ $source }}" @selected(request('source') === $source)>{{ \Illuminate\Support\Str::headline($source) }}</option>
            @endforeach
        </select>
    </label>
    <label class="text-sm">
        <span class="block text-xs text-ink-700/60 mb-1">At least</span>
        <select name="min" class="input py-2">
            @foreach([0 => 'Any length', 5 => '5 seconds', 30 => '30 seconds', 60 => '1 minute', 180 => '3 minutes'] as $s => $label)
                <option value="{{ $s }}" @selected($minSeconds === $s)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button class="btn-dark py-2 text-sm">Filter</button>
</form>

<div class="card overflow-hidden mb-6">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-700/60">
                <tr>
                    <th class="px-4 py-2.5">When</th>
                    <th class="px-4 py-2.5">Outcome</th>
                    <th class="px-4 py-2.5">Length</th>
                    <th class="px-4 py-2.5">Pages</th>
                    <th class="px-4 py-2.5">Last page</th>
                    <th class="px-4 py-2.5">Device</th>
                    <th class="px-4 py-2.5">Came from</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse($recordings as $rec)
                    @php [$label, $badge] = $rec->outcome(); @endphp
                    {{-- Watched rows step back: greyed, with a tick. New ones carry a gold dot. --}}
                    <tr class="hover:bg-ink-50/60 {{ $rec->watched_at ? 'text-ink-700/55 bg-ink-50/40' : '' }}">
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            @if($rec->watched_at)
                                <span class="inline-flex items-center gap-1 mr-1.5 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 px-1.5 py-0.5 text-[11px]" title="Watched {{ $rec->watched_at->timezone(config('store.timezone', 'Asia/Dhaka'))->format('j M, g:i a') }}">✓ Watched</span>
                            @else
                                <span class="inline-block w-2 h-2 mr-1.5 rounded-full bg-gold-600 align-middle" title="Not watched yet"></span>
                            @endif
                            <span title="{{ $rec->started_at?->timezone(config('store.timezone', 'Asia/Dhaka'))->format('j M Y, g:i a') }}">{{ $rec->started_at?->diffForHumans() }}</span>
                            @if($rec->starred)<span class="text-gold-600" title="Starred">★</span>@endif
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs ring-1 {{ $badge }}">{{ $label }}</span>
                            @if($rec->rage_clicks)<span class="ml-1 text-xs text-rose-700" title="Tapped the same spot 3+ times in a second"><x-admin.icon name="alert" /> {{ $rec->rage_clicks }}</span>@endif
                        </td>
                        <td class="px-4 py-2.5 tabular-nums">{{ $rec->durationLabel() }}</td>
                        <td class="px-4 py-2.5 tabular-nums">{{ $rec->pages }}</td>
                        <td class="px-4 py-2.5 max-w-[16rem] truncate" title="{{ $rec->last_path }}">{{ $rec->last_path }}</td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ ucfirst($rec->device ?? '—') }}<span class="text-ink-700/50"> · {{ $rec->browser ?? '—' }}</span></td>
                        <td class="px-4 py-2.5 whitespace-nowrap">{{ $rec->source ? \Illuminate\Support\Str::headline($rec->source) : '—' }}</td>
                        <td class="px-4 py-2.5 text-right"><a href="{{ route('admin.recordings.show', [$rec] + $carry) }}" class="btn-outline py-1.5 text-xs whitespace-nowrap">{{ $rec->watched_at ? '↻ Watch again' : '▶ Watch' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-ink-700/60">
                        No recordings here yet.
                        @unless($settings['enabled'])Recording is switched off below.@else New visits appear a few seconds after the shopper starts browsing.@endunless
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
{{ $recordings->links() }}

<div class="card p-5 mt-6 max-w-3xl" id="recording-settings">
    <h2 class="font-semibold mb-1">Recording settings</h2>
    <p class="text-xs text-ink-700/60 mb-4">
        Storage used: <strong>{{ $settings['used_mb'] }} MB</strong> of {{ number_format($settings['cap_mb']) }} MB.
        When the limit is reached, new recordings stop until old ones are deleted. Recordings older than <strong>{{ $settings['days'] }} {{ $settings['days'] === 1 ? 'day' : 'days' }}</strong> are deleted automatically unless you star them, and one you have watched goes 48 hours after you opened it. Starred ones are kept for {{ \App\Support\SessionRecorder::STARRED_KEEP_DAYS }} days. Visits shorter than 5 seconds are not kept.
    </p>
    <form method="POST" action="{{ route('admin.recordings.settings') }}" class="grid sm:grid-cols-2 gap-4">
        @csrf
        <label class="flex items-center gap-2 sm:col-span-2">
            <input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])>
            <span class="text-sm font-medium">Record shopper visits</span>
        </label>
        <label>
            <span class="label">Share of visits to record (%)</span>
            <input type="number" name="sample" min="1" max="100" value="{{ $settings['sample'] }}" class="input">
        </label>
        <label>
            <span class="label">Delete unstarred recordings after (days)</span>
            <input type="number" name="days" min="1" max="90" value="{{ $settings['days'] }}" class="input">
        </label>
        <label>
            <span class="label">Storage limit (MB)</span>
            <input type="number" name="cap_mb" min="50" max="20000" value="{{ $settings['cap_mb'] }}" class="input">
        </label>
        <div class="sm:col-span-2"><button class="btn-primary py-2 text-sm">Save</button></div>
    </form>
</div>
@endsection
