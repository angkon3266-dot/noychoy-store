<?php

namespace App\Actions;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\LoyaltyService;
use App\Services\NotificationService;
use App\Services\PushTemplateService;

/**
 * The single place an order changes status.
 *
 * Moving an order to a new status is never just a column write — stock has to
 * be released or re-reserved, loyalty points awarded on delivery, history
 * recorded and the customer pushed. Those effects used to live inside
 * Admin\OrderController, so the Steadfast webhook — which updates the *same*
 * orders from the courier's side — wrote `status` directly and silently skipped
 * all of them: a courier cancellation never returned its stock to inventory,
 * and a courier delivery never paid out the customer's points.
 *
 * Both callers now go through here, so the two paths cannot drift again.
 */
class TransitionOrderStatus
{
    /** Statuses that free the stock an order had reserved. Returned goods are
     *  intentionally NOT auto-restocked (they may be damaged / need inspection).
     *  A partial delivery is a cancellation for this shop (Order::NOT_SALES). */
    protected const RELEASE_STATUSES = ['cancelled', 'partially_delivered'];

    /**
     * @param  string  $by  Who made the change, for the history entry.
     * @return bool True if the status actually changed.
     */
    public function handle(Order $order, string $status, ?string $note = null, string $by = 'System'): bool
    {
        $changed = \Illuminate\Support\Facades\DB::transaction(function () use ($order, $status, $note, $by) {
            // Decide from the row as it is NOW, not as the caller loaded it.
            // The courier paths hold an order across a Steadfast call of up to
            // 30 s; if the webhook cancelled (and restocked) it meanwhile, the
            // stale copy still read "shipped, not restocked" and restocked it a
            // second time — or paid a delivery's points twice. The row lock
            // makes the second caller wait, then see the first one's work.
            // withHeld(): an order held for approval is resolved through here too.
            $locked = Order::withHeld()->whereKey($order->getKey())->lockForUpdate()->first();
            if ($locked) {
                $order->setRawAttributes($locked->getAttributes(), true);
            }

            return $this->transition($order, $status, $note, $by);
        });

        // Outside the lock: a push is an HTTP call, never something to hold
        // an order row for.
        if ($changed) {
            $this->push($order->fresh(), $status);
            $this->whatsapp($order, $status);
        }

        return $changed;
    }

    /**
     * An administrator's decision on an order held for approval
     * (App\Support\OrderScreening, owner 2026-12-14: "only I can convert them
     * to order").
     *
     * Approved, it becomes an ordinary "processing" order from this moment: it
     * joins the lists and the customer's totals (the move out of NOT_SALES
     * recounts them), and the effects every new order has — staff alert, the
     * customer's "order received", Meta's Purchase — go out now, with the
     * browser context kept from the checkout. Rejected, it is cancelled the
     * usual way (stock back, wallet and points returned) and stays hidden.
     *
     * @return bool False when it was not waiting any more (decided in another tab).
     */
    public function resolveHold(Order $order, bool $approve, string $by, ?string $note = null): bool
    {
        // The decision and the status move commit together. As two steps, a
        // process killed between them left an approved order still reading
        // "held": out of the approval queue, in no list, and never announced.
        $resolved = \Illuminate\Support\Facades\DB::transaction(function () use ($order, $approve, $by, $note) {
            $locked = Order::withHeld()->whereKey($order->getKey())->lockForUpdate()->first();
            if (! $locked || ! $locked->isAwaitingApproval()) {
                return false;
            }

            $locked->update([
                'is_held' => ! $approve,
                'hold_resolved_at' => now(),
                'hold_resolved_by' => $by,
                'hold_outcome' => $approve ? 'approved' : 'rejected',
            ]);
            $order->setRawAttributes($locked->getAttributes(), true);

            // transition(), not handle(): neither status pushes or messages
            // the customer, and handle()'s HTTP calls must not run in here.
            $this->transition(
                $order,
                $approve ? 'processing' : 'cancelled',
                $note ?: ($approve ? 'Approved after the courier check held it' : 'Rejected after the courier check held it'),
                $by,
            );

            return true;
        });

        if (! $resolved) {
            return false;
        }

        if ($approve) {
            // A held order never stamped the customer's last order (PlaceOrder
            // skips the rollups), and the recount on the way out of "held"
            // only does the two totals: without this a first-time buyer had
            // one order and no last-order date, so she fell out of every
            // recency segment and straight into "lapsed" coupons.
            $customer = $order->customer()->first();
            if ($customer && $order->created_at && ($customer->last_order_at === null || $customer->last_order_at->lt($order->created_at))) {
                $customer->forceFill(['last_order_at' => $order->created_at])->saveQuietly();
            }

            // Meta refuses an event dated more than seven days back. The
            // checkout's own moment is the honest one, so it is kept while it
            // is still accepted; an approval later than that is dated now
            // rather than lost.
            $context = (array) ($order->hold_meta['context'] ?? []);
            if (isset($context['time']) && (int) $context['time'] < now()->subDays(6)->getTimestamp()) {
                $context['time'] = now()->getTimestamp();
            }

            \App\Jobs\SendOrderPlacedEffects::dispatch($order->fresh(), $context);
        } else {
            $this->forgetCustomerOfRejectedHold($order);
        }

        return true;
    }

    /**
     * A rejected held order was the only thing its customer row existed for:
     * the checkout made the row (hold_meta.new_customer), and the order is now
     * hidden for good. Left behind, the number sat in Admin → Customers with
     * no orders, in the "new customers" count and in every "has not ordered
     * yet" segment — a fake buyer, on the marketing lists.
     *
     * Only ever a row with nothing else to its name: no account, no points,
     * no other order of any kind. Anything in doubt is left alone.
     */
    protected function forgetCustomerOfRejectedHold(Order $order): void
    {
        try {
            if (! ($order->hold_meta['new_customer'] ?? false)) {
                return;
            }

            $customer = $order->customer()->first();
            if (! $customer
                || filled($customer->getRawOriginal('password')) || filled($customer->google_id)
                || (int) $customer->points !== 0 || (int) $customer->points_lifetime !== 0
                || Order::withoutGlobalScopes()->where('customer_id', $customer->id)->whereKeyNot($order->getKey())->exists()) {
                return;
            }

            // Not through the foreign key alone: SQLite only nulls it when
            // foreign keys are switched on.
            Order::withoutGlobalScopes()->whereKey($order->getKey())->update(['customer_id' => null]);
            $order->setAttribute('customer_id', null)->syncOriginalAttribute('customer_id');
            $customer->delete();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** handle()'s work, on a freshly locked order. */
    protected function transition(Order $order, string $status, ?string $note, string $by): bool
    {
        // The stored value: on a storefront request a held order reads "processing".
        $from = $order->getRawOriginal('status') ?? $order->status;

        $order->update(['status' => $status]);
        $order->history()->create([
            'status' => $status,
            'note' => $note,
            'created_by' => $by,
        ]);

        // A no-op status write still gets a history row (an admin re-saving the
        // same status is a deliberate audit event), but must not double-adjust
        // stock or re-award points.
        if ($from === $status) {
            return false;
        }

        $this->syncStock($order, $from, $status);

        // Into or out of cancelled/returned, the order stops or starts being a
        // sale, so the customer's order count and spend follow it.
        if (in_array($from, Order::NOT_SALES, true) !== in_array($status, Order::NOT_SALES, true)) {
            $order->customer?->recountOrders();
        }

        if ($status === 'delivered') {
            app(LoyaltyService::class)->awardForOrder($order->fresh('customer'));
            // An invited customer's first delivery pays the referral, both ways.
            app(LoyaltyService::class)->awardReferralForOrder($order->fresh('customer'));
            // Wallet cashback on what she paid for the products (owner, 2026-12-13).
            app(\App\Services\WalletService::class)->awardCashbackForOrder($order->fresh());

            // On cash on delivery, "delivered" IS the payment — the courier
            // took the money at the door. Nothing in the codebase ever moved
            // payment_status off 'unpaid', so the column existed and every
            // order sat in it forever, and the shop had no money trail at all.
            // Anything except an explicit refund becomes paid — including a
            // null, which is what older rows written before this column was
            // used actually hold. Matching only the literal 'unpaid' would
            // have quietly skipped every one of them.
            if ($order->payment_status !== 'refunded' && $order->payment_status !== 'paid') {
                $order->update(['payment_status' => 'paid']);
            }
        }

        // A parcel that came back was never paid for.
        if (in_array($status, Order::NOT_SALES, true) && $order->payment_status === 'paid') {
            $order->update(['payment_status' => 'unpaid']);
        }

        // Points are earned by a delivery that sticks. If a delivered order is
        // later returned or cancelled, take them back — otherwise a returned
        // parcel leaves the customer holding points for a sale that unwound.
        if ($from === 'delivered' && in_array($status, Order::NOT_SALES, true)) {
            app(LoyaltyService::class)->reverseForOrder($order->fresh('customer'));
            app(LoyaltyService::class)->reverseReferralForOrder($order->fresh('customer'));
            app(\App\Services\WalletService::class)->reverseCashbackForOrder($order->fresh());
        }

        // Points the customer SPENT are a different ledger from points they
        // earned, and they come back whenever the order unwinds — not only
        // from 'delivered'. A cancellation at any stage otherwise leaves them
        // having paid with points for goods that never shipped.
        if (in_array($status, Order::NOT_SALES, true)) {
            app(LoyaltyService::class)->refundRedemptionForOrder($order->fresh('customer'));
            // Wallet credit spent on it goes back to the number, the same way.
            app(\App\Services\WalletService::class)->refundForOrder($order);
        }

        return true;
    }

    /**
     * Follow the courier's verdict.
     *
     * The courier knows what physically happened, so a settled outcome moves the
     * order by itself — a clean delivery to `delivered` (final, locked), a
     * cancellation or partial delivery to `cancelled` (still editable, because
     * the shop has to decide what to do about it).
     *
     * Called from all three places the courier status can arrive: the Steadfast
     * webhook, the "Refresh status" button, and the best-effort refresh when an
     * admin opens the order. Idempotent — a repeat of the same verdict is a
     * no-op.
     *
     * @return bool True if the order's status actually moved.
     */
    public function applyCourierStatus(Order $order, ?string $rawCourierStatus, string $by = 'Courier'): bool
    {
        $target = Order::statusForCourierStatus($rawCourierStatus);

        // Re-read first: a webhook may have applied this same verdict while
        // the caller was waiting on Steadfast — then there is nothing to do,
        // not even a history line.
        if ($target !== null && $order->exists) {
            $order->setRawAttributes(Order::whereKey($order->getKey())->first()?->getAttributes() ?? $order->getAttributes(), true);
        }

        if ($target === null || $order->status === $target) {
            return false;
        }

        return $this->handle(
            $order,
            $target,
            'Courier reported: '.$rawCourierStatus,
            $by,
        );
    }

    /**
     * Release stock back to inventory when an order enters "cancelled", and
     * re-deduct it when the order goes live again. The stock_restored flag is
     * the truth about where the pieces are, which makes both directions
     * idempotent.
     *
     * "Returned" moves nothing either way. Coming from a live order, the goods
     * are not restocked until someone has looked at them (see
     * RELEASE_STATUSES). Coming from "cancelled", they were restocked when
     * the courier cancelled — and marking the order Returned once the parcel
     * physically arrives used to take them off the shelf again (2026-09-19),
     * because leaving "cancelled" for anything re-reserved.
     */
    public function syncStock(Order $order, string $from, string $to): void
    {
        $nowReleased = in_array($to, self::RELEASE_STATUSES, true);
        $nowLive = ! $nowReleased && $to !== 'returned';

        if ($nowReleased && ! $order->stock_restored) {
            $this->adjustStock($order, +1);         // return to inventory
            $order->update(['stock_restored' => true]);
        } elseif ($nowLive && $order->stock_restored) {
            $this->adjustStock($order, -1);         // re-reserve
            $order->update(['stock_restored' => false]);
        }
    }

    /** Add ($sign=+1) or remove ($sign=-1) this order's line quantities from stock. */
    public function adjustStock(Order $order, int $sign): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if (! $item->product_id) {
                continue; // deleted product — nothing to adjust
            }

            $delta = $sign * (int) $item->quantity;

            // Product before variant, the order checkout locks them in
            // (PlaceOrder::validateLines): the other way round, cancelling an
            // order while a shopper buys the same piece deadlocks, and MySQL
            // may pick her checkout to fail.
            //
            // A variable product's stock_quantity is the sum of its variants, so
            // the parent moves with the variant rather than instead of it.
            $product = Product::whereKey($item->product_id)->lockForUpdate()->first();
            if ($product && $product->manage_stock) {
                $product->increment('stock_quantity', $delta);
                $product->refresh();
                $product->update(['in_stock' => $product->stock_quantity > 0]);
            }

            if ($item->variant_id) {
                ProductVariant::where('id', $item->variant_id)->increment('stock_quantity', $delta);
            }
        }
    }

    /**
     * WhatsApp "on its way" message when an order is marked Shipped — from the
     * order page, the bulk button or anywhere else — if the owner switched it
     * on. Queued: the Graph call never holds the admin's request.
     */
    protected function whatsapp(Order $order, string $status): void
    {
        if ($status !== 'shipped') {
            return;
        }

        try {
            if (app(\App\Services\WhatsAppService::class)->wants('order_shipped')) {
                \App\Jobs\SendWhatsAppOrderUpdate::dispatch($order, 'order_shipped');
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Web push for the status change (template-gated; free, so always attempted). */
    protected function push(Order $order, string $status): void
    {
        if (! $order->customer_id) {
            return;
        }

        $trigger = match ($status) {
            'confirmed' => 'order_confirmed',
            'shipped' => 'order_shipped',
            'delivered' => 'order_delivered',
            default => null,
        };
        if (! $trigger) {
            return;
        }

        $payload = app(PushTemplateService::class)->forOrder($trigger, $order);
        if ($payload) {
            app(NotificationService::class)->pushToCustomer((int) $order->customer_id, $payload);
        }
    }
}
