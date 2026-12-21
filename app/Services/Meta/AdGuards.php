<?php

namespace App\Services\Meta;

use App\Models\AdAction;
use App\Models\Setting;
use App\Services\GrowthInsights;
use App\Support\AdVat;
use App\Support\DateRange;

/**
 * Guards (owner, 2026-12-22: "control everything from here and more … find
 * creative ways to make things better and efficient"): the two rules ad
 * buyers lean on most, run every hour, so money stops leaking while nobody is
 * looking.
 *
 *   Stop-loss   an ad has spent its limit over the last few days and Meta
 *               counts no purchase from it → paused.
 *   Too dear    an ad has enough purchases to judge, and each costs more than
 *               the limit → paused.
 *
 * Both only ever PAUSE an ad — nothing here raises a budget or switches
 * anything on, so the worst a guard can do is stop an ad that the owner then
 * switches back on. Both ship switched off. An ad the owner switched back on
 * is left alone for HANDS_OFF_DAYS, so a guard never fights a decision. Each
 * pause is written to ad_actions with the reason, and rings the bell.
 *
 * Limits left blank follow the shop's break-even cost per purchase, so they
 * move with the margins instead of going stale.
 */
class AdGuards
{
    public const KEY = 'ads.guards';

    public const HANDS_OFF_DAYS = 3;

    public const DEFAULTS = [
        'stop_loss' => ['on' => false, 'spend' => null, 'days' => 3],
        'too_dear' => ['on' => false, 'cost' => null, 'purchases' => 3, 'days' => 7],
    ];

    public function __construct(
        protected MetaAdsManager $ads,
        protected GrowthInsights $growth,
    ) {}

    /** The saved guards over the defaults. */
    public function settings(): array
    {
        $saved = (array) (Setting::get(self::KEY) ?: []);
        $out = self::DEFAULTS;
        foreach ($out as $name => $defaults) {
            foreach ($defaults as $k => $v) {
                if (array_key_exists($k, (array) ($saved[$name] ?? []))) {
                    $out[$name][$k] = $saved[$name][$k];
                }
            }
        }

        return $out;
    }

    public function save(array $input): array
    {
        $int = fn ($v, int $min, int $max, int $default) => $v === null || $v === '' ? $default : max($min, min($max, (int) $v));
        $money = fn ($v) => $v === null || $v === '' ? null : max(100, min(1000000, (int) round((float) $v)));
        $clean = [
            'stop_loss' => [
                'on' => ! empty($input['stop_loss']['on']),
                'spend' => $money($input['stop_loss']['spend'] ?? null),
                'days' => $int($input['stop_loss']['days'] ?? null, 1, 14, 3),
            ],
            'too_dear' => [
                'on' => ! empty($input['too_dear']['on']),
                'cost' => $money($input['too_dear']['cost'] ?? null),
                'purchases' => $int($input['too_dear']['purchases'] ?? null, 1, 50, 3),
                'days' => $int($input['too_dear']['days'] ?? null, 1, 14, 7),
            ],
        ];
        Setting::put(self::KEY, $clean);

        return $clean;
    }

    /**
     * The limits in force: the owner's own figure, else one worked out from
     * the break-even. Null when neither exists — that guard then stays idle.
     *
     * @return array{stop_loss: ?float, too_dear: ?float, breakeven: ?float}
     */
    public function limits(?array $settings = null): array
    {
        $settings ??= $this->settings();
        $breakeven = $this->growth->adReport(DateRange::preset('30d'))['economics']['breakeven_cpo'] ?? null;

        return [
            'stop_loss' => $settings['stop_loss']['spend'] ?? ($breakeven ? (float) max(round($breakeven * 1.5), 800) : null),
            'too_dear' => $settings['too_dear']['cost'] ?? ($breakeven ? (float) round($breakeven * 1.25) : null),
            'breakeven' => $breakeven === null ? null : (float) $breakeven,
        ];
    }

    /**
     * The running ads each guard would pause right now, whether or not the
     * guard is switched on — the page shows this before the owner turns one on.
     *
     * @return array<string, list<array{id: string, name: string, note: string}>>
     */
    public function due(?array $settings = null): array
    {
        $settings ??= $this->settings();
        $limits = $this->limits($settings);
        $running = array_filter($this->ads->structure()['ads'], fn ($a) => ($a['effective_status'] ?? null) === 'ACTIVE');
        $out = ['stop_loss' => [], 'too_dear' => []];
        if ($running === []) {
            return $out;
        }

        // The owner switched it back on: leave it be for a few days.
        $handsOff = AdAction::query()->where('object_type', 'ad')->where('action', 'resume')->where('ok', true)
            ->where('source', '!=', 'guard')->where('created_at', '>=', now()->subDays(self::HANDS_OFF_DAYS))
            ->pluck('object_id')->flip();

        foreach (['stop_loss', 'too_dear'] as $guard) {
            $limit = $limits[$guard];
            if ($limit === null) {
                continue;
            }
            $days = (int) $settings[$guard]['days'];
            $today = now(DateRange::timezone());
            $numbers = $this->ads->insights(DateRange::custom($today->copy()->subDays($days - 1)->toDateString(), $today->toDateString()));
            $span = $days === 1 ? 'today' : 'in '.$days.' days';

            foreach ($running as $id => $ad) {
                $id = (string) $id;
                $n = $numbers[$id] ?? null;
                if ($n === null || isset($handsOff[$id])) {
                    continue;
                }
                $spend = AdVat::gross((float) $n['spend']);
                $bought = (int) $n['meta_purchases'];
                if ($guard === 'stop_loss' && $bought === 0 && $spend >= $limit) {
                    $out[$guard][] = ['id' => $id, 'name' => (string) $ad['name'], 'note' => 'Stop-loss: '.money($spend).' spent '.$span.', no purchase (limit '.money($limit).')'];
                } elseif ($guard === 'too_dear' && $bought >= (int) $settings[$guard]['purchases'] && $spend / $bought > $limit) {
                    $out[$guard][] = ['id' => $id, 'name' => (string) $ad['name'], 'note' => 'Too dear: '.money($spend / $bought).' a purchase over '.$bought.' purchases '.$span.' (limit '.money($limit).')'];
                }
            }
        }

        return $out;
    }

    /**
     * Pause what the switched-on guards say is due.
     *
     * @return list<AdAction>
     */
    public function run(): array
    {
        $settings = $this->settings();
        if (! $settings['stop_loss']['on'] && ! $settings['too_dear']['on']) {
            return [];
        }
        if ($this->ads->accountId() === null) {
            return [];
        }

        $done = [];
        $seen = [];
        foreach ($this->due($settings) as $guard => $ads) {
            if (! $settings[$guard]['on']) {
                continue;
            }
            foreach ($ads as $ad) {
                if (isset($seen[$ad['id']])) {
                    continue;
                }
                $seen[$ad['id']] = true;
                try {
                    $action = $this->ads->setStatus('ad', $ad['id'], 'PAUSED', null, 'guard');
                } catch (\Throwable $e) {
                    report($e);

                    continue;
                }
                $action->forceFill(['note' => mb_substr($ad['note'], 0, 255)])->save();
                $done[] = $action;
            }
        }

        return $done;
    }
}
