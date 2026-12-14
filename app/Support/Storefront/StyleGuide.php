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
    /** @return array{heading: string, type: string, tips: array<int, array{key: string, icon: string, title: string, text: string}>}|null */
    public static function for(Product $product): ?array
    {
        $guide = (array) config('style_guide');
        $type = static::type($product, $guide);
        if (! $type) {
            return null;
        }

        $rules = $guide['types'][$type];
        $notes = [
            'wear' => $rules['wear'] ?? null,
            'pair' => $rules['pair'] ?? null,
            'colour' => static::colours($product, $guide),
            'occasion' => $guide['occasions'][static::occasion($product, $type, $guide)] ?? null,
        ];

        $tips = [];
        foreach ($notes as $key => $text) {
            if (filled($text)) {
                $tips[] = ['key' => $key] + $guide['titles'][$key] + ['text' => $text];
            }
        }

        return $tips ? ['heading' => $guide['heading'], 'type' => $type, 'tips' => $tips] : null;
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

    /** The Colours note: the stone's colour (or its family), then the metal tone. */
    private static function colours(Product $product, array $guide): ?string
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

        if ($families->contains('multi') || $families->count() > 1) {
            $stone = $guide['colours']['multi']['text'];
        } elseif ($families->count() === 1) {
            $stone = $guide['colours'][$families[0]]['text'] ?? $guide['colour_default'];
        } else {
            // No colours recorded: the name, then what the Stone line says.
            $key = static::firstKey($guide['colours'], $product->name);
            $family = static::firstKey($guide['families'], $details->get('stone').' '.$product->name);
            $stone = $key ? $guide['colours'][$key]['text'] : ($family ? $guide['families'][$family]['text'] : null);
        }

        // A piece with colours recorded but none of them a stone colour
        // (["White", "Silver"]): pearl, pale or clear, by its Stone line.
        if (! $stone && $colours->isNotEmpty()) {
            $family = static::firstKey($guide['families'], $details->get('stone').' '.$product->name);
            $stone = $family ? $guide['families'][$family]['text'] : null;
        }

        $tone = static::firstKey($guide['tones'], (string) $details->get('finish'))
            ?? static::firstKey($guide['tones'], (string) $details->get('metal'))
            ?? static::firstKey($guide['tones'], $colours->implode(' '));

        return collect([$stone, $tone ? $guide['tones'][$tone]['text'] : null])->filter()->implode(' ') ?: null;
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
