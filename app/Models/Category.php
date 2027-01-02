<?php

namespace App\Models;

use App\Models\Concerns\HasShowFirst;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Category extends Model
{
    // "Show these first" on its shop page (first_product_ids).
    use HasShowFirst;

    /**
     * The Pre-book category (owner, 2 Jan 2027). Its page is /pre-book, an
     * address printed on the thank-you card as a QR code, so the slug is fixed
     * and the category can be hidden but not deleted. Its pieces are always
     * pre-orders (Product::fileUnder) and stay off Shop All (hide_from_shop);
     * the 15% off is an ordinary offer on this category (Admin → Offers).
     */
    public const PREBOOK = 'pre-book';

    protected $fillable = [
        'name', 'slug', 'parent_id', 'description', 'image', 'product_template', 'google_category',
        'position', 'is_active', 'is_preorder', 'hide_from_shop', 'meta_title', 'meta_description', 'pdp_points',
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
        'hide_from_shop' => 'boolean',
        'position' => 'integer',
        'pdp_points' => 'array',
        'filters' => 'array',
    ];

    public function isPrebook(): bool
    {
        return $this->slug === self::PREBOOK;
    }

    /** Where shoppers see it. */
    public function pageUrl(): string
    {
        return $this->isPrebook() ? route('pre-book') : route('category.show', $this->slug);
    }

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

    /**
     * The categories Shop All, the homepage and Best Sellers leave out (the
     * "Hide from…" switch on the category's edit page), with their direct sub-categories, whose pieces the hidden
     * category's own page lists too.
     *
     * @return array<int, int>
     */
    public static function hiddenFromShopIds(): array
    {
        $hidden = static::where('hide_from_shop', true)->pluck('id');

        return $hidden->isEmpty() ? [] : $hidden
            ->merge(static::whereIn('parent_id', $hidden)->pluck('id'))
            ->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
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

    /**
     * How many products each category holds, by its primary category OR the
     * pivot, each product once. All categories in one query, for a list.
     *
     * @return \Illuminate\Support\Collection<int, int> category id => products
     */
    public static function productCounts(): \Illuminate\Support\Collection
    {
        $primary = Product::query()->toBase()->whereNotNull('category_id')
            ->select('category_id', 'products.id as product_id');
        $extra = Product::query()->toBase()->join('category_product', 'category_product.product_id', '=', 'products.id')
            ->select('category_product.category_id', 'products.id as product_id');

        // UNION (not ALL) drops a product listed both ways.
        return DB::query()->fromSub($primary->union($extra), 'listed')
            ->select('category_id', DB::raw('COUNT(*) as n'))
            ->groupBy('category_id')->pluck('n', 'category_id')->map(fn ($n) => (int) $n);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * The main categories a list makes up by itself: homepage tiles, footer,
     * Discover, the menu of a shop that has not set one. Pre-book is for the
     * people who have its link; the owner can still put it in the menu.
     */
    public function scopeMainListed($query)
    {
        return $query->active()->whereNull('parent_id')->where('slug', '!=', self::PREBOOK);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
