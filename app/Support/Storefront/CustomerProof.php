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
 * Every figure moves by itself as orders come in:
 *
 * - served: the owner's own total from the old site's records (SERVED_BASE)
 *   plus everyone who first bought here after that day, rounded DOWN to the
 *   last fifty ("1100+"). This database alone counts 856 on that day: only
 *   part of the old customer list was ever imported.
 * - repeat: of the people who have bought on this site, the share who had
 *   bought from us before, here or on the old site.
 * - zones: where this site's buyers live, by the address of their latest
 *   order. The old list came without addresses, so it is not in these.
 *
 * Cancelled, returned, partial and held orders never count (Order::NOT_SALES).
 */
class CustomerProof
{
    public const CACHE_KEY = 'storefront:customer-proof:4';

    /** The day the old site's customers were imported: names and numbers only. */
    public const OLD_SITE_IMPORT = '2026-07-28';

    /** Customers served, old site included, as given by the owner on 24 Dec 2026. */
    public const SERVED_BASE = 1100;

    /** Midnight in Dhaka after that day, in UTC as the table stores it. */
    public const SERVED_BASE_UNTIL = '2026-12-24 18:00:00';

    /** Fewer buyers than this and a percentage says nothing. */
    public const MIN_BUYERS = 50;

    /**
     * In the order shown. Label => [BdPlaces areas, a premium area]. Gulshan and
     * Banani are one bar with the neighbourhoods around them (owner,
     * 2026-12-24), so the label says "area".
     */
    public const ZONES = [
        'Gulshan & Banani area' => [['Gulshan', 'Banani', 'Bashundhara', 'Badda', 'Baridhara', 'Mohakhali', 'Aftabnagar'], true],
        'Uttara, Dhanmondi & Mirpur' => [['Uttara', 'Dhanmondi', 'Mirpur'], true],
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
        $served = self::SERVED_BASE + Customer::where('total_orders', '>', 0)
            ->where('created_at', '>=', self::SERVED_BASE_UNTIL)->count();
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
            ))
            ->where('region', '!=', 'unknown');

        if ($places->isEmpty()) {
            return [];
        }

        $counts = [];
        foreach (self::ZONES as $label => [$areas]) {
            $counts[$label] = $places->whereIn('place', $areas)->count();
        }
        $outside = $places->where('region', 'outside')->count();
        // Everyone else in the city, including a Dhaka address that names no
        // area, so the list covers every buyer.
        $counts['Other Dhaka areas'] = $places->count() - $outside - array_sum($counts);
        $counts['Outside Dhaka'] = $outside;

        $zones = [];
        foreach (self::percentages($counts) as $label => $pct) {
            if ($pct > 0) {
                $zones[] = ['label' => $label, 'pct' => $pct, 'premium' => self::ZONES[$label][1] ?? false];
            }
        }

        return $zones;
    }

    /**
     * Whole percentages that add up to exactly 100 (owner, 2026-12-24). Rounded
     * one by one they can come to 99 or 101, so the points left after rounding
     * down go to the largest remainders.
     *
     * @param  array<string,int>  $counts
     * @return array<string,int>
     */
    protected static function percentages(array $counts): array
    {
        $total = array_sum($counts);
        $pct = array_map(fn ($n) => intdiv($n * 100, $total), $counts);
        $rest = array_map(fn ($n) => ($n * 100) % $total, $counts);
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, 100 - array_sum($pct)) as $label) {
            $pct[$label]++;
        }

        return $pct;
    }
}
