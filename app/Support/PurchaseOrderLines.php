<?php

namespace App\Support;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Our own products as purchase-order lines (owner, 2026-12-23: "create a PO
 * from existing product list even if it doesn't have any Alibaba link").
 *
 * The photo, name, SKU and variants come from the product. The supplier link
 * is filled when we have one and left blank when we don't; nothing needs it.
 */
class PurchaseOrderLines
{
    /**
     * @param  Collection<int, Product>  $products  with `images` and `variants` loaded
     * @return array<int, array<string, mixed>> keyed by product id, in the shape the PO form edits
     */
    public static function for(Collection $products, string $currency = 'USD', ?float $rate = null): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $currency = strtoupper(trim($currency)) ?: 'USD';
        // No rate typed yet: the last one used for this currency.
        $rate = $rate > 0 ? $rate : (float) PurchaseOrder::where('currency', $currency)
            ->where('exchange_rate', '>', 0)->latest('id')->value('exchange_rate');

        $earlier = PurchaseOrderItem::forProducts($products)->with('purchaseOrder:id,currency')->orderByDesc('id')->get();

        return $products->mapWithKeys(function (Product $p) use ($earlier, $currency, $rate) {
            $lines = $earlier->filter(fn (PurchaseOrderItem $l) => $l->isFor($p));
            [$names, $variants] = self::variants($p);

            return [$p->id => [
                'product_id' => $p->id,
                'linked_name' => $p->name,
                'product_name' => $p->name,
                'sku' => (string) $p->sku,
                'unit_cost' => self::unitCost($p, $lines, $currency, $rate),
                'target_price' => null,
                'received_qty' => 0,
                'product_link' => $p->source_url
                    ?: (string) $lines->first(fn ($l) => Str::startsWith((string) $l->product_link, 'http'))?->product_link,
                'image_url' => self::image($p),
                'attribute_names' => $names,
                'variants' => $variants,
            ]];
        })->all();
    }

    /** What we last paid for it in this currency, else the product's own cost converted. */
    protected static function unitCost(Product $p, Collection $lines, string $currency, float $rate): float
    {
        $last = $lines->first(fn ($l) => (float) $l->unit_cost > 0
            && strtoupper($l->purchaseOrder?->currency ?: 'USD') === $currency);
        if ($last) {
            return (float) $last->unit_cost;
        }

        $cost = (float) $p->cost_price;
        if ($currency === 'BDT') {
            return $cost;
        }

        return $rate > 0 ? round($cost / $rate, 2) : 0.0;
    }

    /** One row per active variant, one piece each; a plain product gets a single row. */
    protected static function variants(Product $p): array
    {
        $rows = $p->variants
            ->filter(fn ($v) => $v->is_active)
            // getAttribute: a bare ->attributes is Eloquent's own raw array.
            ->map(fn ($v) => array_filter((array) $v->getAttribute('attributes'), fn ($val) => filled($val)))
            ->filter()->values();

        if (! $p->has_variants || $rows->isEmpty()) {
            return [[], [['attrs' => (object) [], 'qty' => 1]]];
        }

        return [
            $rows->flatMap(fn ($attrs) => array_keys($attrs))->map(fn ($n) => (string) $n)->unique()->values()->all(),
            $rows->map(fn ($attrs) => ['attrs' => (object) $attrs, 'qty' => 1])->all(),
        ];
    }

    /** A full address, so the photo also opens from the exported file. */
    protected static function image(Product $p): string
    {
        $url = ProductThumbs::url($p);

        return blank($url) ? '' : (Str::startsWith($url, ['http://', 'https://']) ? $url : url($url));
    }
}
