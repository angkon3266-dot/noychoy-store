<?php

namespace App\Support\Storefront;

use App\Models\ContentTemplate;
use App\Models\Product;

/**
 * "Know your piece" on the product page (owner, 2026-12-01: "an option to see
 * more which will show what is Rhodium finish, CZ stones … what makes this
 * piece unique"; "the long, big dull descriptions nobody sees").
 *
 * Three things, all from what the product already records:
 *
 *  - `story`   the short line about this piece's own design — the copy that
 *              used to sit beside the video in the story row, which moved to
 *              the gallery the same day;
 *  - `specs`   every shown line of the Details (Stone, Finish, Metal…), each
 *              tagged with the explainers its value matches;
 *  - `notes`   those explainers (config/jewelry_guide.php), only the ones
 *              this product uses.
 *
 * Nothing here is written per product, so a new product gets its tiles and
 * explainers the moment its Details are filled in.
 */
class PieceGuide
{
    /** The tile's picture, by what the line is about. */
    private const KINDS = [
        'size' => '/size|length|width|weight|diameter/i',
        'stone' => '/stone|gem|pearl|diamond|moissanite/i',
        'finish' => '/finish|plating|plated|colou?r|tone/i',
        'metal' => '/metal|material|silver|base/i',
        'cut' => '/cut|shape|style|chain|back/i',
    ];

    public static function for(Product $product): ?array
    {
        $entries = (array) config('jewelry_guide.entries', []);
        $used = [];

        $specs = collect($product->customFieldList())->where('show', true)->values()
            ->map(function ($spec) use ($entries, &$used) {
                $notes = [];
                foreach ($entries as $key => $entry) {
                    if (@preg_match('/'.$entry['match'].'/i', $spec['value']) === 1) {
                        $notes[] = $key;
                        $used[$key] = true;
                    }
                }

                return [
                    'label' => $spec['label'],
                    'value' => $spec['value'],
                    'kind' => static::kind($spec['label']),
                    'notes' => $notes,
                ];
            })->all();

        $story = static::story($product);

        if (! $specs && ! $story) {
            return null;
        }

        return [
            'story' => $story,
            'specs' => $specs,
            'notes' => collect($entries)->only(array_keys($used))
                ->map(fn ($e) => [
                    'title' => $e['title'],
                    'kicker' => $e['kicker'] ?? null,
                    'summary' => $e['summary'],
                    'points' => array_values($e['points'] ?? []),
                    'care' => $e['care'] ?? null,
                    'hardness' => isset($e['hardness']) ? (float) $e['hardness'] : null,
                ])->all(),
            'scale' => array_values((array) config('jewelry_guide.hardness_scale', [])),
        ];
    }

    /**
     * The piece's own design line: the first story row left to "auto" — the
     * one written to sit beside the product's video. Rows the owner gave their
     * own picture are still shown as rows (StorySections).
     */
    private static function story(Product $product): ?array
    {
        foreach (ContentTemplate::cleanSections($product->content_sections ?? []) as $row) {
            if (($row['media'] ?? 'auto') === 'auto' && (filled($row['heading']) || filled($row['body']))) {
                return ['heading' => (string) $row['heading'], 'body' => (string) $row['body']];
            }
        }

        return null;
    }

    private static function kind(string $label): string
    {
        foreach (self::KINDS as $kind => $pattern) {
            if (preg_match($pattern, $label)) {
                return $kind;
            }
        }

        return 'other';
    }
}
