<?php

namespace App\Support\Storefront;

use App\Models\Offer;
use App\Models\Product;
use App\Services\LoyaltyService;
use App\Services\Meta\MetaProductMapper;
use App\Services\WebPushService;
use App\Support\OfferPricing;
use Illuminate\Support\Collection;

/**
 * Everything the React product page renders, in one serializable payload.
 * Mirrors the data the Blade product templates + partials used to compute
 * inline (showcase template + _purchase/_gallery/_extras/_sticky).
 */
class ProductPageData
{
    public static function make(
        Product $product,
        Collection $related,
        Collection $crossSells,
        array $pp,
        int $lovesCount,
        bool $loved,
        string $vcEventId,
        Collection $recentlyViewed,
    ): array {
        // Any of it: the whole piece, or a variation (the page shows the note
        // once that one is picked).
        $preorder = $product->isPreorder() || $product->preorderVariants()->isNotEmpty();
        $offerTiers = $preorder ? $product->allOfferTiers() : $product->offerTiers();

        // What the piece lists at once the live offer is off
        // (App\Support\OfferPricing), and that offer's percentage.
        $quote = offer_pricing()->quote($product);
        $offerPct = $quote['offer'] ? $quote['percent'] : 0.0;

        $pdpOffers = Offer::active()->where('show_on_pdp', true)->get()
            ->filter(fn ($o) => $o->appliesToProduct($product))->values();

        $customer = auth('customer')->user();
        $myOffers = $customer
            ? $customer->offers()->live()->get()->filter(fn ($o) => $o->appliesToProduct($product))->values()
            : collect();

        $loyalty = app(LoyaltyService::class);

        $reviews = $product->approvedReviews;
        $count = (int) $product->review_count;

        // Frequently bought together: this piece first, then up to three more.
        $fbtProducts = collect([$product])->merge($crossSells)->take(4);

        $story = StorySections::for($product);
        $guide = PieceGuide::for($product);

        return [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'url' => route('product.show', $product),
                'short_description' => $product->short_description,
                // "1-Year Warranty" — a badge beside the price; null = none.
                'warranty' => filled($product->warranty) ? trim($product->warranty) : null,
                'description' => $product->description,
                // The listed price — the ViewContent pixel's value, matching
                // the server event and the catalogue feed's sale price.
                'price' => $quote['price'],
                'price_text' => money($quote['price']),
                // The main photo first: it is the one on the card she tapped.
                'images' => $product->images->sortByDesc('is_primary')->values()->map(fn ($i) => [
                    'id' => $i->id,
                    'url' => $i->url,
                    // Thumbnail strip and srcset: the originals are up to
                    // 1600px and were being downloaded for a 64px thumb.
                    'thumb' => image_variant($i->url),
                    // With the 900 too: a phone was given the full 1600 px
                    // photo for a 700 px slot (25 Dec 2026).
                    'srcset' => image_srcset($i->url),
                    'alt' => $i->alt,
                ])->values(),
                // Every video is a card in the gallery again (owner,
                // 2026-12-01: shoppers were not scrolling down to the story
                // row that played it). Picking the card plays it, with sound.
                'videos' => $product->galleryVideos(),
                'sections' => $story,
                'specs' => collect($product->customFieldList())->where('show', true)->values()
                    ->map(fn ($s) => ['label' => $s['label'], 'value' => $s['value']]),
                // The same lines with their tap-to-explain notes (shown in the
                // details card, PieceCard), plus the
                // piece's own design line (PieceGuide). Null when it has neither.
                'guide' => $guide,
                'available' => $product->isBuyable(),
                'preorder' => $preorder ? [
                    'note' => $product->preorder_note ?: 'Reserve yours now — booked items ship within about 2 weeks.',
                    'eta' => ($product->preorder_release_date ?: now()->addDays(14))->format('d M Y'),
                ] : null,
                'low_stock' => theme('urgency_low_stock') && $product->manage_stock
                    && $product->stock_quantity > 0
                    && $product->stock_quantity <= (int) theme('low_stock_threshold', 5)
                        ? (int) $product->stock_quantity : null,
                'category' => $product->category ? [
                    'name' => $product->category->name,
                    'url' => route('category.show', $product->category),
                ] : null,
                'meta_content_id' => meta_content_id($product),
                'meta_content_type' => app(MetaProductMapper::class)->pageContentType($product),
                'add_url' => route('cart.add', $product),
                'buynow_url' => route('cart.buynow', $product),
                'review_url' => route('review.store', $product),
                'love_url' => route('product.love', $product),
            ],
            'pp' => $pp,
            // A quantity tier and the live offer both come off the full price
            // in the cart, so they add up: "৳700 each instead of ৳800" when
            // the offer already makes it ৳800.
            'offerTiers' => collect($offerTiers)->map(function ($tier) use ($product, $quote, $offerPct) {
                $each = OfferPricing::less((float) $product->price, $tier['percent'] + $offerPct);

                return $tier + [
                    'each_text' => money($each),
                    'price_text' => money($quote['price']),
                    'save_total_text' => money($tier['save_each'] * max(1, $tier['min_qty'])),
                    'save_each_text' => money($tier['save_each']),
                ];
            })->values()->all(),
            'pdpOffers' => $pdpOffers->map(fn ($o) => [
                'badge' => $o->badge_label,
                'title' => $o->title,
                'description' => $o->description,
                'members_only' => (bool) $o->members_only,
                // Counted down beside the offer; at zero the page reloads and
                // the offer — and its price — is gone (Offer::scopeActive).
                'ends' => $o->endsAtUnix(),
            ]),
            'myOffers' => $myOffers->map(fn ($o) => [
                'reward' => $o->rewardText(),
                'title' => $o->title,
                'message' => $o->message,
                'until' => store_time($o->expires_at)?->format('d M Y'),
            ]),
            // The "why buy from us" list beside the buy button: the product's
            // own, else its category's, else the store-wide one. The footer
            // strip still reads theme.trust_badges in HandleInertiaRequests.
            'pdpPoints' => PdpPoints::for($product),
            // Every piece with Details shows them as a card in that spot
            // instead (PieceCard); null falls back to the list above.
            'pieceCard' => PieceCard::for($product, $guide),
            // "Find my size" beside the size options of a ring or bangle
            // (Nov 2026). Null on everything else.
            'sizeGuide' => SizeGuide::for($product),
            // The folded "Care instructions" section under Details, the same
            // on every product (Appearance); null hides it.
            'care' => filled(theme('pdp_care_text')) ? theme('pdp_care_text') : null,
            // A product with no reviews yet borrows the store's recent 5-star
            // reviews of other pieces, the way Shopify review apps do, so the
            // section never stands empty (owner, 2026-10-24).
            'storeReviews' => $count > 0 ? [] : \Illuminate\Support\Facades\Cache::remember('pdp.store-reviews.v1', 600, fn () => \App\Models\Review::approved()
                ->with('product:id,name,slug')->where('rating', 5)
                ->where(fn ($q) => $q->whereNotNull('body')->orWhereNotNull('title'))
                ->latest()->take(6)->get()
                ->map(fn ($r) => [
                    'rating' => (int) $r->rating,
                    'author' => $r->author_name,
                    'verified' => (bool) $r->is_verified_buyer,
                    'date' => store_time($r->created_at)->format('d M Y'),
                    'title' => $r->title,
                    'body' => $r->body,
                    'product' => $r->product ? ['name' => $r->product->name, 'url' => route('product.show', $r->product->slug)] : null,
                ])->values()->all()),
            'reviews' => [
                'avg' => $product->average_rating,
                'count' => $count,
                'dist' => collect(range(5, 1))->mapWithKeys(fn ($s) => [$s => $reviews->where('rating', $s)->count()]),
                'items' => $product->shownReviews()->map(fn ($r) => [
                    'rating' => (int) $r->rating,
                    'author' => $r->author_name,
                    'verified' => (bool) $r->is_verified_buyer,
                    'date' => store_time($r->created_at)->format('d M Y'),
                    'title' => $r->title,
                    'body' => $r->body,
                    'photos' => $r->photo_urls ?: [],
                ])->values(),
                'perk' => $loyalty->enabled() ? $loyalty->reviewPoints() : 0,
                'photoPerk' => $loyalty->enabled() ? $loyalty->reviewPhotoBonus() : 0,
            ],
            // The reward ladder quoted for this piece against the cart as it
            // stands (17 Sep 2026), so the page can put the saving on the price
            // and in a ladder row under Add to cart. Null when the ladder is off.
            'ladderQuote' => LadderQuoteData::product($product),
            'fbt' => theme('show_frequently_bought') && $crossSells->isNotEmpty() ? [
                'items' => $fbtProducts->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'url' => route('product.show', $p),
                    // A w-32 tile does not need the 1600px original.
                    'thumb' => image_variant($p->thumbnail) ?: $p->thumbnail,
                    // Listed prices, live offer off: the ladder's saving
                    // (below) comes off on top, as it does in the cart.
                    'price' => $price = offer_pricing()->priceFor($p),
                    'price_text' => money($price),
                    'selectable' => $p->isAvailable() && ! $p->has_variants,
                    'has_variants' => (bool) $p->has_variants,
                ])->values(),
                'add_many_url' => route('cart.add-many'),
                // What the ladder takes off each combination of ticked tiles,
                // so the bundle total is the price the cart will charge.
                'ladder' => LadderQuoteData::fbt($fbtProducts),
            ] : null,
            'related' => ProductCardData::collection($related),
            'recentlyViewed' => ProductCardData::collection($recentlyViewed),
            'loved' => $loved,
            'lovesCount' => $lovesCount,
            'vcEventId' => $vcEventId,
            'ui' => [
                'stickyBar' => (bool) theme('sticky_buy_bar'),
                // The three promises under the buy buttons.
                'trust' => (bool) theme('trust_on_product', false),
                // Which tab a piece with reviews opens on.
                'reviewsFirst' => theme('product_first_tab', 'description') === 'reviews',
                'whatsapp' => theme('show_pdp_whatsapp') && theme('whatsapp_number') ? [
                    'url' => 'https://wa.me/'.preg_replace('/\D/', '', theme('whatsapp_number'))
                        .'?text='.rawurlencode('Hi! I\'m interested in "'.$product->name.'" — '.route('product.show', $product)),
                ] : null,
                'webPushReady' => app(WebPushService::class)->ready(),
                'isMember' => (bool) $customer,
                'customerName' => $customer?->name,
                'loginUrl' => route('customer.login'),
                'registerUrl' => route('customer.register'),
            ],
        ];
    }
}
