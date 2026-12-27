<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Support\Storefront\ProductCardData;
use App\Support\Storefront\SidePop;

/** The pieces in the side pop-up (SidePop.jsx), fetched once the page is quiet. */
class SidePopController extends Controller
{
    public function __invoke()
    {
        abort_unless(SidePop::settings()['enabled'], 404);

        return response()->json(['items' => ProductCardData::collection(SidePop::products())]);
    }
}
