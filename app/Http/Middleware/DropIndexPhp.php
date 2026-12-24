<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /index.php/shop is /shop: send the first to the second.
 *
 * The front controller answers both, and a page opened through index.php built
 * every one of its own links, its canonical included, with index.php in them.
 * One stray link was a complete second copy of the shop, and Bing had listed it
 * (25 Dec 2026).
 *
 * Reads only: a POST would lose its body on a redirect, and a webhook
 * registered under such an address must keep working.
 */
class DropIndexPhp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodCacheable()
            && preg_match('#^/index\.php(?=/|\?|$)#', $request->getRequestUri())) {
            $rest = ltrim(substr($request->getRequestUri(), strlen('/index.php')), '/');

            return redirect()->away($request->getSchemeAndHttpHost().'/'.$rest, 301);
        }

        return $next($request);
    }
}
