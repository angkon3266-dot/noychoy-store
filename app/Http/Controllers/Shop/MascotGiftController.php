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
    public function __invoke(CartService $cart, MascotGift $gift)
    {
        return response()->json($gift->claim($cart));
    }
}
