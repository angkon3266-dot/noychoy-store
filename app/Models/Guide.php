<?php

namespace App\Models;

use App\Support\GuideLinks;
use App\Support\Storefront\ProductCardData;
use App\Support\Storefront\SizeChart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A buying guide (/guides/{slug}): the page that answers the question a shopper
 * types before she knows which piece she wants, and that a search engine or an
 * AI assistant can quote. Written in Admin → Guides.
 */
class Guide extends Model
{
    protected $fillable = [
        'title', 'slug', 'summary', 'body', 'category_id', 'is_published',
        'position', 'meta_title', 'meta_description',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'position' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Guide $guide) {
            if (blank($guide->slug)) {
                $guide->slug = static::uniqueSlug($guide->title, $guide->id);
            }
        });
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'guide';
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** The category whose pieces are shown under the guide. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeInOrder(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    public function url(): string
    {
        return route('guide.show', $this->slug);
    }

    /**
     * Guides worth linking from a category's page: its own, and its parent's
     * or sub-categories' ("Moissanite rings" links the moissanite guides).
     *
     * @return list<array{title: string, url: string, summary: ?string}>
     */
    public static function linksFor(Category $category): array
    {
        if (! GuideLinks::any()) {
            return [];
        }
        $ids = $category->children()->pluck('id')->push($category->id)->push($category->parent_id)->filter();

        return static::published()->whereIn('category_id', $ids)->inOrder()->take(4)
            ->get(['id', 'title', 'slug', 'summary'])
            ->map(fn (Guide $g) => ['title' => $g->title, 'url' => $g->url(), 'summary' => $g->summary])
            ->all();
    }

    /**
     * The body as HTML, with the two live tables filled in: [price-table] is
     * the linked category's pieces at today's prices, [ring-sizes] the shop's
     * own size chart. Typed into the text, either would be wrong by the next
     * price change.
     *
     * @param  list<array<string,mixed>>  $cards  ProductCardData of the linked category
     */
    public function html(array $cards = []): string
    {
        return strtr((string) $this->body, [
            '[price-table]' => static::priceTable($cards),
            '[ring-sizes]' => static::ringSizes(),
        ]);
    }

    /** @return list<array<string,mixed>> the linked category's pieces */
    public function cards(int $limit = 12): array
    {
        if (! $this->category?->is_active) {
            return [];
        }

        return ProductCardData::collection(
            $this->category->shopQuery()->with('images', 'approvedReviews', 'category')->orderBy('price')->take($limit)->get()
        );
    }

    protected static function priceTable(array $cards): string
    {
        if (! $cards) {
            return '';
        }
        $rows = collect($cards)->map(fn ($c) => '<tr><td><a href="'.e($c['url']).'">'.e($c['name']).'</a></td><td>'.e($c['price_text']).'</td></tr>')->implode('');

        return '<table><thead><tr><th>Piece</th><th>Price today</th></tr></thead><tbody>'.$rows.'</tbody></table>';
    }

    protected static function ringSizes(): string
    {
        $rows = collect(SizeChart::rows('ring'))->map(fn ($r) => '<tr><td>'.e($r['size']).'</td><td>'
            .e((string) $r['around']).' mm</td><td>'.number_format($r['around'] / M_PI, 1).' mm</td></tr>')->implode('');

        return '<table><thead><tr><th>Our ring size</th><th>Round your finger</th><th>Inside width of a ring that fits</th></tr></thead><tbody>'.$rows.'</tbody></table>';
    }
}
