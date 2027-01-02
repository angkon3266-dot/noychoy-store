<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id', 'sku', 'attributes', 'price', 'compare_at_price', 'stock_quantity',
        'is_preorder', 'image_id', 'is_active',
    ];

    protected $casts = [
        'attributes' => 'array',
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'is_preorder' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class, 'image_id');
    }

    /** Effective price: variant override, else parent product price. */
    public function getEffectivePriceAttribute(): float
    {
        return (float) ($this->price ?? $this->product?->price ?? 0);
    }

    public function getLabelAttribute(): string
    {
        // getAttribute('attributes') = the casted JSON column; a bare
        // $this->attributes here would be Eloquent's raw internal array.
        return collect($this->getAttribute('attributes') ?? [])->map(fn ($v, $k) => "$k: $v")->implode(', ');
    }
}
