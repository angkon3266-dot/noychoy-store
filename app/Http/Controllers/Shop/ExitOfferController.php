<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use App\Support\ExitOffer;

/**
 * Claim the checkout's last-chance offer. Always 200 with `ok`, so the page
 * can say why a claim was refused (fetchJson throws on anything else).
 */
class ExitOfferController extends Controller
{
    public function __invoke(CartService $cart, ExitOffer $offer)
    {
        return response()->json($offer->claim($cart));
    }
}
