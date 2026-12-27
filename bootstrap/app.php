<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CaptureMetaClickId;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MetaSecurityGate;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SendMetaPageView;
use App\Http\Middleware\ThrottlePerRoute;
use App\Http\Middleware\TrackVisit;
use App\Support\MetaIdentity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Token-authenticated API + MCP. Registered outside the `web` group
            // on purpose: no session, no cookies, no CSRF token to fetch — the
            // callers are scripts and agents, not browsers.
            Route::group([], base_path('routes/api.php'));

            // OAuth for claude.ai's custom connector: discovery + token are
            // session-free; the consent screen opts into `web` itself.
            Route::group([], base_path('routes/oauth.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'meta.gate' => MetaSecurityGate::class,
            'api.token' => AuthenticateApiToken::class,
            // One rate-limit counter per route, not one per visitor shared by
            // every throttled route (ThrottlePerRoute says why).
            'throttle' => ThrottlePerRoute::class,
        ]);

        // _fbp and _fbc are written by Meta's pixel.js in the browser, in plain
        // text. EncryptCookies decrypts every cookie in the web group and nulls
        // the ones it can't, so without this exemption the server read null and
        // the Conversions API sent no fbp/fbc at all — which is what Events
        // Manager was reporting as "your server is not sending Click ID (fbc)".
        // Exempting them also keeps the _fbc this app writes readable by the
        // Pixel, so browser and server agree on one value.
        $middleware->encryptCookies(except: [
            MetaIdentity::FBP_COOKIE,
            MetaIdentity::FBC_COOKIE,
            MetaIdentity::IP6_COOKIE,
        ]);

        // First-party storefront traffic tracking (dashboard visitors + funnel),
        // then the Meta click id (?fbclid= → _fbc) so later events in the same
        // journey can still be attributed to the ad that started it.
        $middleware->web(prepend: [
            // First of all, so a duplicate address is never counted as a visit.
            \App\Http\Middleware\DropIndexPhp::class,
        ], append: [
            // A shopper sees her own order even while it is held for approval;
            // the back office does not. First, so every later one agrees.
            \App\Http\Middleware\ShopperSeesHeldOrders::class,
            TrackVisit::class,
            CaptureMetaClickId::class,
            // The page's PageView id for the Pixel, and its server copy once
            // the response is out. Ahead of the Inertia share, which hands
            // the id to React.
            SendMetaPageView::class,
            // ?ref=CODE → the inviter's cookie (encrypted, httpOnly), before
            // the Inertia share so the register page can name the inviter.
            \App\Http\Middleware\CaptureReferral::class,
            HandleInertiaRequests::class,
            // Link headers for Cloudflare Early Hints, read off the rendered page.
            \App\Http\Middleware\EarlyHintLinks::class,
        ]);

        // External webhooks post without a CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // The site sits behind Cloudflare, so PHP's REMOTE_ADDR is a Cloudflare
        // edge IP. Without trusting those proxies, every visitor shares one
        // rate-limit bucket (throttle:5,1 on checkout 429'd real customers) and
        // logs/Meta CAPI receive edge IPs. Trusting only Cloudflare's published
        // ranges keeps X-Forwarded-For unspoofable for direct-to-origin
        // requests. Source: https://www.cloudflare.com/ips/
        $middleware->trustProxies(at: [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ], headers: Request::HEADER_X_FORWARDED_FOR
            // X-Forwarded-Host is not trusted (27 Dec 2026): Cloudflare never
            // sends it, so the only thing it could ever carry is a host name
            // somebody made up, and that name would end up in every link the
            // page builds. The site's host is the Host header and APP_URL.
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        // Appended, never prepended: the global stack starts with TrustProxies,
        // and ForceHttps must run after it or $request->isSecure() would read
        // the Cloudflare→origin hop instead of the visitor's scheme and send
        // every HTTPS visitor into a redirect loop. SecurityHeaders sits in the
        // global stack so error and non-web responses are covered too.
        $middleware->append([
            ForceHttps::class,
            SecurityHeaders::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->is('admin', 'admin/*')
                ? route('admin.login')
                : route('customer.login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Answer in the format the caller asked for. Restricting this to api/*
        // (the skeleton default) meant a failed AJAX call anywhere else — the
        // admin's inline price edit, thank-you card messages, push subscribe —
        // came back as an HTML redirect the JavaScript couldn't read, so the
        // UI could only say "not saved" instead of naming the problem.
        //
        // Browsers posting normal forms send Accept: text/html and are
        // unaffected: they still get the redirect-with-errors they expect.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A storefront form refused by its rate limit goes back to the page
        // it came from with a message, rather than Inertia's modal around a
        // bare "429 Too Many Requests" page that tells a shopper nothing and
        // has no way back to her filled-in checkout (3 Dec 2026).
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->header('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }
            $wait = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 5));

            return back()->withErrors([
                'throttle' => "Too many tries in a short time. Please wait {$wait} seconds and try again.",
            ]);
        });

        // A link inside the shop that leads nowhere (or to a page being
        // updated) is opened as a whole page, so the shopper lands on the
        // shop's own error page (resources/views/errors) instead of seeing it
        // squeezed into Inertia's pop-up over the page she was on. Only for
        // page visits: a failed save keeps its pop-up, so a form she has
        // filled in is still underneath it. Left alone with APP_DEBUG on,
        // where the pop-up carries the stack trace a developer wants.
        $exceptions->respond(function ($response, \Throwable $e, Request $request) {
            if (config('app.debug') || ! $request->header('X-Inertia') || ! $request->isMethod('GET')) {
                return $response;
            }

            return in_array($response->getStatusCode(), [403, 404, 503], true)
                ? \Inertia\Inertia::location($request->fullUrl())
                : $response;
        });
    })->create();
