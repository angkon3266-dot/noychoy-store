<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product on the restock list (Admin → Buying & costs → Restock list).
 *
 * It waits there until it is on a purchase order; then it shows as ordered,
 * and leaves the list when that order is marked received. Taking it off the
 * order, or cancelling or deleting the order, puts it back to be ordered.
 */
class RestockItem extends Model
{
    protected $fillable = ['product_id', 'purchase_order_id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** Still to be ordered, and the product still exists. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereNull('purchase_order_id')->whereHas('product');
    }

    /**
     * Put products on the list. One already there is left as it is.
     *
     * @param  iterable<int|string>  $productIds
     * @return int how many were new
     */
    public static function add(iterable $productIds): int
    {
        return Product::whereIn('id', collect($productIds)->map(fn ($id) => (int) $id)->unique()->all())
            ->pluck('id')
            ->filter(fn ($id) => static::firstOrCreate(['product_id' => $id])->wasRecentlyCreated)
            ->count();
    }

    /** Bring the list in line with what this purchase order now holds. */
    public static function follow(PurchaseOrder $po): void
    {
        $linked = static::where('purchase_order_id', $po->id);

        if ($po->status === 'cancelled') {
            $linked->update(['purchase_order_id' => null]);

            return;
        }

        $productIds = $po->items()->whereNotNull('product_id')->pluck('product_id')->unique()->values();

        if ($po->status === 'received') {
            (clone $linked)->whereIn('product_id', $productIds)->delete();
        }
        (clone $linked)->whereNotIn('product_id', $productIds)->update(['purchase_order_id' => null]);

        if ($po->status !== 'received') {
            static::whereNull('purchase_order_id')->whereIn('product_id', $productIds)
                ->update(['purchase_order_id' => $po->id]);
        }
    }
}
