<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The page's stylesheet, scripts and hero picture as `Link` headers, so
 * Cloudflare can send them ahead of the page as 103 Early Hints.
 *
 * Measured 17 Dec 2026 from Dhaka: the app answers in ~50 ms, but every page
 * then travels from Cloudflare's Dhaka edge to the server in Germany and back,
 * ~300 ms in which the phone has nothing to do. The CSS, the scripts and the
 * product photos are already cached at the Dhaka edge. Early Hints (switched
 * on in the zone) replays the last Link headers it saw for a URL the moment a
 * request arrives, so the phone fetches those from Dhaka while the page itself
 * is still on its way. Without Link headers there was nothing to replay — the
 * same list sat only inside the HTML, read once the HTML had arrived.
 *
 * Only full-page HTML loads: an Inertia visit is JSON and renders no Blade, so
 * Vite has nothing preloaded and the hero is not in view data.
 */
class EarlyHintLinks
{
    /** Scripts beyond these few are not worth the header bytes. */
    protected const MAX_SCRIPTS = 6;

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (! $response instanceof Response || ! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        $links = [];

        // The hero first: it is the largest paint on a product page.
        $view = $response->getOriginalContent();
        if ($view instanceof View) {
            $data = $view->getData();
            if (! empty($data['preloadImage'])) {
                $link = '<'.$data['preloadImage'].'>; rel=preload; as=image; fetchpriority=high';
                if (! empty($data['preloadSrcset'])) {
                    $link .= '; imagesrcset="'.str_replace('"', '', $data['preloadSrcset']).'"'
                        .'; imagesizes="'.str_replace('"', '', $data['preloadSizes'] ?? '100vw').'"';
                }
                $links[] = $link;
            }
        }

        $scripts = 0;
        foreach (Vite::preloadedAssets() as $url => $attributes) {
            $isScript = in_array('rel="modulepreload"', $attributes, true);
            if ($isScript && ++$scripts > self::MAX_SCRIPTS) {
                continue;
            }
            $links[] = "<{$url}>; ".implode('; ', $attributes);
        }

        if ($links) {
            $response->headers->set('Link', implode(', ', $links), false);
        }

        return $response;
    }
}
