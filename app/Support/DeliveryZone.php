<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The checkout's "Delivery zone" picker — Admin → Settings, on unless the
 * owner turns it off (owner, 2026-12-16).
 *
 * On: the customer picks Inside / Outside Dhaka and pays that zone's rate.
 * Off: the picker is hidden and every order pays one flat delivery charge
 * (FLAT_SETTING, falling back to the inside-Dhaka rate when left blank), just
 * added to the total. The zone itself still travels with the order, inferred
 * from the address, so the courier booking and reports keep working.
 *
 * Every place that turns a zone into taka goes through rate(), so the cart,
 * the checkout page, the order and the chat assistant can never disagree.
 */
final class DeliveryZone
{
    public const SETTING = 'shipping_zone_picker';

    public const FLAT_SETTING = 'shipping_flat';

    public static function enabled(): bool
    {
        return (bool) Setting::get(self::SETTING, true);
    }

    public static function inside(): float
    {
        return (float) Setting::get('shipping_inside', config('store.shipping.inside_dhaka'));
    }

    public static function outside(): float
    {
        return (float) Setting::get('shipping_outside', config('store.shipping.outside_dhaka'));
    }

    /** The one charge used while the picker is off. */
    public static function flat(): float
    {
        $flat = Setting::get(self::FLAT_SETTING);

        return ($flat === null || $flat === '') ? self::inside() : (float) $flat;
    }

    /** What delivery to this zone costs, before any free-delivery rule. */
    public static function rate(bool $insideDhaka): float
    {
        if (! self::enabled()) {
            return self::flat();
        }

        return $insideDhaka ? self::inside() : self::outside();
    }
}
