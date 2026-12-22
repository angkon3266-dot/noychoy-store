<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\WebPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Deliver one web-push payload to a batch of subscription IDs. Endpoints that
 * report gone (404/410) are pruned so the list stays clean.
 */
class SendWebPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<int>  $subscriptionIds
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $subscriptionIds, public array $payload) {}

    /** Tries of an urgent push, a minute apart. */
    private const URGENT_TRIES = 3;

    // Declared with defaults, not promoted: a job queued before a deploy that
    // adds a property is restored without it.
    public bool $urgent = false;

    public int $round = 1;

    /** An order alert to the shop's own devices: sent at high priority, and tried again. */
    public static function urgent(array $subscriptionIds, array $payload, int $round = 1): void
    {
        $job = new self($subscriptionIds, $payload);
        $job->urgent = true;
        $job->round = $round;

        dispatch($round > 1 ? $job->delay(60) : $job);
    }

    public function handle(WebPushService $push): void
    {
        if (! $push->ready()) {
            return;
        }

        $again = [];

        PushSubscription::whereIn('id', $this->subscriptionIds)->each(function (PushSubscription $sub) use ($push, &$again) {
            $status = $push->send($sub, $this->payload, $this->urgent);

            // No answer, too many requests, or the push service's own trouble.
            if ($status === 0 || $status === 429 || $status >= 500) {
                $again[] = $sub->id;
            }

            if ($push->shouldPrune($status)) {
                $sub->delete();                 // gone, or made under an old VAPID key
            } elseif ($status >= 200 && $status < 300) {
                $sub->forceFill(['last_used_at' => now()])->saveQuietly();
            }
        });

        if (! $this->urgent || $again === []) {
            return;
        }

        // Only the devices that failed: the rest have it already.
        if ($this->round < self::URGENT_TRIES) {
            self::urgent($again, $this->payload, $this->round + 1);

            return;
        }

        // Error level, because production keeps nothing below it.
        Log::error('An order alert could not be delivered to a staff device.', [
            'alert' => $this->payload['title'] ?? null,
            'devices' => count($again),
            'last' => $push->lastResult,
        ]);
    }
}
