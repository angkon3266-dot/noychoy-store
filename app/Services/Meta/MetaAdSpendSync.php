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

    /**
     * Every ad account to read, as "act_…". One saved in the Meta settings
     * as `ad_account_id` is used alone (the owner's override); otherwise all
     * the ad accounts Meta login stored plus every one the token can see —
     * the login keeps several and the first is not always the one running
     * the ads (2026-12-17: it was act_2104…, the ads ran on act_2028…).
     *
     * @return list<string>
     */
    public function adAccountIds(): array
    {
        $saved = trim((string) $this->settings->get('ad_account_id', ''));
        if ($saved !== '') {
            return [self::normalise($saved)];
        }

        $ids = [];
        foreach ($this->tokens->assets('ad_account') as $asset) {
            if (! empty($asset['id'])) {
                $ids[] = self::normalise((string) $asset['id']);
            }
        }

        if ($this->settings->token()) {
            try {
                $accounts = $this->graph->request('GET', 'me/adaccounts', ['fields' => 'id,account_status', 'limit' => 50])['data'] ?? [];
                foreach ($accounts as $a) {
                    if (! empty($a['id'])) {
                        $ids[] = self::normalise((string) $a['id']);
                    }
                }
            } catch (\Throwable $e) {
                // The stored assets are enough to go on.
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, 10);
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
        $accounts = $this->adAccountIds();
        if ($accounts === []) {
            $this->state(['ok' => false, 'error' => 'No Meta ad account is connected.']);

            return 0;
        }

        // An empty table always backfills, whatever was asked: the quarter-
        // hourly today-only run must not be the one that fills it first.
        $days = AdSpendDay::query()->exists() ? ($days ?? 3) : self::BACKFILL_DAYS;
        $tz = DateRange::timezone();
        $until = Carbon::now($tz)->toDateString();
        $since = Carbon::now($tz)->subDays(max(1, $days) - 1)->toDateString();

        $written = 0;
        $perAccount = [];
        $errors = [];
        foreach ($accounts as $account) {
            try {
                $perAccount[$account] = $this->syncAccount($account, $since, $until);
                $written += $perAccount[$account];
            } catch (\Throwable $e) {
                $errors[$account] = mb_substr($e->getMessage(), 0, 200);
            }
        }

        // Every account failing is a failure; one account the token may not
        // read (a client's, a closed one) is not.
        if ($errors !== [] && count($errors) === count($accounts)) {
            $this->state(['ok' => false, 'accounts' => $accounts, 'error' => reset($errors), 'errors' => $errors, 'since' => $since]);

            throw new \RuntimeException('Meta ad spend: '.reset($errors));
        }

        $this->state(['ok' => true, 'account' => implode(', ', array_keys(array_filter($perAccount))) ?: $accounts[0],
            'accounts' => $perAccount, 'errors' => $errors, 'rows' => $written, 'since' => $since]);

        return $written;
    }

    /** One ad account's daily rows from $since to $until (Dhaka dates). */
    protected function syncAccount(string $account, string $since, string $until): int
    {
        $params = [
            'level' => 'ad',
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $since, 'until' => $until]),
            'fields' => 'ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,spend,impressions,inline_link_clicks,actions,account_currency',
            'action_report_time' => 'conversion',
            'limit' => 500,
        ];

        $written = 0;
        $after = null;

        // Follow the cursor; 40 pages × 500 rows is far past this shop's size.
        for ($page = 0; $page < 40; $page++) {
            $body = $this->graph->request('GET', $account.'/insights', $after ? $params + ['after' => $after] : $params);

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
