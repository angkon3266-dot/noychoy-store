<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Review extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'hidden' => 'Hidden'];

    protected $fillable = [
        'product_id', 'customer_id', 'author_name', 'phone', 'rating',
        'title', 'body', 'photos', 'is_verified_buyer', 'status',
    ];

    protected $casts = [
        'photos' => 'array',
        'rating' => 'integer',
        'is_verified_buyer' => 'boolean',
    ];

    /**
     * Kept as 01XXXXXXXXX like every other number in the shop. The review page
     * and the review requests ask "has this buyer reviewed it?" by an exact
     * match with the order's number, and a review saved as "+880 17…" never did.
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn ($value) => bd_phone((string) $value) ?: null);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    /** Public URLs for any attached photos. */
    public function getPhotoUrlsAttribute(): array
    {
        return collect($this->photos ?? [])
            ->map(fn ($p) => Str::startsWith($p, ['http://', 'https://']) ? $p : Storage::disk('public')->url($p))
            ->all();
    }
}
