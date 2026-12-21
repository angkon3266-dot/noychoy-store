<?php

namespace App\Services\Meta;

use App\Models\AdSpendDay;
use App\Models\Order;
use App\Support\DateRange;
use Illuminate\Support\Facades\Cache;

/**
 * What became of the orders Meta counted (owner, 2026-12-22: "count Meta's
 * orders as real … show ROAS and cost per purchase two ways, as Meta has them
 * and after cancellations and partial deliveries").
 *
 * Meta's purchase count is the truth for how many orders the ads brought: it
 * also credits orders staff type in by hand (those reach Meta as a phone-call
 * Purchase and are matched on the buyer's number) and buyers who came back
 * without the ad's tag. But Meta counts an order the moment it is placed, and
 * a cash-on-delivery shop is paid only for the ones that are kept. Meta can't
 * say which of its purchases were cancelled, so that share comes from this
 * shop's own orders over the same days:
 *
 *   kept share = (delivered + still on the way × the usual delivery rate) ÷ orders
 *
 * A cancelled, returned or partly delivered order is not kept (the shop's
 * rule: a partial delivery is a cancellation). For the whole account the
 * share is over every order placed in the window; for one campaign, ad set or
 * ad it is over the orders carrying those ads' tags when there are enough of
 * them, else the account's.
 */
class AdOutcomes
{
    public const REFUSED = ['cancelled', 'returned', 'partially_delivered'];

    /** Fewer orders than this and a group borrows the wider share. */
    public const MIN_GROUP = 5;

    /** Fewer orders than this on one day and the day borrows the window's share. */
    public const MIN_DAY = 3;

    /**
     * Every order of the window, counted by day and by the ad it names.
     *
     * @return array{rate: ?float, all: array, days: array<string, array>, ads: array<string, array>, ad_days: array<string, array<string, array>>}
     */
    public function for(DateRange $range): array
    {
        return Cache::remember('ads.out.'.$range->cacheKey(), $range->cacheSeconds(), fn () => $this->read($range));
    }

    protected function read(DateRange $range): array
    {
        $tz = DateRange::timezone();

        // An order names its ad by id, or by the ad's name (older links).
        $known = [];
        $byName = [];
        foreach (AdSpendDay::query()->selectRaw('ad_id, MAX(ad_name) as ad_name')->groupBy('ad_id')->get() as $n) {
            $known[(string) $n->ad_id] = true;
            if ($n->ad_name) {
                $byName[mb_strtolower(trim($n->ad_name))] = (string) $n->ad_id;
            }
        }

        $all = self::blank();
        $days = [];
        $ads = [];
        $adDays = [];
        $range->constrain(Order::query())
            ->select(['id', 'status', 'total', 'source_content', 'created_at'])
            ->orderBy('id')
            ->chunk(2000, function ($orders) use (&$all, &$days, &$ads, &$adDays, $known, $byName, $tz) {
                foreach ($orders as $o) {
                    $day = $o->created_at->copy()->setTimezone($tz)->toDateString();
                    $all = self::count($all, $o);
                    $days[$day] = self::count($days[$day] ?? self::blank(), $o);

                    $content = trim((string) $o->source_content);
                    if ($content === '') {
                        continue;
                    }
                    $ad = isset($known[$content]) ? $content : ($byName[mb_strtolower($content)] ?? (ctype_digit($content) ? $content : null));
                    if ($ad === null) {
                        continue;
                    }
                    $ads[$ad] = self::count($ads[$ad] ?? self::blank(), $o);
                    $adDays[$ad][$day] = self::count($adDays[$ad][$day] ?? self::blank(), $o);
                }
            });

        // How often an order that has gone out is kept: the last 120 days of
        // settled orders. Used for the ones still on the way.
        $settled = Order::query()->where('created_at', '>=', now()->subDays(120))
            ->whereIn('status', ['delivered', ...self::REFUSED])
            ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as d, COUNT(*) as n")->first();
        $rate = $settled && (int) $settled->n >= self::MIN_GROUP ? (int) $settled->d / (int) $settled->n : null;

        return ['rate' => $rate, 'all' => $all, 'days' => $days, 'ads' => $ads, 'ad_days' => $adDays];
    }

    public static function blank(): array
    {
        return ['orders' => 0, 'delivered' => 0, 'refused' => 0, 'open' => 0, 'revenue' => 0.0, 'delivered_revenue' => 0.0, 'open_revenue' => 0.0];
    }

    protected static function count(array $c, Order $o): array
    {
        $total = (float) $o->total;
        $c['orders']++;
        $c['revenue'] += $total;
        if ($o->status === 'delivered') {
            $c['delivered']++;
            $c['delivered_revenue'] += $total;
        } elseif (in_array($o->status, self::REFUSED, true)) {
            $c['refused']++;
        } else {
            $c['open']++;
            $c['open_revenue'] += $total;
        }

        return $c;
    }

    public static function add(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            $a[$k] = ($a[$k] ?? 0) + $v;
        }

        return $a;
    }

    /**
     * Counts made into a share: how much of what was ordered is kept, by
     * number of orders and by their value. Null when there is no order to go by.
     */
    public static function share(array $counts, ?float $rate, string $basis = 'own'): array
    {
        $r = $rate ?? 1.0;
        $kept = $counts['orders'] > 0 ? ($counts['delivered'] + $counts['open'] * $r) / $counts['orders'] : null;
        $keptValue = $counts['revenue'] > 0 ? ($counts['delivered_revenue'] + $counts['open_revenue'] * $r) / $counts['revenue'] : $kept;

        return $counts + [
            'kept' => $kept,
            'kept_value' => $keptValue,
            'kept_pct' => $kept === null ? null : round($kept * 100, 1),
            // What is already known to be lost, of the orders that have settled.
            'refused_pct' => $counts['delivered'] + $counts['refused'] > 0 ? round($counts['refused'] / ($counts['delivered'] + $counts['refused']) * 100, 1) : null,
            'basis' => $basis,
        ];
    }

    /**
     * The share for the whole account (no ad ids) or for a set of ads, with
     * each day's own share where the day has enough orders.
     *
     * @param  list<string>|null  $adIds
     * @return array{share: array, days: array<string, array>, rate: ?float}
     */
    public function scope(array $out, ?array $adIds = null): array
    {
        $account = self::share($out['all'], $out['rate'], 'shop');
        if ($adIds === null) {
            $share = $account;
            $dayCounts = $out['days'];
        } else {
            $counts = self::blank();
            $dayCounts = [];
            foreach ($adIds as $id) {
                $counts = self::add($counts, $out['ads'][$id] ?? self::blank());
                foreach ($out['ad_days'][$id] ?? [] as $day => $c) {
                    $dayCounts[$day] = self::add($dayCounts[$day] ?? self::blank(), $c);
                }
            }
            // Too few tagged orders to trust: the account's share stands in.
            $share = $counts['orders'] >= self::MIN_GROUP ? self::share($counts, $out['rate']) : $account;
        }

        $days = [];
        foreach ($dayCounts as $day => $c) {
            $days[$day] = $c['orders'] >= self::MIN_DAY
                ? self::share($c, $out['rate'])
                : $c + ['kept' => $share['kept'], 'kept_value' => $share['kept_value'], 'kept_pct' => $share['kept_pct'], 'refused_pct' => null, 'basis' => 'window'];
        }

        return ['share' => $share, 'days' => $days, 'rate' => $out['rate']];
    }

    /** One ad's own share when it has enough tagged orders, else the fallback. */
    public static function forAds(array $out, array $adIds, array $fallback): array
    {
        $counts = self::blank();
        foreach ($adIds as $id) {
            $counts = self::add($counts, $out['ads'][(string) $id] ?? self::blank());
        }

        return $counts['orders'] >= self::MIN_GROUP
            ? self::share($counts, $out['rate'])
            : $counts + ['kept' => $fallback['kept'], 'kept_value' => $fallback['kept_value'], 'kept_pct' => $fallback['kept_pct'], 'refused_pct' => null, 'basis' => 'borrowed'];
    }

    /**
     * Meta's numbers with the kept share applied: purchases, their value,
     * cost per purchase and return after cancellations. $m needs spend,
     * purchases and value.
     */
    public static function net(array $m, array $share): array
    {
        $kept = $share['kept'] ?? 1.0;
        $keptValue = $share['kept_value'] ?? $kept;
        $purchases = round((float) $m['purchases'] * $kept, 1);
        $value = round((float) $m['value'] * $keptValue, 2);
        $spend = (float) $m['spend'];

        return $m + [
            'net_purchases' => $purchases,
            'net_value' => $value,
            'net_cpp' => $purchases > 0 && $spend > 0 ? round($spend / $purchases) : null,
            'net_roas' => $spend > 0 ? round($value / $spend, 2) : null,
            'kept_pct' => $share['kept'] === null ? null : round($kept * 100, 1),
            'kept_basis' => $share['basis'] ?? 'shop',
        ];
    }
}
