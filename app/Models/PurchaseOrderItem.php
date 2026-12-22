<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchaseOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id', 'product_id', 'product_name', 'sku', 'qty', 'unit_cost', 'target_price',
        'received_qty', 'product_link', 'image_url', 'color', 'size', 'attribute_names', 'variants',
    ];

    protected $casts = [
        'qty' => 'integer',
        'received_qty' => 'integer',
        'unit_cost' => 'decimal:2',
        'target_price' => 'decimal:2',
        'attribute_names' => 'array',
        'variants' => 'array',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Lines ordered for any of these products: linked to it, or carrying exactly its name. */
    public function scopeForProducts(Builder $query, Collection $products): Builder
    {
        return $query->where(fn ($q) => $q->whereIn('product_id', $products->pluck('id'))
            ->orWhereIn(DB::raw('LOWER(product_name)'), $products->map(fn ($p) => mb_strtolower(trim($p->name)))->all()));
    }

    /** Whether this line is for that product. A line linked to another product never is. */
    public function isFor(Product $product): bool
    {
        return $this->product_id !== null
            ? $this->product_id === $product->id
            : mb_strtolower(trim($this->product_name)) === mb_strtolower(trim($product->name));
    }

    public function lineTotal(): float
    {
        return $this->qty * (float) $this->unit_cost;
    }
}
