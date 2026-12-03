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
    /** Pictures and a featured piece for the desktop mega-menu. */
    public function menuVisuals(): JsonResponse
    {
        // Private: a signed-in member's featured card carries their price.
        return response()->json(MenuVisuals::forMenu(site_menu()))
            ->header('Cache-Control', 'private, max-age=60');
    }

    /** Real orders from the past week, for the "just purchased" pop-up. */
    public function recentPurchases(): JsonResponse
    {
        return response()->json(['items' => RecentPurchases::list()])
            ->header('Cache-Control', 'private, max-age=120');
    }
}
