<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Support\Storefront\MenuVisuals;
use App\Support\Storefront\RecentPurchases;
use Illuminate\Http\JsonResponse;

/**
 * Small JSON feeds the storefront chrome fetches after the page has loaded,
 * so the page itself never waits for them.
 */
class ChromeFeedController extends Controller
{
    /**
     * Bing listed /recent-purchases, shoppers' first names and all, as a page
     * (25 Dec 2026). A header, not robots.txt: a crawler kept out never learns
     * the address is not to be listed.
     */
    private const NOT_A_PAGE = ['X-Robots-Tag' => 'noindex'];

    /** Pictures and a featured piece for the desktop mega-menu. */
    public function menuVisuals(): JsonResponse
    {
        // Private: a signed-in member's featured card carries their price.
        return response()->json(MenuVisuals::forMenu(site_menu()))
            ->withHeaders(['Cache-Control' => 'private, max-age=60'] + self::NOT_A_PAGE);
    }

    /** Real orders from the past week, for the "just purchased" pop-up. */
    public function recentPurchases(): JsonResponse
    {
        return response()->json(['items' => RecentPurchases::list()])
            ->withHeaders(['Cache-Control' => 'private, max-age=120'] + self::NOT_A_PAGE);
    }
}
