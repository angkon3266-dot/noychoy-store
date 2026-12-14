<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;
use App\Services\BdCourierService;

/**
 * Which new orders are recorded at once, and which wait for the owner.
 *
 * Owner, 2026-12-14: "there are many spam, fake orders coming recently … When
 * someone orders you check it with BD Courier instantly. If parcel qty is more
 * than 70 and success rate 80+ then record the order instantly and Meta will
 * count it. If it is less than that — don't record the order but send them
 * for my approval and only I can convert them to order."
 *
 * So a checkout asks BDCourier about the phone number before the order is
 * written, and the answer decides:
 *
 *  - more than `min_parcels` parcels AND `min_success`% or better → a normal
 *    order: in the orders list, staff alerted, customer texted, Meta told;
 *  - anything else → the order is HELD (Order::HELD): the customer sees the
 *    same thank-you page and can track it, but it is in no order list, no
 *    report and no count, sends no message and no Meta Purchase, until an
 *    administrator approves it on Orders → Waiting for approval.
 *
 * A number looked up in the last BdCourierService::FRESH_HOURS is not paid for
 * twice. A lookup that fails (BDCourier slow, down, or out of credit) holds
 * the order too, unless `on_error` is "pass", and App\Jobs\RecheckHeldOrder
 * asks again in the background and records the order itself if it passes.
 *
 * Orders typed into the admin (CreateManualOrder) are never screened: a person
 * took them.
 */
class OrderScreening
{
    public const SETTING = 'order_screening';

    /** Why an order was held. The approval screen words each one. */
    public const NO_HISTORY = 'no-history';

    public const FEW_PARCELS = 'few-parcels';

    public const LOW_SUCCESS = 'low-success';

    public const UNCHECKED = 'unchecked';

    /**
     * How long checkout waits on BDCourier. The service's own limit is a
     * minute, which suits a button in the admin; a buyer is watching this one.
     */
    public const CHECKOUT_TIMEOUT_SECONDS = 12;

    public const DEFAULTS = [
        'enabled' => false,
        'min_parcels' => 70,
        'min_success' => 80,
        // hold | pass — what to do when BDCourier cannot be asked.
        'on_error' => 'hold',
        // A number with an order this shop already delivered skips the check.
        'trust_delivered' => false,
    ];

    public function __construct(protected BdCourierService $bdCourier) {}

    /** @return array{enabled: bool, min_parcels: int, min_success: float, on_error: string, trust_delivered: bool} */
    public function settings(): array
    {
        $stored = Setting::get(self::SETTING);
        $s = array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);

        return [
            'enabled' => (bool) $s['enabled'],
            'min_parcels' => max(0, (int) $s['min_parcels']),
            'min_success' => max(0.0, min(100.0, (float) $s['min_success'])),
            'on_error' => $s['on_error'] === 'pass' ? 'pass' : 'hold',
            'trust_delivered' => (bool) $s['trust_delivered'],
        ];
    }

    /** On, and BDCourier is there to ask. Without a key nothing is ever held. */
    public function enabled(): bool
    {
        return $this->settings()['enabled'] && $this->bdCourier->isConfigured();
    }

    /**
     * Ask about a number at checkout.
     *
     * @return array{hold: bool, reason: ?string, summary: ?array{total_parcel:int, success_parcel:int, cancelled_parcel:int, success_ratio:float}, error: ?string}
     */
    public function screen(string $phone): array
    {
        $pass = ['hold' => false, 'reason' => null, 'summary' => null, 'error' => null];

        if (! $this->enabled()) {
            return $pass;
        }

        $phone = bd_phone($phone);
        $settings = $this->settings();

        if ($settings['trust_delivered'] && Order::where('customer_phone', $phone)->where('status', 'delivered')->exists()) {
            return $pass;
        }

        $result = $this->bdCourier->cached($phone)
            ?? $this->bdCourier->check($phone, self::CHECKOUT_TIMEOUT_SECONDS);

        if (! ($result['ok'] ?? false)) {
            return $settings['on_error'] === 'pass' ? $pass : [
                'hold' => true,
                'reason' => self::UNCHECKED,
                'summary' => null,
                'error' => (string) ($result['error'] ?? 'BDCourier did not answer.'),
                'rule' => $this->rule(),
            ];
        }

        return $this->judge((array) ($result['summary'] ?? []));
    }

    /**
     * The rule itself, on a BDCourier summary.
     *
     * @return array{hold: bool, reason: ?string, summary: array, error: null}
     */
    public function judge(array $summary): array
    {
        $settings = $this->settings();
        $parcels = (int) ($summary['total_parcel'] ?? 0);
        $ratio = (float) ($summary['success_ratio'] ?? 0);

        $reason = match (true) {
            $parcels <= 0 => self::NO_HISTORY,
            // "More than 70": seventy itself still waits.
            $parcels <= $settings['min_parcels'] => self::FEW_PARCELS,
            $ratio < $settings['min_success'] => self::LOW_SUCCESS,
            default => null,
        };

        return ['hold' => $reason !== null, 'reason' => $reason, 'summary' => $summary, 'error' => null, 'rule' => $this->rule()];
    }

    /**
     * The numbers an order was judged by, kept on the order (hold_meta.rule):
     * the approval screen must go on saying "needs more than 70" for an order
     * held at 70 after the owner has moved the number to 50.
     *
     * @return array{min_parcels: int, min_success: float}
     */
    public function rule(): array
    {
        $settings = $this->settings();

        return ['min_parcels' => $settings['min_parcels'], 'min_success' => $settings['min_success']];
    }

    /** The reason, as the approval screen says it. */
    public function describe(?string $reason, array $meta = []): string
    {
        // The rule the order was held under, when it was kept; today's otherwise.
        $settings = array_merge($this->rule(), array_filter((array) ($meta['rule'] ?? []), 'is_numeric'));
        $summary = (array) ($meta['summary'] ?? []);
        $parcels = (int) ($summary['total_parcel'] ?? 0);
        $ratio = rtrim(rtrim(number_format((float) ($summary['success_ratio'] ?? 0), 1), '0'), '.');

        return match ($reason) {
            self::NO_HISTORY => 'No courier history on this number',
            self::FEW_PARCELS => $parcels.' parcel'.($parcels === 1 ? '' : 's').' on record (needs more than '.$settings['min_parcels'].')',
            self::LOW_SUCCESS => $ratio.'% of '.$parcels.' parcels accepted (needs '.rtrim(rtrim(number_format((float) $settings['min_success'], 1), '0'), '.').'%)',
            self::UNCHECKED => 'BDCourier could not be asked'.(filled($meta['error'] ?? null) ? ': '.$meta['error'] : ''),
            default => 'Held for review',
        };
    }
}
