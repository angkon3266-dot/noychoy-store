<?php

namespace App\Support\Storefront;

use App\Models\Product;

/**
 * "How to style it" on the product page (owner, 2026-12-14: "Replace 'What it
 * is made of' with how you can style with it … which will show how it can be
 * styled").
 *
 * Four short notes — Wear it with, Pair it with, Colours, Where to wear it —
 * worked out from what the product already records: its name, categories,
 * colours and Details. The wording and the rules live in
 * config/style_guide.php; nothing is written per product, so a new piece has
 * its notes as soon as it is named and filed.
 *
 * A piece whose kind cannot be told (no type word in the name, no category
 * the guide knows) gets no section rather than generic advice.
 */
class StyleGuide
{
    /**
     * `art` on each tip names its drawing (resources/js/Shared/StyleArt.jsx):
     * the piece's kind for Wear and Pair, the occasion for Where to wear it.
     * `stones` and `metal` colour those drawings like the piece itself, and
     * the Colours tip carries the outfit colours its text names as swatches
     * (owner, 2026-12-14: "can add some visuals?").
     *
     * @return array{heading: string, type: string, metal: string, stones: array<int, string>, tips: array<int, array<string, mixed>>}|null
     */
    public static function for(Product $product): ?array
    {
        $guide = (array) config('style_guide');
        $type = static::type($product, $guide);
        if (! $type) {
            return null;
        }

        $rules = $guide['types'][$type];
        $colour = static::colours($product, $guide);
        $occasion = static::occasion($product, $type, $guide);
        $palette = $guide['palettes'][$colour['palette'] ?? 'default'] ?? $guide['palettes']['default'];

        $notes = [
            'wear' => ['text' => $rules['wear'] ?? null, 'art' => $type],
            'pair' => ['text' => $rules['pair'] ?? null, 'art' => $type],
            'colour' => ['text' => $colour['text'], 'swatches' => collect($palette['swatches'])
                ->map(fn ($hex, $name) => ['name' => $name, 'hex' => $hex])->values()->all()],
            'occasion' => ['text' => $guide['occasions'][$occasion] ?? null, 'art' => $occasion],
        ];

        $tips = [];
        foreach ($notes as $key => $note) {
            if (filled($note['text'])) {
                $tips[] = ['key' => $key] + $guide['titles'][$key] + $note;
            }
        }

        return $tips ? [
            'heading' => $guide['heading'],
            'type' => $type,
            'metal' => $guide['tone_hex'][$colour['tone'] ?? ''] ?? $guide['tone_hex']['silver'],
            'stones' => $colour['stones'] ?: [$palette['stone']],
            'tips' => $tips,
        ] : null;
    }

    /** The kind of piece: by its name first, then by the categories it is filed under. */
    public static function type(Product $product, ?array $guide = null): ?string
    {
        $guide ??= (array) config('style_guide');

        foreach ($guide['types'] as $key => $rules) {
            if (static::matches($rules['match'], $product->name)) {
                return $key;
            }
        }

        $slugs = static::categories($product)->pluck('slug')->filter()->implode(' ');
        // "Mens Bracelets" files a bracelet whose name does not say who it is for.
        if (preg_match('/\bmens?\b/i', str_replace('-', ' ', $slugs)) && str_contains($slugs, 'bracelet')) {
            return 'mens_bracelet';
        }
        foreach ($guide['categories'] as $needle => $key) {
            // "earring" before "ring": every earring slug also contains "ring".
            if (str_contains($slugs, $needle)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The Colours note: the stone's colour (or its family), then the metal tone.
     *
     * @return array{text: ?string, palette: ?string, tone: ?string, stones: array<int, string>}
     *   `palette` is the config('style_guide.palettes') key the text came
     *   from, `tone` the metal, `stones` the colour of each stone family the
     *   product's own Colours name (empty when it names none).
     */
    private static function colours(Product $product, array $guide): array
    {
        $details = collect($product->customFieldList())
            ->mapWithKeys(fn ($f) => [mb_strtolower($f['label']) => $f['value']]);
        $colours = collect($product->color_list);

        // The product's own colours say it best: its stone colours beside its
        // metal tone ("Pink", "Blue", "Silver"). Metal and neutral words are
        // not stone colours; two colour families, or "Multi", is multicolour.
        $families = $colours
            ->reject(fn ($c) => static::matches($guide['colour_ignore'], $c))
            ->map(fn ($c) => static::firstKey($guide['colours'], $c) ?? 'other')
            ->unique()->values();

        $palette = null;
        if ($families->contains('multi') || $families->count() > 1) {
            $palette = 'multi';
            $stone = $guide['colours']['multi']['text'];
        } elseif ($families->count() === 1) {
            $palette = isset($guide['colours'][$families[0]]) ? $families[0] : 'default';
            $stone = $guide['colours'][$families[0]]['text'] ?? $guide['colour_default'];
        } else {
            // No colours recorded: the name, then what the Stone line says.
            $key = static::firstKey($guide['colours'], $product->name);
            $family = static::firstKey($guide['families'], $details->get('stone').' '.$product->name);
            $palette = $key ?? $family;
            $stone = $key ? $guide['colours'][$key]['text'] : ($family ? $guide['families'][$family]['text'] : null);
        }

        // A piece with colours recorded but none of them a stone colour
        // (["White", "Silver"]): pearl, pale or clear, by its Stone line.
        if (! $stone && $colours->isNotEmpty()) {
            $family = static::firstKey($guide['families'], $details->get('stone').' '.$product->name);
            $palette = $family;
            $stone = $family ? $guide['families'][$family]['text'] : null;
        }

        $tone = static::firstKey($guide['tones'], (string) $details->get('finish'))
            ?? static::firstKey($guide['tones'], (string) $details->get('metal'))
            ?? static::firstKey($guide['tones'], $colours->implode(' '));

        return [
            'text' => collect([$stone, $tone ? $guide['tones'][$tone]['text'] : null])->filter()->implode(' ') ?: null,
            'palette' => $palette,
            'tone' => $tone,
            // One colour per stone family the product names: a pink-and-blue
            // piece is drawn with pink and blue stones.
            'stones' => $families->reject(fn ($f) => in_array($f, ['multi', 'other'], true))
                ->map(fn ($f) => $guide['palettes'][$f]['stone'] ?? null)->filter()->values()->all(),
        ];
    }

    private static function occasion(Product $product, string $type, array $guide): string
    {
        if (in_array($type, $guide['bridal_types'], true) && static::matches($guide['bridal_match'], $product->name)) {
            return 'bridal';
        }

        return $guide['types'][$type]['occasion'] ?? 'party';
    }

    /** The key of the first rule whose pattern fits. */
    private static function firstKey(array $rules, string $subject): ?string
    {
        if (trim($subject) === '') {
            return null;
        }
        foreach ($rules as $key => $rule) {
            if (static::matches($rule['match'], $subject)) {
                return (string) $key;
            }
        }

        return null;
    }

    private static function matches(string $pattern, string $subject): bool
    {
        return @preg_match('~'.$pattern.'~iu', $subject) === 1;
    }

    private static function categories(Product $product): \Illuminate\Support\Collection
    {
        $categories = $product->relationLoaded('categories') ? $product->categories : $product->categories()->get();

        return collect($categories)->push($product->category)->filter();
    }
}
