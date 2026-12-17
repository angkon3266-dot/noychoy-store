<?php

namespace App\Mcp\Tools\Ads;

use App\Mcp\ToolError;
use App\Mcp\Tools\StoreTool;
use App\Services\Ai\AdsAnalyst;
use App\Services\Meta\AdsAdvisor;
use App\Services\Meta\MetaAdsManager;
use App\Support\DateRange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Claude's recommendations onto the Ads page's AI card, in place of the
 * OpenAI read. It changes nothing on Meta: a pause, switch-on or budget move
 * naming something in this account gets a button there, and the owner
 * confirms it on the page.
 */
class PostAdsRecommendations extends StoreTool
{
    protected ?string $section = 'ads';

    protected string $name = 'post_ads_recommendations';

    protected string $description = 'Put your ads recommendations on the store\'s Admin → Ads page (its "AI read" card, marked From Claude), replacing the previous read. '
        .'Call ads_report first and base every number on it. Nothing changes on Meta: pause, resume and budget actions that name a real id from ads_report get a button the owner confirms on the page; other kinds (creative, audience, other) are shown as advice.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum(AdsReport::PERIODS)->description('The ads_report period these recommendations are based on. Default 7d.'),
            'summary' => $schema->string()->required()->description('3–6 plain sentences: how the ads are doing and the single most important thing to do. Quote numbers from ads_report.'),
            'actions' => $schema->array()->required()->description('3–7 moves, most important first.')
                ->items($schema->object([
                    'title' => $schema->string()->required()->description('Short imperative, e.g. "Pause the Pink bridal video".'),
                    'why' => $schema->string()->required()->description('1–2 sentences with the numbers.'),
                    'priority' => $schema->string()->enum(['high', 'medium', 'low']),
                    'kind' => $schema->string()->enum(['pause', 'resume', 'budget', 'creative', 'audience', 'other'])->required(),
                    'target_type' => $schema->string()->enum(['ad', 'adset', 'campaign'])->description('For pause/resume/budget.'),
                    'target_id' => $schema->string()->description('The id from ads_report.'),
                    'daily_budget' => $schema->number()->description('kind=budget only: the new daily budget in taka.'),
                ])),
            'question' => $schema->string()->description('The owner\'s question, if they asked one — shown above the answer.'),
        ];
    }

    protected function run(Request $request): Response
    {
        $summary = trim((string) $this->need($request, 'summary'));
        $actions = $request->get('actions');
        if (! is_array($actions) || $actions === []) {
            throw new ToolError('post_ads_recommendations needs at least one action.');
        }
        $period = (string) ($request->get('period') ?? '7d');
        if (! in_array($period, AdsReport::PERIODS, true)) {
            throw new ToolError('period must be one of '.implode(', ', AdsReport::PERIODS).'.');
        }

        $range = DateRange::preset($period);
        $report = app(AdsAdvisor::class)->report($range);
        $saved = app(AdsAnalyst::class)->save(
            $report, $range->label, $summary, array_values($actions),
            $request->get('question') ? (string) $request->get('question') : null,
            'claude', 'Claude', Auth::user()?->name,
        );

        $withButton = collect($saved['actions'])->filter(fn ($a) => $a['action'] !== null);
        $asked = collect($actions)->filter(fn ($a) => in_array($a['kind'] ?? null, ['pause', 'resume', 'budget'], true))->count();

        return $this->json([
            'saved' => true,
            'ads_page' => route('admin.ads.index', ['period' => $period]).'#ai',
            'actions_shown' => count($saved['actions']),
            'buttons' => $withButton->map(fn ($a) => $a['action']['label'].' — '.$a['action']['name'])->values()->all(),
            'note' => $withButton->count() < $asked
                ? 'Some pause/resume/budget actions got no button: the id was not in ads_report for this period, the target had no daily budget, or the budget was under ৳'.MetaAdsManager::MIN_DAILY.' or over 3× the current one. They are shown as advice.'
                : 'Tell the owner the recommendations are on the Ads page; they confirm each change there.',
        ]);
    }
}
