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
        'ordered' => 'Ordered',
        'browsed' => 'Browsed products',
        'bounced' => 'Bounced',
        'rage' => 'Rage clicks',
        'starred' => 'Starred',
        'unwatched' => 'Not watched yet',
        'watched' => 'Watched',
    ];

    public function index(Request $request)
    {
        // Nothing is filtered until the owner asks (owner, 2026-12-01): every
        // recording kept, any length, any outcome. 0 days = all of them.
        $days = (int) $request->integer('days', 0);
        $days = in_array($days, [0, 1, 3, 7, 14, 30, 90], true) ? $days : 0;
        $outcome = array_key_exists($request->query('outcome'), self::OUTCOMES) ? $request->query('outcome') : 'all';
        $device = in_array($request->query('device'), ['mobile', 'desktop', 'tablet'], true) ? $request->query('device') : null;
        $minSeconds = max(0, min(3600, (int) $request->integer('min', 0)));

        $base = SessionRecording::query()->when($days > 0, fn ($q) => $q->where('started_at', '>=', now()->subDays($days)));

        $summary = [
            'total' => (clone $base)->count(),
            'checkout' => (clone $base)->checkoutNoOrder()->count(),
            'cart' => (clone $base)->where('reached_cart', true)->where('reached_checkout', false)->count(),
            'ordered' => (clone $base)->where('ordered', true)->count(),
            'rage' => (clone $base)->where('rage_clicks', '>', 0)->count(),
            'unwatched' => (clone $base)->whereNull('watched_at')->count(),
        ];

        $list = (clone $base)
            ->when($device, fn ($q) => $q->where('device', $device))
            ->when($minSeconds > 0, fn ($q) => $q->where(fn ($w) => $w->where('duration_seconds', '>=', $minSeconds)->orWhere('ordered', true)))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->query('source')))
            ->when($outcome === 'checkout', fn ($q) => $q->checkoutNoOrder())
            ->when($outcome === 'cart', fn ($q) => $q->where('reached_cart', true)->where('reached_checkout', false))
            ->when($outcome === 'ordered', fn ($q) => $q->where('ordered', true))
            ->when($outcome === 'browsed', fn ($q) => $q->where('reached_product', true)->where('reached_cart', false)->where('reached_checkout', false))
            ->when($outcome === 'bounced', fn ($q) => $q->where('pages', '<=', 1)->where('reached_product', false))
            ->when($outcome === 'rage', fn ($q) => $q->where('rage_clicks', '>', 0))
            ->when($outcome === 'starred', fn ($q) => $q->where('starred', true))
            ->when($outcome === 'unwatched', fn ($q) => $q->whereNull('watched_at'))
            ->when($outcome === 'watched', fn ($q) => $q->whereNotNull('watched_at'))
            ->orderByDesc('started_at')
            ->paginate(40)
            ->withQueryString();

        $sources = (clone $base)
            ->whereNotNull('source')->distinct()->orderBy('source')->pluck('source');

        return view('admin.recordings.index', [
            'recordings' => $list,
            'summary' => $summary,
            'days' => $days,
            'outcome' => $outcome,
            'device' => $device,
            'minSeconds' => $minSeconds,
            'sources' => $sources,
            'settings' => [
                'enabled' => SessionRecorder::enabled(),
                'sample' => SessionRecorder::sample(),
                'days' => SessionRecorder::days(),
                'cap_mb' => (int) round(SessionRecorder::capBytes() / 1048576),
                'used_mb' => round(SessionRecorder::storedBytes() / 1048576, 1),
            ],
        ]);
    }

    public function show(SessionRecording $recording)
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

        return view('admin.recordings.show', compact('recording', 'lead', 'order', 'others'));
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
