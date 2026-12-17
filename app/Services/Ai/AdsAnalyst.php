<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Services\Meta\MetaAdsManager;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "Ask AI" on the Ads page (owner, 2026-12-18). Sends the page's own numbers —
 * ad names and figures, never a customer — to the OpenAI key the shop
 * assistant already uses, and gets back a short read of the account plus a
 * ranked list of moves. A move that names one of this account's ads, ad sets
 * or campaigns comes back with its button, but the owner still confirms it:
 * the model never changes anything by itself.
 */
class AdsAnalyst
{
    public const CACHE_KEY = 'ads.ai.last';

    protected const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /** Tried in turn after the configured one, when OpenAI says a model is gone. */
    public const MODELS = ['gpt-5.4-mini', 'gpt-5.5', 'gpt-4.1-mini'];

    public function enabled(): bool
    {
        return filled(config('services.openai.key'));
    }

    public static function last(): ?array
    {
        // In settings, not the cache: every deploy clears the cache.
        $last = Setting::get(self::CACHE_KEY);

        return is_array($last) ? $last : null;
    }

    /**
     * @param  array  $report  AdsAdvisor::report()
     * @return array{ok: bool, error?: string, summary?: string, actions?: array, at?: string}
     */
    public function analyse(array $report, string $period, ?string $question = null): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'error' => 'No OpenAI key is set (Settings → System config → OpenAI).'];
        }

        $messages = [
            ['role' => 'system', 'content' => $this->system()],
            ['role' => 'user', 'content' => "Period: {$period}\n"
                .($question ? 'The owner asks: '.Str::limit(trim($question), 500)."\n" : "Give the owner your read of the account and what to do next.\n")
                ."Data (JSON):\n".json_encode($this->context($report), JSON_UNESCAPED_UNICODE)],
        ];
        $models = array_values(array_unique(array_filter([(string) config('services.openai.ads_model'), ...self::MODELS])));

        foreach ($models as $model) {
            $body = [
                'model' => $model,
                'messages' => $messages,
                'response_format' => ['type' => 'json_object'],
                // Reasoning tokens come out of this budget: at 4,000 with medium
                // effort the model thought through all of it and sent back an
                // empty answer (2026-12-17, ~4,300-token prompt).
                'max_completion_tokens' => 16000,
            ];
            if (Str::startsWith($model, ['gpt-5', 'o1', 'o3', 'o4'])) {
                $body['reasoning_effort'] = config('services.openai.ads_reasoning_effort', 'low');
            }

            try {
                $res = Http::withToken((string) config('services.openai.key'))
                    ->acceptJson()->timeout(120)
                    // OpenAI answers 503 server_is_overloaded now and then: one more try.
                    ->retry(2, 3000, fn ($e) => $e instanceof RequestException && $e->response->status() >= 500, throw: false)
                    ->post(self::ENDPOINT, $body);
            } catch (\Throwable $e) {
                Log::error('[ads-ai] OpenAI unreachable', ['error' => $e::class]);

                return ['ok' => false, 'error' => 'OpenAI could not be reached. Try again in a minute.'];
            }
            if ($res->status() === 404 && $res->json('error.code') === 'model_not_found') {
                Log::error('[ads-ai] model retired, trying the next', ['model' => $model]);

                continue;
            }
            break;
        }
        if (! $res->successful()) {
            Log::error('[ads-ai] OpenAI error', ['status' => $res->status(), 'code' => $res->json('error.code'), 'model' => $model]);

            return ['ok' => false, 'error' => match ($res->status()) {
                401 => 'OpenAI rejected the API key.',
                429 => 'OpenAI\'s rate limit or quota is reached.',
                404 => 'None of the AI models this page knows is offered on the OpenAI key any more.',
                default => 'OpenAI returned an error ('.$res->status().').',
            }];
        }

        if ($res->json('choices.0.finish_reason') === 'length' && blank($res->json('choices.0.message.content'))) {
            Log::error('[ads-ai] ran out of tokens', ['model' => $model, 'usage' => $res->json('usage')]);

            return ['ok' => false, 'error' => 'The AI ran out of room before answering. Try a shorter period or a narrower question.'];
        }
        $json = json_decode((string) $res->json('choices.0.message.content'), true);
        if (! is_array($json) || ! is_string($json['summary'] ?? null)) {
            return ['ok' => false, 'error' => 'The answer came back in a shape the page can\'t read. Try again.'];
        }

        return $this->save($report, $period, $json['summary'], (array) ($json['actions'] ?? []), $question, 'openai', $model);
    }

    /**
     * Store a read for the Ads page's AI card — OpenAI's, or Claude's sent
     * through the store connector (post_ads_recommendations). Moves are
     * checked against the report: only a pause, resume or budget for
     * something in this account gets a button.
     */
    public function save(array $report, string $period, string $summary, array $actions, ?string $question, string $source, string $model, ?string $by = null): array
    {
        $result = [
            'ok' => true,
            'summary' => Str::limit(trim($summary), 3000),
            'actions' => $this->actions($actions, $report),
            'question' => $question ? Str::limit(trim($question), 500) : null,
            'period' => $period,
            'source' => $source,
            'model' => $model,
            'by' => $by,
            'at' => now()->toIso8601String(),
        ];
        Setting::put(self::CACHE_KEY, $result);

        return $result;
    }

    protected function system(): string
    {
        return <<<'TXT'
You are a senior Meta (Facebook/Instagram) ads strategist advising the owner of NoyChoy, a jewellery shop in Bangladesh that sells cash on delivery. Prices are in taka (৳).

How this business works, which Ads Manager does not show:
- An order is not a sale until the courier delivers it. Some buyers refuse the parcel; refused orders earn nothing and still cost courier fees.
- "orders" are real orders on the website that carried the ad's tag; "delivered" and "refused" are what happened to them; "open" are still on the way.
- "meta_purchases" is Meta's own count, which includes people who only saw an ad. Trust the shop's orders over Meta's count.
- "breakeven_cpo" is the most one order can cost in ads before it loses money (profit of a delivered order × delivery rate). "target_cpo" is a comfortable cost per order.
- "roas" is expected revenue (delivered + open orders likely to be delivered) per taka spent.
- "spend" includes the 15% VAT Meta adds to its bill (Ads Manager shows spend before VAT, as "meta_spend"). Cost per order, roas and profit after ads are all on the VAT-inclusive spend.

Rules:
- Use only the numbers given. Never invent a figure. If the data is too thin to judge (few orders, little spend), say so.
- Be concrete: name the ad, ad set or campaign and quote its numbers.
- Budget advice: change budgets by 20–30% at a time, never more than double.
- Think about creative fatigue (frequency), hooks (CTR), audiences (age/gender, placements), refusals, the hours buyers order, and how spend is split between winners and losers.
- Write plain, short English a busy shop owner can act on. No jargon without a few words explaining it.

Reply with JSON only:
{
  "summary": "3–6 sentences: how the ads are doing and the single most important thing to do",
  "actions": [
    {
      "title": "short imperative, e.g. Pause the Pink bridal video",
      "why": "1–2 sentences with the numbers",
      "priority": "high" | "medium" | "low",
      "kind": "pause" | "resume" | "budget" | "creative" | "audience" | "other",
      "target_type": "ad" | "adset" | "campaign" | null,
      "target_id": "the id from the data, or null",
      "daily_budget": number or null   // only for kind=budget: the new daily budget in taka
    }
  ]
}
Give 3 to 7 actions, most important first.
TXT;
    }

    /** The page's numbers, trimmed to what a strategist needs. */
    public function context(array $r): array
    {
        $num = fn ($a) => collect($a)->only(['spend', 'meta_spend', 'impressions', 'reach', 'frequency', 'ctr', 'cpm', 'add_to_cart', 'checkouts', 'meta_purchases', 'orders', 'delivered', 'refused', 'open', 'refused_pct', 'cost_per_order', 'roas', 'profit_after_ads'])
            ->reject(fn ($v) => $v === null)->all();

        $campaigns = [];
        foreach ($r['campaigns'] as $c) {
            $campaigns[] = ['id' => $c['id'], 'name' => $c['name'], 'status' => $c['effective_status'], 'daily_budget' => $c['daily_budget'] ?? null]
                + $num($c)
                + ['adsets' => collect($c['adsets'])->map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'status' => $s['effective_status'], 'daily_budget' => $s['daily_budget'] ?? null]
                    + $num($s)
                    + ['ads' => collect($s['ads'])->take(12)->map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'status' => $a['effective_status']] + $num($a))->values()->all()])
                    ->values()->all()];
        }

        return [
            'account' => $r['account'] ? collect($r['account'])->only(['name', 'currency', 'status', 'owed', 'spend_cap'])->all() : null,
            'economics' => $r['economics'],
            'totals' => $num($r['totals']),
            'campaigns' => $campaigns,
            'older_ads_still_bringing_orders' => collect($r['older'])->take(8)->map(fn ($a) => ['name' => $a['name']] + $num($a))->values()->all(),
            'daily' => collect($r['trend'])->take(-30)->values()->all(),
            'ad_orders_by_hour_last_30_days' => $r['hours'],
            'audience_age_gender' => collect($r['breakdowns']['audience'] ?? [])->take(14)->values()->all(),
            'placements' => collect($r['breakdowns']['placements'] ?? [])->take(10)->values()->all(),
            'rule_based_suggestions_already_shown' => collect($r['suggestions'])->map(fn ($s) => $s['title'])->values()->all(),
        ];
    }

    /**
     * Keep the model's moves, and give a button only to a pause, resume or
     * budget change that names something actually in this account.
     */
    protected function actions(array $raw, array $report): array
    {
        $known = [];
        foreach ($report['campaigns'] as $c) {
            $known['campaign'][$c['id']] = $c;
            foreach ($c['adsets'] as $s) {
                $known['adset'][$s['id']] = $s;
                foreach ($s['ads'] as $a) {
                    $known['ad'][$a['id']] = $a;
                }
            }
        }
        foreach ($report['quiet'] as $c) {
            $known['campaign'][$c['id']] = $c;
        }

        $out = [];
        foreach (array_slice($raw, 0, 8) as $a) {
            if (! is_array($a) || ! is_string($a['title'] ?? null)) {
                continue;
            }
            $kind = (string) ($a['kind'] ?? 'other');
            $type = (string) ($a['target_type'] ?? '');
            $id = (string) ($a['target_id'] ?? '');
            $target = $known[$type][$id] ?? null;

            $button = null;
            if ($target && in_array($kind, ['pause', 'resume'], true)) {
                $button = ['kind' => 'status', 'type' => $type, 'id' => $id, 'name' => $target['name'],
                    'status' => $kind === 'pause' ? 'PAUSED' : 'ACTIVE', 'label' => $kind === 'pause' ? 'Pause' : 'Switch on'];
            } elseif ($target && $kind === 'budget' && $type !== 'ad' && ($target['daily_budget'] ?? 0) > 0 && is_numeric($a['daily_budget'] ?? null)) {
                $new = (float) round((float) $a['daily_budget']);
                if ($new >= MetaAdsManager::MIN_DAILY && $new <= $target['daily_budget'] * MetaAdsManager::MAX_STEP) {
                    $button = ['kind' => 'budget', 'type' => $type, 'id' => $id, 'name' => $target['name'], 'amount' => $new,
                        'from' => $target['daily_budget'], 'label' => 'Set '.money($new).'/day'];
                }
            }

            $out[] = [
                'title' => Str::limit(trim($a['title']), 140),
                'why' => Str::limit(trim((string) ($a['why'] ?? '')), 600),
                'priority' => in_array($a['priority'] ?? null, ['high', 'medium', 'low'], true) ? $a['priority'] : 'medium',
                'kind' => $kind,
                'action' => $button,
            ];
        }

        return $out;
    }
}
