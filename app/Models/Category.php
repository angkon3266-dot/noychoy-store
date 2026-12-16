<?php

namespace App\Models;

use App\Models\Concerns\HasShowFirst;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    // "Show these first" on its shop page (first_product_ids).
    use HasShowFirst;

    protected $fillable = [
        'name', 'slug', 'parent_id', 'description', 'image', 'product_template', 'google_category',
        'position', 'is_active', 'is_preorder', 'meta_title', 'meta_description', 'pdp_points',
        // Its own shopper filter sidebar (App\Services\CollectionFilters); null = the store-wide one.
        'filters',
    ];

    /**
     * A few common Google taxonomy values offered in the admin picker. Any
     * other value can be typed in — this list is a convenience, not a limit.
     * Full taxonomy: google.com/basepages/producttype/taxonomy-with-ids.en-US.txt
     */
    public const GOOGLE_CATEGORIES = [
        '188' => 'Apparel & Accessories > Jewelry',
        '191' => 'Apparel & Accessories > Jewelry > Earrings',
        '192' => 'Apparel & Accessories > Jewelry > Necklaces',
        '194' => 'Apparel & Accessories > Jewelry > Rings',
        '189' => 'Apparel & Accessories > Jewelry > Bracelets',
        '190' => 'Apparel & Accessories > Jewelry > Charms & Pendants',
        '6463' => 'Apparel & Accessories > Jewelry > Anklets',
        '5122' => 'Apparel & Accessories > Jewelry > Body Jewelry',
        '6870' => 'Apparel & Accessories > Jewelry > Brooches & Lapel Pins',
        '201' => 'Apparel & Accessories > Jewelry > Watches',
        '6551' => 'Apparel & Accessories > Jewelry > Jewelry Sets',
        '167' => 'Apparel & Accessories',
        '6552' => 'Apparel & Accessories > Handbag & Wallet Accessories',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_preorder' => 'boolean',
        'position' => 'integer',
        'pdp_points' => 'array',
        'filters' => 'array',
    ];

    /**
     * The published pieces this category's page lists: filed under it or one
     * of its direct sub-categories, as the main category or an extra one.
     */
    public function shopQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $ids = $this->children()->pluck('id')->push($this->id);

        return Product::published()
            ->where(fn ($q) => $q->whereIn('category_id', $ids)
                ->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids)));
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            if (blank($category->slug)) {
                $category->slug = static::uniqueSlug($category->name, $category->id);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('position');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** Every product in this category — via its primary category OR the pivot. */
    public function totalProductCount(): int
    {
        return Product::where(fn ($w) => $w
            ->where('category_id', $this->id)
            ->orWhereHas('categories', fn ($c) => $c->where('categories.id', $this->id)))
            ->count();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
