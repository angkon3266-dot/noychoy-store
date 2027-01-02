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

    /**
     * What this line orders, one row per variant; a plain line is one row.
     *
     * @return array<int, array{label: string, qty: int}>
     */
    public function qtyRows(): array
    {
        return collect($this->variants ?: [['qty' => $this->qty]])->values()->map(fn ($v) => [
            'label' => implode(' / ', array_filter((array) ($v['attrs'] ?? []), fn ($value) => filled($value))),
            'qty' => (int) ($v['qty'] ?? 0),
        ])->all();
    }

    /**
     * Move some of this line to another PO: $move is the pieces of each of its
     * qtyRows(). All of it moves the line itself. Part of it leaves the rest
     * here, along with what has been received, as far as the rest can hold it.
     *
     * @param  array<int, int>  $move
     */
    public function moveTo(PurchaseOrder $po, array $move): void
    {
        $left = array_sum(array_column($this->qtyRows(), 'qty')) - array_sum($move);

        if ($left <= 0) {
            $this->update(['purchase_order_id' => $po->id]);

            return;
        }
        if (array_sum($move) === 0) {
            return;
        }

        $variants = collect($this->variants ?: [])->values();
        $with = fn (callable $qty) => $variants
            ->map(fn ($v, $r) => ['qty' => $qty((int) ($v['qty'] ?? 0), $move[$r])] + $v)
            ->filter(fn ($v) => $v['qty'] > 0)->values()->all() ?: null;
        $received = min($this->received_qty, $left);

        $this->replicate()->fill([
            'purchase_order_id' => $po->id,
            'qty' => array_sum($move),
            'variants' => $with(fn ($has, $goes) => $goes),
            'received_qty' => $this->received_qty - $received,
        ])->save();

        $this->update([
            'qty' => $left,
            'variants' => $with(fn ($has, $goes) => $has - $goes),
            'received_qty' => $received,
        ]);
    }

    public function lineTotal(): float
    {
        return $this->qty * (float) $this->unit_cost;
    }
}
