<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\Setting;

/**
 * The VAT Meta adds on top of every ad bill (owner, 2026-12-17). Meta reports
 * spend before VAT, but the card is charged spend + 15%, so every profit,
 * cost-per-order and return figure on the Ads page and dashboard is worked out
 * on the VAT-inclusive cost. The same rate is used for the daily
 * "Facebook / Instagram ads" rows written into Expenses.
 *
 * Settable as the `ads_vat_rate` setting; defaults to Bangladesh's standard
 * rate, the one on Meta's invoices.
 */
final class AdVat
{
    public static function rate(): float
    {
        $rate = Setting::get('ads_vat_rate');

        return is_numeric($rate) && (float) $rate >= 0 ? (float) $rate : (float) Expense::DEFAULT_VAT_RATE;
    }

    /** The VAT on a pre-VAT spend. */
    public static function on(float $spend): float
    {
        return Expense::vatOn($spend, self::rate());
    }

    /** What the spend really costs: Meta's figure plus VAT. */
    public static function gross(float $spend): float
    {
        return round($spend + self::on($spend), 2);
    }
}
