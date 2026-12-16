<?php

namespace App\Services\Meta;

use App\Models\AdSpendDay;
use App\Modules\Meta\Services\MetaTokenManager;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Pulls each Meta ad's daily spend into ad_spend_days (owner, 2026-12-17),
 * so the dashboard can show what an ad cost against the orders — and the
 * delivered orders — it brought. Read-only on Meta's side: it only ever
 * GETs the ad account's insights with the store's saved token (ads_read).
 *
 * The ad account is, in order: one saved in the Meta settings as
 * `ad_account_id`, the ad account picked during Meta login, the first one
 * that login stored, or the first active one the token can see (then saved,
 * so the lookup happens once).
 */
class MetaAdSpendSync
{
    /** When the table is empty the first run reaches this far back. */
    public const BACKFILL_DAYS = 120;

    /** Sync state, for the dashboard's "synced N minutes ago". */
    public const STATE_KEY = 'meta.ad_spend.state';

    public function __construct(
        protected MetaGraphClient $graph,
        protected MetaSettings $settings,
        protected MetaTokenManager $tokens,
    ) {}

    /** "act_…", or null when there is no token or no ad account to read. */
    public function adAccountId(): ?string
    {
        $saved = trim((string) $this->settings->get('ad_account_id', ''));
        if ($saved !== '') {
            return self::normalise($saved);
        }

        $asset = $this->tokens->selectedAsset('ad_account') ?? ($this->tokens->assets('ad_account')[0] ?? null);
        if ($asset && ! empty($asset['id'])) {
            return self::normalise((string) $asset['id']);
        }

        if (! $this->settings->token()) {
            return null;
        }

        // account_status 1 = active.
        $accounts = $this->graph->request('GET', 'me/adaccounts', ['fields' => 'id,name,account_status', 'limit' => 50])['data'] ?? [];
        $active = collect($accounts)->firstWhere('account_status', 1) ?? ($accounts[0] ?? null);
        if (! $active || empty($active['id'])) {
            return null;
        }

        $id = self::normalise((string) $active['id']);
        $this->settings->update(['ad_account_id' => $id]);

        return $id;
    }

    public static function normalise(string $id): string
    {
        $id = trim($id);

        return str_starts_with($id, 'act_') ? $id : 'act_'.$id;
    }

    /**
     * Sync the last $days days (today included). Returns the rows written.
     *
     * @throws \App\Services\Meta\Exceptions\MetaApiException
     */
    public function sync(?int $days = null): int
    {
        $account = $this->adAccountId();
        if (! $account) {
            $this->state(['ok' => false, 'error' => 'No Meta ad account is connected.']);

            return 0;
        }

        $days ??= AdSpendDay::query()->exists() ? 3 : self::BACKFILL_DAYS;
        $tz = DateRange::timezone();
        $until = Carbon::now($tz)->toDateString();
        $since = Carbon::now($tz)->subDays(max(1, $days) - 1)->toDateString();

        $params = [
            'level' => 'ad',
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $since, 'until' => $until]),
            'fields' => 'ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,spend,impressions,inline_link_clicks,actions,account_currency',
            'action_report_time' => 'conversion',
            'limit' => 500,
        ];

        $written = 0;
        $path = $account.'/insights';
        $after = null;

        // Follow the cursor; 40 pages × 500 rows is far past this shop's size.
        for ($page = 0; $page < 40; $page++) {
            $body = $this->graph->request('GET', $path, $after ? $params + ['after' => $after] : $params);

            foreach ($body['data'] ?? [] as $row) {
                if (empty($row['ad_id']) || empty($row['date_start'])) {
                    continue;
                }
                AdSpendDay::updateOrCreate(
                    ['date' => $row['date_start'], 'ad_id' => (string) $row['ad_id']],
                    [
                        'ad_name' => $row['ad_name'] ?? null,
                        'adset_id' => isset($row['adset_id']) ? (string) $row['adset_id'] : null,
                        'adset_name' => $row['adset_name'] ?? null,
                        'campaign_id' => isset($row['campaign_id']) ? (string) $row['campaign_id'] : null,
                        'campaign_name' => $row['campaign_name'] ?? null,
                        'spend' => (string) round((float) ($row['spend'] ?? 0), 2),
                        'impressions' => (string) (int) ($row['impressions'] ?? 0),
                        'link_clicks' => (int) ($row['inline_link_clicks'] ?? 0),
                        'meta_purchases' => self::purchases($row['actions'] ?? []),
                        'currency' => $row['account_currency'] ?? null,
                    ],
                );
                $written++;
            }

            $after = $body['paging']['cursors']['after'] ?? null;
            if (! $after || empty($body['paging']['next'])) {
                break;
            }
        }

        $this->state(['ok' => true, 'account' => $account, 'rows' => $written, 'since' => $since]);

        return $written;
    }

    /** Purchases Meta credited to the ad (pixel purchase, else the generic one). */
    public static function purchases(array $actions): int
    {
        $byType = collect($actions)->pluck('value', 'action_type');

        foreach (['offsite_conversion.fb_pixel_purchase', 'omni_purchase', 'purchase'] as $type) {
            if (isset($byType[$type])) {
                return (int) round((float) $byType[$type]);
            }
        }

        return 0;
    }

    /** @return array{ok:bool, at:?string, error:?string, account:?string, rows:?int}|null */
    public static function lastState(): ?array
    {
        $state = Cache::get(self::STATE_KEY);

        return is_array($state) ? $state : null;
    }

    public function state(array $state): void
    {
        Cache::forever(self::STATE_KEY, $state + ['at' => now()->toIso8601String(), 'error' => null]);
    }
}
