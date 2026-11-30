<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TrackVisit;
use App\Support\SessionRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where a shopper's tab uploads its session recording, a few seconds at a
 * time (resources/js/Shared/sessionRecorder.js → SessionRecorder).
 *
 * Only a browser that has already reported in (VisitSeenController) is
 * recorded: the same proof the visit counts ask for, so a scraper never fills
 * the disk. Until then the tab is told to hold its events and try again.
 */
class SessionRecordingController extends Controller
{
    public function store(Request $request, string $uuid, int $seq, SessionRecorder $recorder): Response
    {
        $token = $request->cookie('visitor_token');

        if (! is_string($token) || $token === '' || TrackVisit::isBot($request->userAgent())
            || TrackVisit::fromCrawlerNetwork($request->ip()) || auth('web')->check()) {
            return response()->noContent(SessionRecorder::STOP);
        }

        if (! TrackVisit::confirmed($request, $token)) {
            return response()->noContent(SessionRecorder::NOT_YET);
        }

        $status = $recorder->ingest($token, $uuid, $seq, $request->getContent(), [
            'path' => is_string($request->query('p')) ? $request->query('p') : null,
            'w' => is_numeric($request->query('w')) ? (int) $request->query('w') : null,
            'h' => is_numeric($request->query('h')) ? (int) $request->query('h') : null,
        ]);

        return response()->noContent($status);
    }
}
