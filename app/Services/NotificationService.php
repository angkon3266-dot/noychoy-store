<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Setting;

/**
 * Broadcast in-app notifications to registered members. A single row per
 * notification (not per-customer); unread state is derived from each
 * customer's notifications_read_at. Web-push delivery is added in a later phase.
 */
class NotificationService
{
    /** Subscriptions queued for browser push by the most recent deliverPush(). */
    public int $lastPushQueued = 0;

    /**
     * Create + deliver a broadcast (or schedule it for later).
     *
     * @param  array{type?:string,title:string,body?:string,url?:string,cta_label?:string,icon?:string,scheduled_at?:mixed,created_by?:int}  $data
     */
    public function broadcast(array $data): CustomerNotification
    {
        $scheduled = $data['scheduled_at'] ?? null;
        $recipientIds = $data['recipient_ids'] ?? null;   // array = targeted; null = all members

        // Reach snapshot for analytics: unique recipients for a segment send, or
        // the current member count for an all-member send.
        $reach = is_array($recipientIds)
            ? count(array_unique($recipientIds))
            : (int) ($data['recipients_count'] ?? Customer::whereNotNull('password')->count());

        $n = CustomerNotification::create([
            'type' => $data['type'] ?? 'announcement',
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'url' => $data['url'] ?? null,
            'cta_label' => $data['cta_label'] ?? null,
            'icon' => $data['icon'] ?? null,
            'image' => $data['image'] ?? null,
            'actions' => ! empty($data['actions']) ? $data['actions'] : null,
            'audience' => is_array($recipientIds) ? 'segment' : 'all',
            'segment_id' => $data['segment_id'] ?? null,
            'recipients_count' => $reach,
            'scheduled_at' => $scheduled,
            'sent_at' => $scheduled ? null : now(),
            'created_by' => $data['created_by'] ?? optional(auth()->user())->id,
        ]);

        if (is_array($recipientIds)) {
            foreach (array_chunk(array_values(array_unique($recipientIds)), 1000) as $chunk) {
                $n->recipients()->attach($chunk);
            }
        }

        // Fire browser web push for immediate sends (scheduled ones push when they
        // flip to sent in deliverDue()).
        if ($n->sent_at) {
            $this->deliverPush($n, $recipientIds);
        }

        return $n;
    }

    /**
     * Queue web-push delivery for a notification to its target subscriptions.
     * No-op unless web push is enabled and a VAPID keypair exists.
     */
    /** @return int subscriptions queued (0 when web push is off / has no targets) */
    public function deliverPush(CustomerNotification $n, ?array $recipientIds = null): int
    {
        $this->lastPushQueued = 0;

        $push = app(\App\Services\WebPushService::class);
        if (! $push->ready()) {
            return 0;
        }

        // Segment sends go only to the targeted members; an "all" send reaches
        // every subscription — registered members AND opted-in guests.
        // ->customers() keeps staff devices (which subscribe for order alerts)
        // out of every marketing send.
        $query = \App\Models\PushSubscription::query()->customers();
        if ($n->audience === 'segment') {
            $ids = $recipientIds ?? $n->recipients()->pluck('customers.id')->all();
            $query->whereNotNull('customer_id')->whereIn('customer_id', $ids);
        }

        $payload = [
            'title' => trim($n->iconOrDefault().' '.$n->title),
            'body' => (string) $n->body,
            'url' => $n->url ? route('account.notifications.go', $n) : route('account.notifications'),
            'icon' => theme_asset(theme('logo')) ?: theme_asset(theme('favicon')) ?: asset('favicon.ico'),
            'image' => $n->image ?: null,
            'actions' => $n->actions ?: null,
            'tag' => 'notif-'.$n->id,
        ];

        // A member's tap goes through their account, which marks it read. A
        // guest has no account, and that route sent every guest who tapped to
        // the sign-in page — so a guest's push opens the link itself (or the
        // shop when there is none).
        $guestPayload = ['url' => $n->url ?: route('home')] + $payload;

        $rows = $query->get(['id', 'customer_id']);
        foreach ([[$rows->whereNotNull('customer_id'), $payload], [$rows->whereNull('customer_id'), $guestPayload]] as [$group, $body]) {
            $group->pluck('id')->chunk(500)->each(function ($chunk) use ($body) {
                \App\Jobs\SendWebPush::dispatch($chunk->values()->all(), $body);
            });
        }

        return $this->lastPushQueued = $rows->count();
    }

    /**
     * Notify one or more members that they've received a personalised offer.
     * Reuses the targeted-broadcast path, so it shows in the bell, fires a web
     * push, and counts toward campaign analytics — all in one.
     *
     * @param  array<int>  $customerIds
     */
    public function notifyOfferGranted(array $customerIds, string $title, ?string $message, string $reward): ?CustomerNotification
    {
        $customerIds = array_values(array_unique(array_filter($customerIds)));
        if (empty($customerIds)) {
            return null;
        }

        return $this->broadcast([
            'type' => 'offer',
            'title' => $title,
            'body' => $message ?: 'You have a new offer: '.$reward.'. Tap to view it.',
            'url' => route('account'),
            'cta_label' => 'View my offers',
            'recipient_ids' => $customerIds,
        ]);
    }

    /**
     * Fire a transactional web push to one customer's subscriptions directly
     * (no bell entry, no campaign analytics — for order updates, alerts, etc.).
     */
    public function pushToCustomer(int $customerId, array $payload): void
    {
        $push = app(\App\Services\WebPushService::class);
        if (! $push->ready()) {
            return;
        }
        $payload['icon'] ??= theme_asset(theme('logo')) ?: asset('favicon.ico');

        \App\Models\PushSubscription::where('customer_id', $customerId)
            ->pluck('id')->chunk(500)
            ->each(fn ($chunk) => \App\Jobs\SendWebPush::dispatch($chunk->all(), $payload));
    }

    /**
     * Operational alert to every opted-in staff device the moment an order is
     * placed. Silent no-op when push is off or nobody has subscribed, so it can
     * be called unconditionally from the checkout pipeline.
     *
     * @return int staff devices the alert was queued to
     */
    /**
     * Push "an order is waiting for approval" to the administrators' devices
     * (App\Support\OrderScreening). Administrators only: they are the ones who
     * can approve it, and to everyone else it is not an order yet.
     */
    public function alertAdminsOrderHeld(\App\Models\Order $order): int
    {
        if (! \App\Models\Setting::get('admin_order_alerts', true)) {
            return $this->recordAlertOutcome($order, 0, 'alerts are switched off store-wide');
        }

        $push = app(\App\Services\WebPushService::class);
        if (! $push->ready()) {
            return $this->recordAlertOutcome($order, 0, 'web push is off or has no VAPID keys');
        }

        $admins = \App\Models\User::where('role', 'admin')->pluck('id');
        $ids = \App\Models\PushSubscription::admins()->whereIn('user_id', $admins)->pluck('id');
        if ($ids->isEmpty()) {
            return $this->recordAlertOutcome($order, 0, 'no administrator device is subscribed');
        }

        \App\Jobs\SendWebPush::urgent($ids->all(), [
            'title' => '⏳ Order '.$order->order_number.' needs your approval',
            'body' => $order->customer_name.' · '.money($order->total)."\n"
                .app(\App\Support\OrderScreening::class)->describe($order->hold_reason, (array) $order->hold_meta),
            'url' => route('admin.orders.held'),
            'icon' => theme_asset(theme('logo')) ?: asset('favicon.ico'),
            'tag' => 'held-'.$order->id,
        ]);

        return $this->recordAlertOutcome($order, $ids->count(), null);
    }

    public function alertAdminsNewOrder(\App\Models\Order $order): int
    {
        if (! \App\Models\Setting::get('admin_order_alerts', true)) {
            return $this->recordAlertOutcome($order, 0, 'alerts are switched off store-wide');
        }

        $push = app(\App\Services\WebPushService::class);
        if (! $push->ready()) {
            return $this->recordAlertOutcome($order, 0, 'web push is off or has no VAPID keys');
        }

        $ids = \App\Models\PushSubscription::admins()->pluck('id');
        if ($ids->isEmpty()) {
            return $this->recordAlertOutcome($order, 0, 'no staff device is subscribed');
        }

        $items = $order->items->sum('quantity');
        $first = optional($order->items->first())->name;
        $body = $order->customer_name.' · '.money($order->total)
            .' · '.$items.' item'.($items === 1 ? '' : 's')
            .($first ? "\n".\Illuminate\Support\Str::limit($first, 60) : '')
            // An order held for approval is announced when it is approved, which
            // can be long after it was placed; "New order" made that read as an
            // alert that arrived late (order 10474, 2026-12-22).
            .($order->hold_resolved_at ? "\nPlaced ".store_time($order->created_at)->format('j M, g:i a') : '');

        \App\Jobs\SendWebPush::urgent($ids->all(), [
            'title' => $order->hold_resolved_at ? '✅ Order '.$order->order_number.' approved' : '🛍 New order '.$order->order_number,
            'body' => $body,
            'url' => route('admin.orders.show', $order),
            'icon' => theme_asset(theme('logo')) ?: asset('favicon.ico'),
            // Unique tag per order so a second order never replaces the first.
            'tag' => 'order-'.$order->id,
        ]);

        return $this->recordAlertOutcome($order, $ids->count(), null);
    }

    /**
     * Remember what happened to the last new-order alert.
     *
     * "I'm not getting alerts" was unanswerable before: the alert left no trace
     * anywhere, so there was no way to tell a push that was never sent from one
     * that was sent to a device the owner wasn't looking at. Admin → Orders
     * reads this back.
     */
    protected function recordAlertOutcome(\App\Models\Order $order, int $devices, ?string $skipped): int
    {
        try {
            \App\Models\Setting::put('admin_order_alert_last', [
                'order_number' => (string) $order->order_number,
                'order_id' => $order->id,
                'at' => now()->toIso8601String(),
                'devices' => $devices,
                'skipped' => $skipped,
            ]);
        } catch (\Throwable $e) {
            // Bookkeeping must never cost the shop an order alert.
        }

        return $devices;
    }

    /** Push directly to a set of subscription IDs (e.g. stock-watch list). */
    public function pushToSubscriptionIds(array $subscriptionIds, array $payload): void
    {
        $push = app(\App\Services\WebPushService::class);
        if (! $push->ready() || empty($subscriptionIds)) {
            return;
        }
        $payload['icon'] ??= theme_asset(theme('logo')) ?: asset('favicon.ico');

        collect($subscriptionIds)->chunk(500)
            ->each(fn ($chunk) => \App\Jobs\SendWebPush::dispatch($chunk->values()->all(), $payload));
    }

    /** Notifications visible to a given customer (all-audience + targeted-at-them). */
    public function visibleFor(?Customer $customer): \Illuminate\Database\Eloquent\Builder
    {
        $q = CustomerNotification::whereNotNull('sent_at');
        if (! $customer) {
            return $q->where('audience', 'all');
        }

        return $q->where(fn ($w) => $w->where('audience', 'all')
            ->orWhereIn('id', fn ($sub) => $sub->from('customer_notification_recipients')
                ->select('customer_notification_id')->where('customer_id', $customer->id)));
    }

    /** Deliver any scheduled notifications whose time has arrived. */
    public function deliverDue(): int
    {
        $due = CustomerNotification::whereNull('sent_at')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get();

        $sent = 0;

        foreach ($due as $n) {
            // One bad notification must not abort the run: this is called from a
            // Schedule::call closure, and an exception there kills the whole
            // scheduler tick — including the queue drain that delivers order
            // SMS, invoices and staff alerts.
            try {
                $n->update(['sent_at' => now()]);
                $this->deliverPush($n);
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    /** Recent notifications visible to this customer (for the bell + dashboard). */
    public function recentFor(?Customer $customer, int $limit = 15)
    {
        return $this->visibleFor($customer)->orderByDesc('sent_at')->limit($limit)->get();
    }

    public function unreadCountFor(?Customer $customer): int
    {
        if (! $customer) {
            return 0;
        }

        return $this->visibleFor($customer)
            ->when($customer->notifications_read_at, fn ($q) => $q->where('sent_at', '>', $customer->notifications_read_at))
            ->count();
    }

    public function markRead(Customer $customer): void
    {
        $customer->forceFill(['notifications_read_at' => now()])->save();
    }

    public function autoEnabled(string $key): bool
    {
        // notify_new_arrivals / notify_preorders — default on.
        return (bool) Setting::get($key, true);
    }
}
