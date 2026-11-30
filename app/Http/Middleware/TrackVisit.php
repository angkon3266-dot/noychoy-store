<?php

namespace App\Http\Middleware;

use App\Models\Visit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * First-party traffic tracking for the storefront: gives every browser a
 * long-lived visitor_token cookie and logs one row per pageview. Deliberately
 * stores no IP address — the token is an anonymous id, nothing more.
 */
class TrackVisit
{
    /**
     * Crawlers we never want inflating the visitor count.
     *
     * Public since 2026-09-17: the Meta server events use the same list to
     * decide what is not a shopper (MetaTrackingService), so the dashboard and
     * the ad data can never disagree about who counts as a person. Add to it
     * here, once, rather than in a copy.
     *
     * "bot" is matched as a word, not as three letters anywhere. The bare
     * substring took every Cubot phone for a crawler — "CUBOT_X30 Build/…" is
     * an Android handset's model name — so in the Facebook and Instagram
     * in-app browsers every product view, add and checkout from one was
     * dropped before it reached Meta, and its visits never reached the
     * dashboard. A crawler names itself with "bot" either at the start of a
     * token (Mail.RU_Bot, /bot.html) or at the end of one (Googlebot/,
     * AhrefsBot/, PetalBot;, DuckDuckBot-Https, Slackbot-LinkExpanding). Cubot
     * ends a token too, so it is excluded by name; a model with "bot" buried
     * inside a longer word matches neither half.
     *
     * WhatsApp and Viber fetch link previews under the app's own name, so
     * those two are anchored to the start of the string. Any browser a shopper
     * opens a shared link in sends Mozilla/5.0 first, and is not caught.
     *
     * A user agent that is nothing but "Mozilla/5.0 (compatible; Name/1.0)"
     * is a script: every browser names its engine (AppleWebKit, Gecko) after
     * the brackets. "LeadGenCheck/1.0" came in that shape on 2026-09-28 —
     * a hundred product pages in an hour from one address, each a server
     * ViewContent with a fresh visitor, which is what Meta's "client IP
     * associated with multiple users" diagnostic reports. MSIE is spared by
     * name; it is the one browser that used the shape.
     *
     * "[ip:93.41.125.186]" on the end of an otherwise ordinary Chrome string
     * is a scraping proxy stamping its exit address — 248 product pages in
     * September, 79 of them in one hour from one address. No browser writes it.
     */
    public const BOT_PATTERN = '/(?<![a-z])bot|(?<!cu)bot(?![a-z])|^WhatsApp\/|^Viber\/|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|headless|lighthouse|pingdom|uptime|^Mozilla\/5\.0 \(compatible; (?!MSIE)[^)]*\)$|\[ip:/i';

    /** Set on a request whose visitor token was minted just now, not sent by the browser. */
    public const FRESH = 'visitor.fresh';

    /** Whether a user agent is one of the crawlers above. */
    public static function isBot(?string $userAgent): bool
    {
        return (bool) preg_match(self::BOT_PATTERN, (string) $userAgent);
    }

    /**
     * Networks whose requests are the platforms' own fetchers, whatever user
     * agent they send.
     *
     * Found 2026-11-30 in the access log behind an inflated Direct count:
     * Meta's crawler (2a03:2880::, checking catalogue and ad pages) and
     * Google's and Bing's renderers all arrive under an ordinary Chrome user
     * agent, so the pattern above never sees them. Ranges are the companies'
     * published crawler blocks — Meta AS32934's crawler space, Googlebot's
     * 66.249.64.0/19 and Bingbot's — not their whole networks: a shopper on
     * an office connection is never in them.
     */
    public const CRAWLER_NETWORKS = [
        // Meta
        '2a03:2880::/32', '69.171.224.0/19', '69.63.176.0/20', '66.220.144.0/20', '173.252.64.0/18', '31.13.24.0/21',
        // Google
        '66.249.64.0/19',
        // Bing
        '157.55.39.0/24', '207.46.13.0/24', '40.77.167.0/24', '52.167.144.0/24',
    ];

    /** Whether an address sits in one of the crawler networks above. */
    public static function fromCrawlerNetwork(?string $ip): bool
    {
        return filled($ip) && IpUtils::checkIp((string) $ip, self::CRAWLER_NETWORKS);
    }

    /**
     * Whether this browser has proved it is one: it ran the page's script and
     * reported in ({@see \App\Http\Controllers\Shop\VisitSeenController}),
     * which handed it Visit::SEEN_COOKIE bound to its own visitor token.
     *
     * Scrapers and scanners keep no cookies and run no script, so without
     * this every request they made was a brand-new "Direct" visitor — 2,500
     * of the 2,600 Direct visitors in the fortnight to 2026-11-30 saw one
     * page and were never seen again, 110 of them in a single minute.
     */
    public static function confirmed(Request $request, ?string $token = null): bool
    {
        $token ??= $request->cookie('visitor_token');
        $seen = $request->cookie(Visit::SEEN_COOKIE);

        return is_string($token) && $token !== '' && is_string($seen) && hash_equals($token, $seen);
    }

    public function handle(Request $request, Closure $next)
    {
        $token = $request->cookie('visitor_token');
        $fresh = blank($token);
        if ($fresh) {
            $token = Str::random(40);
            // 2-year cookie so returning visitors are recognised as one person.
            Cookie::queue(cookie('visitor_token', $token, 60 * 24 * 730));

            // The queued cookie isn't readable until the next request, so
            // publish it on this one too. Meta's external_id is derived from
            // this token, and a landing page is exactly where an ad click ends
            // up — without this the first (most attributable) event of the
            // journey would be the one event carrying no external_id.
            $request->cookies->set('visitor_token', $token);
            $request->attributes->set(self::FRESH, true);
        }

        if ($this->shouldTrack($request)) {
            $product = $request->route('product');
            $payload = [
                'visitor_token' => $token,
                'product_id' => is_object($product) ? ($product->id ?? null) : null,
            ];
            $type = $product ? 'product' : 'page';

            // A browser that has not yet proved itself has its pageviews held
            // until it reports in, and a client that never does (no script,
            // no cookies) is never counted.
            $confirmed = self::confirmed($request, $token);

            // After the response is flushed, not before the controller runs:
            // this INSERT used to sit on the critical path of every pageview,
            // ahead of the HTML, for a number only the dashboard ever reads.
            app()->terminating(fn () => $confirmed
                ? Visit::record($type, $payload)
                : Visit::hold($type, $payload));
        }

        return $next($request);
    }

    protected function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->wantsJson()) {
            return false;
        }
        // An Inertia visit is a page the shopper opened, even though it comes
        // as XHR: the storefront is React, so every page after the first hard
        // load arrives this way. Skipping all ajax (as before 2026-11-30) kept
        // only landing pages, so product views opened from the homepage or a
        // collection never counted and the funnel's "viewed" step sat below
        // "added to cart". A partial reload (a filter, a refreshed total) or a
        // hover prefetch is not a new page, and other XHR is not a page at all.
        if ($request->ajax() && (! $request->header('X-Inertia')
            || $request->header('X-Inertia-Partial-Component')
            || $request->header('Purpose') === 'prefetch'
            || $request->header('Sec-Purpose') === 'prefetch')) {
            return false;
        }
        // Admin, auth flows, and machine endpoints aren't customer traffic.
        if ($request->is('admin', 'admin/*', 'login', 'register', 'webhooks/*', 'feed/*', 'sitemap.xml', 'robots.txt', 'up', 'site.webmanifest')) {
            return false;
        }
        if (auth('web')->check()) {
            return false;   // the shop owner browsing their own store
        }

        return ! self::isBot($request->userAgent()) && ! self::fromCrawlerNetwork($request->ip());
    }
}
