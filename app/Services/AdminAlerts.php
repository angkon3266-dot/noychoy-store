<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\AdminAlertRead;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\Meta\Credentials\MetaCredentialResolver;
use App\Support\DateRange;
use App\Support\ProductThumbs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Everything in the shop that wants someone's attention, in one list.
 *
 * Alerts are *derived from live data*, not rows written when something happens.
 * A low-stock warning is simply "this product's stock is low right now", so it
 * appears when it becomes true and disappears when the product is restocked —
 * no backlog to clear, nothing to go stale, and no events to miss because a
 * queue worker was down.
 *
 * The only thing persisted is the human decision to stop being told: each
 * alert carries a stable key, and AdminAlertRead records which admin has read
 * which key.
 *
 * Every source is wrapped so that one failing — a table missing after a partial
 * deploy, a courier API down — costs its own section and not the whole bell.
 */
class AdminAlerts
{
    /** How long the computed list is reused. Short: these drive an unread badge. */
    protected const CACHE_SECONDS = 60;

    /** Most alerts kept per source, so one bad day can't produce 400 rows. */
    protected const PER_SOURCE = 5;

    /**
     * Alerts for one admin, newest first, each flagged read/unread.
     *
     * @return Collection<int,array>
     */
    public function for(User $user): Collection
    {
        // One query for both of this admin's decisions: seen it, and take it
        // off my list (owner, 27 Dec 2026: "make it like Facebook").
        $mine = AdminAlertRead::where('user_id', $user->getKey())->get(['alert_key', 'hidden_at']);
        $read = $mine->pluck('alert_key')->flip();
        $hidden = $mine->whereNotNull('hidden_at')->pluck('alert_key')->flip();

        return $this->all()
            ->reject(fn ($a) => $hidden->has($a['key']))
            // An order held for approval is the administrator's alone to see.
            // So are the ads: only administrators have the Meta ads page.
            ->reject(fn ($a) => in_array($a['type'], ['held', 'ads'], true) && ! $user->isAdmin())
            ->map(fn ($a) => $a + ['read' => $read->has($a['key'])])
            ->sortBy([
                // Unread first. In this array form the second element is the
                // DIRECTION, not the value: `false` meant descending, which
                // put read alerts on top — and with the bell showing twelve,
                // the unread ones the badge was counting fell off the end.
                ['read', 'asc'],
                fn ($a, $b) => $this->weight($b) <=> $this->weight($a),
            ])
            ->values();
    }

    public function unreadCountFor(User $user): int
    {
        return $this->for($user)->reject(fn ($a) => $a['read'])->count();
    }

    /** Urgent before warning before info; newer before older within a level. */
    protected function weight(array $alert): array
    {
        $rank = ['urgent' => 3, 'warning' => 2, 'info' => 1][$alert['level']] ?? 0;

        return [$rank, $alert['at']?->timestamp ?? 0];
    }

    /**
     * The whole list, cached briefly and shared by every admin — the alerts are
     * identical for all of them; only the read state differs.
     *
     * What goes into the cache is a plain array with `at` as a Unix timestamp,
     * never a Collection and never a Carbon: config/cache.php sets
     * serializable_classes = false, so any object stored here comes back as
     * __PHP_Incomplete_Class and blows up at the point of use. Timestamps are
     * rehydrated on the way out.
     */
    public function all(): Collection
    {
        $cached = Cache::remember('admin.alerts.v1', self::CACHE_SECONDS, fn () => [
            ...$this->outOfStock(),
            ...$this->lowStock(),
            ...$this->pendingReviews(),
            ...$this->abandonedCarts(),
            ...$this->heldOrders(),
            ...$this->newOrders(),
            ...$this->stuckOrders(),
            ...$this->failedDeliveries(),
            ...$this->sellingBelowCost(),
            ...$this->smsCredit(),
            ...$this->metaTokenExpiring(),
            ...$this->viewedNotSold(),
            ...$this->returningCustomers(),
            ...$this->couponIssues(),
            ...$this->integrationsDown(),
            ...$this->whatsappReplies(),
            ...$this->adGuardPauses(),
        ]);

        // An entry written before this contract was enforced would come back
        // mangled; recompute rather than hand it on.
        if (! is_array($cached)) {
            Cache::forget('admin.alerts.v1');

            return $this->all();
        }

        return collect($cached)->map(fn ($a) => [
            ...$a,
            'at' => $a['at'] ? Carbon::createFromTimestamp($a['at']) : null,
        ]);
    }

    /** Run one source, and let it fail without taking the rest down. */
    protected function guard(callable $fn): array
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * `at` is stored as a Unix timestamp — see all() for why nothing here may
     * be an object. `image` is the product's picture on alerts about one
     * (owner, 2026-09-19), a plain URL string for the same reason.
     */
    protected function alert(string $key, string $type, string $level, string $title, string $body, ?string $url, $at = null, ?string $image = null, array $actions = []): array
    {
        return [
            'key' => $key,
            'type' => $type,
            'level' => $level,
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'at' => $at ? Carbon::parse($at)->getTimestamp() : null,
            'image' => $image,
            // Buttons answered right in the bell: [{label, url, done}] — each
            // url takes a POST, `done` is what to say once it has.
            'actions' => $actions,
        ];
    }

    /**
     * The key for a condition that can last for days (the SMS gateway off, a
     * token expiring). With a fixed key, reading it once silenced it for good
     * — weeks later a new outage on the same thing never rang. Dated keys
     * bring it back once a day for as long as it is still true.
     */
    protected function dailyKey(string $key): string
    {
        return $key.'.'.now(config('store.timezone') ?: config('app.timezone'))->format('Ymd');
    }

    /** Alerts as the bell's script reads them: plain values, `at` as "5 minutes ago". */
    public static function present(Collection $alerts, int $limit = 30): array
    {
        return $alerts->take($limit)->map(fn ($a) => [
            'key' => $a['key'],
            // What it is about, for its picture and the tabs in the bell.
            'kind' => self::KINDS[$a['type']] ?? 'shop',
            'title' => $a['title'],
            'body' => $a['body'],
            'level' => $a['level'],
            'url' => $a['url'],
            // The product's picture on stock/margin/interest alerts.
            'image' => $a['image'] ?? null,
            'actions' => $a['actions'] ?? [],
            'read' => (bool) $a['read'],
            // "5m", "3h", "2d": the bell's own short clock.
            'at' => $a['at'] ? self::ago($a['at']) : null,
        ])->values()->all();
    }

    /** The alert types as the four things the bell sorts them into. */
    public const KINDS = [
        'order' => 'orders', 'orders' => 'orders', 'held' => 'orders', 'delivery' => 'orders',
        'stock' => 'stock',
        'cart' => 'customers', 'review' => 'customers', 'message' => 'customers', 'growth' => 'customers',
        'money' => 'shop', 'integration' => 'shop', 'ads' => 'shop',
    ];

    /** How long ago, as a phone's notifications say it. */
    public static function ago(Carbon $at): string
    {
        $s = max(0, $at->diffInSeconds(now()));

        return match (true) {
            $s < 60 => 'Just now',
            $s < 3600 => floor($s / 60).'m',
            $s < 86400 => floor($s / 3600).'h',
            $s < 86400 * 7 => floor($s / 86400).'d',
            default => floor($s / (86400 * 7)).'w',
        };
    }

    /**
     * The clock for a condition that simply is (credit low, a token running
     * out): the start of the shop's day. `now()` made such a line read "just
     * now" for ever and sit on top of everything that really had just happened.
     */
    protected function today(): Carbon
    {
        return now(config('store.timezone') ?: config('app.timezone'))->startOfDay();
    }

    // ── Stock ────────────────────────────────────────────────────────────────

    /**
     * A published product that has sold out asks what to do with it (owner,
     * 6 Oct 2026): take it off the shop, or keep it up and take pre-orders.
     * Either answer clears the alert by itself. A pre-order is sellable at
     * zero stock, so it is not "out" at all.
     */
    protected function outOfStock(): array
    {
        return $this->guard(fn () => Product::where('status', 'published')
            ->where('manage_stock', true)->where('stock_quantity', '<=', 0)
            ->where(fn ($q) => $q->where('is_preorder', false)->orWhereNull('is_preorder'))
            ->whereDoesntHave('category', fn ($q) => $q->where('is_preorder', true))
            ->orderByDesc('updated_at')->limit(self::PER_SOURCE)
            ->with('images')
            ->get(['id', 'name', 'slug', 'category_id', 'updated_at'])
            ->map(fn ($p) => $this->alert(
                "stock.out.{$p->id}", 'stock', 'urgent',
                "{$p->name} is sold out",
                'Take it off the shop, or keep it up and take pre-orders?',
                route('admin.products.edit', $p), $p->updated_at, ProductThumbs::url($p),
                [
                    ['label' => 'Move to draft', 'url' => route('admin.products.sold-out', [$p, 'draft']), 'done' => 'Moved to draft'],
                    ['label' => 'Take pre-orders', 'url' => route('admin.products.sold-out', [$p, 'preorder']), 'done' => 'Taking pre-orders'],
                ],
            ))->all());
    }

    protected function lowStock(): array
    {
        $threshold = max(1, (int) (theme('low_stock_threshold') ?: 3));

        return $this->guard(fn () => Product::where('status', 'published')
            ->where('manage_stock', true)
            ->whereBetween('stock_quantity', [1, $threshold])
            ->orderBy('stock_quantity')->limit(self::PER_SOURCE)
            ->with('images')
            ->get(['id', 'name', 'slug', 'stock_quantity', 'updated_at'])
            ->map(fn ($p) => $this->alert(
                "stock.low.{$p->id}.{$p->stock_quantity}", 'stock', 'warning',
                "{$p->name} is down to {$p->stock_quantity}",
                "At or below your low-stock threshold of {$threshold}.",
                route('admin.products.edit', $p), $p->updated_at, ProductThumbs::url($p),
            ))->all());
    }

    // ── Reviews & carts ──────────────────────────────────────────────────────

    protected function pendingReviews(): array
    {
        return $this->guard(fn () => Review::where('status', 'pending')
            ->with('product:id,name')->latest()->limit(self::PER_SOURCE)
            ->get()
            ->map(fn ($r) => $this->alert(
                "review.{$r->id}", 'review', 'info',
                'New review awaiting approval',
                trim(($r->product?->name ? $r->product->name.' — ' : '').($r->rating ? "{$r->rating}★ " : '').Str::limit((string) $r->comment, 70)),
                route('admin.reviews.index'), $r->created_at,
            ))->all());
    }

    protected function abandonedCarts(): array
    {
        return $this->guard(fn () => AbandonedCart::where('recovered', false)
            ->where('contacted', false)
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('subtotal')->limit(self::PER_SOURCE)
            ->get()
            ->map(fn ($c) => $this->alert(
                "cart.{$c->id}", 'cart', 'warning',
                'Abandoned cart · '.money($c->subtotal),
                trim(($c->name ?: 'A visitor').' left '.$c->item_count.' item(s) at '.$c->last_step.'. Nobody has followed up.'),
                route('admin.abandoned.show', $c), $c->created_at,
            ))->all());
    }

    /**
     * A customer answered on WhatsApp, and nobody has opened Settings →
     * WhatsApp since. Opening the page reads them all.
     */
    protected function whatsappReplies(): array
    {
        return $this->guard(fn () => \App\Models\WhatsAppMessage::unreadReplies()
            ->where('created_at', '>=', now()->subDays(7))
            ->latest('id')->limit(self::PER_SOURCE)
            ->get(['id', 'phone', 'contact_name', 'body', 'created_at'])
            ->map(fn ($m) => $this->alert(
                "whatsapp.reply.{$m->id}", 'message', 'warning',
                'WhatsApp reply from '.($m->contact_name ?: $m->phone),
                Str::limit((string) $m->body, 90),
                route('admin.system-config.whatsapp'), $m->created_at,
            ))->all());
    }

    // ── Orders ───────────────────────────────────────────────────────────────

    /**
     * Orders the BDCourier check held (App\Support\OrderScreening). Each one
     * is a customer waiting on a decision only an administrator can make, so
     * each gets its own line until it is approved or rejected.
     */
    /**
     * An ad a guard paused by itself in the last day (Admin → Meta ads →
     * Guards): said out loud, so an ad that stopped overnight is no surprise.
     */
    protected function adGuardPauses(): array
    {
        return $this->guard(fn () => \App\Models\AdAction::query()
            ->where('source', 'guard')->where('ok', true)->where('created_at', '>=', now()->subDay())
            ->latest()->limit(self::PER_SOURCE)->get()
            ->map(fn ($a) => $this->alert(
                "ads.guard.{$a->id}", 'ads', 'warning',
                'A guard paused the ad “'.$a->object_name.'”',
                ($a->note ?: 'It tripped a guard on the Meta ads page').'. Switch it back on there if you disagree — the guard then leaves it alone for '.\App\Services\Meta\AdGuards::HANDS_OFF_DAYS.' days.',
                route('admin.ads.index').'#log', $a->created_at,
            ))->all());
    }

    protected function heldOrders(): array
    {
        return $this->guard(fn () => Order::awaitingApproval()
            ->oldest('held_at')->limit(self::PER_SOURCE)
            ->get(['id', 'order_number', 'customer_name', 'total', 'held_at', 'hold_reason', 'hold_meta'])
            ->map(fn ($o) => $this->alert(
                "order.held.{$o->order_number}", 'held', 'urgent',
                "Order {$o->order_number} needs your approval · ".money($o->total),
                $o->customer_name.': '.app(\App\Support\OrderScreening::class)->describe($o->hold_reason, (array) $o->hold_meta).'.',
                route('admin.orders.held'), $o->held_at,
            ))->all());
    }

    /**
     * Orders nobody has dealt with yet. A checkout writes "processing"
     * (PlaceOrder), never "pending", so looking for "pending" alone meant the
     * bell had not listed one website order since the day it was built. A
     * processing order counts for its first day; after three without a move it
     * comes back as "stuck". Orders typed in the admin are nobody's news.
     *
     * An approved order is new from its approval, and says when it was placed.
     */
    protected function newOrders(): array
    {
        $day = now()->subDay();

        return $this->guard(fn () => Order::where(fn ($q) => $q
            ->where('status', 'pending')
            ->orWhere(fn ($w) => $w->where('status', 'processing')
                ->where(fn ($s) => $s->whereNull('source_channel')->orWhere('source_channel', '!=', 'admin'))
                ->where(fn ($s) => $s->where('created_at', '>=', $day)->orWhere('hold_resolved_at', '>=', $day))))
            ->latest('id')->limit(self::PER_SOURCE)
            ->get(['id', 'order_number', 'customer_name', 'total', 'created_at', 'hold_resolved_at'])
            ->map(fn ($o) => $this->alert(
                "order.new.{$o->order_number}", 'order', 'urgent',
                ($o->hold_resolved_at ? 'Approved order ' : 'New order ').$o->order_number.' · '.money($o->total),
                $o->customer_name.' · placed '.store_time($o->created_at)->format('j M, g:i a').'.',
                route('admin.orders.show', $o->id), $o->hold_resolved_at ?? $o->created_at,
            ))->all());
    }

    /**
     * The newest thing worth a chime and a pop-up in an open admin tab: a new
     * order, an approved one, or — for an administrator — one waiting for
     * approval. By time, not by the highest order id: approving an order after
     * a newer one had come in moved no id, so it made no sound.
     *
     * @return array{at:int, title:string, body:string, url:string}|null
     */
    public function latestOrderEvent(User $user): ?array
    {
        $columns = ['id', 'order_number', 'customer_name', 'total', 'created_at', 'held_at', 'hold_resolved_at'];
        $placed = Order::latest('created_at')->first($columns);
        $approved = Order::whereNotNull('hold_resolved_at')->latest('hold_resolved_at')->first($columns);
        $held = $user->isAdmin() ? Order::awaitingApproval()->latest('held_at')->first($columns) : null;

        $event = fn (?Order $o, string $title, $at, ?string $url = null) => $o && $at ? [
            'at' => $at->getTimestamp(),
            'title' => sprintf($title, $o->order_number),
            'body' => $o->customer_name.' · '.money($o->total).' · placed '.store_time($o->created_at)->format('g:i a'),
            'url' => $url ?? route('admin.orders.show', $o->id),
        ] : null;

        return collect([
            // An approved order is announced as one, not again as new.
            $event($placed?->hold_resolved_at ? null : $placed, 'New order %s', $placed?->created_at),
            $event($approved, 'Order %s approved', $approved?->hold_resolved_at),
            $event($held, 'Order %s needs your approval', $held?->held_at, route('admin.orders.held')),
        ])->filter()->sortByDesc('at')->first();
    }

    /**
     * Orders that stopped moving. A forgotten order is the failure that costs
     * real money — a refund, a chargeback, or a review that never washes off.
     */
    protected function stuckOrders(): array
    {
        return $this->guard(fn () => Order::whereIn('status', ['confirmed', 'processing'])
            ->where('updated_at', '<', now()->subDays(3))
            ->orderBy('updated_at')->limit(self::PER_SOURCE)
            ->get(['id', 'order_number', 'status', 'customer_name', 'updated_at'])
            ->map(fn ($o) => $this->alert(
                "order.stuck.{$o->order_number}", 'order', 'urgent',
                "{$o->order_number} stuck in {$o->status}",
                'No change for '.(int) $o->updated_at->diffInDays(now()).' days — '.$o->customer_name.' is still waiting.',
                route('admin.orders.show', $o->id), $o->updated_at,
            ))->all());
    }

    protected function failedDeliveries(): array
    {
        return $this->guard(fn () => Order::whereIn('status', ['returned', 'cancelled'])
            ->where('updated_at', '>=', now()->subDays(7))
            ->orderByDesc('updated_at')->limit(self::PER_SOURCE)
            ->get(['id', 'order_number', 'status', 'total', 'customer_name', 'updated_at'])
            ->map(fn ($o) => $this->alert(
                "delivery.{$o->order_number}.{$o->status}", 'delivery', 'warning',
                ucfirst($o->status)." · {$o->order_number} · ".money($o->total),
                "{$o->customer_name}. Cash on delivery that didn't land — worth a call before writing it off.",
                route('admin.orders.show', $o->id), $o->updated_at,
            ))->all());
    }

    // ── Money ────────────────────────────────────────────────────────────────

    /**
     * A published product priced under what it costs to buy and ship. Usually a
     * typo in a quick price edit, and every sale loses money until it's caught.
     */
    protected function sellingBelowCost(): array
    {
        return $this->guard(fn () => Product::where('status', 'published')
            ->whereNotNull('cost_price')->where('cost_price', '>', 0)
            ->whereRaw('price < (COALESCE(cost_price, 0) + COALESCE(transport_cost, 0))')
            ->limit(self::PER_SOURCE)
            ->with('images')
            ->get(['id', 'name', 'slug', 'price', 'cost_price', 'transport_cost', 'updated_at'])
            ->map(fn ($p) => $this->alert(
                "margin.{$p->id}", 'money', 'urgent',
                "{$p->name} sells below cost",
                money($p->price).' each against '.money((float) $p->cost_price + (float) $p->transport_cost).' landed cost.',
                route('admin.products.edit', $p), $p->updated_at, ProductThumbs::url($p),
            ))->all());
    }

    /**
     * SMS credit. This one talks to the gateway, so it is cached far longer
     * than the rest — the balance moves slowly, and an admin page load must
     * never wait on a third-party API.
     */
    /**
     * The integrations, when they are NOT working.
     *
     * Every existing alert assumes the plumbing is fine — the SMS one even
     * returns early unless the gateway is enabled, so wrong credentials produce
     * silence rather than a warning. Meanwhile SmsService logs every message as
     * "disabled", Steadfast booking failures are log-only, and the owner has no
     * way to read a log. This is the source that notices the pipes are broken.
     */
    protected function integrationsDown(): array
    {
        return $this->guard(function () {
            $out = [];

            // (a) SMS silently swallowing messages.
            // Switched off on purpose is the owner's decision, and she does
            // not want to be told about it every morning (27 Dec 2026: "if SMS
            // is turned off, don't show this notification"). Switched ON with
            // its keys missing is the fault this was written for.
            $sms = app(SmsService::class);
            if ($sms->switchedOff()) {
                // Nothing to say.
            } elseif (! $sms->isEnabled()) {
                $dropped = \App\Models\SmsLog::where('created_at', '>=', now()->subDays(2));
                $recent = (clone $dropped)->count();

                if ($recent > 0) {
                    $out[] = $this->alert(
                        $this->dailyKey('integration.sms.off'), 'money', 'urgent',
                        'SMS is not sending — '.$recent.' message(s) were dropped',
                        'SMS is switched on but its gateway details are missing, so order confirmations, review requests and cart reminders are all going nowhere. Check the gateway credentials.',
                        route('admin.system-config.integrations'), (clone $dropped)->max('created_at') ?? $this->today(),
                    );
                }
            } else {
                // Success is the provider's own code ("0"/"00"), not the status
                // string — that column holds whatever text the gateway sent
                // back ("ACCEPTD", "REJECTD", or a message of its own), so
                // matching on it would be guesswork.
                $recentSms = \App\Models\SmsLog::where('created_at', '>=', now()->subDay());
                $total = (clone $recentSms)->count();
                $failed = (clone $recentSms)->where(fn ($q) => $q
                    ->whereNull('provider_status')
                    ->orWhereNotIn('provider_status', ['0', '00'])
                )->count();

                // The gateway's own words for the newest refusal. An empty
                // balance is the owner's to fix in two minutes, and "a gateway
                // problem" sent her looking in the wrong place: from 2 Nov to
                // 21 Dec 2026 every text (927 of them) was refused for it.
                $latest = \App\Models\SmsLog::latest('id')->first(['provider_status', 'response']);
                $noBalance = $latest
                    && ! in_array((string) $latest->provider_status, ['0', '00'], true)
                    && preg_match('/insufficient|balance/i', (string) $latest->getRawOriginal('response'));

                if ($noBalance && $total >= 1) {
                    $lastSent = \App\Models\SmsLog::whereIn('provider_status', ['0', '00'])->max('id') ?? 0;
                    $since = \App\Models\SmsLog::where('id', '>', $lastSent);
                    $unsent = (clone $since)->count();
                    $from = (clone $since)->min('created_at');
                    $tz = config('store.timezone') ?: config('app.timezone');

                    $out[] = $this->alert(
                        $this->dailyKey('integration.sms.balance'), 'money', 'urgent',
                        'SMS balance is empty — '.number_format($unsent).' text'.($unsent === 1 ? '' : 's').' not sent'
                            .($from ? ' since '.Carbon::parse($from)->tz($tz)->format('j M') : ''),
                        'The SMS account has run out of credit, so no customer gets an order confirmation or a review request. Top it up at the SMS provider and the texts start again by themselves.',
                        route('admin.sms.index'), \App\Models\SmsLog::max('created_at') ?? $this->today(),
                    );
                } elseif ($total >= 5 && $failed / max(1, $total) > 0.5) {
                    // A few rejections are normal (dead numbers). Most of them
                    // failing is the gateway, not the customers.
                    $out[] = $this->alert(
                        $this->dailyKey('integration.sms.failing'), 'money', 'urgent',
                        $failed.' of '.$total.' SMS failed in the last day',
                        'That is a gateway problem, not bad numbers — customers are not hearing from you.',
                        route('admin.sms.index'), \App\Models\SmsLog::max('created_at') ?? $this->today(),
                    );
                }
            }

            // (r) The host's Redis down: the site stays up on the database
            // (RedisHealth), but slower and with everyone signed out, until
            // Redis is restarted.
            $redis = \App\Support\RedisHealth::state();
            if (! $redis['healthy']) {
                $out[] = $this->alert(
                    $this->dailyKey('integration.redis.down'), 'money', 'urgent',
                    'Redis is down — the site is running on the database',
                    'The shop is still open and nothing is lost. Switch Redis on in the Hostnin dashboard (your hosting → Databases → Redis) and check REDIS_HOST matches the socket it shows; the site moves back by itself. Reason: '.($redis['reason'] ?? 'unknown').'.',
                    null, $redis['down_since'] ? Carbon::createFromTimestamp($redis['down_since']) : now(),
                );
            } elseif (($redis['last_outage']['to'] ?? 0) >= now()->subDay()->getTimestamp()) {
                $o = $redis['last_outage'];
                $tz = config('store.timezone') ?: config('app.timezone');
                $from = Carbon::createFromTimestamp($o['from'])->tz($tz);
                $to = Carbon::createFromTimestamp($o['to'])->tz($tz);
                // An outage that ran past midnight names both days: "5 Dec
                // 05:05–19:30" read as fourteen hours when it was sixteen days.
                $span = $from->isSameDay($to)
                    ? $from->format('j M H:i').'–'.$to->format('H:i')
                    : $from->format('j M H:i').' – '.$to->format('j M H:i');
                $out[] = $this->alert(
                    'integration.redis.recovered.'.$o['to'], 'money', 'info',
                    'Redis was down '.$span.'; the shop stayed open',
                    'The site ran on the database meanwhile and moved back by itself. If this keeps happening, show Hostnin the time. Reason: '.($o['reason'] ?? 'unknown').'.',
                    null, Carbon::createFromTimestamp($o['to']),
                );
            }

            // (b) Parcels that were never actually booked with the courier.
            $unbooked = \App\Models\Order::whereIn('status', ['processing', 'booked'])
                ->whereDoesntHave('shipment')
                ->where('created_at', '<=', now()->subHours(24))
                ->count();

            if ($unbooked > 0) {
                $out[] = $this->alert(
                    $this->dailyKey('integration.courier.unbooked'), 'orders', 'urgent',
                    $unbooked.' order(s) still have no courier consignment',
                    'They have been waiting over a day. Either the booking failed or nobody pressed send.',
                    // Both statuses, because both are counted above — the link
                    // used to show only the processing half of its own number.
                    route('admin.orders.index').'?status=processing,booked', $this->today(),
                );
            }

            return $out;
        });
    }

    protected function smsCredit(): array
    {
        return $this->guard(function () {
            $sms = app(SmsService::class);
            if (! $sms->isEnabled()) {
                return [];
            }

            $balance = Cache::remember('admin.alerts.sms_balance', 1800, fn () => $sms->getBalance());
            $amount = $balance['statusInfo']['availablebalance'] ?? $balance['availablebalance'] ?? null;

            if (! is_numeric($amount) || (float) $amount > 100) {
                return [];
            }

            return [$this->alert(
                $this->dailyKey('sms.low'), 'money', 'urgent',
                'SMS credit is low ('.$amount.')',
                'Order confirmations and login OTPs stop silently when this runs out.',
                route('admin.sms.index'), $this->today(),
            )];
        });
    }

    // ── Integrations ─────────────────────────────────────────────────────────

    /**
     * The Facebook connection is expiring or already expired. Derived from
     * live state (MetaCredentials), not a "sent once" flag: the scheduled
     * RefreshMetaToken job renews it automatically in the last 14 days before
     * expiry, so under normal operation this never fires at all — it only
     * appears once renewal has actually been failing, and disappears again
     * the moment it succeeds or the merchant reconnects.
     */
    protected function metaTokenExpiring(): array
    {
        return $this->guard(function () {
            $creds = app(MetaCredentialResolver::class)->resolve();

            if (! $creds->hasConnection() || ! $creds->isOauth()) {
                return [];
            }

            $health = $creds->connectionHealth();
            if (! in_array($health, ['expiring', 'expired'], true)) {
                return [];
            }

            $days = $creds->connectionDaysLeft();
            $body = $health === 'expired'
                ? 'Product sync to Facebook has stopped. Reconnect to resume it.'
                : 'Automatic renewal has not succeeded yet ('.($days !== null ? $days.' day'.($days === 1 ? '' : 's').' left' : 'a few days left').'). It will keep retrying daily — reconnect now if you would rather not wait.';

            return [$this->alert(
                $this->dailyKey('meta.token_expiring'), 'integration', $health === 'expired' ? 'urgent' : 'warning',
                $health === 'expired' ? 'Facebook connection has expired' : 'Facebook connection expires soon',
                $body,
                route('admin.meta.index'), $this->today(),
            )];
        });
    }

    // ── Growth ───────────────────────────────────────────────────────────────

    protected function viewedNotSold(): array
    {
        return $this->guard(function () {
            $rows = collect(app(DashboardAnalytics::class)->viewedNotSold(DateRange::preset('30d'), 3));
            // One query for the rows' products (and their pictures), not a
            // Product::find() per row.
            $products = Product::with('images')->whereIn('id', $rows->pluck('id'))->get()->keyBy('id');

            return $rows->map(fn ($r) => $this->alert(
                "growth.viewed.{$r['id']}", 'growth', 'info',
                "{$r['name']}: {$r['views']} views, no sales",
                'People are looking and not buying — usually the photos, the price, or the description.',
                route('admin.products.edit', $products->get($r['id']) ?? $r['id']), $this->today(),
                ProductThumbs::url($products->get($r['id'])),
            ))->all();
        });
    }

    /** Repeat buyers who came back this week — the cheapest people to sell to again. */
    protected function returningCustomers(): array
    {
        return $this->guard(fn () => Customer::where('total_orders', '>=', 3)
            ->where('last_order_at', '>=', now()->subDays(7))
            ->orderByDesc('total_spent')->limit(3)
            ->get(['id', 'name', 'phone', 'total_orders', 'total_spent', 'last_order_at'])
            ->map(fn ($c) => $this->alert(
                'growth.repeat.'.$c->id.'.'.optional($c->last_order_at)->toDateString(), 'growth', 'info',
                ($c->name ?: $c->phone).' ordered again ('.$c->total_orders.' orders)',
                money($c->total_spent).' lifetime. Worth a thank-you or an offer.',
                route('admin.customers.show', $c->id), $c->last_order_at,
            ))->all());
    }

    protected function couponIssues(): array
    {
        return $this->guard(function () {
            $out = [];

            $expiring = Coupon::where('is_active', true)
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [now(), now()->addDays(3)])
                ->limit(3)->get();

            foreach ($expiring as $c) {
                $out[] = $this->alert(
                    "coupon.expiring.{$c->id}", 'growth', 'info',
                    "Coupon {$c->code} expires ".$c->expires_at->diffForHumans(),
                    'Extend it or let it lapse — customers with the code will hit a dead end.',
                    route('admin.coupons.index'), $c->expires_at,
                );
            }

            $exhausted = Coupon::where('is_active', true)
                ->whereNotNull('usage_limit')
                ->whereColumn('used_count', '>=', 'usage_limit')
                ->limit(3)->get();

            foreach ($exhausted as $c) {
                $out[] = $this->alert(
                    "coupon.used.{$c->id}", 'growth', 'warning',
                    "Coupon {$c->code} is fully used",
                    "All {$c->usage_limit} uses are gone, but the code is still advertised as active.",
                    route('admin.coupons.index'), $c->updated_at,
                );
            }

            return $out;
        });
    }

    /**
     * Drop the cached list, after something an alert is about has changed (a
     * sold-out product drafted). Not after reading one: who has read what is
     * never in this cache, and dropping it there made the next page of every
     * admin work the whole list out again.
     */
    public static function flush(): void
    {
        Cache::forget('admin.alerts.v1');
    }
}
