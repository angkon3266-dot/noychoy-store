<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * "Show these first" on a collection or category page (owner, 2026-12-16).
 *
 * `first_product_ids` holds the owner's picks in order. They only change the
 * ORDER of the page — a pick that is drafted, filtered out or no longer in the
 * collection simply is not there, because nothing here adds products.
 *
 * Applied only while the shopper has not chosen a sort of their own (or has
 * chosen "Featured"): someone who asked for "Price: low to high" gets exactly
 * that. See CatalogController::applySort().
 */
trait HasShowFirst
{
    /** Most pieces the owner can put first. A page shows 20 by default. */
    public const SHOW_FIRST_MAX = 20;

    public function initializeHasShowFirst(): void
    {
        $this->mergeFillable(['first_product_ids']);
        $this->mergeCasts(['first_product_ids' => 'array']);
    }

    /** @return array<int, int> The picks, in the owner's order. */
    public function firstIds(): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', (array) ($this->first_product_ids ?? [])),
            fn ($id) => $id > 0,
        )));
    }

    /** Clean a submitted list: positive ids, no repeats, at most SHOW_FIRST_MAX. */
    public static function cleanFirstIds(mixed $ids): ?array
    {
        $clean = array_values(array_unique(array_filter(
            array_map('intval', is_array($ids) ? $ids : []),
            fn ($id) => $id > 0,
        )));

        return array_slice($clean, 0, self::SHOW_FIRST_MAX) ?: null;
    }

    /**
     * Put the picks at the front of a product query, in the owner's order.
     * Call it before the page's own orderBy so that becomes the tie-breaker
     * for everything else. Ids are cast to int, so inlining them is safe.
     */
    public function orderShowFirst(Builder $query): bool
    {
        $ids = $this->firstIds();
        if (! $ids) {
            return false;
        }

        $cases = collect($ids)->map(fn ($id, $i) => 'WHEN '.(int) $id.' THEN '.$i)->implode(' ');
        $query->orderByRaw('CASE products.id '.$cases.' ELSE '.count($ids).' END');

        return true;
    }
}
