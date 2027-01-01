<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    /** Where the order was taken. 'web' is the checkout page, 'chat' the AI assistant. */
    public const SOURCES = ['web', 'chat', 'admin'];

    /** Orders that are not sales: no money came in, so no revenue, profit or spend. */
    /**
     * Orders that are not sales: no revenue, no profit, not in the customer's
     * spend, stock back on the shelf (except returns, which are inspected).
     * A partial delivery counts as a cancellation here (owner, 6 Oct 2026) -
     * in practice the customer refuses the piece and pays only the delivery
     * charge.
     */
    public const NOT_SALES = ['cancelled', 'returned', 'partially_delivered', self::HELD];

    /**
     * Waiting for an administrator to approve it (App\Support\OrderScreening,
     * owner 2026-12-14): the number failed the BDCourier check at checkout.
     * Not in STATUSES on purpose, so nobody can pick it from a dropdown; it is
     * in NOT_SALES so the reports that join the orders table by hand leave it
     * out as well. Approved, it becomes "processing"; rejected, "cancelled".
     */
    public const HELD = 'held';

    /**
     * True for a request from the storefront (App\Http\Middleware\ShopperSeesHeldOrders).
     *
     * A held order is hidden from the back office and shown, unchanged, to the
     * customer who placed it ("Customer won't know anything at their end"). So
     * the "recorded" scope below is lifted for her pages, and on them the order
     * reads "processing" like any other new order. False everywhere else:
     * admin, queue, schedule, webhooks, the MCP server.
     */
    public static bool $shopperView = false;

    protected static function booted(): void
    {
        // An order that is held is not an order yet: no list, no count, no
        // report, no customer total. Lifted with withHeld() by the approval
        // screen and the code that resolves a hold.
        static::addGlobalScope('recorded', function (\Illuminate\Database\Eloquent\Builder $query) {
            if (! static::$shopperView && static::hasHoldColumns()) {
                $query->where($query->qualifyColumn('is_held'), false);
            }
        });
    }

    /**
     * False only between a deploy's code landing and its migration running,
     * and inside older migrations that read orders on a fresh database: the
     * scope must not name a column that is not there yet. Remembered once
     * true; a "no" is asked again, so it cannot stick.
     */
    protected static bool $holdColumns = false;

    protected static function hasHoldColumns(): bool
    {
        if (static::$holdColumns) {
            return true;
        }

        // The cache saves asking the schema on every request; with the cache
        // down (Redis, 2026-10-15) the schema is still asked, so held orders
        // do not surface in the back office on a bad day.
        try {
            if (\Illuminate\Support\Facades\Cache::get('orders.hold_columns') === true) {
                return static::$holdColumns = true;
            }
        } catch (\Throwable $e) {
            // fall through to the schema
        }

        try {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('orders', 'is_held')) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        try {
            \Illuminate\Support\Facades\Cache::forever('orders.hold_columns', true);
        } catch (\Throwable $e) {
            // remembered for this process only
        }

        return static::$holdColumns = true;
    }

    /**
     * The status trail as the customer may see it: a held order's first entry
     * reads "processing", and the approval that follows it (a second
     * "processing") is folded into the first.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\OrderStatusHistory>
     */
    public function customerTimeline(): \Illuminate\Support\Collection
    {
        $last = null;

        return $this->history->sortBy('id')->filter(function ($h) use (&$last) {
            $h->status = $h->status === self::HELD ? 'processing' : $h->status;
            $repeat = $h->status === $last && $h->status === 'processing';
            $last = $h->status;

            return ! $repeat;
        })->values();
    }

    /** Every order, the held ones included. */
    public static function withHeld(): \Illuminate\Database\Eloquent\Builder
    {
        return static::withoutGlobalScope('recorded');
    }

    /** The approval queue: held, and nobody has decided yet. */
    public static function awaitingApproval(): \Illuminate\Database\Eloquent\Builder
    {
        return static::withHeld()->where('is_held', true)->where('status', self::HELD);
    }

    /** Held now, or was until an administrator rejected it. */
    public function isAwaitingApproval(): bool
    {
        return (bool) $this->is_held && $this->getRawOriginal('status') === self::HELD;
    }

    /** Every order an administrator rejected and nobody has brought back. */
    public static function rejectedHolds(): \Illuminate\Database\Eloquent\Builder
    {
        return static::withHeld()->where('is_held', true)
            ->where('status', 'cancelled')->where('hold_outcome', 'rejected');
    }

    /** Rejected at the approval screen, and still hidden. */
    public function isRejectedHold(): bool
    {
        return (bool) $this->is_held && $this->hold_outcome === 'rejected'
            && $this->getRawOriginal('status') === 'cancelled';
    }

    /** What the customer is shown: a held order is "processing" to her. */
    public function getStatusAttribute($value)
    {
        return static::$shopperView && $value === self::HELD ? 'processing' : $value;
    }

    public const STATUSES = [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'booked' => 'Booked with courier',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'partially_delivered' => 'Partially delivered',
        'cancelled' => 'Cancelled',
        'returned' => 'Returned',
    ];

    /**
     * Statuses a "Send to Steadfast" is allowed to move an order out of.
     * Anything further along already has a consignment or has been settled.
     */
    public const PRE_BOOKING_STATUSES = ['pending', 'confirmed', 'processing'];

    protected $fillable = [
        'order_number', 'customer_id', 'customer_name', 'customer_phone', 'customer_email',
        'shipping_address', 'area', 'city', 'district', 'is_inside_dhaka',
        'subtotal', 'shipping_cost', 'discount', 'adjustments', 'member_discount', 'total',
        'ladder_tier', 'ladder_rewards',
        'points_redeemed', 'points_discount', 'points_earned',
        'wallet_amount', 'wallet_refunded_at',
        'payment_method', 'payment_status', 'status', 'coupon_code',
        'notes', 'admin_notes', 'card_message', 'is_gift', 'source', 'stock_restored',
        'source_channel', 'source_campaign', 'source_content', 'source_referrer', 'first_touch_channel', 'landing_path',
        'abandoned_cart_id', 'device', 'browser',
        'is_held', 'held_at', 'hold_reason', 'hold_meta', 'hold_resolved_at', 'hold_resolved_by', 'hold_outcome',
        'meta_ids',
    ];

    protected $casts = [
        'is_inside_dhaka' => 'boolean',
        'is_gift' => 'boolean',
        'stock_restored' => 'boolean',
        'adjustments' => 'array',
        'subtotal' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'points_redeemed' => 'integer',
        'points_discount' => 'decimal:2',
        'member_discount' => 'decimal:2',
        'ladder_tier' => 'integer',
        'ladder_rewards' => 'array',
        'points_earned' => 'integer',
        'wallet_amount' => 'decimal:2',
        'wallet_refunded_at' => 'datetime',
        'review_request_sent_at' => 'datetime',
        'is_held' => 'boolean',
        'held_at' => 'datetime',
        'hold_meta' => 'array',
        // The browser's Meta ids at checkout (fbc, fbp, external_id), for the
        // event that reports the delivery days later.
        'meta_ids' => 'array',
        'hold_resolved_at' => 'datetime',
        // true = placed by the signed-in account, false = placed without
        // signing in, null = from before 27 Dec 2026 (Customer::canSee()).
        'placed_signed_in' => 'boolean',
    ];

    /** Same canonical 01XXXXXXXXX form as Customer::phone, so the two always join. */
    public function setCustomerPhoneAttribute($value): void
    {
        $this->attributes['customer_phone'] = blank($value) ? null : bd_phone((string) $value);
    }

    // ── Courier-driven status ───────────────────────────────────────────────

    /**
     * The order status a courier outcome forces, or null if it forces nothing.
     *
     * The courier is the source of truth for what physically happened, so once
     * it reports a settled outcome the order follows it automatically.
     *
     * Order of checks matters. Steadfast's `partial_delivered` contains *both*
     * "partial" and "delivered": the rider handed over some items and brought
     * the rest back. For the shop that is a partial cancellation someone has to
     * deal with, so it maps to `cancelled` and stays editable — unlike a clean
     * delivery, which is final.
     *
     * `*_approval_pending` states are deliberately ignored: the rider has
     * proposed an outcome but the courier hasn't settled it, so acting on them
     * would lock an order that can still change.
     */
    public static function statusForCourierStatus(?string $raw): ?string
    {
        $s = strtolower(trim((string) $raw));

        if ($s === '' || str_ends_with($s, 'approval_pending')) {
            return null;
        }

        return match (true) {
            str_contains($s, 'cancel') => 'cancelled',
            // A partial delivery is a cancellation for this shop (owner, 6 Oct
            // 2026): the customer refuses the piece and pays the rider only the
            // delivery charge. From 19 Sep to 6 Oct it had its own status and
            // was counted as a full sale with its stock still out; now the
            // order is cancelled, its stock comes back and its money leaves
            // the reports. The shipment keeps the courier's own wording.
            str_contains($s, 'partial') => 'cancelled',
            str_contains($s, 'delivered') => 'delivered',
            default => null,
        };
    }

    /**
     * True once the courier has confirmed a clean delivery. The money is
     * collected and the goods are gone, so the status is final and the admin
     * dropdown is locked. A cancellation is NOT locked — the shop still has to
     * decide whether to re-ship, refund or write it off.
     */
    public function isStatusLocked(): bool
    {
        return static::statusForCourierStatus($this->shipment?->status) === 'delivered';
    }

    /** Raw courier status for display, e.g. "partial_delivered". */
    public function courierStatus(): ?string
    {
        return $this->shipment?->status;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The lead this order was converted from, when it was one. */
    public function abandonedCart(): BelongsTo
    {
        return $this->belongsTo(AbandonedCart::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    /**
     * The CURRENT consignment: the newest booking.
     *
     * Since an order can be booked with the courier again (owner's call,
     * 2026-09-17), "the order's shipment" means the latest one — every older
     * row is marked superseded at the moment the newer one is created, so the
     * newest is also the only one not superseded. Everything that reads this
     * relation (the status lock, the tallies, labels, tracking) therefore sees
     * one consignment per order, never the replaced ones.
     */
    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    /** Every consignment ever booked for this order, replaced ones included. */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * The invoice the next Steadfast booking of this order has to carry.
     *
     * Steadfast refuses an invoice it has seen before, so the first booking
     * keeps the plain order number (what every booking before 2026-09-17 used,
     * and what the owner searches the Steadfast panel by) and the Nth goes as
     * "<order number>-N".
     *
     * Only a deliberate re-booking asks for this — a first booking always goes
     * under the plain order number, so that Steadfast's refusal of a repeated
     * invoice stops a second parcel when two requests race to book one order.
     *
     * $taken lists invoices Steadfast has refused as already used although no
     * shipment here carries them (a consignment made by hand in the Steadfast
     * panel, or an attempt that timed out after Steadfast had booked it), so a
     * re-booking can move past them instead of being refused forever.
     *
     * @param  list<string>  $taken
     */
    public function nextCourierInvoice(array $taken = []): string
    {
        $count = $this->shipments()->count();
        $used = array_merge($this->shipments()->pluck('invoice')->filter()->all(), $taken);

        if ($count === 0 && ! in_array((string) $this->order_number, $used, true)) {
            return (string) $this->order_number;
        }

        $n = max(2, $count + 1);

        while (in_array($this->order_number.'-'.$n, $used, true)) {
            $n++;
        }

        return $this->order_number.'-'.$n;
    }

    /**
     * The order a courier invoice belongs to — "10023" or a re-booking's
     * "10023-2". The exact order number wins, so an old order number that
     * itself contains a dash is never misread as a re-booking.
     */
    public static function forCourierInvoice(string $invoice): ?self
    {
        $invoice = trim($invoice);

        if ($invoice === '') {
            return null;
        }

        $exact = static::where('order_number', $invoice)->first();

        if ($exact || ! preg_match('/^(.+)-(\d+)$/', $invoice, $m)) {
            return $exact;
        }

        return static::where('order_number', $m[1])->first();
    }

    /**
     * The replaced consignment the courier delivered AFTER it was replaced, if
     * any — the parcel this customer actually received.
     *
     * Once there is one, the newer consignment was never needed, and its
     * cancellation at Steadfast (the owner tidying up, or the courier giving up
     * on a parcel nobody handed over) must not cancel the order: that would put
     * delivered stock back on the shelf, refund the points the customer spent
     * and text them that their order was cancelled.
     */
    public function replacedConsignmentDelivered(): ?Shipment
    {
        return $this->shipments()->whereNotNull('delivered_after_superseded_at')->latest('id')->first();
    }

    /** Statuses an order KEEPS when it is booked again — see isAwaitingLabel(). */
    protected const LABEL_AFTER_REBOOK_STATUSES = ['shipped', 'delivered', 'partially_delivered'];

    /** Raw Steadfast states that mean "registered, not yet picked up". */
    protected const JUST_BOOKED_COURIER_STATES = ['in_review', 'unknown', ''];

    /**
     * Whether this order has a parcel on the shelf that still needs its label.
     *
     * Normally that is exactly the "booked" status. But booking an order again
     * (2026-09-17) keeps a shipped or delivered order's status, so its new
     * parcel would otherwise never be printable. Such an order also counts
     * while its current consignment replaced an earlier one and Steadfast still
     * has it as just booked — unless an earlier consignment was delivered after
     * being replaced, in which case the new one is the unused parcel the owner
     * has been told to cancel, not one to stick a label on.
     *
     * scopeAwaitingLabel() is the same rule for the label sheet's query; keep
     * the two together.
     */
    public function isAwaitingLabel(): bool
    {
        $current = $this->shipment;

        if (! $current?->consignment_id) {
            return false;
        }

        if ($this->status === 'booked') {
            return true;
        }

        if (! in_array($this->status, self::LABEL_AFTER_REBOOK_STATUSES, true)
            || ! in_array(strtolower((string) $current->status), self::JUST_BOOKED_COURIER_STATES, true)) {
            return false;
        }

        $shipments = $this->relationLoaded('shipments') ? $this->shipments : $this->shipments()->get();

        return $shipments->contains(fn (Shipment $s) => $s->isSuperseded())
            && ! $shipments->contains(fn (Shipment $s) => $s->delivered_after_superseded_at !== null);
    }

    /** The label sheet's query for isAwaitingLabel(). */
    public function scopeAwaitingLabel($query)
    {
        return $query
            ->whereHas('shipment', fn ($s) => $s->whereNotNull('consignment_id'))
            ->where(fn ($q) => $q->where('status', 'booked')->orWhere(fn ($rebooked) => $rebooked
                ->whereIn('status', self::LABEL_AFTER_REBOOK_STATUSES)
                ->whereHas('shipment', fn ($s) => $s->where(fn ($st) => $st->whereNull('status')
                    ->orWhereIn('status', self::JUST_BOOKED_COURIER_STATES)))
                ->whereHas('shipments', fn ($s) => $s->whereNotNull('superseded_at'))
                ->whereDoesntHave('shipments', fn ($s) => $s->whereNotNull('delivered_after_superseded_at'))));
    }

    public function scopeStatus($query, ?string $status)
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function getTotalQuantityAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }

    // ── Profitability ───────────────────────────────────────────────────────

    /** Total landed cost of goods for this order (sum of line costs). */
    public function getCostOfGoodsAttribute(): float
    {
        return round($this->items->sum(fn ($i) => $i->line_cost), 2);
    }

    /** Gross profit = revenue (subtotal − discount) − cost of goods. Shipping excluded. */
    public function getGrossProfitAttribute(): float
    {
        return round((float) $this->subtotal - (float) $this->discount - $this->cost_of_goods, 2);
    }

    public function getMarginPercentAttribute(): ?float
    {
        $revenue = (float) $this->subtotal - (float) $this->discount;
        if ($revenue <= 0) {
            return null;
        }

        return round($this->gross_profit / $revenue * 100, 1);
    }

    /** True if any item is missing cost data (margin is then an underestimate). */
    public function getHasFullCostDataAttribute(): bool
    {
        return $this->items->every(fn ($i) => $i->has_cost);
    }

    // ── Repeat-customer detection ──────────────────────────────────────────

    /** Count of this customer's OTHER orders placed before this one (by phone). */
    public function priorOrderCount(): int
    {
        return static::where('customer_phone', $this->customer_phone)
            ->where('id', '!=', $this->id)
            ->where('created_at', '<=', $this->created_at)
            ->count();
    }

    public function isRepeatCustomer(): bool
    {
        return $this->priorOrderCount() > 0;
    }

    /**
     * Next plain sequential order number (10001, 10002…). Legacy "NOY-…"
     * numbers are ignored by only considering numeric ones.
     *
     * withTrashed() is essential: order_number is UNIQUE, and a deleted order
     * keeps its number in that index. Reading only live rows meant a deleted
     * order's number was handed out again and every checkout died on
     * "Duplicate entry … for key orders_order_number_unique".
     *
     * $attempt lets a caller step past a number that lost a race, so a retry
     * tries a different one instead of the same one again.
     */
    public static function generateNumber(int $attempt = 0): string
    {
        // Every row counts, held and deleted ones too: a number is never reused.
        $last = static::withoutGlobalScopes()
            ->where('order_number', 'not like', '%-%')
            // Longest first, then highest: with zero-padded numbers this is the
            // true maximum, and it works the same on MySQL and SQLite (CAST
            // syntax does not).
            ->orderByRaw('LENGTH(order_number) DESC')
            ->orderByDesc('order_number')
            ->value('order_number');

        $next = is_numeric($last) ? ((int) $last) + 1 : 10001;
        $next = max(10001, $next) + max(0, $attempt);

        return str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
