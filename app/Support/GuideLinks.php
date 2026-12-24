<?php

namespace App\Support;

use App\Models\Guide;

/** Whether /guides has anything on it, asked once per request by the chrome. */
class GuideLinks
{
    public static function any(): bool
    {
        // Every page asks, and a deploy swaps the code in before it creates the
        // table: a missing table is "no guides", not a broken shop.
        return once(fn () => (bool) rescue(fn () => Guide::published()->exists(), false, report: false));
    }
}
