<?php

namespace App\Services;

use App\Models\CourierCheck;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * BDCourier courier-history lookup.
 *
 * Answers one question before a COD parcel goes out: has this phone number
 * actually accepted deliveries before, across every major Bangladeshi courier?
 * A customer who refuses half their parcels costs the shop both the delivery
 * fee and the return fee, and nothing in the shop's own data reveals that until
 * it has already happened once.
 *
 * Deliberately narrow: only POST /courier-check is used. The vendor also
 * exposes plan, connection-test and legacy endpoints — none are wired up.
 *
 * Lookups cost plan quota, so a page view never makes one. An admin presses
 * "Check courier history" and the result is stored per phone, which means
 * re-opening the same order (or another order from the same customer) is free.
 *
 * The one lookup nobody presses for is a brand-new order from a number the shop
 * has never sold to — see autoCheckNewOrders() and App\Jobs\CheckOrderCourier.
 *
 * Results live in the `courier_checks` table, not the cache: every deploy runs
 * `optimize:clear`, which flushes the whole cache store and threw away results
 * the shop had just paid for.
 */
class BdCourierService
{
    /** How long a stored result is treated as current. */
    public const FRESH_HOURS = 48;

    /** Most numbers one bulk action will look up; the admin waits on each call. */
    public const BULK_LIMIT = 25;

    /**
     * How long to wait for one lookup. BDCourier queries every courier behind
     * the scenes before it answers, so a number is routinely a few seconds and
     * occasionally half a minute — 20s was inside that spread and turned slow
     * answers into "could not reach BDCourier".
     */
    public const TIMEOUT_SECONDS = 60;

    /** Separate, and short: an unreachable host should fail fast, not sit out the whole timeout. */
    public const CONNECT_TIMEOUT_SECONDS = 10;

    /**
     * Wall-clock budget for one bulk run, under the 300s the controller asks
     * for. Twenty-five numbers at the timeout above is far more than a request
     * can survive, so the run stops on the clock and says what it left.
     */
    public const BULK_BUDGET_SECONDS = 240;

    /**
     * Stored results for many phones at once, for the orders list. One query,
     * and never an API call — rendering a page must not spend quota.
     *
     * Age is not a filter here, only a label: see stored().
     *
     * @param  iterable<string>  $phones
     * @return array<string, array<string, mixed>> keyed by canonical phone
     */
    public function storedMany(iterable $phones): array
    {
        $numbers = collect($phones)->filter()->map(fn ($p) => bd_phone((string) $p))->unique()->values();

        if ($numbers->isEmpty()) {
            return [];
        }

        return CourierCheck::whereIn('phone', $numbers)
            ->get()
            ->mapWithKeys(fn (CourierCheck $c) => [$c->phone => $this->hydrate($c)])
            ->all();
    }

    /**
     * Rebuild the render payload from a stored row.
     *
     * `stale` says the result is older than FRESH_HOURS — worth showing, but
     * say how old it is rather than presenting it as today's answer.
     */
    protected function hydrate(CourierCheck $row): array
    {
        return ($row->payload ?? []) + [
            'checked_at' => $row->checked_at?->toIso8601String(),
            'stale' => ! $row->isFresh(self::FRESH_HOURS),
        ];
    }

    /** @return array<string, mixed> */
    protected function config(): array
    {
        $int = Setting::get('integrations', []);

        return is_array($int) ? $int : [];
    }

    public function isConfigured(): bool
    {
        $c = $this->config();

        return ! empty($c['bdcourier_enabled']) && filled($c['bdcourier_api_key'] ?? null);
    }

    /**
     * Does a brand-new order look its own phone number up?
     *
     * Owner's call, 2026-09-24. Everything else here waits for a click because
     * a lookup costs a plan credit, and for a while that applied to new orders
     * too. It is a setting rather than a constant because the credit is real:
     * switching it off must not need a deploy.
     *
     * Which orders actually spend one is App\Jobs\CheckOrderCourier's decision,
     * not this flag's — a repeat buyer never does.
     */
    public function autoCheckNewOrders(): bool
    {
        return $this->isConfigured() && ! empty($this->config()['bdcourier_auto_check']);
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config()['bdcourier_base_url'] ?? 'https://api.bdcourier.com'), '/');
    }

    /** Success-rate floor for "Safe" (percent). */
    public function safeThreshold(): float
    {
        return (float) ($this->config()['bdcourier_safe_threshold'] ?? 80);
    }

    /** Success-rate floor for "Warning"; below this is "Risky" (percent). */
    public function warningThreshold(): float
    {
        return (float) ($this->config()['bdcourier_warning_threshold'] ?? 50);
    }

    /**
     * A previously fetched result for this phone, without spending quota.
     * Returns null if it was never looked up, or the stored result has aged out.
     *
     * This is the "do we have to pay again" question, and only that: it is what
     * decides whether a bulk run or an automatic check skips a number. To *show*
     * a customer's record, use stored().
     *
     * @return array<string, mixed>|null
     */
    public function cached(string $phone): ?array
    {
        $row = CourierCheck::where('phone', bd_phone($phone))->first();

        return $row && $row->isFresh(self::FRESH_HOURS) ? $this->hydrate($row) : null;
    }

    /**
     * The last result stored for this phone, however old, or null if the number
     * was never looked up at all.
     *
     * Deliberately not cached(): a result that has passed FRESH_HOURS is still
     * the record the shop paid for, and it still says whether this number
     * accepts parcels. Hiding it left a returning customer looking like nobody
     * had ever checked them — which is the case the shop most wants the earlier
     * answer for, since an automatic check skips repeat buyers on purpose. The
     * age comes back in `stale` so the page can say how old it is.
     *
     * @return array<string, mixed>|null
     */
    public function stored(string $phone): ?array
    {
        $row = CourierCheck::where('phone', bd_phone($phone))->first();

        return $row ? $this->hydrate($row) : null;
    }

    public function forget(string $phone): void
    {
        CourierCheck::where('phone', bd_phone($phone))->delete();
    }

    /**
     * Look the phone up and cache the result. Costs one plan credit.
     *
     * @return array{ok:bool, error?:string, summary?:array, couriers?:array, reports?:array, risk?:array, checked_at?:string}
     */
    public function check(string $phone, ?int $timeout = null): array
    {
        // $timeout: checkout's own, shorter wait (App\Support\OrderScreening).
        $timeout = max(2, $timeout ?? self::TIMEOUT_SECONDS);

        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'BDCourier is not configured. Add the API key under Admin → Integrations.'];
        }

        $started = microtime(true);

        try {
            $response = Http::withToken((string) $this->config()['bdcourier_api_key'])
                ->acceptJson()
                ->connectTimeout(min($timeout, self::CONNECT_TIMEOUT_SECONDS))
                ->timeout($timeout)
                ->post($this->baseUrl().'/courier-check', ['phone' => bd_phone($phone)]);
        } catch (\Throwable $e) {
            $elapsed = microtime(true) - $started;

            // Error, not warning: production runs at LOG_LEVEL=error, so a
            // warning was discarded and a failed lookup left no trace of why.
            // This line is the only record there is.
            Log::error('BDCourier lookup failed', [
                'phone' => bd_phone($phone),
                'seconds' => round($elapsed, 2),
                'type' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => $this->transportError($elapsed, $timeout)];
        }

        if ($response->status() === 401 || $response->status() === 403) {
            return ['ok' => false, 'error' => 'BDCourier rejected the API key. Check it under Admin → Integrations.'];
        }
        if ($response->status() === 429) {
            return ['ok' => false, 'error' => 'BDCourier rate limit or plan quota reached.'];
        }
        if (! $response->successful()) {
            return ['ok' => false, 'error' => 'BDCourier returned an error ('.$response->status().').'];
        }

        $result = $this->normalise($response->json() ?? []);

        if ($result['ok']) {
            CourierCheck::updateOrCreate(
                ['phone' => bd_phone($phone)],
                [
                    'payload' => $result,
                    'success_ratio' => $result['summary']['success_ratio'] ?? 0,
                    'total_parcel' => $result['summary']['total_parcel'] ?? 0,
                    'reports_count' => count($result['reports'] ?? []),
                    'checked_at' => now(),
                ],
            );
        }

        return $result;
    }

    /**
     * What to say when the call never produced a response at all.
     *
     * The two cases need different things from the admin: a lookup that ran
     * out of time means BDCourier is slow and pressing it again usually works,
     * while anything that died early means the shop could not reach it and
     * pressing again will not help. Told apart by the clock rather than by the
     * wording of a cURL error, which varies by build.
     */
    protected function transportError(float $elapsed, ?int $timeout = null): string
    {
        return $elapsed >= ($timeout ?? self::TIMEOUT_SECONDS) - 2
            ? 'BDCourier did not answer within '.($timeout ?? self::TIMEOUT_SECONDS).' seconds. It is being slow rather than down — try that number again.'
            : 'Could not reach BDCourier. Please try again.';
    }

    /**
     * Look up several phones in one go (the orders-list bulk action).
     *
     * Deduplicated by canonical phone, so five orders from the same customer
     * cost one credit, and numbers already in the cache are skipped entirely
     * unless $force. Capped because each lookup is a synchronous HTTP call and
     * the admin is waiting on the response.
     *
     * @param  iterable<string>  $phones
     * @return array{checked:int, cached:int, failed:int, skipped:int, error:?string}
     */
    public function checkMany(iterable $phones, bool $force = false): array
    {
        $unique = collect($phones)
            ->filter(fn ($p) => filled($p))
            ->map(fn ($p) => bd_phone((string) $p))
            ->unique()
            ->values();

        $out = ['checked' => 0, 'cached' => 0, 'failed' => 0, 'skipped' => 0, 'error' => null];

        if (! $this->isConfigured()) {
            $out['error'] = 'BDCourier is not configured. Add the API key under Admin → Integrations.';

            return $out;
        }

        $todo = $force ? $unique : $unique->reject(fn ($p) => $this->cached($p) !== null)->values();
        $out['cached'] = $unique->count() - $todo->count();

        if ($todo->count() > self::BULK_LIMIT) {
            $out['skipped'] = $todo->count() - self::BULK_LIMIT;
            $todo = $todo->take(self::BULK_LIMIT);
        }

        $deadline = microtime(true) + self::BULK_BUDGET_SECONDS;
        $done = 0;

        foreach ($todo as $phone) {
            // Never on the first number — one lookup always gets its chance,
            // however long the selection is.
            if ($done > 0 && microtime(true) >= $deadline) {
                $out['skipped'] += $todo->count() - $done;

                break;
            }

            $done++;
            $result = $this->check($phone);

            if ($result['ok'] ?? false) {
                $out['checked']++;

                continue;
            }

            $out['failed']++;
            // A rejected key or an exhausted quota will fail for every remaining
            // number too — stop rather than burning through the whole selection.
            $out['error'] ??= $result['error'] ?? null;
            if (str_contains((string) $out['error'], 'API key') || str_contains((string) $out['error'], 'quota')) {
                break;
            }
        }

        return $out;
    }

    /**
     * Reshape the vendor payload into what the order page renders.
     *
     * `data` mixes the per-courier objects and a `summary` object together at
     * the same level, so the summary is pulled out and everything else is
     * treated as a courier.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function normalise(array $payload): array
    {
        if (($payload['status'] ?? null) !== 'success') {
            return ['ok' => false, 'error' => (string) ($payload['message'] ?? 'BDCourier returned an unexpected response.')];
        }

        $data = (array) ($payload['data'] ?? []);
        $summaryRaw = (array) ($data['summary'] ?? []);
        unset($data['summary']);

        $num = fn ($v) => (float) ($v ?? 0);

        $summary = [
            'total_parcel' => (int) $num($summaryRaw['total_parcel'] ?? 0),
            'success_parcel' => (int) $num($summaryRaw['success_parcel'] ?? 0),
            'cancelled_parcel' => (int) $num($summaryRaw['cancelled_parcel'] ?? 0),
            'success_ratio' => round($num($summaryRaw['success_ratio'] ?? 0), 2),
        ];

        // Couriers the customer has never used add noise, so drop the empties.
        $couriers = collect($data)
            ->filter(fn ($c) => is_array($c) && (int) $num($c['total_parcel'] ?? 0) > 0)
            ->map(fn ($c, $key) => [
                'key' => $key,
                'name' => (string) ($c['name'] ?? ucfirst($key)),
                'logo' => (string) ($c['logo'] ?? ''),
                'total_parcel' => (int) $num($c['total_parcel'] ?? 0),
                'success_parcel' => (int) $num($c['success_parcel'] ?? 0),
                'cancelled_parcel' => (int) $num($c['cancelled_parcel'] ?? 0),
                'success_ratio' => round($num($c['success_ratio'] ?? 0), 2),
            ])
            ->sortByDesc('total_parcel')
            ->values()
            ->all();

        return [
            'ok' => true,
            'summary' => $summary,
            'couriers' => $couriers,
            'reports' => array_values((array) ($payload['reports'] ?? [])),
            'risk' => $this->risk($summary),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Band the success rate. A customer with no courier history at all is
     * "unknown" rather than risky — a first-time buyer isn't a bad one, and
     * calling them risky would train the shop to ignore the badge.
     *
     * @param  array{total_parcel:int, success_ratio:float}  $summary
     * @return array{level:string, label:string, tone:string, note:string}
     */
    public function risk(array $summary): array
    {
        if (($summary['total_parcel'] ?? 0) <= 0) {
            return [
                'level' => 'unknown',
                'label' => 'No history',
                'tone' => 'ink',
                'note' => 'This number has no courier history — treat as a new customer.',
            ];
        }

        $ratio = (float) ($summary['success_ratio'] ?? 0);

        if ($ratio >= $this->safeThreshold()) {
            return [
                'level' => 'safe',
                'label' => 'Safe',
                'tone' => 'green',
                'note' => 'Strong delivery record — safe to ship COD.',
            ];
        }

        if ($ratio >= $this->warningThreshold()) {
            return [
                'level' => 'warning',
                'label' => 'Warning',
                'tone' => 'amber',
                'note' => 'Mixed record — consider confirming by phone before dispatch.',
            ];
        }

        return [
            'level' => 'risky',
            'label' => 'Risky',
            'tone' => 'red',
            'note' => 'Refuses most parcels — consider advance payment before shipping.',
        ];
    }
}
