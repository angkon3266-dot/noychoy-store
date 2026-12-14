<?php

namespace App\Support\Storefront;

use App\Models\Product;

/**
 * The spec card a moissanite piece shows beside its buy button instead of the
 * "why buy from us" list (owner, 2026-12-14: "ekhane moissanite er details add
 * kor like koto ct, metal, weight … applicable for all moissanites").
 *
 * Nothing is typed twice: every row is read from the piece's Details (the
 * product form's custom fields), which the moissanite pieces already carry —
 *
 *   Stone        "Moissanite (D colour, VVS1)"   → Colour & clarity "D · VVS1"
 *   Stone Size   "4mm (0.4ct) each earring"      → Carat "0.4 ct each", Stone size "4 mm"
 *   Metal        "925 Sterling Silver"
 *   Silver Weight "1.25 G"                       → Weight "1.25 g"
 *   Finish, Ring Size / Chain Length…
 *
 * A Details line called "Carat", "Colour" or "Clarity" wins over the parsed
 * value. A row with nothing behind it is left out — a piece without a carat
 * figure shows no carat rather than a guess. A piece is moissanite when it
 * sits in the Moissanites category (or one of its sub-categories) or its
 * Stone line says so.
 */
class MoissaniteSpecs
{
    public const CATEGORY = 'moissanites';

    /** @return array{heading: string, items: array<int, array{key: string, label: string, value: string}>}|null */
    public static function for(Product $product): ?array
    {
        $details = collect($product->customFieldList())
            ->mapWithKeys(fn ($f) => [mb_strtolower($f['label']) => $f['value']]);
        $get = fn (string ...$labels) => collect($labels)
            ->map(fn ($l) => $details->get(mb_strtolower($l)))->first(fn ($v) => filled($v));

        $stone = (string) $get('Stone');
        if (! static::isMoissanite($product, $stone)) {
            return null;
        }

        $size = (string) $get('Stone Size', 'Stone size');
        $rows = [
            ['carat', 'Carat', $get('Carat', 'Carat Weight', 'Total Carat') ?: static::carat($size)],
            ['size', 'Stone size', static::millimetres($size)],
            ['grade', 'Colour & clarity', static::grade($stone, $get('Colour', 'Color'), $get('Clarity'))],
            ['metal', 'Metal', $get('Metal')],
            ['weight', 'Weight', static::weight($get('Silver Weight', 'Weight', 'Metal Weight'))],
            ['finish', 'Finish', $get('Finish')],
            ['fit', ...static::fit($get)],
            ['certificate', 'Certificate', static::certificate($product, $get('Certificate'))],
        ];

        $items = collect($rows)
            ->filter(fn ($r) => filled($r[1] ?? null) && filled($r[2] ?? null))
            ->map(fn ($r) => ['key' => $r[0], 'label' => $r[1], 'value' => trim((string) $r[2])])
            ->values()->all();

        return $items ? ['heading' => 'Moissanite details', 'items' => $items] : null;
    }

    public static function isMoissanite(Product $product, string $stone = ''): bool
    {
        if (stripos($stone, 'moissanite') !== false) {
            return true;
        }

        $categories = $product->relationLoaded('categories') ? $product->categories : $product->categories()->get();
        $categories = $categories->push($product->category)->filter();

        foreach ($categories as $category) {
            for ($c = $category, $depth = 0; $c && $depth < 5; $c = $c->parent, $depth++) {
                if ($c->slug === self::CATEGORY) {
                    return true;
                }
            }
        }

        return false;
    }

    /** "4mm (0.4ct) each earring" → "0.4 ct each"; "3mm (.1ct) * 4 each earring" → "0.1 ct × 4 each"; "1ct" → "1 ct". */
    public static function carat(string $size): ?string
    {
        if (! preg_match('/(\d*\.\d+|\d+)\s*ct\b\)?\s*(?:[*×x]\s*(\d+))?/iu', $size, $m)) {
            return null;
        }

        $ct = $m[1][0] === '.' ? '0'.$m[1] : $m[1];
        $value = $ct.' ct'.(! empty($m[2]) ? ' × '.$m[2] : '');

        return preg_match('/\beach\b/i', $size) ? $value.' each' : $value;
    }

    /** "4mm (0.4ct)" → "4 mm"; "5 x 7mm each (2 pear stones)" → "5 × 7 mm". */
    public static function millimetres(string $size): ?string
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*[x×]\s*(\d+(?:\.\d+)?)\s*mm/iu', $size, $m)) {
            return $m[1].' × '.$m[2].' mm';
        }

        return preg_match('/(\d+(?:\.\d+)?)\s*mm/i', $size, $m) ? $m[1].' mm' : null;
    }

    /** "Moissanite (D colour, VVS1)" → "D · VVS1". */
    public static function grade(string $stone, ?string $colour, ?string $clarity): ?string
    {
        if (! $colour && preg_match('/\b([D-K])\s*colou?r\b/i', $stone, $m)) {
            $colour = strtoupper($m[1]);
        }
        if (! $clarity && preg_match('/\b(FL|IF|VVS1|VVS2|VS1|VS2|SI1|SI2)\b/i', $stone, $m)) {
            $clarity = strtoupper($m[1]);
        }

        return collect([$colour, $clarity])->filter()->join(' · ') ?: null;
    }

    /** "1.25 G" → "1.25 g". */
    public static function weight(?string $weight): ?string
    {
        if (blank($weight)) {
            return null;
        }

        return preg_replace('/(\d)\s*(g|gm|gms|gram|grams)\b\.?/i', '$1 g', trim($weight));
    }

    /** The size line that matters for this kind of piece. @return array{0: ?string, 1: ?string} */
    private static function fit(callable $get): array
    {
        foreach (['Ring Size', 'Chain Length', 'Earring Size', 'Pendant Size', 'Bracelet Size'] as $label) {
            if ($value = $get($label)) {
                return [$label, $value];
            }
        }

        return [null, null];
    }

    /**
     * GRA is only claimed where the store already claims it: a Certificate
     * line in Details, or the piece's own "why buy" list.
     */
    private static function certificate(Product $product, ?string $certificate): ?string
    {
        if ($certificate) {
            return $certificate;
        }

        $mentionsGra = collect(PdpPoints::clean($product->pdp_points))
            ->contains(fn ($p) => stripos($p['title'].' '.$p['text'], 'GRA') !== false);

        return $mentionsGra ? 'GRA certificate included' : null;
    }
}
