<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * An error line for a failure that repeats.
 *
 * Production keeps errors only (LOG_LEVEL=error), so a real failure written
 * with Log::warning is never seen. Raised to an error as it stands, one that
 * recurs — a gateway with no balance refusing every text, a webhook called
 * with the wrong token every few minutes — would bury everything else in
 * laravel.log. So the first of each kind is logged and the rest of that hour
 * are not: the same shape as the Conversions API's own failure log
 * (MetaTrackingService::firstOfItsKind).
 *
 * Never pass a secret, a token or a whole phone number in the context.
 */
class ThrottledLog
{
    /**
     * @param  string  $key  what kind of failure this is, e.g. "sms.broadcast"
     * @param  array<string, mixed>  $context
     */
    public static function error(string $key, string $message, array $context = [], int $minutes = 60): void
    {
        try {
            // add() writes only a missing key, so of a burst exactly one gets through.
            $first = Cache::add('log:'.$key, 1, now()->addMinutes($minutes));
        } catch (\Throwable) {
            // With no cache to ask, every failure is logged: noisy beats silent.
            $first = true;
        }

        if (! $first) {
            return;
        }

        try {
            Log::error($message, $context + ['repeats' => 'not logged again for '.$minutes.' minutes']);
        } catch (\Throwable) {
            // Logging must never be the thing that breaks the work around it.
        }
    }
}
