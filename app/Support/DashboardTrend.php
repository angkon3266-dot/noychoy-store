<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sales and orders across the dashboard's window, beside the window before it
 * (2026-12-27, the admin redesign: "how it shows things, how it is displayed").
 *
 * One line for now and a dashed one for the period before, point against
 * point, so the chart answers "is this better than last time" instead of only
 * "how much". A single day is drawn by the hour; before this, "Today" was one
 * bar the width of the card. Points still to come are null, so the line stops
 * at the present rather than falling to zero.
 *
 * The changes compare like with like: today so far against yesterday up to the
 * same time (DateRange::previousToDate).
 */
final class DashboardTrend
{
    /** The most points the chart draws; longer windows are grouped. */
    private const POINTS = 31;

    /**
     * @return array{
     *   points: list<array{label: string, was: ?string, sales: ?float, orders: ?int, prevSales: ?float, prevOrders: ?int}>,
     *   change: array{sales: ?float, orders: ?float, aov: ?float}, compared: bool, hourly: bool
     * }
     */
    public static function for(DateRange $range): array
    {
        $tz = DateRange::timezone();
        $now = Carbon::now($tz);
        $previous = $range->previous();

        $start = ($range->start ?? Carbon::parse(Order::min('created_at') ?: now()))->copy()->setTimezone($tz)->startOfDay();
        $end = ($range->end ?? $now->copy()->endOfDay())->copy()->setTimezone($tz);
        $days = max(1, (int) $start->diffInDays($end) + 1);
        $hourly = $days === 1;
        $per = $hourly ? 1 : (int) max(1, ceil($days / self::POINTS));
        $count = $hourly ? 24 : (int) ceil($days / $per);

        $current = self::buckets($range, $start, $hourly, $per);
        $prevStart = $previous?->start->copy()->setTimezone($tz)->startOfDay();
        $before = $previous ? self::buckets($previous, $prevStart, $hourly, $per) : collect();

        $points = [];
        for ($i = 0; $i < $count; $i++) {
            $at = $hourly ? $start->copy()->addHours($i) : $start->copy()->addDays($i * $per);
            $was = $prevStart ? ($hourly ? $prevStart->copy()->addHours($i) : $prevStart->copy()->addDays($i * $per)) : null;
            $ahead = $at->gt($now);

            $points[] = [
                'label' => $hourly ? $at->format('g a') : $at->format('j M'),
                'was' => $was ? ($hourly ? $was->format('j M, g a') : $was->format('j M')) : null,
                'sales' => $ahead ? null : (float) ($current[$i]['sales'] ?? 0),
                'orders' => $ahead ? null : (int) ($current[$i]['orders'] ?? 0),
                'prevSales' => $previous ? (float) ($before[$i]['sales'] ?? 0) : null,
                'prevOrders' => $previous ? (int) ($before[$i]['orders'] ?? 0) : null,
            ];
        }

        return [
            'points' => $points,
            'change' => self::change($range),
            'compared' => $previous !== null,
            'hourly' => $hourly,
        ];
    }

    /** Percentage change, or null when there was nothing to compare against. */
    public static function percent(float $now, float $before): ?float
    {
        return $before > 0 ? round(($now - $before) / $before * 100) : null;
    }

    private static function sold(DateRange $range)
    {
        return $range->constrain(Order::whereNotIn('status', Order::NOT_SALES));
    }

    /** @return Collection<int, array{sales: float, orders: int}> keyed by point */
    private static function buckets(DateRange $range, Carbon $start, bool $hourly, int $per): Collection
    {
        if ($hourly) {
            // A day of orders is a handful of rows, and grouping by hour in
            // the shop's timezone is written differently by each database.
            return self::sold($range)->get(['created_at', 'total'])
                ->groupBy(fn ($o) => (int) $o->created_at->copy()->setTimezone(DateRange::timezone())->format('G'))
                ->map(fn ($rows) => ['sales' => (float) $rows->sum('total'), 'orders' => $rows->count()]);
        }

        return self::sold($range)
            ->selectRaw(DateRange::localDate('created_at').' as d, SUM(total) as t, COUNT(*) as n')
            ->groupBy('d')->toBase()->get()
            ->groupBy(fn ($r) => intdiv((int) round($start->diffInDays(Carbon::parse($r->d, DateRange::timezone()))), $per))
            ->map(fn ($rows) => ['sales' => (float) $rows->sum('t'), 'orders' => (int) $rows->sum('n')]);
    }

    /** @return array{sales: ?float, orders: ?float, aov: ?float} */
    private static function change(DateRange $range): array
    {
        $before = $range->previousToDate();

        if (! $before) {
            return ['sales' => null, 'orders' => null, 'aov' => null];
        }

        $sum = fn (DateRange $r) => self::sold($r)->toBase()->selectRaw('COALESCE(SUM(total), 0) as t, COUNT(*) as n')->first();
        $a = $sum($range);
        $b = $sum($before);

        return [
            'sales' => self::percent((float) $a->t, (float) $b->t),
            'orders' => self::percent((float) $a->n, (float) $b->n),
            'aov' => $a->n && $b->n ? self::percent($a->t / $a->n, $b->t / $b->n) : null,
        ];
    }
}
