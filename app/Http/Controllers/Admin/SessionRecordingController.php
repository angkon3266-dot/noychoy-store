<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\SessionRecording;
use App\Models\Setting;
use App\Support\SessionRecorder;
use Illuminate\Http\Request;

/**
 * Admin → Orders → Session recordings: watch what shoppers actually did.
 *
 * The list is filtered by how far each visit got (bounced, browsed, cart,
 * checkout, ordered), so the owner can go straight to the people who opened
 * the checkout and left — the question the abandoned-cart desk cannot answer.
 */
class SessionRecordingController extends Controller
{
    public const OUTCOMES = [
        'all' => 'All',
        'checkout' => 'Left at checkout',
        'cart' => 'Left at cart',
        'ordered' => 'Bought',
        'browsed' => 'Browsed products',
        'bounced' => 'Bounced',
        'rage' => 'Rage clicks',
        'starred' => 'Starred',
        'unwatched' => 'Not watched yet',
        'watched' => 'Watched',
    ];

    /**
     * The list's filters, read from the query string. The watch page reads
     * the same ones, so "next" and "previous" walk the list she came from.
     */
    protected function filters(Request $request): array
    {
        // Nothing is filtered until the owner asks (owner, 2026-12-01): every
        // recording kept, any length, any outcome. 0 days = all of them.
        $days = (int) $request->integer('days', 0);

        return [
            'days' => in_array($days, [0, 1, 3, 7, 14, 30, 90], true) ? $days : 0,
            'outcome' => array_key_exists((string) $request->query('outcome'), self::OUTCOMES) ? (string) $request->query('outcome') : 'all',
            'device' => in_array($request->query('device'), ['mobile', 'desktop', 'tablet'], true) ? $request->query('device') : null,
            'min' => max(0, min(3600, (int) $request->integer('min', 0))),
            'source' => $request->filled('source') ? (string) $request->query('source') : null,
        ];
    }

    /** Every recording worth a look: five seconds or more, or one that bought. */
    protected function base(array $f)
    {
        return SessionRecording::query()
            ->where(fn ($q) => $q->where('duration_seconds', '>=', SessionRecorder::MIN_SECONDS)->orWhere('ordered', true))
            ->when($f['days'] > 0, fn ($q) => $q->where('started_at', '>=', now()->subDays($f['days'])));
    }

    /** The list, as filtered. */
    protected function listed(array $f)
    {
        $outcome = $f['outcome'];

        return $this->base($f)
            ->when($f['device'], fn ($q) => $q->where('device', $f['device']))
            ->when($f['min'] > 0, fn ($q) => $q->where(fn ($w) => $w->where('duration_seconds', '>=', $f['min'])->orWhere('ordered', true)))
            ->when($f['source'], fn ($q) => $q->where('source', $f['source']))
            ->when($outcome === 'checkout', fn ($q) => $q->checkoutNoOrder())
            ->when($outcome === 'cart', fn ($q) => $q->where('reached_cart', true)->where('reached_checkout', false))
            ->when($outcome === 'ordered', fn ($q) => $q->where('ordered', true))
            ->when($outcome === 'browsed', fn ($q) => $q->where('reached_product', true)->where('reached_cart', false)->where('reached_checkout', false))
            ->when($outcome === 'bounced', fn ($q) => $q->where('pages', '<=', 1)->where('reached_product', false))
            ->when($outcome === 'rage', fn ($q) => $q->where('rage_clicks', '>', 0))
            ->when($outcome === 'starred', fn ($q) => $q->where('starred', true))
            ->when($outcome === 'unwatched', fn ($q) => $q->whereNull('watched_at'))
            ->when($outcome === 'watched', fn ($q) => $q->whereNotNull('watched_at'));
    }

    /** The filters as a query string, carried onto the watch page and back. */
    protected function carry(array $f): array
    {
        return array_filter([
            'days' => $f['days'] ?: null,
            'outcome' => $f['outcome'] === 'all' ? null : $f['outcome'],
            'device' => $f['device'],
            'min' => $f['min'] ?: null,
            'source' => $f['source'],
        ]);
    }

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $base = $this->base($f);

        $summary = [
            'total' => (clone $base)->count(),
            'checkout' => (clone $base)->checkoutNoOrder()->count(),
            'cart' => (clone $base)->where('reached_cart', true)->where('reached_checkout', false)->count(),
            'ordered' => (clone $base)->where('ordered', true)->count(),
            'rage' => (clone $base)->where('rage_clicks', '>', 0)->count(),
            'unwatched' => (clone $base)->whereNull('watched_at')->count(),
        ];

        $list = $this->listed($f)
            ->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();

        $sources = (clone $base)
            ->whereNotNull('source')->distinct()->orderBy('source')->pluck('source');

        return view('admin.recordings.index', [
            'recordings' => $list,
            'summary' => $summary,
            'days' => $f['days'],
            'outcome' => $f['outcome'],
            'device' => $f['device'],
            'minSeconds' => $f['min'],
            'sources' => $sources,
            'carry' => $this->carry($f),
            'settings' => [
                'enabled' => SessionRecorder::enabled(),
                'sample' => SessionRecorder::sample(),
                'days' => SessionRecorder::days(),
                'cap_mb' => (int) round(SessionRecorder::capBytes() / 1048576),
                'used_mb' => round(SessionRecorder::storedBytes() / 1048576, 1),
            ],
        ]);
    }

    public function show(Request $request, SessionRecording $recording)
    {
        // Opening it is watching it (owner, 2026-12-01: "whatever I have seen,
        // mark them so I know"). Stamped once; "Mark as not watched" clears it.
        if (! $recording->watched_at) {
            $recording->forceFill(['watched_at' => now()])->save();
        }

        $lead = $recording->visitor_token
            ? AbandonedCart::where('visitor_token', $recording->visitor_token)->latest('id')->first()
            : null;
        $order = $recording->order_number
            ? Order::where('order_number', $recording->order_number)->first()
            : null;

        $others = $recording->visitor_token
            ? SessionRecording::where('visitor_token', $recording->visitor_token)
                ->whereKeyNot($recording->id)->orderByDesc('started_at')->limit(10)->get()
            : collect();

        // Next = the one below it in the list (older), previous = the one
        // above it (newer), within the same filters (owner, 2026-12-01:
        // "swipe left right after watching one to see the next or previous").
        $f = $this->filters($request);
        $carry = $this->carry($f);
        $at = $recording->started_at ?? $recording->created_at;
        $next = $this->listed($f)->whereKeyNot($recording->id)
            ->where(fn ($q) => $q->where('started_at', '<', $at)
                ->orWhere(fn ($w) => $w->where('started_at', $at)->where('id', '<', $recording->id)))
            ->orderByDesc('started_at')->orderByDesc('id')->first();
        $previous = $this->listed($f)->whereKeyNot($recording->id)
            ->where(fn ($q) => $q->where('started_at', '>', $at)
                ->orWhere(fn ($w) => $w->where('started_at', $at)->where('id', '>', $recording->id)))
            ->orderBy('started_at')->orderBy('id')->first();

        $nextUrl = $next ? route('admin.recordings.show', [$next] + $carry) : null;
        $previousUrl = $previous ? route('admin.recordings.show', [$previous] + $carry) : null;
        $listUrl = route('admin.recordings.index', $carry);
        // When it goes: 48 hours after it was first opened, or at the end of
        // the retention window if that comes first. Never while starred.
        $deletesAt = $recording->starred ? null : collect([
            $recording->watched_at?->copy()->addHours(SessionRecorder::WATCHED_KEEP_HOURS),
            $recording->started_at?->copy()->addDays(SessionRecorder::days()),
        ])->filter()->min();

        return view('admin.recordings.show', compact('recording', 'lead', 'order', 'others', 'nextUrl', 'previousUrl', 'listUrl', 'carry', 'deletesAt'));
    }

    /** The whole recording's events, for the player. */
    public function events(SessionRecording $recording)
    {
        return response()->json($recording->allEvents())
            ->header('Cache-Control', 'private, max-age=300');
    }

    public function star(SessionRecording $recording)
    {
        $recording->forceFill(['starred' => ! $recording->starred])->save();

        return back();
    }

    /** Put a recording back among the ones still to watch. */
    public function unwatch(SessionRecording $recording)
    {
        $recording->forceFill(['watched_at' => null])->save();

        return redirect()->route('admin.recordings.index')->with('success', 'Marked as not watched.');
    }

    public function destroy(SessionRecording $recording)
    {
        $recording->deleteFiles();
        $recording->delete();
        SessionRecorder::storedBytes(true);

        return redirect()->route('admin.recordings.index')->with('success', 'Recording deleted.');
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'sample' => ['required', 'integer', 'min:1', 'max:100'],
            'days' => ['required', 'integer', 'min:1', 'max:90'],
            'cap_mb' => ['required', 'integer', 'min:50', 'max:20000'],
        ]);

        Setting::put('session_recording_enabled', $request->boolean('enabled'));
        Setting::put('session_recording_sample', (int) $data['sample']);
        Setting::put('session_recording_days', (int) $data['days']);
        Setting::put('session_recording_cap_mb', (int) $data['cap_mb']);

        return back()->with('success', $request->boolean('enabled')
            ? 'Recording is on. Flush the LiteSpeed cache if visitors should pick up a new sample rate straight away.'
            : 'Recording is off. New uploads are refused from now on.');
    }
}
