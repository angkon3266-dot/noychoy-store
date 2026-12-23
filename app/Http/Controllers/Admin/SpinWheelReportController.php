<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\SpinWheelSpin;
use App\Support\SpinWheel;
use Illuminate\Http\Request;

/**
 * Spin & win report (owner, 2026-11-29): how often the wheel is spun, what it
 * gives away, whether the prizes turn into orders, and where the spinners
 * came from.
 *
 * Three sources, each the truest for its question:
 *  - spin_wheel_spins — every spin, "Try again" included, with the visitor's
 *    attribution. Only exists from 29 Nov 2026.
 *  - coupons (source = spin_wheel) — every prize ever won, back to launch.
 *  - orders carrying a wheel code — what the prizes actually cost and earned,
 *    with the order's own traffic source (so history has a source too).
 */
class SpinWheelReportController extends Controller
{
    public const RANGES = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'all' => 'All time'];

    public function __invoke(Request $request)
    {
        $range = array_key_exists((string) $request->query('days'), self::RANGES) ? (string) $request->query('days') : '30';
        $since = $range === 'all' ? null : store_time(now())->subDays((int) $range)->startOfDay()->utc();
        $inRange = fn ($q) => $since ? $q->where('created_at', '>=', $since) : $q;

        // ── Spins (logged from 29 Nov 2026) ───────────────────────────────
        $spins = $inRange(SpinWheelSpin::query())->get();
        $logStarted = ($first = SpinWheelSpin::min('created_at')) ? \Illuminate\Support\Carbon::parse($first) : null;

        $bySlice = $spins->groupBy('segment_label')
            ->map(fn ($g, $label) => [
                'label' => $label,
                'type' => $g->first()->segment_type,
                'spins' => $g->count(),
            ])
            ->sortByDesc('spins')->values();

        // ── Prizes (every wheel coupon, back to launch) ───────────────────
        $prizes = $inRange(Coupon::where('source', SpinWheel::SOURCE))->get(['id', 'code', 'label', 'free_shipping', 'created_at', 'used_count']);

        // ── Orders that used a wheel code ─────────────────────────────────
        // Placed in the range, whenever the prize was won.
        $wheelCodes = Coupon::where('source', SpinWheel::SOURCE)->select('code');
        $orders = $inRange(Order::whereIn('coupon_code', $wheelCodes))
            ->latest()
            ->get(['id', 'order_number', 'customer_name', 'customer_phone', 'coupon_code', 'status', 'discount',
                'wallet_amount', 'total', 'source_channel', 'source_campaign', 'created_at']);
        $live = $orders->reject(fn ($o) => in_array($o->status, Order::NOT_SALES, true));
        // The wheel's own share of `discount` — wallet credit rides in it too.
        $wheelDiscount = fn ($o) => max(0, (float) $o->discount - (float) $o->wallet_amount);
        $freeDeliveryCodes = Coupon::where('source', SpinWheel::SOURCE)->where('free_shipping', true)->pluck('code')->flip();

        $totals = [
            'spins' => $spins->count(),
            'prize_spins' => $spins->where('segment_type', '!=', 'none')->count(),
            'prizes' => $prizes->count(),
            'orders' => $orders->count(),
            'live_orders' => $live->count(),
            'delivered' => $orders->where('status', 'delivered')->count(),
            'cancelled' => $orders->count() - $live->count(),
            'discount' => $live->sum($wheelDiscount),
            'free_delivery_orders' => $live->filter(fn ($o) => $freeDeliveryCodes->has($o->coupon_code))->count(),
            'revenue' => (float) $live->sum('total'),
        ];
        $totals['use_rate'] = $totals['prizes'] > 0
            ? round(100 * $prizes->where('used_count', '>', 0)->count() / $totals['prizes'])
            : null;

        // ── Where spinners came from (the spin log) ───────────────────────
        $usedCodes = Order::whereIn('coupon_code', $spins->pluck('coupon_code')->filter()->unique())
            ->pluck('id', 'coupon_code');
        $spinSources = $spins->groupBy(fn ($s) => $s->source_channel ?: 'direct')
            ->map(fn ($g, $ch) => [
                'channel' => $ch,
                'spins' => $g->count(),
                'prizes' => $g->where('segment_type', '!=', 'none')->count(),
                'orders' => $g->filter(fn ($s) => $s->coupon_code && $usedCodes->has($s->coupon_code))->count(),
            ])
            ->sortByDesc('spins')->values();

        // ── Where the wheel's orders came from (orders, so history too) ───
        $orderSources = $orders->groupBy(fn ($o) => $o->source_channel ?: 'direct')
            ->map(function ($g, $ch) use ($wheelDiscount) {
                $l = $g->reject(fn ($o) => in_array($o->status, Order::NOT_SALES, true));

                return [
                    'channel' => $ch,
                    'orders' => $g->count(),
                    'revenue' => (float) $l->sum('total'),
                    'discount' => $l->sum($wheelDiscount),
                ];
            })
            ->sortByDesc('orders')->values();

        // ── Recent spins, each with the order its prize reached ───────────
        $recent = $inRange(SpinWheelSpin::query())->latest('id')->limit(50)->get();
        $recentOrders = Order::whereIn('coupon_code', $recent->pluck('coupon_code')->filter())
            ->get(['id', 'order_number', 'coupon_code', 'status'])->keyBy('coupon_code');

        return view('admin.offers.spin-report', compact(
            'range', 'since', 'logStarted', 'totals', 'bySlice', 'spinSources', 'orderSources',
            'orders', 'recent', 'recentOrders', 'wheelDiscount',
        ) + ['ranges' => self::RANGES]);
    }
}
