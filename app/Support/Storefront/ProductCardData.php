<?php

namespace App\Support\Storefront;

use App\Models\Product;
use App\Support\OfferPricing;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The product-card payload for the React storefront — one place that decides
 * what a card knows, mirroring what components/product-card.blade.php read.
 */
class ProductCardData
{
    /**
     * How wide a card's photo is drawn in the shop grid. Shared/ProductCard.jsx
     * writes the same words on its <img>; the listing's preload repeats them,
     * and the two must stay word for word alike.
     */
    public const SIZES = '(min-width: 1024px) 24vw, (min-width: 768px) 30vw, 50vw';

    public static function make(Product $p): array
    {
        // The listed price: less the live offer every shopper gets, with the
        // regular price struck through (App\Support\OfferPricing).
        $quote = offer_pricing()->quote($p);

        // A signed-in member pays the member discount and any members-only
        // offer on top of it. The cart takes every one of them off the full
        // price, so they add up rather than compound.
        $memberPct = 0.0;
        if (is_member()) {
            // availableTo(): not once she has used it on as many orders as the
            // window allows — the cart stops it then, so the card does too.
            $memberPct = (member_pricing()->availableTo(auth('customer')->user()) ? member_pricing()->percentForProduct($p) : 0)
                + (float) (offer_pricing()->memberOfferFor($p)?->percent ?? 0);
        }

        return [
            'id' => $p->id,
            'name' => $p->name,
            'url' => route('product.show', $p),
            'thumb' => $p->thumbnail,
            'thumb450' => image_variant($p->thumbnail),
            'srcset' => image_srcset($p->thumbnail),
            // The second photo: cards on the screen change to it and back
            // (SecondPhoto.jsx), and a mouse brings it up. Only read when the
            // images are already loaded (every storefront listing eager-loads
            // them), so a card never costs an extra query for it. At the
            // card's own size: it used to ask for a 900 px variant no product
            // photo has and fall back to the full file, 150-200 KB a card
            // (17 cards, 1.5 MB, on the desktop homepage, 31 Oct 2026).
            'hover' => self::hoverImage($p),
            'hover_srcset' => image_srcset(self::hoverSource($p)),
            // Raw, for the AddToCart pixel value and the ladder hint's arrow.
            'price' => $quote['price'],
            'price_text' => money($quote['price']),
            'compare_text' => $quote['was'] !== null ? money($quote['was']) : null,
            'on_sale' => $quote['was'] !== null,
            'discount_percent' => $quote['was'] !== null ? OfferPricing::percentValue($quote['percent']) : null,
            // The offer's deadline, for the card's countdown. The card ticks it
            // down and asks the page for fresh prices when it runs out.
            'offer_ends' => $quote['offer']?->endsAtUnix(),
            'preorder' => $p->sellsOnPreorderOnly(),
            // "1-Year Warranty" — the same badge as beside the product page price.
            'warranty' => filled($p->warranty) ? trim($p->warranty) : null,
            'available' => $p->isAvailable(),
            'has_variants' => (bool) $p->has_variants,
            'rating' => $p->average_rating ? (float) $p->average_rating : null,
            'review_count' => (int) $p->review_count,
            'member' => $memberPct > 0 ? [
                'price_text' => money(OfferPricing::less((float) $p->price, $quote['offer'] ? $quote['percent'] + $memberPct : $memberPct)),
                'pct' => OfferPricing::percentText($memberPct),
            ] : null,
            'add_url' => route('cart.add', $p),
            'buynow_url' => route('cart.buynow', $p),
            // The "Choose" pop-up's data, for a piece with options (QuickPick).
            'options_url' => $p->has_variants ? route('product.options', $p) : null,
        ];
    }

    protected static function hoverImage(Product $p): ?string
    {
        $url = self::hoverSource($p);

        return $url ? (image_variant($url, 450) ?: $url) : null;
    }

    /** The second photo's original URL, or null when there is no second photo. */
    protected static function hoverSource(Product $p): ?string
    {
        if (! $p->relationLoaded('images') || $p->images->count() < 2) {
            return null;
        }

        $primary = $p->images->firstWhere('is_primary', true) ?? $p->images->first();
        $second = $p->images->sortBy('position')->first(fn ($im) => $im->id !== $primary->id);

        return $second?->url ?: null;
    }

    /** @param  iterable<Product>  $products */
    public static function collection($products): array
    {
        // A category offer asks each card for its categories: one query for
        // the lot instead of one per card.
        if ($products instanceof EloquentCollection && offer_pricing()->needsCategories()) {
            $products->loadMissing('categories');
        }

        return collect($products)->map(fn ($p) => self::make($p))->values()->all();
    }
}
