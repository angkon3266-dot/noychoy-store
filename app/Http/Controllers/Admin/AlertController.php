<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlertRead;
use App\Services\AdminAlerts;
use Illuminate\Http\Request;

/**
 * The notification bell's read state.
 *
 * The alerts themselves are computed on demand by AdminAlerts; all this does is
 * record that somebody has seen one, then send them where it points.
 */
class AlertController extends Controller
{
    /**
     * Live state for the admin bell, polled from the layout.
     *
     * Shared hosting has no websocket, so the panel asks every 25 seconds
     * instead. The response is tiny and the alert list is already cached
     * briefly and shared by every admin, so this is cheaper than the page
     * reload it replaces.
     */
    public function feed(Request $request, AdminAlerts $alerts)
    {
        $list = $alerts->for($request->user());

        return response()->json([
            'unread' => $list->reject(fn ($a) => $a['read'])->count(),
            // The shop's day, not UTC's — the toast's "N today".
            'orders' => \App\Support\DateRange::preset('today')->constrain(\App\Models\Order::query())->count(),
            'latestOrder' => $alerts->latestOrderEvent($request->user()),
            'items' => AdminAlerts::present($list),
        ]);
    }

    /** Mark one alert read and continue to whatever it was about. */
    public function read(Request $request, AdminAlerts $alerts)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:120'],
            'url' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->markRead($request, [$data['key']]);

        // The bell marks a row read in the background and navigates itself.
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        // Only ever redirect within this site: `url` is submitted by the
        // browser, and following an arbitrary one would make the admin panel an
        // open redirect.
        $target = $data['url'] ?? null;

        return $target && $this->isOwnHost($target)
            ? redirect()->to($target)
            : back();
    }

    /**
     * Everything read at once. The bell calls this the moment it is opened
     * (owner, 27 Dec 2026: "if I open it, things should be marked, I don't
     * need to mark separately").
     */
    public function readAll(Request $request, AdminAlerts $alerts)
    {
        $this->markRead($request, $alerts->all()->pluck('key')->all());

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }

    /**
     * "Remove this notification": off this admin's list for as long as the
     * alert keeps this key. A lasting problem has a dated key (AdminAlerts::
     * dailyKey), so it is back tomorrow if it is still true.
     */
    public function hide(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:120']]);

        AdminAlertRead::upsert([[
            'user_id' => $request->user()->getKey(),
            'alert_key' => $data['key'],
            'created_at' => now(),
            'hidden_at' => now(),
        ]], ['user_id', 'alert_key'], ['hidden_at']);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /** @param  array<int,string>  $keys */
    protected function markRead(Request $request, array $keys): void
    {
        $rows = collect($keys)->filter()->unique()
            ->map(fn ($key) => [
                'user_id' => $request->user()->getKey(),
                'alert_key' => $key,
                'created_at' => now(),
            ])->all();

        if ($rows === []) {
            return;
        }

        // Re-reading an alert is a no-op rather than a duplicate-key error.
        // The shared list is left alone: who has read what is not in it.
        AdminAlertRead::upsert($rows, ['user_id', 'alert_key'], ['created_at']);
    }

    protected function isOwnHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host === null || $host === parse_url(config('app.url'), PHP_URL_HOST);
    }
}
