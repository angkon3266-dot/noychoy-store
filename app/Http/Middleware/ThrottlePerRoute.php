<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * The `throttle` alias, with one counter per route instead of one per visitor.
 *
 * Laravel keys a plain `throttle:N,M` on the visitor alone (user id, or
 * domain + IP), so every throttled route shares a single counter and each
 * route only sets how high that shared count may go before it refuses. On
 * 3 Dec 2026 a shopper's own session-recording uploads (throttle:600,1),
 * page-seen ping, buy-now and two lead captures came to ten hits in under a
 * minute, and Place order (throttle:10,1) answered 429 — she left without
 * ordering. Carrier NAT puts many shoppers behind one address, which makes
 * the shared count climb faster still.
 *
 * Adding the route to the key gives each route its own allowance, which is
 * what every `throttle:N,M` in routes/ was written to mean. Named limiters
 * (throttle:otp, throttle:login, …) build their own keys and are unaffected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $scope = $route
            ? ($route->getName() ?? implode('|', $route->methods()).' '.$route->uri())
            : '';

        return sha1($scope.'|'.parent::resolveRequestSignature($request));
    }
}
