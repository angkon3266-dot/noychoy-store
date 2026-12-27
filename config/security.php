<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Force HTTPS
    |--------------------------------------------------------------------------
    |
    | The site sits behind Cloudflare, which forwards the *visitor's* original
    | scheme in X-Forwarded-Proto. bootstrap/app.php trusts Cloudflare's ranges,
    | so $request->isSecure() reports what the visitor used — not the scheme of
    | the Cloudflare→origin hop. That distinction is what makes this loop-proof:
    | under Flexible SSL the origin leg is plain HTTP by design, and a naive
    | $_SERVER['HTTPS'] check would redirect forever.
    |
    | Cloudflare's own "Always Use HTTPS" should also be on; this is the origin
    | -side backstop for requests that reach the server another way.
    |
    */

    'https' => [
        'redirect' => (bool) env('FORCE_HTTPS', env('APP_ENV') === 'production'),

        // Paths that must answer on whatever scheme they were called with.
        // Uptime probes and courier/Meta webhooks are the usual candidates —
        // a redirect turns a monitor green-light into a 301 it may not follow.
        'except' => array_filter(explode(',', (string) env('FORCE_HTTPS_EXCEPT', 'up'))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Response headers
    |--------------------------------------------------------------------------
    |
    | Strict-Transport-Security is sent from here since 27 Dec 2026. It used to
    | be left to Cloudflare, but the live site was checked that day and no page
    | carried it: a visitor on shared Wi-Fi could be handed the plain-http site
    | once and have her session read. Six months, this host only — the mail
    | and webmail names are not behind Cloudflare, so no includeSubDomains.
    | Production only (browsers ignore it over plain http anyway); set
    | HSTS_MAX_AGE=0 to switch it off, and do that first if HSTS is ever turned
    | on at the edge, because two of these on one response is worse than one.
    |
    */

    'headers' => [
        'Strict-Transport-Security' => ($hsts = (int) env('HSTS_MAX_AGE', env('APP_ENV') === 'production' ? 15552000 : 0)) > 0
            ? 'max-age='.$hsts
            : null,

        'X-Content-Type-Options' => 'nosniff',

        // The storefront is never framed by a third party, and the admin least
        // of all. CSP frame-ancestors below says the same thing for modern
        // browsers; this covers the ones that only read the old header.
        'X-Frame-Options' => 'SAMEORIGIN',

        // Send the full URL to ourselves, origin-only to other HTTPS sites,
        // nothing at all when downgrading. Keeps Meta/Google attribution
        // working — they only need the origin — without leaking cart or
        // account paths into someone else's analytics.
        'Referrer-Policy' => 'strict-origin-when-cross-origin',

        // Only features the site genuinely never uses are switched off. The
        // ones the video embeds rely on — autoplay, fullscreen, encrypted-media,
        // picture-in-picture, gyroscope, accelerometer — are left untouched on
        // purpose, so listing a product video keeps behaving exactly as it does
        // now. Add to this list only after checking nothing calls the API.
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), midi=(), serial=()',
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Every host below is here because something in this application actually
    | loads it — the inventory is in the comments so the next person can tell
    | what is still needed. Anything not listed is blocked, which is the point:
    | an injected <script src="evil.example"> stops being an option.
    |
    | 'unsafe-inline' and 'unsafe-eval' on script-src are not an oversight.
    | Alpine evaluates its x-* expressions with new Function(), and the Pixel
    | loader, Alpine component data and push-subscription code are all inline
    | in Blade. Removing either would take a nonce pass over every view and a
    | switch to Alpine's CSP build — a rewrite, not a hardening step. What the
    | policy still buys with them in place is real: no third-party script host,
    | no <object>/<embed>, no <base> takeover, no form posting off-site (bar
    | the Pixel's own endpoint, see form-action), no framing by anyone else.
    |
    */

    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', true),

        // Send Content-Security-Policy-Report-Only instead of the enforcing
        // header. Violations show in the browser console and nothing breaks —
        // the way to trial a change on live traffic before committing to it.
        'report_only' => (bool) env('CSP_REPORT_ONLY', false),

        'directives' => [
            'default-src' => ["'self'"],

            'script-src' => [
                "'self'",
                "'unsafe-inline'",              // inline Blade <script> blocks
                "'unsafe-eval'",                // Alpine's expression evaluator
                'https://connect.facebook.net', // Meta Pixel (fbevents.js)
                'https://www.googletagmanager.com', // Google tag (gtag.js)
                // An Ads conversion is not delivered by gtag.js itself: it
                // injects a further <script> from one of these. Allowing them
                // in connect-src alone is not enough, and the block is silent.
                'https://googleads.g.doubleclick.net',
                'https://www.googleadservices.com',
            ],

            'style-src' => [
                "'self'",
                "'unsafe-inline'",              // Blade style="" and theme CSS vars
            ],

            // Brand fonts are self-hosted by the Vite build (see vite.config.js)
            // or uploaded by the admin — never fetched from a third party, so
            // 'self' is the whole list.
            'font-src' => [
                "'self'",
                'data:',
            ],

            // Product photography can be a remote URL (ProductImage::url passes
            // http/https paths straight through), Meta's <noscript> pixel is an
            // image, YouTube thumbnails come from i.ytimg.com, and the admin
            // previews uploads from blob:/data: before they are saved. Naming
            // hosts here would break the next merchant who pastes a CDN link,
            // so images are allowed over HTTPS generally — the weakest of the
            // directives, and also the least useful to an attacker.
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],

            'media-src' => ["'self'", 'data:', 'blob:'],

            // Every host a fired event actually leaves through. gtag.js is
            // loaded from googletagmanager, but it does NOT report there: GA4
            // hits go to google-analytics/analytics.google.com, an Ads
            // conversion to google.com (and the visitor's country domain), and
            // remarketing to doubleclick. Miss one and the tag loads, the page
            // looks healthy, and that half of the reporting is silently empty.
            'connect-src' => [
                "'self'",
                'https://www.facebook.com',     // Pixel event delivery
                'https://connect.facebook.net',
                'https://www.googletagmanager.com',
                'https://www.google-analytics.com', // GA4 measurement
                'https://analytics.google.com',
                'https://stats.g.doubleclick.net',
                'https://www.google.com',          // Ads conversion ping
                'https://google.com',              // the tag's consent-mode "ccm" conversion ping (bare host; blocked until 16 Dec 2026)
                'https://googleads.g.doubleclick.net', // remarketing audiences
                'https://ad.doubleclick.net',
                'https://www.googleadservices.com',
                'https://www.google.com.bd',       // conversions ping the visitor's country domain
                'https://ipv6.icanhazip.com',      // the browser's own IPv6 for CAPI (config/meta.php ip6_lookup_url)
            ],

            'frame-src' => [
                "'self'",
                'https://www.youtube.com',      // product / home-block videos
                'https://www.youtube-nocookie.com',
                'https://player.vimeo.com',
                'https://www.facebook.com',     // Pixel's POST lands in a hidden iframe — see form-action
            ],

            'worker-src' => ["'self'", 'blob:'], // service worker (push + PWA)

            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],

            // The Meta Pixel's other delivery route. fbevents.js sends an event
            // as an image GET only while its URL stays under 2,048 characters;
            // past that, on Chrome, it submits a hidden <form> into a hidden
            // <iframe> pointed at www.facebook.com/tr/ — so it needs this and
            // frame-src, not connect-src. What the script adds by itself (48
            // `expv2[n]` experiment flags, plus the page's title, description
            // and structured data) puts every event at 2,700-3,600 characters.
            // With 'self' alone here, each Chrome visitor's PageView,
            // ViewContent, AddToCart and Purchase was dropped in the browser
            // while the script loaded, the page looked healthy and CAPI kept
            // reporting (found 2026-09-27).
            'form-action' => ["'self'", 'https://www.facebook.com'],
            'frame-ancestors' => ["'self'"],
        ],

        // Hosts to append to script-src, connect-src, frame-src and img-src
        // without touching this file — for a live-chat widget, a TikTok pixel,
        // or anything a merchant pastes into a custom HTML block. Space
        // separated, e.g. CSP_EXTRA_HOSTS="https://static.tawk.to https://*.tawk.to"
        'extra_hosts' => array_values(array_filter(
            preg_split('/\s+/', (string) env('CSP_EXTRA_HOSTS', '')) ?: []
        )),

        // Upgrade any stray http:// subresource to https:// rather than letting
        // the browser block it as mixed content. Off if a legacy remote image
        // host genuinely has no TLS. Defaults off outside production: on a
        // plain-http localhost the browser would upgrade followed redirects
        // (e.g. Inertia PATCH → 303 → GET) to https:// and hit a closed port.
        'upgrade_insecure_requests' => (bool) env('CSP_UPGRADE_INSECURE', env('APP_ENV') === 'production'),
    ],
];
