<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use App\Support\MascotGift;

/**
 * The girl hands over her gift. Always 200 with `ok`, so the page can tell a
 * refusal from a failure (fetchJson throws on anything else).
 */
class MascotGiftController extends Controller
{
    /** Free delivery, when she makes it so (Support/MascotDelivery). */
    public function delivery(\App\Support\MascotDelivery $delivery): \Illuminate\Http\JsonResponse
    {
        return response()->json($delivery->claim());
    }

    /** The pieces she holds up, one at a time (Support/MascotPicks). The same for every shopper but a member's price. */
    public function picks(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['items' => \App\Support\MascotPicks::cards()])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** The best sellers she hauls up on her rope when she is tapped (Support/MascotPicks::bestIds). */
    public function best(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['items' => \App\Support\MascotPicks::cards(\App\Support\MascotPicks::bestIds())])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** Her tip for a good swing (Support/MascotGift::tip). */
    public function tip(CartService $cart, MascotGift $gift): \Illuminate\Http\JsonResponse
    {
        return response()->json($gift->tip($cart));
    }

    /** Her fine for being pulled down (Support/MascotGift::fine). */
    public function fine(CartService $cart, MascotGift $gift): \Illuminate\Http\JsonResponse
    {
        return response()->json($gift->fine($cart));
    }

    public function __invoke(CartService $cart, MascotGift $gift)
    {
        return response()->json($gift->claim($cart));
    }
}
