<?php

namespace App\Services\Meta;

use App\Models\AdSpendDay;
use App\Models\Order;
use App\Models\Setting;
use App\Modules\Meta\Services\MetaTokenManager;
use App\Services\Meta\Exceptions\MetaApiException;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    /**
     * Set once the rows synced before `meta_value` existed have been read
     * again (2026-12-22). In settings, so a deploy's cache clear keeps it.
     */
    public const VALUES_KEY = 'meta.ad_spend.values_filled';

    /** Ad accounts once proven to be this store's (see isStoreAccount()). */
    public const OURS_KEY = 'meta.ad_spend.ours';

    /** Whether adAccountIds() came from the owner's own list. */
    protected bool $ownerChose = false;

    public function __construct(
        protected MetaGraphClient $graph,
        protected MetaSettings $settings,
        protected MetaTokenManager $tokens,
    ) {}

    /**
     * Every ad account to read, as "act_…". Accounts saved in the Meta
     * settings as `ad_spend_accounts` (comma-separated) are used alone, as the
     * owner's override; otherwise all
     * the ad accounts Meta login stored plus every one the token can see —
     * the login keeps several and the first is not always the one running
     * the ads (2026-12-17: it was act_2104…, the ads ran on act_2028…).
     *
     * @return list<string>
     */
    public function adAccountIds(): array
    {
        // Not `ad_account_id`: the first version of this sync wrote that key
        // itself with the first account it found (2026-12-17, a personal
        // account with no ads), so it is not the owner's choice and is ignored.
        $saved = array_filter(array_map('trim', explode(',', (string) $this->settings->get('ad_spend_accounts', ''))));
        if ($saved !== []) {
            $this->ownerChose = true;

            return array_values(array_unique(array_map(self::normalise(...), $saved)));
        }
        $this->ownerChose = false;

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
     * @throws MetaApiException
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

        // Once: days synced before the purchases' value was kept are read
        // again, back to the oldest of them, so the dashboard's return has a
        // value for every day it has a spend for.
        $fillValues = ! Setting::get(self::VALUES_KEY);
        if ($fillValues && ($oldest = AdSpendDay::query()->whereNull('meta_value')->min('date'))) {
            $age = (int) ceil(abs(Carbon::parse($oldest, $tz)->startOfDay()->diffInDays(Carbon::now($tz)->startOfDay())));
            $days = max($days, min(400, $age + 1));
        }

        $until = Carbon::now($tz)->toDateString();
        $since = Carbon::now($tz)->subDays(max(1, $days) - 1)->toDateString();

        $written = 0;
        $perAccount = [];
        $skipped = [];
        $errors = [];
        foreach ($accounts as $account) {
            try {
                $n = $this->syncAccount($account, $since, $until);
                if ($n === null) {
                    $skipped[] = $account;

                    continue;
                }
                $perAccount[$account] = $n;
                $written += $n;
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

        // The store's own account answered: the old days now have their value.
        if ($fillValues && $written > 0) {
            Setting::put(self::VALUES_KEY, true);
        }

        $this->state(['ok' => true, 'account' => implode(', ', array_keys(array_filter($perAccount))) ?: $accounts[0],
            'accounts' => $perAccount, 'skipped' => $skipped, 'errors' => $errors, 'rows' => $written, 'since' => $since]);

        return $written;
    }

    /**
     * One ad account's daily rows from $since to $until (Dhaka dates), or
     * null when the account is not this store's (nothing written).
     */
    protected function syncAccount(string $account, string $since, string $until): ?int
    {
        $params = [
            'level' => 'ad',
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $since, 'until' => $until]),
            'fields' => 'ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,spend,impressions,inline_link_clicks,actions,action_values,account_currency',
            'action_report_time' => 'conversion',
            'limit' => 500,
        ];

        $rows = [];
        $after = null;

        // Follow the cursor; 40 pages × 500 rows is far past this shop's size.
        for ($page = 0; $page < 40; $page++) {
            $body = $this->graph->request('GET', $account.'/insights', $after ? $params + ['after' => $after] : $params);

            foreach ($body['data'] ?? [] as $row) {
                if (! empty($row['ad_id']) && ! empty($row['date_start'])) {
                    $rows[] = $row;
                }
            }

            $after = $body['paging']['cursors']['after'] ?? null;
            if (! $after || empty($body['paging']['next'])) {
                break;
            }
        }

        if (! $this->ownerChose && ! $this->isStoreAccount($account, $rows)) {
            return null;
        }

        $written = 0;
        foreach ($rows as $row) {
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
                    // What those purchases were worth, as the pixel reported it.
                    'meta_value' => (string) AdsAnalysis::metrics(['action_values' => $row['action_values'] ?? []])['value'],
                    'currency' => $row['account_currency'] ?? null,
                ],
            );
            $written++;
        }

        return $written;
    }

    /**
     * Whether an ad account is this store's: one of its ads brought an order
     * (orders.source_content is the ad's id, or its name). The token also sees
     * the owner's other businesses' accounts (Meridian Eclat, Navira — another
     * shop, maybe another currency), whose spend must not count here. Once
     * proven, an account is remembered, so a quiet day does not drop it.
     */
    protected function isStoreAccount(string $account, array $rows): bool
    {
        $ours = self::ours();
        if (in_array($account, $ours, true)) {
            return true;
        }

        $ids = collect($rows)->pluck('ad_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
        $names = collect($rows)->pluck('ad_name')->filter()->map(fn ($n) => mb_strtolower(trim((string) $n)))->unique()->values()->all();
        if ($ids === []) {
            return false;
        }

        $hit = Order::withoutGlobalScopes()->whereIn('source_content', $ids)->exists()
            || ($names !== [] && Order::withoutGlobalScopes()->whereIn(DB::raw('LOWER(source_content)'), $names)->exists());

        if ($hit) {
            Setting::put(self::OURS_KEY, array_values(array_unique([...$ours, $account])));
        }

        return $hit;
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
    /**
     * Ad accounts proven to be this store's. Kept in settings, not the cache:
     * every deploy clears the cache (optimize:clear), and on 2026-12-17 that
     * left the Ads page saying "No ad account yet" until the next sync.
     */
    public static function ours(): array
    {
        return array_values((array) Setting::get(self::OURS_KEY, []));
    }

    public static function lastState(): ?array
    {
        $state = Setting::get(self::STATE_KEY);

        return is_array($state) ? $state : null;
    }

    public function state(array $state): void
    {
        Setting::put(self::STATE_KEY, $state + ['at' => now()->toIso8601String(), 'error' => null]);
    }
}
