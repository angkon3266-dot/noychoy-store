<?php

namespace App\Support\Storefront;

use App\Models\Product;

/**
 * The details card beside the buy button, on every product (owner,
 * 2026-12-14, after seeing it on the moissanite pieces: "I like how you showed
 * it. Can you do this for all the product listed in the store and for future
 * products too?").
 *
 *  - A moissanite piece: the parsed rows from MoissaniteSpecs (carat, stone
 *    size, colour & clarity, metal, weight…), headed "Moissanite details".
 *  - Any other piece: its shown Details lines as typed (Stone, Metal, Finish,
 *    sizes…), headed "Product details".
 *  - A piece with no Details at all: null, and the page falls back to the
 *    "why buy from us" list (PdpPoints).
 *
 * Nothing is written per product: a new product gets its card the moment its
 * Details are filled in.
 *
 * Each row carries the explainers its value matches (config/jewelry_guide.php,
 * via PieceGuide), so "Rhodium Plated" or "Cubic Zirconia" opens the same
 * "what is it?" sheet the Know-your-piece tiles used to; `about` does that for
 * the stone a moissanite card is headed by.
 */
class PieceCard
{
    public const MAX = 10;

    /**
     * @param  array|null  $guide  PieceGuide::for($product) — its specs carry the notes and the Bangla.
     * @return array{heading: string, about: ?array, items: array<int, array<string, mixed>>}|null
     */
    public static function for(Product $product, ?array $guide): ?array
    {
        $specs = collect($guide['specs'] ?? []);

        if ($moissanite = MoissaniteSpecs::for($product)) {
            $byValue = $specs->keyBy('value');
            $stone = $specs->first(fn ($s) => strcasecmp($s['label'], 'Stone') === 0 && $s['notes']);

            return [
                'heading' => $moissanite['heading'],
                'about' => $stone ? static::row('about', $stone) : null,
                'items' => collect($moissanite['items'])->map(function ($row) use ($byValue) {
                    // Metal and Finish are shown as typed, so they keep their explainers.
                    $source = in_array($row['key'], ['metal', 'finish'], true) ? $byValue->get($row['value']) : null;

                    return $source
                        ? ['key' => $row['key']] + static::row($row['key'], $source)
                        : $row + ['notes' => []];
                })->all(),
            ];
        }

        if ($specs->isEmpty()) {
            return null;
        }

        return [
            'heading' => 'Product details',
            'about' => null,
            'items' => $specs->take(self::MAX)->values()
                ->map(fn ($spec, $i) => static::row('d'.$i, $spec))->all(),
        ];
    }

    private static function row(string $key, array $spec): array
    {
        return [
            'key' => $key,
            'label' => $spec['label'],
            'value' => $spec['value'],
            'label_bn' => $spec['label_bn'] ?? null,
            'value_bn' => $spec['value_bn'] ?? null,
            'notes' => array_values($spec['notes'] ?? []),
        ];
    }
}
