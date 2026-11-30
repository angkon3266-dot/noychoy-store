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
                    // The line in Bangla, which the page shows first.
                    'label_bn' => config('jewelry_guide_bn.labels')[$spec['label']] ?? $spec['label'],
                    'value_bn' => static::valueInBangla($spec['value']),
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
                ->map(fn ($e, $key) => [
                    'title' => $e['title'],
                    'kicker' => $e['kicker'] ?? null,
                    'summary' => $e['summary'],
                    'points' => array_values($e['points'] ?? []),
                    'care' => $e['care'] ?? null,
                    'hardness' => isset($e['hardness']) ? (float) $e['hardness'] : null,
                    // The same note in Bangla (config/jewelry_guide_bn.php); null shows the English.
                    'bn' => static::noteInBangla((string) $key),
                ])->all(),
            'scale' => collect((array) config('jewelry_guide.hardness_scale', []))
                ->map(fn ($row) => $row + ['label_bn' => config('jewelry_guide_bn.scale')[$row['label']] ?? $row['label']])
                ->values()->all(),
        ];
    }

    private static function noteInBangla(string $key): ?array
    {
        $bn = config('jewelry_guide_bn.entries')[$key] ?? null;
        if (! is_array($bn) || blank($bn['title'] ?? null) || blank($bn['summary'] ?? null)) {
            return null;
        }

        return [
            'title' => $bn['title'],
            'kicker' => $bn['kicker'] ?? null,
            'summary' => $bn['summary'],
            'points' => array_values($bn['points'] ?? []),
            'care' => $bn['care'] ?? null,
        ];
    }

    /**
     * A Details value in Bangla: the phrases the guide knows (longest first,
     * whole words), units, "&", then the digits. Anything it does not know
     * stays as typed, and so do grading marks like VVS1.
     */
    public static function valueInBangla(string $value): string
    {
        $phrases = (array) config('jewelry_guide_bn.phrases', []);
        uksort($phrases, fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($phrases as $en => $bn) {
            $value = preg_replace('/(?<![A-Za-z])'.preg_quote($en, '/').'(?![A-Za-z])/iu', $bn, $value) ?? $value;
        }

        $value = preg_replace(
            ['/(?<=\d)\s*cm\b/iu', '/(?<=\d)\s*mm\b/iu', '/(?<=\d)\s*ct\b/iu', '/(?<=\d)\s*g\b/iu', '/\s*&\s*/u', '/\s*\*\s*/u', '/\s+x\s+/iu'],
            [' সেমি', ' মিমি', ' ক্যারেট', ' গ্রাম', ' ও ', ' × ', ' × '],
            $value,
        ) ?? $value;

        return preg_replace_callback(
            '/(?<![A-Za-z\d])[\d.]*\d(?![A-Za-z])/u',
            fn ($m) => strtr($m[0], ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']),
            $value,
        ) ?? $value;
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
                // English on purpose (owner, 2026-12-01: "keep this part
                // english everywhere") — only the explainers and tiles are Bangla.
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
