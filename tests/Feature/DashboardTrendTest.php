<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\DashboardTrend;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The dashboard's sales line and its changes (the 2026-12-27 redesign): each
 * point stands beside the same point of the period before, and a day that is
 * still running is measured against the same hours of the day before.
 */
class DashboardTrendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 1:26 pm in the shop.
        $this->travelTo(Carbon::parse('2026-12-27 13:26', DateRange::timezone()));
    }

    private function order(string $local, float $total, string $status = 'processing'): Order
    {
        static $n = 0;
        $order = Order::create([
            'order_number' => 'T-'.(++$n), 'customer_name' => 'Rina', 'customer_phone' => '01712345678',
            'shipping_address' => 'House 4', 'status' => $status, 'subtotal' => $total, 'total' => $total,
        ]);
        $order->forceFill(['created_at' => Carbon::parse($local, DateRange::timezone())->utc()])->saveQuietly();

        return $order;
    }

    public function test_the_period_before_today_starts_at_midnight_yesterday(): void
    {
        $previous = DateRange::preset('today')->previous();

        $this->assertSame('2026-12-26 00:00:00', $previous->start->copy()->setTimezone(DateRange::timezone())->toDateTimeString());
        $this->assertSame('2026-12-26 23:59:59', $previous->end->copy()->setTimezone(DateRange::timezone())->toDateTimeString());
    }

    public function test_today_is_drawn_by_the_hour_beside_yesterday_and_stops_at_now(): void
    {
        $this->order('2026-12-27 09:10', 1000);
        $this->order('2026-12-27 09:40', 500);
        $this->order('2026-12-26 09:05', 700);
        $this->order('2026-12-27 10:00', 9000, 'cancelled');

        $trend = DashboardTrend::for(DateRange::preset('today'));

        $this->assertTrue($trend['hourly']);
        $this->assertCount(24, $trend['points']);
        $this->assertSame('26 Dec, 9 am', $trend['points'][9]['was']);
        $this->assertSame(1500.0, $trend['points'][9]['sales']);
        $this->assertSame(2, $trend['points'][9]['orders']);
        $this->assertSame(700.0, $trend['points'][9]['prevSales']);
        $this->assertSame(0.0, $trend['points'][10]['sales']);
        $this->assertNull($trend['points'][14]['sales'], 'an hour that has not happened is not a zero');
    }

    public function test_the_change_compares_the_same_hours(): void
    {
        $this->order('2026-12-27 09:00', 1500);
        $this->order('2026-12-26 09:00', 1000);
        $this->order('2026-12-26 20:00', 8000);   // later than now: not in it yet

        $this->assertSame(50.0, DashboardTrend::for(DateRange::preset('today'))['change']['sales']);
        $this->assertNull(DashboardTrend::percent(100, 0));
    }

    public function test_a_week_lines_each_day_up_with_the_week_before(): void
    {
        $this->order('2026-12-27 09:00', 300);
        $this->order('2026-12-20 09:00', 200);

        $points = DashboardTrend::for(DateRange::preset('7d'))['points'];
        $last = end($points);

        $this->assertSame(['27 Dec', '20 Dec', 300.0, 200.0], [$last['label'], $last['was'], $last['sales'], $last['prevSales']]);
    }

    public function test_the_dashboard_leads_with_what_is_waiting(): void
    {
        $this->order('2026-12-27 09:00', 300);
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-todo', false)
            ->assertSee('to process')
            ->assertDontSee('reviews to check');
    }
}
