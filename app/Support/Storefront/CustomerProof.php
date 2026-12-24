<?php

namespace App\Support\Storefront;

use App\Models\Customer;
use App\Models\Order;
use App\Support\BdPlaces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Who already buys here, shown on the checkout (owner, 2026-12-24: shoppers
 * reach the checkout and leave without typing anything).
 *
 * Counted, never typed in. Every figure moves by itself as orders come in:
 *
 * - served: buyers on this site plus the customer list brought over from the
 *   old one, rounded DOWN to the last fifty ("850+").
 * - repeat: of the people who have bought on this site, the share who had
 *   bought from us before, here or on the old site.
 * - zones: where this site's buyers live, by the address of their latest
 *   order. The old list came without addresses, so it is not in these.
 *
 * Cancelled, returned, partial and held orders never count (Order::NOT_SALES).
 */
class CustomerProof
{
    public const CACHE_KEY = 'storefront:customer-proof';

    /** The day the old site's customers were imported: names and numbers only. */
    public const OLD_SITE_IMPORT = '2026-07-28';

    /** Fewer buyers than this and a percentage says nothing. */
    public const MIN_BUYERS = 50;

    /** In the order shown. Label => [BdPlaces areas, a premium area]. */
    public const ZONES = [
        'Gulshan & Bashundhara' => [['Gulshan', 'Bashundhara'], true],
        'Banani' => [['Banani'], true],
        'Uttara' => [['Uttara'], true],
        'Dhanmondi' => [['Dhanmondi'], true],
        'Mirpur' => [['Mirpur'], false],
    ];

    /** @return array{served:int, repeat:int, zones:list<array{label:string, pct:int, premium:bool}>}|null */
    public static function forCheckout(): ?array
    {
        // Wrapped, so "not enough buyers yet" is cached as well.
        return Cache::remember(self::CACHE_KEY, 3600, fn () => ['proof' => self::build()])['proof'];
    }

    public static function build(): ?array
    {
        $buyers = Customer::where('total_orders', '>', 0)->count();
        if ($buyers < self::MIN_BUYERS) {
            return null;
        }

        $old = fn (Builder $q) => $q->whereBetween('created_at', [self::OLD_SITE_IMPORT.' 00:00:00', self::OLD_SITE_IMPORT.' 23:59:59']);
        $served = Customer::where(fn ($q) => $q->where('total_orders', '>', 0)->orWhere($old))->count();
        $repeat = Customer::where('total_orders', '>', 0)
            ->where(fn ($q) => $q->where('total_orders', '>', 1)->orWhere($old))->count();

        return [
            'served' => intdiv($served, 50) * 50,
            'repeat' => (int) round($repeat / $buyers * 100),
            'zones' => self::zones(),
        ];
    }

    /** @return list<array{label:string, pct:int, premium:bool}> */
    protected static function zones(): array
    {
        // One place per buyer: her latest order's.
        $places = Order::query()
            ->whereNotIn('status', Order::NOT_SALES)
            ->whereNotNull('customer_phone')
            ->oldest('id')
            ->get(['id', 'customer_phone', 'shipping_address', 'area', 'city', 'district', 'is_inside_dhaka'])
            ->keyBy('customer_phone')
            ->map(fn ($o) => BdPlaces::locate(
                trim("{$o->shipping_address} {$o->area} {$o->city} {$o->district}"),
                $o->is_inside_dhaka,
            ));

        if ($places->isEmpty()) {
            return [];
        }

        $pct = fn (int $n) => (int) round($n / $places->count() * 100);
        $zones = [];
        foreach (self::ZONES as $label => [$areas, $premium]) {
            $zones[] = ['label' => $label, 'pct' => $pct($places->whereIn('place', $areas)->count()), 'premium' => $premium];
        }
        $zones[] = ['label' => 'Outside Dhaka', 'pct' => $pct($places->where('region', 'outside')->count()), 'premium' => false];

        return array_values(array_filter($zones, fn ($z) => $z['pct'] > 0));
    }
}
