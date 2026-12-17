<?php

namespace App\Services\Meta;

use App\Models\AdSpendDay;
use App\Models\Expense;
use App\Support\AdVat;
use App\Support\DateRange;
use Carbon\Carbon;

/**
 * Each day's Meta ad spend as an expense, VAT on top (owner, 2026-12-17:
 * "add the meta expense daily in the expense tracker with 15% vat"), so the
 * Expenses page and the dashboard's net profit carry the ads without anyone
 * typing them in.
 *
 * One row a day, category "Facebook / Instagram ads", named by auto_key
 * "meta_ads:Y-m-d" and rewritten on every run from ad_spend_days (which the
 * hourly sync keeps current; Meta revises the last couple of days, and today
 * grows through the day). A day the owner has already logged by hand in that
 * category is left alone — her figure is the bill — and editing an automatic
 * row turns it into hers (ExpenseController clears auto_key).
 */
class MetaAdExpenses
{
    public const CATEGORY = 'Facebook / Instagram ads';

    public const PREFIX = 'meta_ads:';

    /**
     * Write the last $days days, today included.
     *
     * @return array{written: int, manual: list<string>, removed: int}
     */
    public function sync(int $days = 3): array
    {
        $tz = DateRange::timezone();
        $today = Carbon::now($tz)->startOfDay();
        $from = $today->copy()->subDays(max(1, $days) - 1);

        $spend = AdSpendDay::query()
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $today->toDateString())
            ->selectRaw('date, SUM(spend) as spend')->groupBy('date')->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->date)->toDateString() => round((float) $r->spend, 2)]);

        $manualDays = Expense::query()
            ->whereNull('auto_key')->where('category', self::CATEGORY)
            ->whereDate('spent_on', '>=', $from->toDateString())->whereDate('spent_on', '<=', $today->toDateString())
            ->get(['spent_on'])->map(fn ($e) => $e->spent_on->toDateString())->unique()->flip();

        $rate = AdVat::rate();
        $out = ['written' => 0, 'manual' => [], 'removed' => 0];

        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $day = $d->toDateString();
            $key = self::PREFIX.$day;
            $amount = (float) ($spend[$day] ?? 0);

            if (isset($manualDays[$day])) {
                $out['manual'][] = $day;
                // Logged by hand meanwhile: don't count the day twice.
                $out['removed'] += Expense::where('auto_key', $key)->delete();

                continue;
            }

            if ($amount <= 0) {
                $out['removed'] += Expense::where('auto_key', $key)->delete();

                continue;
            }

            Expense::updateOrCreate(['auto_key' => $key], [
                'spent_on' => $day,
                'category' => self::CATEGORY,
                'amount' => $amount,
                'vat_rate' => $rate,
                'vat_amount' => Expense::vatOn($amount, $rate),
                'paid_to' => 'Meta',
                'description' => 'Meta ad spend for the day, added automatically from the ad account'
                    .($day === $today->toDateString() ? ' (still running — updates through the day)' : ''),
            ]);
            $out['written']++;
        }

        return $out;
    }
}
