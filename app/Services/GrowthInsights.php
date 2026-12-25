<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\AdSpendDay;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SessionRecording;
use App\Models\Visit;
use App\Services\Meta\AdOutcomes;
use App\Services\Meta\AdsAnalysis;
use App\Services\Meta\MetaAdSpendSync;
use App\Support\AdVat;
use App\Support\BdPlaces;
use App\Support\DateRange;
use App\Support\TrafficSource;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The third layer of dashboard analytics (owner, 2026-12-17: "think of some
 * more analytics that I'm missing … build everything"). Seven panels, each a
 * question the other blocks could not answer:
 *
 *   adReturns()         what each Meta ad cost against the orders it brought,
 *                       and against the ones actually delivered
 *   refusals()          which pieces and which order sizes get refused
 *   productReturns()    the Returns list: every piece, how often it came back
 *   productConversion() views → cart → order for every product
 *   boughtTogether()    pieces that end up in the same order
 *   cohorts()           do customers come back, by month and by first source
 *   checkoutDropoff()   how far shoppers get through checkout
 *   areas()             where orders go, and where they come back from
 *
 * Same contract as DashboardInsights, which it extends for its plumbing:
 * plain arrays in the cache, null for "too few to say", and the controller
 * computes a key only when a visible block reads it.
 *
 * A refusal here is the shop's own rule: cancelled, returned or partially
 * delivered (a partial delivery is a cancellation for this shop).
 */
class GrowthInsights extends DashboardInsights
{
    protected const REFUSED = ['cancelled', 'returned', 'partially_delivered'];

    /** Below this many settled orders a refusal rate is not printed. */
    protected const MIN_RESOLVED = 5;

    // ── The summary row ─────────────────────────────────────────────────────

    /**
     * The dashboard's top row (owner, 2026-12-17): add to cart → checkout →
     * orders for the window, with the funnel's definitions (distinct browsers;
     * real orders), and the money with the courier right now. Its own small
     * queries, so hiding the Conversion funnel card still spares the funnel;
     * the courier figures are cashAtCourier()'s, from the same cache entry.
     *
     * @return array{carts:int, checkouts:int, orders:int, courier: ?array}
     */
    public function pulse(DateRange $range, bool $withCourier = true): array
    {
        $counts = $this->remember('gr.pulse.'.$range->cacheKey(), function () use ($range) {
            $distinct = fn (string $event) => (int) $range->constrain(Visit::query())
                ->where('event', $event)->distinct()->count('visitor_token');

            return [
                'carts' => $distinct('cart_add'),
                'checkouts' => $distinct('checkout_start'),
                'orders' => (int) $range->constrain($this->sold())->count(),
            ];
        }, $this->ttlFor($range, live: true));

        $courier = null;
        if ($withCourier) {
            $cash = $this->cashAtCourier($range);
            $courier = [
                'amount' => $cash['live']['amount'],
                'count' => $cash['live']['count'],
                'balance' => $cash['balance'],
                'balance_available' => $cash['balance_available'],
            ];
        }

        return $counts + ['courier' => $courier];
    }
    // ── 1. Ad spend & real return ───────────────────────────────────────────

    /**
     * The dashboard's ad card. Each Meta ad's spend, the purchases Meta
     * counted for it and what they were worth (ad_spend_days, synced hourly
     * — the dashboard never waits on Meta), and the same after cancellations.
     *
     * Meta's count is the number of orders (owner, 2026-12-22): it also
     * credits the orders staff type in and buyers who came back without the
     * ad's tag, which the tagged orders below miss. But Meta counts an order
     * when it is placed and a cash-on-delivery shop is paid for the kept
     * ones, so every figure has a twin with the kept share of this shop's own
     * orders applied — the same rule, and the same numbers, as the Meta ads
     * page (AdOutcomes).
     *
     * @return array{
     *   rows: array<int, array>, totals: array, kept: array, limits: array, more: int,
     *   has_spend: bool, sync: ?array, delivery_rate: ?float, unmatched_orders: int
     * }
     */
    public function adReturns(DateRange $range): array
    {
        $report = $this->adReport($range);
        $report['more'] = max(0, count($report['rows']) - 15);
        $report['rows'] = array_slice($report['rows'], 0, 15);

        // The same two versions the Meta ads page shows: Meta's purchases,
        // and what is left of them after cancellations (AdOutcomes).
        $outcomes = app(AdOutcomes::class);
        $out = $outcomes->for($range);
        $share = $outcomes->scope($out)['share'];
        $report['totals'] = AdOutcomes::net($report['totals'], $share);
        $report['rows'] = array_map(fn ($r) => AdOutcomes::net($r, AdOutcomes::forAds($out, [$r['ad_id']], $share)), $report['rows']);
        $report['kept'] = ['kept_pct' => $share['kept_pct'], 'orders' => $share['orders'], 'rate_pct' => $out['rate'] === null ? null : round($out['rate'] * 100, 1)];
        $report['limits'] = AdsAnalysis::thresholds($report['economics'], $report['totals']);

        return $report;
    }

    /**
     * Every ad's row for the window (the dashboard card shows the top 15; the
     * Ads page shows them all), plus what an order is worth after ads: the
     * break-even cost per order the Ads page judges each ad against.
     */
    public function adReport(DateRange $range): array
    {
        return $this->remember('gr.adrep2.'.$range->cacheKey(), function () use ($range) {
            $spendQuery = AdSpendDay::query();
            if (! $range->isAllTime()) {
                $spendQuery->whereDate('date', '>=', $range->start->toDateString())
                    ->whereDate('date', '<=', $range->end->toDateString());
            }
            $spend = $spendQuery
                ->selectRaw('ad_id, MAX(ad_name) as ad_name, MAX(campaign_name) as campaign_name, MAX(adset_name) as adset_name, '
                    .'SUM(spend) as spend, SUM(impressions) as impressions, SUM(link_clicks) as clicks, SUM(meta_purchases) as meta_purchases, '
                    .'COALESCE(SUM(meta_value), 0) as meta_value')
                ->groupBy('ad_id')->get()->keyBy('ad_id');

            // Every ad ever synced, so an order in this window can be named even
            // when its ad spent nothing in the window.
            $names = AdSpendDay::query()
                ->selectRaw('ad_id, MAX(ad_name) as ad_name, MAX(campaign_name) as campaign_name')
                ->groupBy('ad_id')->get();
            $byName = [];
            $known = [];
            foreach ($names as $n) {
                $known[(string) $n->ad_id] = ['ad_name' => $n->ad_name, 'campaign_name' => $n->campaign_name];
                if ($n->ad_name) {
                    $byName[mb_strtolower(trim($n->ad_name))] = (string) $n->ad_id;
                }
            }

            $orders = $range->constrain(Order::query())
                ->whereNotNull('source_content')->where('source_content', '!=', '')
                ->get(['id', 'status', 'total', 'source_content', 'source_campaign']);

            $rows = [];
            $unmatched = 0;
            $orderAd = [];
            foreach ($orders as $o) {
                $content = trim((string) $o->source_content);
                $adId = isset($known[$content]) ? $content : ($byName[mb_strtolower($content)] ?? null);
                if ($adId === null) {
                    // Not a synced ad: an ad id we have not seen yet (digits),
                    // or some other tagged link. Ids still get a row.
                    if (! ctype_digit($content)) {
                        $unmatched++;

                        continue;
                    }
                    $adId = $content;
                }
                $orderAd[$o->id] = $adId;
                $rows[$adId] ??= self::blankAdRow($adId);
                $r = &$rows[$adId];
                $r['orders']++;
                $r['revenue'] += (float) $o->total;
                if ($o->status === 'delivered') {
                    $r['delivered']++;
                    $r['delivered_revenue'] += (float) $o->total;
                } elseif (in_array($o->status, self::REFUSED, true)) {
                    $r['refused']++;
                } else {
                    $r['open']++;
                    $r['open_revenue'] += (float) $o->total;
                }
                unset($r);
            }

            // Gross profit on the delivered orders, by ad.
            $deliveredIds = $orders->where('status', 'delivered')->pluck('id')->filter(fn ($id) => isset($orderAd[$id]))->values()->all();
            if ($deliveredIds !== []) {
                foreach (array_chunk($deliveredIds, 500) as $chunk) {
                    $lines = OrderItem::query()->whereIn('order_id', $chunk)
                        ->selectRaw('order_id, COALESCE(SUM(subtotal), 0) as revenue, COALESCE(SUM('.self::LINE_COST.'), 0) as cost')
                        ->groupBy('order_id')->get();
                    foreach ($lines as $l) {
                        $rows[$orderAd[$l->order_id]]['gross_profit'] += (float) $l->revenue - (float) $l->cost;
                    }
                }
            }

            foreach ($spend as $adId => $s) {
                $rows[(string) $adId] ??= self::blankAdRow((string) $adId);
                // What the ad really cost: Meta's spend plus the VAT on its bill.
                $rows[(string) $adId]['meta_spend'] = round((float) $s->spend, 2);
                $rows[(string) $adId]['spend'] = AdVat::gross((float) $s->spend);
                $rows[(string) $adId]['impressions'] = (int) $s->impressions;
                $rows[(string) $adId]['clicks'] = (int) $s->clicks;
                $rows[(string) $adId]['meta_purchases'] = (int) $s->meta_purchases;
                $rows[(string) $adId]['meta_value'] = round((float) $s->meta_value, 2);
            }

            // The ads' own delivery rate, over all settled ad orders of the last
            // 120 days — the window alone is often too young to have any.
            $settled = Order::query()
                ->whereNotNull('source_content')->where('source_content', '!=', '')
                ->where('created_at', '>=', now()->subDays(120))
                ->whereIn('status', ['delivered', ...self::REFUSED])
                ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as d, COUNT(*) as n")->first();
            $rate = ($settled && (int) $settled->n >= self::MIN_RESOLVED) ? (int) $settled->d / (int) $settled->n : null;
            if ($rate === null) {
                $shop = Order::query()->where('created_at', '>=', now()->subDays(120))
                    ->whereIn('status', ['delivered', ...self::REFUSED])
                    ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as d, COUNT(*) as n")->first();
                $rate = ($shop && (int) $shop->n >= self::MIN_RESOLVED) ? (int) $shop->d / (int) $shop->n : null;
            }

            $out = [];
            foreach ($rows as $adId => $r) {
                $out[] = $this->finishAdRow($r, $known[$adId] ?? null, $spend[$adId] ?? null, $rate);
            }
            usort($out, fn ($a, $b) => [$b['spend'], $b['orders']] <=> [$a['spend'], $a['orders']]);

            $t = self::blankAdRow('total');
            foreach ($out as $r) {
                foreach (['orders', 'revenue', 'delivered', 'delivered_revenue', 'refused', 'open', 'open_revenue', 'gross_profit', 'spend', 'meta_spend', 'impressions', 'clicks', 'meta_purchases', 'meta_value'] as $k) {
                    $t[$k] += $r[$k];
                }
            }
            $totals = $this->finishAdRow($t, ['ad_name' => 'All ads', 'campaign_name' => null], null, $rate);

            return [
                'rows' => $out,
                'totals' => $totals,
                'economics' => $this->adEconomics($totals, $rate),
                'has_spend' => AdSpendDay::query()->exists(),
                'sync' => MetaAdSpendSync::lastState(),
                'delivery_rate' => $rate === null ? null : round($rate * 100, 1),
                'unmatched_orders' => $unmatched,
                'vat_rate' => AdVat::rate(),
                // Why Meta's purchase count runs ahead of ours (owner asked,
                // 2026-12-17): Meta also credits website orders that arrived
                // without an ad's tag — the buyer clicked an ad in the last 7
                // days or saw one yesterday, then came back through Facebook,
                // a search or the address bar — and it keeps counting ad orders
                // deleted here after the Purchase had gone. 16 Dec: 4 tagged
                // + 2 untagged + 1 deleted = Meta's 7.
                'untagged_orders' => $range->constrain(Order::query())
                    ->where(fn ($q) => $q->whereNull('source_content')->orWhere('source_content', ''))
                    ->where(fn ($q) => $q->whereNull('source_channel')->orWhere('source_channel', '!=', 'admin'))
                    ->count(),
                'deleted_ad_orders' => $range->constrain(Order::onlyTrashed())
                    ->whereNotNull('source_content')->where('source_content', '!=', '')
                    ->count(),
            ];
        }, $this->ttlFor($range, live: true));
    }

    /**
     * What one ad order can cost before it loses money: the gross profit of a
     * delivered order times the share of orders that get delivered. Judged
     * on the ads' own delivered orders when there are enough, else on every
     * delivered order of the last 120 days.
     */
    protected function adEconomics(array $totals, ?float $rate): array
    {
        $perDelivered = $totals['delivered'] >= self::MIN_RESOLVED && $totals['gross_profit'] > 0
            ? $totals['gross_profit'] / $totals['delivered']
            : null;
        if ($perDelivered === null) {
            $shop = OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.status', 'delivered')
                ->where('orders.created_at', '>=', now()->subDays(120))
                ->selectRaw('COUNT(DISTINCT orders.id) as n, COALESCE(SUM(order_items.subtotal), 0) as revenue, COALESCE(SUM('.self::LINE_COST.'), 0) as cost')
                ->first();
            $perDelivered = $shop && (int) $shop->n >= self::MIN_RESOLVED
                ? ((float) $shop->revenue - (float) $shop->cost) / (int) $shop->n
                : null;
        }
        $breakeven = $perDelivered === null ? null : round($perDelivered * ($rate ?? 1));

        return [
            'profit_per_delivered' => $perDelivered === null ? null : round($perDelivered),
            'delivery_rate' => $rate === null ? null : round($rate * 100, 1),
            'breakeven_cpo' => $breakeven,
            // A comfortable cost per order: room for returns' courier fees.
            'target_cpo' => $breakeven === null ? null : round($breakeven * 0.7),
        ];
    }

    protected static function blankAdRow(string $adId): array
    {
        return [
            'ad_id' => $adId, 'orders' => 0, 'revenue' => 0.0, 'delivered' => 0, 'delivered_revenue' => 0.0,
            'refused' => 0, 'open' => 0, 'open_revenue' => 0.0, 'gross_profit' => 0.0,
            'spend' => 0.0, 'meta_spend' => 0.0, 'impressions' => 0, 'clicks' => 0, 'meta_purchases' => 0, 'meta_value' => 0.0,
        ];
    }

    protected function finishAdRow(array $r, ?array $known, $spendRow, ?float $rate): array
    {
        $spend = round((float) $r['spend'], 2);
        $expectedRevenue = $r['delivered_revenue'] + ($rate === null ? 0 : $r['open_revenue'] * $rate);
        $resolved = $r['delivered'] + $r['refused'];

        return [
            'ad_id' => $r['ad_id'],
            'name' => $spendRow->ad_name ?? ($known['ad_name'] ?? null) ?? 'Ad '.$r['ad_id'],
            'campaign' => $spendRow->campaign_name ?? ($known['campaign_name'] ?? null),
            // Spend includes the VAT Meta bills on top (AdVat); meta_spend is
            // Meta's own pre-VAT figure, as Ads Manager shows it.
            'spend' => $spend,
            'meta_spend' => round((float) $r['meta_spend'], 2),
            'impressions' => (int) $r['impressions'],
            'clicks' => (int) $r['clicks'],
            'meta_purchases' => (int) $r['meta_purchases'],
            'meta_value' => round((float) $r['meta_value'], 2),
            // Meta's count is the orders the ad brought (it also credits the
            // ones staff type in); `orders` below are only those carrying
            // the ad's own tag.
            'purchases' => (int) $r['meta_purchases'],
            'value' => round((float) $r['meta_value'], 2),
            'cost_per_purchase' => $r['meta_purchases'] > 0 && $spend > 0 ? round($spend / $r['meta_purchases']) : null,
            'meta_roas' => $spend > 0 && $r['meta_value'] > 0 ? round($r['meta_value'] / $spend, 2) : null,
            'orders' => (int) $r['orders'],
            'revenue' => round($r['revenue'], 2),
            'delivered' => (int) $r['delivered'],
            'delivered_revenue' => round($r['delivered_revenue'], 2),
            'refused' => (int) $r['refused'],
            'open' => (int) $r['open'],
            'open_revenue' => round($r['open_revenue'], 2),
            'gross_profit' => round($r['gross_profit'], 2),
            'expected_revenue' => round($expectedRevenue, 2),
            'refused_pct' => $resolved >= self::MIN_RESOLVED ? self::share($r['refused'], $resolved) : null,
            'cost_per_order' => $r['orders'] > 0 && $spend > 0 ? round($spend / $r['orders']) : null,
            'cost_per_delivered' => $r['delivered'] > 0 && $spend > 0 ? round($spend / $r['delivered']) : null,
            'roas_placed' => $spend > 0 ? round($r['revenue'] / $spend, 2) : null,
            'roas_delivered' => $spend > 0 ? round($r['delivered_revenue'] / $spend, 2) : null,
            'roas_expected' => $spend > 0 ? round($expectedRevenue / $spend, 2) : null,
            // Delivered gross profit minus what the ad cost.
            'profit_after_ads' => round($r['gross_profit'] - $spend, 2),
            'ctr' => $r['impressions'] > 0 ? round($r['clicks'] / $r['impressions'] * 100, 2) : null,
        ];
    }

    // ── 2. What gets refused ────────────────────────────────────────────────

    /**
     * Settled orders in the window — delivered or refused — by product and by
     * order size. A refused order is split into "cancelled before it went
     * out" (no consignment) and "came back from the courier" (it was booked:
     * the parcel travelled both ways and the courier still charges).
     *
     * @return array{shop: array, products: array<int, array>, bands: array<int, array>}
     */
    public function refusals(DateRange $range): array
    {
        return $this->remember('gr.refusals.'.$range->cacheKey(), function () use ($range) {
            $orders = $range->constrain(Order::query(), 'orders.created_at')
                ->whereIn('orders.status', ['delivered', ...self::REFUSED])
                ->select('orders.id', 'orders.status', 'orders.total')
                ->selectRaw('CASE WHEN EXISTS ('.$this->existsSql().') THEN 1 ELSE 0 END as was_shipped')
                ->get();

            $classify = function ($o) {
                if ($o->status === 'delivered') {
                    return 'delivered';
                }

                return (int) $o->was_shipped === 1 ? 'came_back' : 'cancelled_early';
            };

            $tally = fn () => ['delivered' => 0, 'came_back' => 0, 'cancelled_early' => 0, 'value_lost' => 0.0];
            $finish = function (array $t) {
                $refused = $t['came_back'] + $t['cancelled_early'];
                $resolved = $t['delivered'] + $refused;

                return $t + [
                    'refused' => $refused,
                    'resolved' => $resolved,
                    'refused_pct' => $resolved >= self::MIN_RESOLVED ? self::share($refused, $resolved) : null,
                    'came_back_pct' => $resolved >= self::MIN_RESOLVED ? self::share($t['came_back'], $resolved) : null,
                ];
            };

            $shop = $tally();
            $bandDefs = [
                ['label' => 'Under ৳1,000', 'max' => 1000],
                ['label' => '৳1,000–1,999', 'max' => 2000],
                ['label' => '৳2,000–2,999', 'max' => 3000],
                ['label' => '৳3,000 and up', 'max' => PHP_INT_MAX],
            ];
            $bands = array_map(fn ($b) => $b + $tally(), $bandDefs);
            $outcome = [];

            foreach ($orders as $o) {
                $k = $classify($o);
                $outcome[$o->id] = $k;
                $shop[$k]++;
                if ($k !== 'delivered') {
                    $shop['value_lost'] += (float) $o->total;
                }
                foreach ($bands as $i => $b) {
                    if ((float) $o->total < $b['max']) {
                        $bands[$i][$k]++;
                        break;
                    }
                }
            }

            // Per product: an order counts once per piece in it.
            $products = [];
            foreach (array_chunk(array_keys($outcome), 500) as $chunk) {
                $lines = OrderItem::query()->whereIn('order_id', $chunk)
                    ->select('order_id', 'product_id', 'name')->get();
                foreach ($lines as $l) {
                    if (! $l->product_id) {
                        continue;
                    }
                    $pid = (int) $l->product_id;
                    $products[$pid] ??= ['id' => $pid, 'name' => $l->name, 'orders' => []] + $tally();
                    if (isset($products[$pid]['orders'][$l->order_id])) {
                        continue;
                    }
                    $products[$pid]['orders'][$l->order_id] = true;
                    $products[$pid][$outcome[$l->order_id]]++;
                }
            }

            // The piece as it is named today; the order line keeps the old name.
            $current = Product::withTrashed()->whereIn('id', array_keys($products))->get(['id', 'name', 'slug'])->keyBy('id');
            $rows = [];
            foreach ($products as $p) {
                unset($p['orders']);
                $row = $finish($p);
                if ($row['resolved'] < self::MIN_RESOLVED) {
                    continue;
                }
                $row['name'] = $current[$p['id']]->name ?? $row['name'];
                $row['slug'] = $current[$p['id']]->slug ?? null;
                $rows[] = $row;
            }
            usort($rows, fn ($a, $b) => [$b['refused_pct'], $b['refused']] <=> [$a['refused_pct'], $a['refused']]);

            return [
                'shop' => $finish($shop),
                'products' => array_slice($rows, 0, 10),
                'bands' => array_map($finish, $bands),
            ];
        }, $range->cacheSeconds());
    }

    /**
     * Every ordered piece's parcels, for the Returns list (owner, 2026-12-25:
     * which product comes back most, and how often). One row per product id;
     * an order counts once for each different piece in it.
     *
     * Stricter than refusals() on purpose: a parcel "came back" only when the
     * courier says so of the order's current consignment (cancelled or partly
     * delivered) or the order is marked Returned. One booked and then called
     * off before the courier reported anything is among the cancelled.
     *
     * `alone` are the returns where the piece was the only one in the order,
     * so nothing else can have been the reason.
     *
     * @return array{
     *   shop: array{delivered:int, came_back:int, cancelled:int, parcels:int, rate:?float},
     *   products: array<int, array{delivered:int, came_back:int, alone:int, cancelled:int, parcels:int, rate:?float, few:bool}>
     * }
     */
    public function productReturns(DateRange $range): array
    {
        return $this->remember('gr.returns.'.$range->cacheKey(), function () use ($range) {
            $outcomes = $range->constrain(Order::query(), 'orders.created_at')
                ->whereIn('orders.status', ['delivered', ...self::REFUSED])
                ->with('shipment')
                ->get(['orders.id', 'orders.status'])
                ->mapWithKeys(fn (Order $o) => [$o->id => match (true) {
                    $o->status === 'delivered' => 'delivered',
                    in_array($o->status, ['returned', 'partially_delivered'], true),
                    Order::statusForCourierStatus($o->shipment?->status) === 'cancelled' => 'came_back',
                    default => 'cancelled',
                }])
                ->all();

            $finish = function (array $t) {
                $t['parcels'] = $t['delivered'] + $t['came_back'];
                $t['rate'] = self::share($t['came_back'], $t['parcels']);

                return $t;
            };

            $shop = ['delivered' => 0, 'came_back' => 0, 'cancelled' => 0];
            foreach ($outcomes as $outcome) {
                $shop[$outcome]++;
            }

            $products = [];
            foreach (array_chunk(array_keys($outcomes), 500) as $chunk) {
                $lines = OrderItem::query()->whereIn('order_id', $chunk)->get(['order_id', 'product_id']);
                foreach ($lines->groupBy('order_id') as $orderId => $items) {
                    // Two sizes of one ring are one piece here; a line whose
                    // product is gone for good still makes the order a mixed one.
                    $pieces = $items->pluck('product_id')->unique();
                    foreach ($pieces->filter() as $pid) {
                        $products[(int) $pid] ??= ['delivered' => 0, 'came_back' => 0, 'alone' => 0, 'cancelled' => 0];
                        $products[(int) $pid][$outcomes[$orderId]]++;
                        if ($outcomes[$orderId] === 'came_back' && $pieces->count() === 1) {
                            $products[(int) $pid]['alone']++;
                        }
                    }
                }
            }

            return [
                'shop' => $finish($shop),
                'products' => array_map(function (array $t) use ($finish) {
                    $t = $finish($t);

                    return $t + ['few' => $t['parcels'] < self::MIN_RESOLVED];
                }, $products),
            ];
        }, $range->cacheSeconds());
    }

    /** "Was booked with a courier" as a correlated subquery on orders.id. */
    protected function existsSql(): string
    {
        return 'SELECT 1 FROM shipments WHERE shipments.order_id = orders.id AND shipments.consignment_id IS NOT NULL';
    }

    // ── 3. Product page conversion ──────────────────────────────────────────

    /**
     * For each product with real traffic in the window: people who opened its
     * page, added it to the cart, and orders it was in. "Leaks" are pages that
     * get the visitors but convert at under half the shop's own rate — the
     * photos, the price or the description is losing them.
     *
     * @return array{rows: array<int, array>, shop: array{view_to_cart:?float, view_to_order:?float, cart_to_order:?float}}
     */
    public function productConversion(DateRange $range): array
    {
        return $this->remember('gr.pconv.'.$range->cacheKey(), function () use ($range) {
            $viewers = $range->constrain(Visit::query())
                ->where('event', 'product')->whereNotNull('product_id')
                ->selectRaw('product_id, COUNT(DISTINCT visitor_token) as n')
                ->groupBy('product_id')->pluck('n', 'product_id');
            $carters = $range->constrain(Visit::query())
                ->where('event', 'cart_add')->whereNotNull('product_id')
                ->selectRaw('product_id, COUNT(DISTINCT visitor_token) as n')
                ->groupBy('product_id')->pluck('n', 'product_id');
            $orders = $this->soldItems($range)
                ->selectRaw('order_items.product_id as product_id, COUNT(DISTINCT order_items.order_id) as n')
                ->groupBy('order_items.product_id')->pluck('n', 'product_id');

            $totalViews = (int) $viewers->sum();
            $shop = [
                'view_to_cart' => self::share((int) $carters->sum(), $totalViews),
                'view_to_order' => self::share((int) $orders->sum(), $totalViews),
                'cart_to_order' => self::share((int) $orders->sum(), (int) $carters->sum()),
            ];

            $ids = $viewers->filter(fn ($n) => $n >= 10)->sortDesc()->keys()->take(15)->all();
            $products = Product::withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'slug', 'price'])->keyBy('id');

            $rows = [];
            foreach ($ids as $id) {
                $v = (int) $viewers[$id];
                $c = (int) ($carters[$id] ?? 0);
                $o = (int) ($orders[$id] ?? 0);
                // Orders can outrun the counted visitors (phone and manual
                // orders, a cart added before the window), so rates stop at 100%.
                $vto = self::share(min($o, $v), $v);
                $rows[] = [
                    'id' => (int) $id,
                    'name' => $products[$id]->name ?? 'Product #'.$id,
                    'slug' => $products[$id]->slug ?? null,
                    'price' => isset($products[$id]) ? (float) $products[$id]->price : null,
                    'viewers' => $v,
                    'carted' => $c,
                    'orders' => $o,
                    'view_to_cart' => self::share(min($c, $v), $v),
                    'cart_to_order' => $c > 0 ? self::share(min($o, $c), $c) : null,
                    'view_to_order' => $vto,
                    'leak' => $v >= 30 && $shop['view_to_order'] !== null && $vto !== null && $vto < $shop['view_to_order'] / 2,
                ];
            }

            return ['rows' => $rows, 'shop' => $shop, 'products_viewed' => $viewers->count()];
        }, $range->cacheSeconds());
    }

    // ── 4. Bought together ──────────────────────────────────────────────────

    /**
     * Pairs of pieces in the same real order over the last 180 days — a fixed
     * window, because pairs need volume a single week never has. "Attach" is
     * how often the less-bought piece of the pair came with the other one.
     *
     * @return array{pairs: array<int, array>, multi_piece_pct:?float, orders:int, days:int}
     */
    public function boughtTogether(): array
    {
        $days = 180;

        return $this->remember('gr.pairs', function () use ($days) {
            $since = now()->subDays($days);
            $sold = fn () => OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereNull('orders.deleted_at')
                ->whereNotIn('orders.status', Order::NOT_SALES)
                ->where('orders.created_at', '>=', $since)
                ->whereNotNull('order_items.product_id');

            $perOrder = $sold()->selectRaw('order_items.order_id, COUNT(DISTINCT order_items.product_id) as n')
                ->groupBy('order_items.order_id')->pluck('n', 'order_id');
            $orders = $perOrder->count();
            $multi = $perOrder->filter(fn ($n) => $n > 1)->count();

            $productOrders = $sold()->selectRaw('order_items.product_id, COUNT(DISTINCT order_items.order_id) as n')
                ->groupBy('order_items.product_id')->pluck('n', 'product_id');

            $pairs = DB::query()
                ->fromSub($sold()->select('order_items.order_id', 'order_items.product_id')->distinct(), 'a')
                ->joinSub($sold()->select('order_items.order_id', 'order_items.product_id')->distinct(), 'b', function ($j) {
                    $j->on('a.order_id', '=', 'b.order_id')->on('a.product_id', '<', 'b.product_id');
                })
                ->selectRaw('a.product_id as a_id, b.product_id as b_id, COUNT(*) as n')
                ->groupBy('a.product_id', 'b.product_id')
                ->havingRaw('COUNT(*) >= 2')
                ->orderByDesc('n')->limit(12)->get();

            $ids = $pairs->flatMap(fn ($p) => [$p->a_id, $p->b_id])->unique()->all();
            $products = Product::withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'slug'])->keyBy('id');

            return [
                'pairs' => $pairs->map(function ($p) use ($products, $productOrders) {
                    $base = min((int) ($productOrders[$p->a_id] ?? 0), (int) ($productOrders[$p->b_id] ?? 0));

                    return [
                        'a' => ['id' => (int) $p->a_id, 'name' => $products[$p->a_id]->name ?? '#'.$p->a_id, 'slug' => $products[$p->a_id]->slug ?? null],
                        'b' => ['id' => (int) $p->b_id, 'name' => $products[$p->b_id]->name ?? '#'.$p->b_id, 'slug' => $products[$p->b_id]->slug ?? null],
                        'orders' => (int) $p->n,
                        'attach_pct' => self::share((int) $p->n, $base, 0),
                    ];
                })->values()->all(),
                'multi_piece_pct' => self::share($multi, $orders),
                'orders' => $orders,
                'days' => $days,
            ];
        }, 3600);
    }

    // ── 5. Repeat buying by first month and first source ───────────────────

    /**
     * Customers (by phone) grouped by the month of their first real order,
     * and by the channel that brought that first order: how many bought again
     * within 30, 60 and 90 days. A cohort too young for a window shows null
     * for it rather than a rate that can only go up.
     *
     * @return array{months: array<int, array>, channels: array<int, array>, overall: array}
     */
    public function cohorts(): array
    {
        return $this->remember('gr.cohorts', function () {
            $tz = DateRange::timezone();
            $rows = Order::query()
                ->whereNotIn('status', Order::NOT_SALES)
                ->whereNotNull('customer_phone')->where('customer_phone', '!=', '')
                ->orderBy('created_at')
                ->get(['customer_phone', 'created_at', 'total', 'source_channel']);

            $customers = [];
            foreach ($rows as $o) {
                $c = &$customers[$o->customer_phone];
                if ($c === null) {
                    $c = ['first' => $o->created_at, 'second' => null, 'channel' => $o->source_channel ?: 'direct', 'revenue' => 0.0, 'orders' => 0];
                } elseif ($c['second'] === null) {
                    $c['second'] = $o->created_at;
                }
                $c['revenue'] += (float) $o->total;
                $c['orders']++;
                unset($c);
            }

            $now = now();
            $windows = [30, 60, 90];
            $blank = fn () => ['buyers' => 0, 'revenue' => 0.0, 'orders' => 0] + array_fill_keys(array_map(fn ($w) => "e$w", $windows), 0) + array_fill_keys(array_map(fn ($w) => "r$w", $windows), 0);
            $add = function (array &$g, array $c) use ($windows, $now) {
                $g['buyers']++;
                $g['revenue'] += $c['revenue'];
                $g['orders'] += $c['orders'];
                foreach ($windows as $w) {
                    if ($c['first']->copy()->addDays($w)->lte($now)) {
                        $g["e$w"]++;
                        if ($c['second'] && $c['second']->lte($c['first']->copy()->addDays($w))) {
                            $g["r$w"]++;
                        }
                    }
                }
            };
            $finish = function (array $g) use ($windows) {
                $out = ['buyers' => $g['buyers'], 'revenue_per_buyer' => $g['buyers'] > 0 ? round($g['revenue'] / $g['buyers']) : null,
                    'orders_per_buyer' => $g['buyers'] > 0 ? round($g['orders'] / $g['buyers'], 2) : null];
                foreach ($windows as $w) {
                    $out["back_$w"] = $g["e$w"] >= self::MIN_RESOLVED ? self::share($g["r$w"], $g["e$w"]) : null;
                }

                return $out;
            };

            $months = [];
            $channels = [];
            $overall = $blank();
            $monthFloor = $now->copy()->timezone($tz)->startOfMonth()->subMonths(5);
            $yearAgo = $now->copy()->subDays(365);

            foreach ($customers as $c) {
                $add($overall, $c);
                $local = $c['first']->copy()->timezone($tz);
                if ($local->gte($monthFloor)) {
                    $key = $local->format('Y-m');
                    $months[$key] ??= $blank();
                    $add($months[$key], $c);
                }
                if ($c['first']->gte($yearAgo)) {
                    $channels[$c['channel']] ??= $blank();
                    $add($channels[$c['channel']], $c);
                }
            }

            ksort($months);
            $monthRows = [];
            foreach ($months as $key => $g) {
                $monthRows[] = ['month' => Carbon::createFromFormat('Y-m', $key, $tz)->format('M Y')] + $finish($g);
            }
            $channelRows = [];
            foreach ($channels as $key => $g) {
                $channelRows[] = ['channel' => (string) $key, 'label' => TrafficSource::label((string) $key)] + $finish($g);
            }
            usort($channelRows, fn ($a, $b) => $b['buyers'] <=> $a['buyers']);

            return ['months' => array_reverse($monthRows), 'channels' => array_slice($channelRows, 0, 8), 'overall' => $finish($overall)];
        }, 1800);
    }

    // ── 6. Where checkout loses people ──────────────────────────────────────

    /**
     * The steps from cart to delivered, in the window. Visitors for the first
     * two (distinct browsers), then people: a phone typed is a lead or an
     * order that came without one; an address typed is the same with an
     * address; placed is every order, delivered the ones that arrived. Plus
     * the recorded sessions that reached checkout and left, to watch.
     *
     * @return array{steps: array<int, array>, recordings_left: ?int, biggest_drop:?string}
     */
    public function checkoutDropoff(DateRange $range): array
    {
        return $this->remember('gr.checkout.'.$range->cacheKey(), function () use ($range) {
            $distinct = fn (string $event) => (int) $range->constrain(Visit::query())
                ->where('event', $event)->distinct()->count('visitor_token');

            $carted = $distinct('cart_add');
            $checkout = $distinct('checkout_start');

            // People, not carts: one shopper leaves several leads (a cart per
            // visit, per device), so both steps count distinct numbers —
            // the leads' and the website orders' together (2026-12-17: 290
            // "typed a phone" against 179 who opened checkout, counted by cart).
            $key = fn ($phone) => substr(preg_replace('/\D+/', '', ascii_digits((string) $phone)), -10) ?: null;
            $leadRows = $range->constrain(AbandonedCart::query())->get(['phone', 'address']);
            $leadPhones = $leadRows->map(fn ($l) => $key($l->phone))->filter();
            $leadAddressPhones = $leadRows->filter(fn ($l) => trim((string) $l->address) !== '')->map(fn ($l) => $key($l->phone))->filter();

            // Website checkouts only: an order typed in by staff or taken by
            // the chat assistant never passed through these steps.
            $web = fn () => $range->constrain(Order::query())
                ->where(fn ($q) => $q->whereNull('source_channel')->orWhere('source_channel', '!=', 'admin'))
                ->where(fn ($q) => $q->whereNull('source')->orWhereNotIn('source', ['chat', 'admin']));
            // People here too, so every step is the same kind of number: one
            // shopper with two orders is one person who placed an order.
            $orderRows = $web()->get(['customer_phone', 'status']);
            $orderPhones = $orderRows->map(fn ($o) => $key($o->customer_phone))->filter();
            $placed = $orderPhones->unique()->count();
            $delivered = $orderRows->where('status', 'delivered')->map(fn ($o) => $key($o->customer_phone))->filter()->unique()->count();

            $phone = $leadPhones->merge($orderPhones)->unique()->count();
            $address = $leadAddressPhones->merge($orderPhones)->unique()->count();

            $steps = [
                ['key' => 'carted', 'label' => 'Added to cart', 'n' => $carted, 'unit' => 'visitors'],
                ['key' => 'checkout', 'label' => 'Opened checkout', 'n' => $checkout, 'unit' => 'visitors'],
                ['key' => 'phone', 'label' => 'Typed a phone number', 'n' => $phone, 'unit' => 'people'],
                ['key' => 'address', 'label' => 'Typed an address', 'n' => $address, 'unit' => 'people'],
                ['key' => 'placed', 'label' => 'Placed the order', 'n' => $placed, 'unit' => 'people'],
                ['key' => 'delivered', 'label' => 'Delivered so far', 'n' => $delivered, 'unit' => 'people'],
            ];

            $top = max(1, $carted ?: $checkout ?: $phone);
            $biggest = null;
            $worst = -1;
            foreach ($steps as $i => &$s) {
                $s['pct'] = self::share($s['n'], $top, 0);
                $prev = $i > 0 ? $steps[$i - 1]['n'] : null;
                $s['kept'] = $prev ? self::share(min($s['n'], $prev), $prev, 0) : null;
                // Delivery lags the window, so it is not "the" drop.
                if ($prev && $s['key'] !== 'delivered' && $prev >= 5) {
                    $lost = 1 - min($s['n'], $prev) / $prev;
                    if ($lost > $worst) {
                        $worst = $lost;
                        $biggest = $steps[$i - 1]['label'].' → '.$s['label'];
                    }
                }
            }
            unset($s);

            $left = null;
            try {
                $left = (int) $range->constrain(SessionRecording::query(), 'started_at')
                    ->where('reached_checkout', true)->where('ordered', false)->count();
            } catch (\Throwable $e) {
                $left = null;
            }

            return ['steps' => $steps, 'recordings_left' => $left, 'biggest_drop' => $biggest];
        }, $this->ttlFor($range, live: true));
    }

    // ── 7. Orders by area ───────────────────────────────────────────────────

    /**
     * Orders in the window by place, read from the address text
     * (App\Support\BdPlaces): orders, revenue, and the refusal rate once
     * enough have settled. Plus Dhaka city vs outside.
     *
     * @return array{rows: array<int, array>, regions: array<string, array>, placed_pct:?float, orders:int}
     */
    public function areas(DateRange $range): array
    {
        return $this->remember('gr.areas.'.$range->cacheKey(), function () use ($range) {
            $orders = $range->constrain(Order::query())
                ->get(['id', 'shipping_address', 'is_inside_dhaka', 'status', 'total']);

            $blank = ['orders' => 0, 'revenue' => 0.0, 'delivered' => 0, 'refused' => 0];
            $places = [];
            $regions = ['dhaka' => $blank, 'outside' => $blank, 'unknown' => $blank];
            $named = 0;

            foreach ($orders as $o) {
                $where = BdPlaces::locate($o->shipping_address, $o->is_inside_dhaka === null ? null : (bool) $o->is_inside_dhaka);
                if (! in_array($where['place'], [BdPlaces::DHAKA_UNNAMED, BdPlaces::OUTSIDE_UNNAMED, BdPlaces::UNKNOWN], true)) {
                    $named++;
                }
                $places[$where['place']] ??= $blank + ['region' => $where['region']];
                foreach ([&$places[$where['place']], &$regions[$where['region']]] as &$g) {
                    $g['orders']++;
                    if (! in_array($o->status, self::REFUSED, true)) {
                        $g['revenue'] += (float) $o->total;
                    }
                    if ($o->status === 'delivered') {
                        $g['delivered']++;
                    } elseif (in_array($o->status, self::REFUSED, true)) {
                        $g['refused']++;
                    }
                }
                unset($g);
            }

            $finish = function (array $g) {
                $resolved = $g['delivered'] + $g['refused'];

                return $g + ['revenue' => round($g['revenue'], 2), 'refused_pct' => $resolved >= self::MIN_RESOLVED ? self::share($g['refused'], $resolved) : null, 'resolved' => $resolved];
            };

            $rows = [];
            foreach ($places as $place => $g) {
                $rows[] = ['place' => $place] + $finish($g);
            }
            usort($rows, fn ($a, $b) => [$b['orders'], $b['revenue']] <=> [$a['orders'], $a['revenue']]);

            return [
                'rows' => array_slice($rows, 0, 14),
                'more' => max(0, count($rows) - 14),
                'regions' => array_map($finish, $regions),
                'placed_pct' => self::share($named, $orders->count(), 0),
                'orders' => $orders->count(),
            ];
        }, $range->cacheSeconds());
    }
}
