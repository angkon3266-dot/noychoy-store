<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PointTransaction;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Central loyalty / points engine.
 *
 *   Earn   : 1000৳ spent = 100 points  (config 'earn_per_taka')
 *   Redeem : 100 points = 5৳           (config 'redeem_value', in multiples of 'redeem_step')
 *
 * Awards are idempotent when tied to a reference model (Order / Review), so the
 * same order can never grant points twice even if the status flips repeatedly.
 */
class LoyaltyService
{
    public function enabled(): bool
    {
        return (bool) Setting::get('loyalty_enabled', config('loyalty.enabled', true));
    }

    // ── Admin-configurable rates (Setting override → config default) ─────────

    /** Points earned per taka spent. */
    public function earnPerTaka(): float
    {
        return (float) Setting::get('loyalty_earn_per_taka', config('loyalty.earn_per_taka', 0.1));
    }

    /** Taka value of one point. */
    public function redeemValue(): float
    {
        return (float) Setting::get('loyalty_redeem_value', config('loyalty.redeem_value', 0.05));
    }

    public function reviewPoints(): int
    {
        return (int) Setting::get('loyalty_review_points', config('loyalty.review_points', 200));
    }

    public function signupPoints(): int
    {
        return (int) Setting::get('loyalty_signup_points', config('loyalty.signup_points', 0));
    }

    /** Points to BOTH sides of a referral when the invited customer's first order is delivered. */
    public function referralPoints(): int
    {
        return (int) Setting::get('loyalty_referral_points', config('loyalty.referral_points', 300));
    }

    // ── Conversions ─────────────────────────────────────────────────────────

    /** Points earned for spending an amount of money. */
    public function pointsForSpend(float $amount): int
    {
        return (int) floor(max(0, $amount) * $this->earnPerTaka());
    }

    /** Taka value of a number of points. */
    public function pointsValue(int $points): float
    {
        return round(max(0, $points) * $this->redeemValue(), 2);
    }

    public function redeemStep(): int
    {
        return max(1, (int) config('loyalty.redeem_step', 100));
    }

    public function minRedeem(): int
    {
        return max(1, (int) config('loyalty.min_redeem', 100));
    }

    /**
     * Clamp a requested redemption to: customer balance, redeem step, and a cap
     * (e.g. the order subtotal in taka). Returns whole, valid points to redeem.
     */
    public function clampRedeemable(int $requested, int $balance, float $capTaka): int
    {
        $step = $this->redeemStep();
        $maxByValue = (int) (floor($capTaka / $this->pointsValue($step)) * $step); // points whose value ≤ cap
        $points = min($requested, $balance, $maxByValue);
        $points = (int) (floor($points / $step) * $step); // snap to step

        return $points >= $this->minRedeem() ? $points : 0;
    }

    // ── Ledger ──────────────────────────────────────────────────────────────

    /**
     * Award (or deduct, if negative) points. Idempotent per (customer, type, reference).
     * Returns the PointTransaction, or null if it already existed / was a no-op.
     */
    public function award(Customer $customer, int $points, string $type, ?string $description = null, ?Model $reference = null): ?PointTransaction
    {
        if ($points === 0) {
            return null;
        }

        return DB::transaction(function () use ($customer, $points, $type, $description, $reference) {
            if ($reference) {
                // Two requests paying for the same thing wait here for each
                // other, so the second one sees the first one's row below.
                Customer::whereKey($customer->getKey())->lockForUpdate()->first(['id']);

                $exists = PointTransaction::where('customer_id', $customer->id)
                    ->where('type', $type)
                    ->where('reference_type', $reference->getMorphClass())
                    ->where('reference_id', $reference->getKey())
                    ->exists();
                if ($exists) {
                    return null;
                }
            }

            return $this->record($customer, $points, $type, $description, $reference);
        });
    }

    /** Write a points movement and move the balance with it. No duplicate check: award() is the way in. */
    private function record(Customer $customer, int $points, string $type, ?string $description, ?Model $reference): PointTransaction
    {
        return DB::transaction(function () use ($customer, $points, $type, $description, $reference) {
            $tx = PointTransaction::create([
                'customer_id' => $customer->id,
                'points' => $points,
                'type' => $type,
                'description' => $description,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
            ]);

            $customer->increment('points', $points);
            if ($points > 0) {
                $customer->increment('points_lifetime', $points);
            }

            return $tx;
        });
    }

    public function reviewPhotoBonus(): int
    {
        return (int) Setting::get('loyalty_review_photo_bonus', config('loyalty.review_photo_bonus', 100));
    }

    // ── Membership tiers ──────────────────────────────────────────────────────

    /**
     * @return array{current:array,next:?array,lifetime:int,to_next:int,progress:int}
     */
    public function tierFor(Customer $customer): array
    {
        $tiers = collect(config('loyalty.tiers', []))->sortBy('min_points')->values();
        $lifetime = (int) $customer->points_lifetime;

        $current = $tiers->first() ?? ['key' => 'silver', 'label' => 'Member', 'min_points' => 0, 'multiplier' => 1.0, 'perk' => ''];
        foreach ($tiers as $t) {
            if ($lifetime >= $t['min_points']) {
                $current = $t;
            }
        }
        $next = $tiers->first(fn ($t) => $t['min_points'] > $lifetime);

        $span = $next ? max(1, $next['min_points'] - $current['min_points']) : 1;

        return [
            'current' => $current,
            'next' => $next,
            'lifetime' => $lifetime,
            'to_next' => $next ? max(0, $next['min_points'] - $lifetime) : 0,
            'progress' => $next ? (int) min(100, round(($lifetime - $current['min_points']) / $span * 100)) : 100,
        ];
    }

    public function tierMultiplier(Customer $customer): float
    {
        return (float) ($this->tierFor($customer)['current']['multiplier'] ?? 1.0);
    }

    /** Award the earn-on-delivery points for an order (idempotent), boosted by tier. */
    public function awardForOrder(\App\Models\Order $order): ?PointTransaction
    {
        if (! $this->enabled() || ! $order->customer) {
            return null;
        }
        $points = (int) round($this->pointsForSpend((float) $order->subtotal) * $this->tierMultiplier($order->customer));
        if ($points <= 0) {
            return null;
        }

        $tx = $this->award($order->customer, $points, 'earn_order', 'Order '.$order->order_number.' delivered', $order);
        if ($tx) {
            $order->update(['points_earned' => $points]);
        }

        return $tx;
    }

    /**
     * Pay the referral reward — the same points to the inviter and the invited
     * customer — the first time an invited customer's order is delivered.
     *
     * `referral_rewarded` is the belt, the (type, order) dedupe in award() is
     * the braces: a delivered → returned → delivered flip-flop can pass the
     * status guard in TransitionOrderStatus, and neither side may be paid twice.
     */
    public function awardReferralForOrder(\App\Models\Order $order): bool
    {
        $customer = $order->customer;
        if (! $this->enabled() || ! $customer || ! $customer->referred_by || $customer->referral_rewarded) {
            return false;
        }

        $referrer = Customer::find($customer->referred_by);
        $points = $this->referralPoints();
        if (! $referrer || $referrer->id === $customer->id || $points <= 0) {
            return false;
        }

        $this->award($referrer, $points, 'referral_referrer', 'Referral: '.$customer->firstName().'\'s first order '.$order->order_number.' delivered', $order);
        $this->award($customer, $points, 'referral_referred', 'Welcome referral bonus — order '.$order->order_number.' delivered', $order);
        $customer->forceFill(['referral_rewarded' => true])->saveQuietly();

        try {
            $notifications = app(\App\Services\NotificationService::class);
            $notifications->broadcast([
                'type' => 'referral', 'icon' => '🎉',
                'title' => $points.' points for inviting '.$customer->firstName(),
                'body' => 'Their first order was delivered — the points are in your balance.',
                'url' => route('account.referrals'), 'cta_label' => 'My invites',
                'recipient_ids' => [$referrer->id],
            ]);
            $notifications->broadcast([
                'type' => 'referral', 'icon' => '🎉',
                'title' => $points.' welcome points from '.$referrer->firstName().'\'s invite',
                'body' => 'Your first order was delivered — spend them on your next one at checkout.',
                'url' => route('account'), 'cta_label' => 'My points',
                'recipient_ids' => [$customer->id],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return true;
    }

    /**
     * Take a referral reward back when the order that earned it unwinds, so
     * a returned parcel cannot mint points for two people. The flag is reset,
     * so a genuine later first delivery pays out again.
     */
    public function reverseReferralForOrder(\App\Models\Order $order): bool
    {
        $customer = $order->customer;
        if (! $customer || ! $customer->referral_rewarded) {
            return false;
        }

        $paid = PointTransaction::where('reference_id', $order->id)
            ->whereIn('type', ['referral_referrer', 'referral_referred'])
            ->get();
        if ($paid->isEmpty()) {
            return false;
        }

        foreach ($paid as $tx) {
            if ($who = Customer::find($tx->customer_id)) {
                $this->award($who, -(int) $tx->points, $tx->type.'_reverse', 'Order '.$order->order_number.' returned — referral points reversed', $order);
            }
        }
        $customer->forceFill(['referral_rewarded' => false])->saveQuietly();

        return true;
    }

    /**
     * Undo the earn-on-delivery award for an order that came back.
     *
     * Deliberately not a plain negative award(): award() dedupes on
     * (type, reference), so a second 'earn_order' row for the same order would
     * be dropped. This writes its own reversal type, and only once.
     */
    public function reverseForOrder(\App\Models\Order $order): ?PointTransaction
    {
        $earned = (int) $order->points_earned;
        if (! $order->customer || $earned <= 0) {
            return null;
        }

        $tx = $this->award(
            $order->customer, -$earned, 'reverse_order',
            'Order '.$order->order_number.' returned — points reversed', $order,
        );

        if ($tx) {
            $order->update(['points_earned' => 0]);
        }

        return $tx;
    }

    /**
     * Give back the points a customer SPENT on an order that unwound.
     *
     * Earned points and redeemed points are two different ledgers. reverseForOrder
     * claws back what the delivery earned; this returns what the customer paid
     * with. Without it a cancelled parcel leaves them out of pocket in points for
     * a sale that never happened — they paid, and got neither the goods nor the
     * points back.
     *
     * A distinct transaction type is required, not optional: award() dedupes on
     * type + reference, so reusing 'redeem' would be silently swallowed by the
     * original deduction.
     */
    public function refundRedemptionForOrder(\App\Models\Order $order, ?string $why = null): ?PointTransaction
    {
        $spent = (int) $order->points_redeemed;

        if (! $order->customer || $spent <= 0) {
            return null;
        }

        // An order brought back (after a rejection, or out of the Trash) has
        // had its points returned once already, and award() would take another
        // return for a repeat. points_redeemed is what guards it: it only holds
        // points that are spent right now.
        $again = PointTransaction::where('type', 'redeem_again')
            ->where('reference_type', $order->getMorphClass())->where('reference_id', $order->getKey())->exists();

        $note = 'Order '.$order->order_number.' '.($why ?? 'cancelled').' — points returned';
        $tx = $again
            ? $this->record($order->customer, $spent, 'refund_redeem_again', $note, $order)
            : $this->award($order->customer, $spent, 'refund_redeem', $note, $order);

        if ($tx) {
            // Zeroed so a status flip-flop cannot refund the same points twice.
            $order->update(['points_redeemed' => 0]);
        }

        return $tx;
    }

    /**
     * The points an order has to take again to be live: what its first refund
     * returned, read off the ledger because the refund zeroes points_redeemed.
     * Nothing while the order still holds its points.
     */
    protected function pointsToRespend(\App\Models\Order $order): int
    {
        if ((int) $order->points_redeemed > 0) {
            return 0;
        }

        return max(0, (int) PointTransaction::where('customer_id', $order->customer_id)->where('type', 'refund_redeem')
            ->where('reference_type', $order->getMorphClass())->where('reference_id', $order->getKey())->sum('points'));
    }

    /**
     * What respendForOrder() would find missing, without taking anything: the
     * question asked before a cancelled order is booked with the courier again.
     *
     * @return int|null How many points the customer is short, or null when all is well.
     */
    public function shortForRespend(\App\Models\Order $order): ?int
    {
        $returned = $this->pointsToRespend($order);
        $balance = $returned > 0 ? (int) Customer::whereKey($order->customer_id)->value('points') : 0;

        return $balance < $returned ? $returned - max(0, $balance) : null;
    }

    /**
     * Spend an order's points again when a cancelled or returned order is made
     * live again (TransitionOrderStatus), a rejected one is brought back
     * (restoreRejected) or one comes out of the Trash: exactly what
     * refundRedemptionForOrder() returned.
     *
     * @return int|null How many points the customer is short, or null when all is well.
     */
    public function respendForOrder(\App\Models\Order $order): ?int
    {
        return DB::transaction(function () use ($order) {
            $returned = $this->pointsToRespend($order);
            if ($returned <= 0) {
                return null;
            }

            $customer = Customer::whereKey($order->customer_id)->lockForUpdate()->first();
            if (($balance = (int) $customer?->points) < $returned) {
                return $returned - max(0, $balance);
            }

            $this->record($customer, -$returned, 'redeem_again', 'Redeemed on order '.$order->order_number.' (made live again)', $order);
            // The return counted towards lifetime points, as award() does
            // with every credit; undone with it, or the member tier would keep them.
            $customer->decrement('points_lifetime', min($returned, (int) $customer->points_lifetime));
            $order->update(['points_redeemed' => $returned]);

            return null;
        });
    }

    // ── Weekly milestones ─────────────────────────────────────────────────────

    /**
     * Milestone progress for the current week.
     *
     * @return array<int, array{key:string,label:string,points:int,icon:string,done:bool}>
     */
    public function weeklyMilestones(Customer $customer): array
    {
        $weekStart = store_time(now())->startOfWeek()->utc();
        $doneTypes = PointTransaction::where('customer_id', $customer->id)
            ->where('created_at', '>=', $weekStart)
            ->pluck('type')->unique()->all();

        return collect(config('loyalty.milestones', []))->map(fn ($m) => [
            'key' => $m['key'],
            'label' => $m['label'],
            'points' => (int) $m['points'],
            'icon' => $m['icon'] ?? '✨',
            'done' => in_array($m['key'], $doneTypes, true),
        ])->all();
    }
}
