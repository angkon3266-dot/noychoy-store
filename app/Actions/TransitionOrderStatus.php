<?php

namespace App\Actions;

use App\Exceptions\CheckoutException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\LoyaltyService;
use App\Services\NotificationService;
use App\Services\PushTemplateService;
use App\Services\WalletService;
use Illuminate\Support\Collection;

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
     * @param  bool  $force  True when the move has already happened in the world
     *                       (the courier reported it, or the parcel is booked):
     *                       a cancelled order made live again is then never
     *                       refused, see reclaimOnReopen().
     * @return bool True if the status actually changed.
     *
     * @throws CheckoutException When a cancelled or returned order cannot be
     *                           made live again (never with $force).
     */
    public function handle(Order $order, string $status, ?string $note = null, string $by = 'System', bool $force = false): bool
    {
        try {
            $changed = \Illuminate\Support\Facades\DB::transaction(function () use ($order, $status, $note, $by, $force) {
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

                return $this->transition($order, $status, $note, $by, $force);
            });
        } catch (CheckoutException $e) {
            // Refused, and the transaction is undone — but the caller's copy
            // may still show points it took before the wallet came up short.
            if ($stored = Order::withHeld()->whereKey($order->getKey())->first()) {
                $order->setRawAttributes($stored->getAttributes(), true);
            }

            throw $e;
        }

        // Outside the lock: a push is an HTTP call, never something to hold
        // an order row for.
        if ($changed) {
            $this->push($order->fresh(), $status);
            $this->whatsapp($order, $status);
            if ($status === 'delivered') {
                \App\Jobs\Meta\SendOrderDelivered::dispatch($order->fresh(), now()->getTimestamp());
            }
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
        return $this->decide($order, $approve, $by, $note);
    }

    /**
     * Bring a rejected order back (owner, 2026-12-23: "orders that are
     * rejected - I will be able to make them live again").
     *
     * An approval that comes late: the same code, so it ends as the same
     * order with the same messages. First it takes back what the rejection let
     * go (reclaimAfterRejection()); if any of it is gone, nothing changes.
     *
     * @return bool False when it is not a rejected order any more (a second press).
     *
     * @throws CheckoutException When a piece, points or wallet credit is gone.
     */
    public function restoreRejected(Order $order, string $by): bool
    {
        return $this->decide($order, true, $by, null, restoring: true);
    }

    protected function decide(Order $order, bool $approve, string $by, ?string $note, bool $restoring = false): bool
    {
        // The decision and the status move commit together. As two steps, a
        // process killed between them left an approved order still reading
        // "held": out of the approval queue, in no list, and never announced.
        $resolved = \Illuminate\Support\Facades\DB::transaction(function () use ($order, $approve, $by, $note, $restoring) {
            $locked = Order::withHeld()->whereKey($order->getKey())->lockForUpdate()->first();
            if (! $locked || ! ($restoring ? $locked->isRejectedHold() : $locked->isAwaitingApproval())) {
                return false;
            }

            if ($restoring) {
                $note = 'Made live again after being rejected'
                    .($locked->hold_resolved_by ? ' by '.$locked->hold_resolved_by : '')
                    .($locked->hold_resolved_at ? ' on '.store_time($locked->hold_resolved_at)->format('j M Y, g:i a') : '');
                $this->reclaimAfterRejection($locked);
            }

            $locked->update([
                'is_held' => ! $approve,
                'hold_resolved_at' => now(),
                'hold_resolved_by' => $by,
                'hold_outcome' => $approve ? 'approved' : 'rejected',
            ]);
            $order->setRawAttributes($locked->getAttributes(), true);
            // The rejection may have deleted the customer row, and the restore
            // made it again: whatever the caller had loaded is out of date.
            $order->unsetRelation('customer')->unsetRelation('items');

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
            $placedAt = (int) ($context['time'] ?? $order->created_at?->getTimestamp());
            if ($placedAt < now()->subDays(6)->getTimestamp()) {
                $context = ['time' => now()->getTimestamp()]
                    + ($context ?: \App\Services\Meta\MetaTrackingService::noBrowserContext());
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

    /**
     * What a rejection let go, taken again for an order coming back: the
     * customer row, the points and the wallet credit. The stock is checked here
     * and moved by transition(), like any order leaving "cancelled".
     *
     * Not the coupon or the personal offer: a rejection never gave their use
     * back, so it is still counted, once.
     *
     * Runs inside decide()'s transaction, so throwing undoes all of it. Locks
     * in checkout's order: products, then the customer, then the wallet.
     */
    protected function reclaimAfterRejection(Order $order): void
    {
        $refuse = fn (string $why) => throw new CheckoutException(
            'Order '.$order->order_number.' was not made live: '.$why
        );

        if ($order->stock_restored) {
            $short = self::stockShortfalls($order, ...self::stockFor($order->items()->get(), lock: true));
            if ($short !== []) {
                $refuse(implode('; ', $short).'. If you do have it, correct the stock on the product page and try again.');
            }
        }

        // forgetCustomerOfRejectedHold() may have removed the row.
        $customer = $order->customer()->first();
        if (! $customer && filled($order->customer_phone)) {
            $customer = Customer::firstOrCreate(
                ['phone' => $order->customer_phone],
                ['name' => $order->customer_name, 'email' => $order->customer_email],
            );
            $order->update(['customer_id' => $customer->id]);
            $order->unsetRelation('customer');
        }

        if (($missing = app(LoyaltyService::class)->respendForOrder($order)) !== null) {
            $refuse('it was part-paid with points, and the customer is now '.$missing.' points short.');
        }

        if (($missing = app(WalletService::class)->respendForOrder($order)) !== null) {
            $refuse('it was part-paid with '.money($order->wallet_amount).' of wallet credit, and the wallet is now '
                .money($missing).' short. Add it under Customers → Wallets and try again.');
        }
    }

    /**
     * The products and variants behind some order lines, keyed by id.
     *
     * @return array{0: Collection, 1: Collection}
     */
    public static function stockFor(Collection $items, bool $lock = false): array
    {
        $load = fn ($query, string $column) => $query
            ->whereIn('id', $items->pluck($column)->filter()->unique())->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');

        return [$load(Product::with('category'), 'product_id'), $load(ProductVariant::query(), 'variant_id')];
    }

    /**
     * Why an order's pieces cannot be taken off the shelf again, in words; an
     * empty list when they can. Checkout's own rules (PlaceOrder::validateLines):
     * a pre-order sells past zero, a variant has its own count, and an uncounted
     * product goes by its "sold out" switch. A product since deleted has no
     * stock left to check.
     *
     * @return list<string>
     */
    public static function stockShortfalls(Order $order, Collection $products, Collection $variants): array
    {
        $short = [];

        foreach ($order->items->groupBy(fn ($i) => $i->product_id.':'.$i->variant_id) as $lines) {
            $item = $lines->first();
            $product = $products->get($item->product_id);
            $variant = $variants->get($item->variant_id);
            $need = (int) $lines->sum('quantity');

            if (! $product || $product->isPreorder()) {
                continue;
            }

            $left = match (true) {
                ! $product->manage_stock && ! $product->in_stock => 0,
                $variant !== null => (int) $variant->stock_quantity,
                (bool) $product->manage_stock => (int) $product->stock_quantity,
                default => $need,
            };

            if ($left < $need) {
                $short[] = $left <= 0
                    ? '"'.$item->name.'" is sold out now'
                    : 'only '.$left.' of "'.$item->name.'" left, and the order needs '.$need;
            }
        }

        return $short;
    }

    /**
     * What an order gave back when it stopped being a sale, and what is in the
     * way of taking it again: the pieces (checked like checkout checks them),
     * the points and the wallet credit it was part-paid with.
     *
     * With $take the points and the credit are spent again here, each all or
     * nothing; without it nothing is written and no row is locked.
     *
     * Not the coupon: cancelling never gave its use back.
     *
     * @return array{stock: list<string>, points: ?int, wallet: ?float} Empty, null, null when all is well.
     */
    protected function reopenShortfalls(Order $order, bool $take): array
    {
        $loyalty = app(LoyaltyService::class);
        $wallet = app(WalletService::class);

        // Locks in checkout's order: products, then the customer, then the wallet.
        return [
            'stock' => $order->stock_restored
                ? self::stockShortfalls($order, ...self::stockFor($order->items()->get(), lock: $take))
                : [],
            'points' => $take ? $loyalty->respendForOrder($order) : $loyalty->shortForRespend($order),
            'wallet' => $take ? $wallet->respendForOrder($order) : $wallet->shortForRespend($order),
        ];
    }

    /** The refusal an administrator reads for those shortfalls, or null when there are none. */
    protected function reopenRefusalFor(Order $order, array $short): ?string
    {
        $why = array_filter([
            $short['stock'] !== []
                ? 'Not enough stock to reopen it: '.implode('; ', $short['stock'])
                    .'. If you do have it, correct the stock on the product page and try again.'
                : null,
            $short['points'] !== null
                ? 'It was part-paid with points, which went back to the customer, and the customer is now '
                    .$short['points'].' points short.'
                : null,
            $short['wallet'] !== null
                ? 'It was part-paid with '.money($order->wallet_amount).' of wallet credit, which went back to '
                    .$order->customer_phone.', and the wallet is now '.money($short['wallet'])
                    .' short. Add it under Customers → Wallets and try again.'
                : null,
        ]);

        return $why ? 'Order '.$order->order_number.' was not reopened. '.implode(' ', $why) : null;
    }

    /**
     * Why a cancelled or returned order cannot be made live again, in words,
     * or null when it can. Reads only: "Book again" asks before it books the
     * parcel, because a refusal after that would leave a consignment at the
     * courier for an order that stayed cancelled.
     */
    public function reopenRefusal(Order $order): ?string
    {
        return $this->reopenRefusalFor($order, $this->reopenShortfalls($order, take: false));
    }

    /**
     * An order leaving cancelled / returned for a live status takes back what
     * the cancellation returned. It used to take only the stock, unchecked: the
     * points and wallet credit stayed with the customer although the order was
     * live again at the discounted total, and a piece sold in the meantime
     * sent the stock count below zero.
     *
     * An administrator's change is refused when anything is short, and nothing
     * moves. With $force the parcel is already out or delivered, so the order
     * goes live regardless: whatever can be taken is taken, and the rest comes
     * back as words for the order's history.
     *
     * @return list<string> What could not be taken; always empty without $force.
     *
     * @throws CheckoutException
     */
    protected function reclaimOnReopen(Order $order, bool $force): array
    {
        $short = $this->reopenShortfalls($order, take: true);

        if (! $force) {
            if (($why = $this->reopenRefusalFor($order, $short)) !== null) {
                throw new CheckoutException($why);
            }

            return [];
        }

        return array_values(array_filter([
            $short['stock'] !== []
                ? 'the stock count could not be lowered in full ('.implode('; ', $short['stock']).'), so it stops at zero'
                : null,
            $short['points'] !== null
                ? 'the points it was part-paid with ('.money($order->points_discount).' off) stay with the customer, who is now '
                    .$short['points'].' points short'
                : null,
            $short['wallet'] !== null
                ? 'the '.money($order->wallet_amount).' of wallet credit it was part-paid with stays with '
                    .$order->customer_phone.', whose wallet is now '.money($short['wallet']).' short'
                : null,
        ]));
    }

    /** handle()'s work, on a freshly locked order. */
    protected function transition(Order $order, string $status, ?string $note, string $by, bool $force = false): bool
    {
        // The stored value: on a storefront request a held order reads "processing".
        $from = $order->getRawOriginal('status') ?? $order->status;

        // Before anything is written, so a refusal leaves the order as it was.
        // Not from "held": an order waiting for approval never gave anything back.
        $reopens = $from !== $status && $from !== Order::HELD
            && in_array($from, Order::NOT_SALES, true) && ! in_array($status, Order::NOT_SALES, true);
        $notTaken = $reopens ? $this->reclaimOnReopen($order, $force) : [];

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

        // Forced, the count stops at zero rather than going below it.
        $this->syncStock($order, $from, $status, floorAtZero: $force);

        if ($notTaken !== []) {
            // The order's total still counts these as paid, and nothing else
            // will ever say so: a line in the history for whoever opens the
            // order, and one in the log (production only keeps errors).
            $order->history()->create([
                'status' => $status,
                'note' => 'Made live again after being '.str_replace('_', ' ', $from)
                    .', but not everything could be taken back: '.implode('; ', $notTaken)
                    .'. Check the stock and what the customer owes by hand.',
                'created_by' => 'System',
            ]);
            \Illuminate\Support\Facades\Log::error('Order '.$order->order_number.' was reopened with shortfalls', [
                'order_id' => $order->getKey(), 'from' => $from, 'to' => $status, 'not_taken' => $notTaken,
            ]);
        }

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

        // Forced: the courier is saying what happened to the parcel. A
        // cancelled order it then reports delivered is live again whether or
        // not the stock and the customer's credit are still there to take.
        return $this->handle(
            $order,
            $target,
            'Courier reported: '.$rawCourierStatus,
            $by,
            force: true,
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
     *
     * $floorAtZero is for a re-reserve nobody could refuse (see adjustStock()).
     */
    public function syncStock(Order $order, string $from, string $to, bool $floorAtZero = false): void
    {
        $nowReleased = in_array($to, self::RELEASE_STATUSES, true);
        $nowLive = ! $nowReleased && $to !== 'returned';

        if ($nowReleased && ! $order->stock_restored) {
            $this->adjustStock($order, +1);         // return to inventory
            $order->update(['stock_restored' => true]);
        } elseif ($nowLive && $order->stock_restored) {
            $this->adjustStock($order, -1, $floorAtZero);   // re-reserve
            $order->update(['stock_restored' => false]);
        }
    }

    /**
     * Add ($sign=+1) or remove ($sign=-1) this order's line quantities from stock.
     *
     * With $floorAtZero a removal takes what is there and stops: the courier
     * delivered a parcel the shop had cancelled and restocked, and the piece
     * was sold again meanwhile, so there is nothing left to take off. A count
     * below zero would say nothing more, and reads as a mistake everywhere it
     * is shown. Pre-orders are left alone: they sell past zero on purpose.
     */
    public function adjustStock(Order $order, int $sign, bool $floorAtZero = false): void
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
            $floor = $floorAtZero && $delta < 0 && $product && ! $product->isPreorder();
            $capped = fn (int $have) => $floor ? max($delta, -max(0, $have)) : $delta;

            if ($product && $product->manage_stock) {
                $product->increment('stock_quantity', $capped((int) $product->stock_quantity));
                $product->refresh();
                $product->update(['in_stock' => $product->stock_quantity > 0]);
            }

            if ($item->variant_id && $floor) {
                $variant = ProductVariant::whereKey($item->variant_id)->lockForUpdate()->first();
                $variant?->increment('stock_quantity', $capped((int) $variant->stock_quantity));
            } elseif ($item->variant_id) {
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
