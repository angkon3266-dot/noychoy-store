<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The admin side of "Show these first" (App\Models\Concerns\HasShowFirst):
 * what the picker card on the collection / category edit page needs, and
 * reading back what it posted.
 */
class ShowFirstPicker
{
    /**
     * @param  Model  $owner  a Collection or Category using HasShowFirst
     * @param  iterable<Product>  $candidates  the pieces on its page today
     * @return array{options: array, chosen: array, max: int}
     */
    public static function props(Model $owner, iterable $candidates): array
    {
        $card = fn (Product $p, bool $missing = false) => [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'sku' => (string) ($p->sku ?? ''),
            'thumb' => ($url = $p->primaryImage?->url) ? (image_variant($url) ?: $url) : null,
            // Chosen earlier but not on the page now (drafted, taken out, or no
            // longer matching). Kept, so it comes back to its place if it returns.
            'missing' => $missing,
        ];

        $options = collect($candidates)->map(fn (Product $p) => $card($p))->values();
        $onPage = $options->keyBy('id');

        $ids = $owner->exists ? $owner->firstIds() : [];
        $offPage = $ids
            ? Product::withTrashed()->with('primaryImage')->whereIn('id', array_diff($ids, $onPage->keys()->all()))->get()->keyBy('id')
            : collect();

        $chosen = collect($ids)
            ->map(fn ($id) => $onPage[$id] ?? (isset($offPage[$id]) ? $card($offPage[$id], true) : null))
            ->filter()->values();

        return [
            'options' => $options->all(),
            'chosen' => $chosen->all(),
            'max' => $owner::SHOW_FIRST_MAX,
        ];
    }

    /**
     * The picker posts its whole list as JSON. Only read when it arrived
     * intact, so a page whose script failed (or a form without the card, like
     * the quick-add on the category list) leaves the saved list alone.
     *
     * @return array{present: bool, ids: ?array}
     */
    public static function fromRequest(Request $request, string $ownerClass): array
    {
        $decoded = json_decode((string) $request->input('first_products_json', ''), true);

        if (! is_array($decoded)) {
            return ['present' => false, 'ids' => null];
        }

        return ['present' => true, 'ids' => $ownerClass::cleanFirstIds($decoded)];
    }
}
