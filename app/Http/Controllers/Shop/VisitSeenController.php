<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Middleware\TrackVisit;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;

/**
 * Where a page's script reports that a real browser loaded it
 * (partials/visit-seen).
 *
 * Until it does, TrackVisit holds that browser's pageviews and Meta's
 * landing-page events wait (SendDeferredBrowserEvent). Reaching here takes
 * what scrapers and scanners lack: a script that runs, and the visitor and
 * session cookies the page set (the CSRF check needs the session).
 *
 * Nothing here is trusted beyond that. A visitor who forges a report only
 * gets their own pageviews counted, which is what a browser does anyway.
 */
class VisitSeenController extends Controller
{
    public function store(Request $request): Response
    {
        $token = $request->cookie('visitor_token');
        $response = response()->noContent();

        // A token TrackVisit minted on this very request is not one the
        // browser kept from the page it is reporting for.
        if (! is_string($token) || $token === '' || $request->attributes->get(TrackVisit::FRESH)
            || TrackVisit::fromCrawlerNetwork($request->ip())) {
            return $response;
        }

        Visit::confirm($token);

        if (! TrackVisit::confirmed($request, $token)) {
            // Readable by script (httpOnly off) so the page stops reporting;
            // encrypted, so its value cannot be made up. As long-lived as the
            // visitor token itself.
            Cookie::queue(cookie(Visit::SEEN_COOKIE, $token, 60 * 24 * 730, httpOnly: false));
        }

        return $response;
    }
}
