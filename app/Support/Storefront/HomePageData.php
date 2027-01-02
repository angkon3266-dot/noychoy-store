<?php

namespace App\Support\Storefront;

use App\Support\DailyDeals;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Serializes everything the React home page (the "couture" template + the
 * section-builder blocks) renders. Mirrors the inline @php blocks the Blade
 * templates used to run.
 */
class HomePageData
{
    /**
     * Widths of the copies kept beside every hero slide picture. The last one
     * stands in for the original wherever the page would otherwise send it:
     * a slide is at most half a desktop screen, so nothing wider is ever
     * shown, and an original can be a multi-megabyte export.
     */
    public const HERO_WIDTHS = [450, 900, 1600];

    public static function make(
        Collection $featured,
        Collection $newArrivals,
        Collection $bestSellers,
        Collection $categories,
        Collection $sections,
        ?Collection $recentlyViewed = null,
        ?Collection $pickedForYou = null,
        ?\App\Models\Product $featuredLead = null,
        ?Collection $spotlight = null,
        ?Collection $heroProducts = null,
    ): array {
        $spotlight ??= collect();
        $heroProducts ??= collect();
        $recentlyViewed ??= collect();
        $pickedForYou ??= collect();
        $giftProfile = \App\Support\GiftProfile::current();
        $sections = collect(\App\Support\HomeLayout::withIds($sections->all()));
        $blocks = $sections->map(fn ($b) => ($out = self::block($b)) ? $out + ['id' => $b['id']] : null)->filter()->values();

        return [
            'pageTitle' => home_content('seo_title') ?: 'Fine Jewelry',
            'hero' => [
                'eyebrow' => home_content('hero_eyebrow') ?: 'Handcrafted in Bangladesh',
                'headingHtml' => home_content_heading('text-gold-700'),
                'subtitle' => home_content('hero_subtitle') ?: 'Timeless pieces, made to be worn every day and remembered forever.',
                'ctaText' => home_content('hero_cta_text') ?: 'Shop the collection',
                'ctaLink' => home_content('hero_cta_link') ?: route('shop'),
                'secondaryText' => home_content('hero_secondary_text'),
                'secondaryLink' => home_content('hero_secondary_link') ?: route('best-sellers'),
                // "From ৳450": the lowest price a piece in stock sells for.
                'fromText' => self::fromPrice(),
                'finderLabel' => home_content('hero_finder_label') ?: 'Shopping for someone?',
                'slides' => self::heroSlides($featured),
                // Product cards in the band instead of the slides (owner,
                // 2026-12-05). Falls back to the slides when nothing matched.
                'mode' => home_content('hero_mode') === 'products' && $heroProducts->isNotEmpty() ? 'products' : 'slides',
                'cards' => self::heroCards($heroProducts),
            ],
            // The sections below the hero, in the order the owner arranged them
            // (App\Support\HomeLayout): built-in keys and "block:<id>" tokens.
            'order' => \App\Support\HomeLayout::order($sections->all()),
            'deals' => self::deals(),
            'categoriesSection' => [
                'show' => (bool) home_content('show_categories'),
                'title' => home_content('categories_title') ?: 'Shop by category',
                'eyebrow' => home_content('categories_eyebrow'),
                'linkLabel' => home_content('categories_link_label'),
                'link' => home_content('categories_link') ?: route('shop'),
                'items' => $categories->map(function ($c) {
                    // These used to hand the browser the full 1600px original
                    // for a tile a few hundred pixels wide.
                    $full = $c->image
                        ? (Str::startsWith($c->image, 'http') ? $c->image : Storage::disk('public')->url($c->image))
                        : null;

                    return [
                        'name' => $c->name,
                        'url' => route('category.show', $c),
                        'image' => image_variant($full, 900) ?: $full,
                        'srcset' => image_srcset($full),
                    ];
                })->values(),
            ],
            'collectionEdit' => self::collectionEdit(),
            'featured' => self::featured($featured, $featuredLead),
            'promise' => [
                'show' => (bool) home_content('show_promise'),
                'eyebrow' => home_content('promise_eyebrow') ?: 'Our promise',
                'title' => home_content('promise_title') ?: 'Crafted to be treasured',
                'text' => home_content('promise_text'),
                'image' => ($promiseImg = theme_asset(home_content('promise_image')) ?: $newArrivals->first()?->thumbnail),
                'imageSrcset' => image_srcset($promiseImg),
                // A badge with no title is not shown. They used to fall back
                // to "COD · Pay on delivery" and so could never be removed
                // (owner, 27 Dec 2026: no cash on delivery writing here).
                'badges' => collect(range(1, 3))->map(fn ($b) => [
                    'title' => trim((string) home_content('badge'.$b.'_title')),
                    'text' => trim((string) home_content('badge'.$b.'_text')),
                ])->filter(fn ($badge) => $badge['title'] !== '')->values(),
            ],
            'newArrivals' => [
                'show' => (bool) home_content('show_new_arrivals'),
                'title' => home_content('new_arrivals_title') ?: 'New Arrivals',
                'eyebrow' => home_content('new_arrivals_eyebrow'),
                'linkLabel' => home_content('new_arrivals_link_label'),
                'link' => home_content('new_arrivals_link') ?: route('shop', ['sort' => 'new']),
                'cards' => ProductCardData::collection($newArrivals),
            ],
            'bestSellers' => [
                'show' => (bool) home_content('show_best_selling'),
                'title' => home_content('best_selling_title') ?: 'Best sellers',
                'eyebrow' => home_content('best_selling_eyebrow'),
                'linkLabel' => home_content('best_selling_link_label'),
                'link' => home_content('best_selling_link') ?: route('best-sellers'),
                'cards' => ProductCardData::collection($bestSellers->take(24)),
            ],
            // Per-visitor rows. Both need a real signal before they show: two
            // pieces looked at, four picks — a one-card row reads as broken.
            'recentlyViewed' => [
                'show' => (bool) home_content('show_recently_viewed') && $recentlyViewed->count() >= 2,
                'title' => home_content('recently_viewed_title') ?: 'Recently viewed',
                'eyebrow' => home_content('recently_viewed_eyebrow'),
                'linkLabel' => 'Keep browsing',
                'link' => route('shop'),
                'cards' => ProductCardData::collection($recentlyViewed->take(8)),
            ],
            'pickedForYou' => [
                'show' => (bool) home_content('show_picked_for_you') && $pickedForYou->count() >= 4,
                'title' => home_content('picked_for_you_title') ?: 'Picked for you',
                'eyebrow' => home_content('picked_for_you_eyebrow'),
                'linkLabel' => 'Browse everything',
                'link' => route('shop'),
                'cards' => ProductCardData::collection($pickedForYou->take(8)),
            ],
            'featureStrip' => [
                'show' => (bool) home_content('show_feature_strip'),
                'items' => collect(home_content('feature_strip') ?? [])
                    ->filter(fn ($f) => filled($f['title'] ?? null))->take(4)->values()
                    ->map(fn ($f) => ['icon' => $f['icon'] ?? null, 'title' => $f['title'], 'text' => $f['text'] ?? null]),
            ],
            // Gift-led entry points. Unlike the old Blade template, a tile
            // renders with or without a photo (typographic tile when none) so
            // the gifting path exists from day one.
            'occasions' => [
                'show' => (bool) home_content('show_occasions'),
                'title' => home_content('occasions_title') ?: 'Shop by occasion',
                'eyebrow' => home_content('occasions_eyebrow'),
                'subtitle' => home_content('occasions_subtitle'),
                // The gift-guide photo of the Signature design: its own
                // picture, else the first occasion tile's.
                'image' => ($occasionsImg = theme_asset(home_content('occasions_image'))
                    ?: theme_asset(collect(home_content('occasions') ?? [])->first(fn ($o) => filled($o['label'] ?? null) && filled($o['image'] ?? null))['image'] ?? null)),
                'imageSrcset' => image_srcset($occasionsImg),
                'items' => collect(home_content('occasions') ?? [])
                    ->filter(fn ($o) => filled($o['label'] ?? null))->take(8)->values()
                    ->map(function ($o) {
                        $image = theme_asset($o['image'] ?? null);

                        return [
                            'label' => $o['label'],
                            'tagline' => $o['tagline'] ?? null,
                            'link' => filled($o['link'] ?? null) ? $o['link'] : route('shop'),
                            'image' => $image,
                            'image450' => $image ? image_variant($image, 450) : null,
                        ];
                    }),
            ],
            'giftFinder' => [
                'show' => (bool) home_content('show_gift_finder'),
                // What for — the answer rides on the budget links and is
                // remembered (GiftProfile), so the shop never asks twice.
                'occasions' => collect(\App\Support\GiftProfile::OCCASIONS)->map(fn ($o, $key) => [$key, $o[0]])->values(),
                'profile' => $giftProfile ? ['for' => $giftProfile['for'] ?? null, 'occasion' => $giftProfile['occasion'] ?? null] : null,
                'title' => home_content('gift_finder_title') ?: 'Shopping for someone?',
                'eyebrow' => home_content('gift_finder_eyebrow'),
                'stepsEyebrow' => home_content('gifting_steps_eyebrow'),
                'stepsTitle' => home_content('gifting_steps_title'),
                'budgets' => collect(home_content('gift_budgets') ?? [])->map(function ($b) {
                    $min = $b['min'] ?? null;
                    $max = $b['max'] ?? null;

                    return [
                        'label' => $max === null ? money($min).'+' : ($min === null ? 'Under '.money($max) : money($min).' – '.money($max)),
                        'url' => route('shop', array_filter(['price_min' => $min, 'price_max' => $max])),
                    ];
                })->values(),
                'text' => home_content('gift_finder_text'),
                'promises' => collect(home_content('gift_promises') ?? [])
                    ->filter(fn ($p) => filled($p['title'] ?? null))->take(3)->values()
                    ->map(fn ($p) => ['icon' => $p['icon'] ?? null, 'title' => $p['title'], 'text' => $p['text'] ?? null]),
                // The steps band is off until the owner switches it on; an
                // empty list is how the page knows not to render it.
                'steps' => home_content('show_gifting_steps')
                    ? collect(home_content('gifting_steps') ?? [])
                        ->filter(fn ($p) => filled($p['title'] ?? null))->take(4)->values()
                        ->map(fn ($p) => ['title' => $p['title'], 'text' => $p['text'] ?? null])
                    : [],
            ],
            'heroTrust' => collect(home_content('hero_trust') ?? [])->filter(fn ($t) => filled($t))->take(3)->values(),
            'spotlight' => self::spotlight($spotlight),
            'membershipBand' => ['show' => (bool) home_content('show_membership')],
            // The wheel's own state rides in chrome.spin; this is only the switch.
            'spinBand' => ['show' => (bool) (home_content('show_spin_wheel') ?? true)],
            'reviewsSection' => [
                'show' => (bool) home_content('show_reviews_band'),
                'eyebrow' => home_content('reviews_eyebrow'),
                'title' => home_content('reviews_title'),
                'caption' => home_content('reviews_caption'),
            ],
            // Social proof: recent 4–5★ approved reviews, sitewide. Cached like
            // the deals block — it ran two uncached queries on every homepage
            // render for content that changes a few times a week at most.
            //
            // Cached as a plain array: the cache store refuses to unserialize
            // objects (cache.serializable_classes = false), so a cached
            // Collection came back as __PHP_Incomplete_Class on every hit and
            // the band silently vanished for everyone after the first visitor.
            'reviews' => self::reviewsBand(),
            'blocks' => $blocks,
        ];
    }

    /**
     * The "Customer love" band. The reviews the owner ticked in the admin, in
     * that order; with none ticked, the newest 5-star reviews that have words
     * (owner, 2026-10-24: a mixed 4-star review — "good, but delivery took 5
     * days" — had been picked automatically and read as a complaint).
     *
     * Cached as a plain array: the cache store refuses to unserialize objects
     * (cache.serializable_classes = false), so a cached Collection came back
     * as __PHP_Incomplete_Class on every hit and the band silently vanished.
     */
    protected static function reviewsBand(): array
    {
        $ids = collect(home_content('reviews_ids') ?? [])->map(fn ($i) => (int) $i)->filter()->unique()->values();

        return \Illuminate\Support\Facades\Cache::remember('home.reviews.band.v4.'.md5($ids->toJson()), 600, function () use ($ids) {
            $query = \App\Models\Review::approved()->with('product:id,name,slug', 'product.images');
            $reviews = $ids->isNotEmpty()
                ? $query->whereIn('id', $ids)->get()->sortBy(fn ($r) => $ids->search($r->id))->values()
                : $query->where('rating', 5)
                    ->where(fn ($q) => $q->whereNotNull('body')->orWhereNotNull('title'))
                    // Each links to its piece, so none from a category kept off the homepage.
                    ->when(\App\Models\Category::hiddenFromShopIds(), fn ($q, $hidden) => $q
                        ->whereDoesntHave('product', fn ($p) => $p->where(fn ($w) => $w->whereIn('category_id', $hidden)
                            ->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $hidden)))))
                    ->latest()->take(6)->get();

            return $reviews->map(fn ($r) => [
                'author' => $r->author_name,
                'rating' => (int) $r->rating,
                'quote' => $r->body ?: $r->title,
                'product' => $r->product ? ['name' => $r->product->name, 'url' => route('product.show', $r->product->slug)] : null,
                // The piece she is talking about, beside her words.
                'image' => ($thumb = $r->product?->thumbnail) ? (image_variant($thumb) ?: $thumb) : null,
            ])->filter(fn ($r) => filled($r['quote']))->values()->all();
        });
    }

    /** The lowest listed price among the pieces Shop All sells now, as text. */
    protected static function fromPrice(): ?string
    {
        $price = \Illuminate\Support\Facades\Cache::remember('home.from-price.v1', 600, fn () => (float) \App\Models\Product::inShopAll()->with('category', 'variants')->get()
            ->filter(fn ($p) => $p->isAvailable())
            ->map(fn ($p) => (float) offer_pricing()->quote($p)['price'])
            ->filter(fn ($v) => $v > 0)->min());

        return $price > 0 ? money($price) : null;
    }

    /**
     * The Featured section: a large tile beside a grid. The tile is the first
     * product, a product the owner chose, the owner's own image and words, or
     * nothing (then the grid runs the full width).
     */
    protected static function featured(Collection $featured, ?\App\Models\Product $lead): array
    {
        $mode = home_content('featured_lead_mode') ?: 'first';
        $leadImage = theme_asset(home_content('featured_lead_image'));
        if ($mode === 'custom' && ! $leadImage) {
            $mode = 'first';    // a custom tile with no picture is not a tile
        }
        if ($mode === 'product' && ! $lead) {
            $mode = 'first';    // the chosen piece is unpublished or gone
        }

        $tile = null;
        $rest = $featured;
        if ($mode === 'custom') {
            $tile = [
                'type' => 'custom',
                'image' => image_variant($leadImage, 900) ?: $leadImage,
                'srcset' => image_srcset($leadImage),
                'heading' => home_content('featured_lead_heading'),
                'text' => home_content('featured_lead_text'),
                'url' => home_content('featured_lead_link') ?: route('shop'),
            ];
        } elseif ($mode === 'product' || ($mode === 'first' && $featured->isNotEmpty())) {
            $piece = $mode === 'product' ? $lead : $featured->first();
            $rest = $featured->reject(fn ($p) => $p->id === $piece->id)->values();
            $tile = ['type' => 'product', 'card' => ProductCardData::make($piece)];
        }
        if ($tile) {
            $tile += [
                'eyebrow' => home_content('featured_lead_eyebrow'),
                'button' => home_content('featured_lead_button') ?: 'Discover',
            ];
        }

        return [
            'show' => (bool) home_content('show_featured'),
            'title' => home_content('featured_title') ?: 'The Signature Edit',
            'eyebrow' => home_content('featured_eyebrow'),
            'subtitle' => home_content('featured_subtitle'),
            'linkLabel' => home_content('featured_link_label'),
            'link' => home_content('featured_link') ?: route('shop'),
            'lead' => $tile,
            'cards' => ProductCardData::collection($rest),
        ];
    }

    /** Same slide-building contract as the couture/meridian Blade templates. */
    /**
     * The collection spotlight: a dark band with a looping video (or a
     * picture), a headline with one italic phrase, spec figures, a button
     * and the collection's products. Hidden when switched off, or with
     * neither something to play nor something to buy.
     */
    protected static function spotlight(Collection $products): array
    {
        $video = filled(home_content('spotlight_video')) ? video_meta(home_content('spotlight_video')) : null;
        $video = ($video['type'] ?? null) === 'file' ? ['src' => $video['src']] : null;
        $image = theme_asset(home_content('spotlight_image')) ?: $products->first()?->thumbnail;
        $title = (string) (home_content('spotlight_title') ?: 'Brilliance, forever.');
        $highlight = (string) home_content('spotlight_highlight');
        // The heading is escaped first, then the highlight wrapped in <em> —
        // never raw owner HTML.
        $headingHtml = e($title);
        if ($highlight !== '' && str_contains($title, $highlight)) {
            $headingHtml = Str::replaceFirst(e($highlight), '<em>'.e($highlight).'</em>', $headingHtml);
        }
        $from = $products->map(fn ($p) => (float) $p->price)->filter(fn ($p) => $p > 0)->min();

        return [
            'show' => (bool) home_content('show_spotlight') && ($video || $products->isNotEmpty()),
            'eyebrow' => home_content('spotlight_eyebrow'),
            'headingHtml' => $headingHtml,
            'title' => $title,
            'text' => home_content('spotlight_text'),
            'ctaText' => home_content('spotlight_cta_text') ?: 'Shop the edit',
            'ctaLink' => home_content('spotlight_cta_link') ?: route('shop'),
            'fromLabel' => $from ? trim((home_content('spotlight_from_label') ?: 'From').' '.money($from)) : null,
            'video' => $video,
            'sound' => (bool) (home_content('spotlight_sound') ?? true),
            'image' => $image,
            'image900' => $image ? image_variant($image, 900) : null,
            'image450' => $image ? image_variant($image, 450) : null,
            'stats' => collect(home_content('spotlight_stats') ?? [])
                ->filter(fn ($s) => filled($s['value'] ?? null))->take(4)->values()
                ->map(fn ($s) => ['value' => $s['value'], 'label' => $s['label'] ?? null]),
            'railTitle' => home_content('spotlight_rail_title') ?: 'Shop the edit',
            'cards' => ProductCardData::collection($products->take(24)),
        ];
    }

    /**
     * The hero band's product cards: the usual card payload (its rating and
     * count come only from approved reviews; null when there are none) plus
     * the category name shown above the product name.
     */
    protected static function heroCards(Collection $products): array
    {
        if ($products->isEmpty()) {
            return [];
        }
        $cards = ProductCardData::collection($products);

        return collect($cards)->map(function ($card, $k) use ($products) {
            return $card + ['category' => $products[$k]->category?->name];
        })->values()->all();
    }

    protected static function heroSlides(Collection $featured): array
    {
        $slides = collect(home_content('hero_slides') ?? [])
            ->take(8)
            ->map(function ($s) {
                $video = filled($s['video'] ?? null) ? video_meta($s['video']) : null;
                // A video slide's image is its poster: the first frame on
                // screen, and the whole slide on a phone that is not going
                // to be sent a 4 MB clip. It used to be dropped.
                $image = theme_asset($s['image'] ?? null) ?: ($video['thumb'] ?? null);
                if (! $video && ! $image) {
                    return null;
                }

                // Seconds on screen: per slide when set, else the store's
                // image default, else 15s for a video (a clip cut at six
                // seconds never gets going).
                $seconds = (float) ($s['seconds'] ?? 0)
                    ?: ($video ? 15.0 : ((float) home_content('hero_slide_seconds') ?: 6.5));

                return [
                    'type' => $video ? 'video' : 'image',
                    'video' => $video ? self::heroVideo($video) : null,
                    // The capped copy when the original is wider than it
                    // (a 2048px PNG weighed 5.2 MB here), else the original.
                    'image' => $image ? (image_variant($image, 1600) ?: $image) : null,
                    'image900' => $image ? image_variant($image, 900) : null,
                    'image450' => $image ? image_variant($image, 450) : null,
                    'link' => filled($s['link'] ?? null) ? $s['link'] : null,
                    'alt' => $s['alt'] ?? '',
                    'seconds' => max(2.0, min(120.0, $seconds)),
                    // Videos start muted (browsers only autoplay silent video);
                    // this puts a speaker button on the slide.
                    'sound' => $video ? (bool) ($s['sound'] ?? true) : false,
                ];
            })
            ->filter()->values();

        if ($slides->isEmpty()) {
            if ($heroImg = theme_asset(home_content('hero_image'))) {
                $slides->push([
                    'type' => 'image', 'video' => null, 'image' => $heroImg,
                    'image900' => image_variant($heroImg, 900),
                    'link' => home_content('hero_cta_link') ?: route('shop'), 'alt' => '',
                ]);
            }
            foreach ($featured->take(5) as $p) {
                if ($p->thumbnail) {
                    $slides->push([
                        'type' => 'image', 'video' => null, 'image' => $p->thumbnail,
                        'image900' => image_variant($p->thumbnail, 900),
                        'link' => route('product.show', $p), 'alt' => $p->name,
                    ]);
                }
            }
        }

        return $slides->values()->all();
    }

    /** Ambient autoplay parameters precomputed, as the Blade did inline. */
    protected static function heroVideo(array $video): array
    {
        if ($video['type'] === 'file') {
            return ['type' => 'file', 'src' => $video['src']];
        }

        $embed = $video['embed'];
        $embed .= $video['type'] === 'youtube'
            ? (str_contains($embed, '?') ? '&' : '?').'autoplay=1&mute=1&loop=1&playlist='.Str::afterLast($embed, '/').'&controls=0&modestbranding=1&rel=0&playsinline=1&enablejsapi=1'
            : (str_contains($embed, '?') ? '&' : '?').'autoplay=1&muted=1&loop=1&background=1';

        return ['type' => $video['type'], 'embedUrl' => $embed];
    }

    protected static function deals(): ?array
    {
        $cards = DailyDeals::cards();
        if ($cards->isEmpty()) {
            return null;
        }

        return [
            'title' => home_content('deals_title') ?: 'Deals of the Day',
            'eyebrow' => home_content('deals_eyebrow'),
            'subtitle' => home_content('deals_subtitle'),
            'endsAt' => DailyDeals::endsAt()?->getTimestamp(),
            'cards' => $cards->values(),
        ];
    }

    /** One serialized section-builder block; null drops it from the payload. */
    protected static function block(array $b): ?array
    {
        $img = function ($p) {
            $p = (string) ($p ?? '');

            return $p === '' ? null : (Str::startsWith($p, ['http', '/']) ? $p : Storage::disk('public')->url($p));
        };

        $type = $b['type'] ?? 'banner';
        $out = ['type' => $type, 'title' => $b['title'] ?? ''];

        switch ($type) {
            case 'banner':
                $out['layout'] = $b['layout'] ?? 'single';
                $out['images'] = collect($b['images'] ?? [])
                    ->filter(fn ($i) => filled($i['image'] ?? null))
                    ->map(fn ($i) => ['image' => $img($i['image']), 'link' => $i['link'] ?? null])
                    ->values();

                return $out['images']->isNotEmpty() ? $out : null;

            case 'product_carousel':
                $out['view_all_link'] = $b['view_all_link'] ?? route('shop');
                $out['cards'] = ProductCardData::collection($b['products'] ?? collect());

                return count($out['cards']) ? $out : null;

            case 'banner_carousel':
                $banner = $b['banner'] ?? [];
                $out['banner'] = filled($banner['image'] ?? null)
                    ? ['image' => $img($banner['image']), 'link' => $banner['link'] ?? null] : null;
                $out['cards'] = ProductCardData::collection($b['products'] ?? collect());

                return $out;

            case 'video':
                $out['videos'] = collect($b['videos'] ?? [])
                    ->map(fn ($v) => ['title' => $v['title'] ?? '', 'meta' => $v['meta'] ?? null])
                    ->filter(fn ($v) => $v['meta'] !== null)->values();

                return $out['videos']->isNotEmpty() ? $out : null;

            case 'cta_banner':
                $cta = $b['cta'] ?? [];
                $out['cta'] = [
                    'image' => $img($cta['image'] ?? null),
                    'eyebrow' => $cta['eyebrow'] ?? null,
                    'heading' => $cta['heading'] ?? null,
                    'subheading' => $cta['subheading'] ?? null,
                    'button_text' => $cta['button_text'] ?? null,
                    'button_link' => ($cta['button_link'] ?? null) ?: route('shop'),
                    'align' => in_array($cta['align'] ?? 'center', ['left', 'center', 'right'], true) ? $cta['align'] : 'center',
                    'height' => $cta['height'] ?? 'md',
                ];

                return ($out['cta']['image'] || filled($out['cta']['heading'])) ? $out : null;

            case 'reviews':
                $reviews = collect($b['reviews'] ?? []);
                // No real reviews picked → no section. Sample testimonials used to
                // fill this slot; invented praise on a jewelry site is a trust risk.
                if ($reviews->isEmpty()) {
                    return null;
                }
                $out['items'] = $reviews->map(fn ($r) => [
                        'author' => $r->author_name,
                        'meta' => $r->product?->name,
                        'link' => $r->product ? route('product.show', $r->product->slug) : null,
                        'rating' => (int) $r->rating,
                        'quote' => $r->body ?: $r->title,
                    ])->values()->all();

                return $out;

            case 'hero_cta':
                $h = $b['hero'] ?? [];
                $out['hero'] = [
                    'image' => $img($h['image'] ?? null),
                    'dark' => (bool) ($h['dark'] ?? true),
                    'eyebrow' => $h['eyebrow'] ?? null,
                    'heading' => $h['heading'] ?? '',
                    'subheading' => $h['subheading'] ?? null,
                    'cta_text' => $h['cta_text'] ?? null,
                    'cta_link' => ($h['cta_link'] ?? null) ?: '#buy',
                    'cta2_text' => $h['cta2_text'] ?? null,
                    'cta2_link' => ($h['cta2_link'] ?? null) ?: '#',
                    'note' => $h['note'] ?? null,
                ];

                return $out;

            case 'benefits':
                $out['items'] = collect($b['benefits'] ?? [])
                    ->filter(fn ($x) => filled($x['title'] ?? null))->values();

                return $out['items']->isNotEmpty() ? $out : null;

            case 'countdown':
                $c = $b['countdown'] ?? [];
                $endsAt = filled($c['ends_at'] ?? null) ? Carbon::parse($c['ends_at'], config('store.timezone', 'Asia/Dhaka')) : null;
                if (! $endsAt || ! $endsAt->isFuture()) {
                    return null;
                }
                $out['countdown'] = [
                    'title' => $c['title'] ?? null,
                    'endsAt' => $endsAt->getTimestamp(),
                    'cta_text' => $c['cta_text'] ?? null,
                    'cta_link' => ($c['cta_link'] ?? null) ?: '#buy',
                ];

                return $out;

            case 'buy_box':
                $out['cta_label'] = $b['cta_label'] ?? 'Add to cart';
                $out['items'] = collect($b['products'] ?? collect())->map(fn ($p) => [
                    // id and price let the browser Pixel fire the same
                    // AddToCart the server sends, under one event id. The
                    // listed price: the live offer off, the regular one struck.
                    'id' => $p->id,
                    'price' => ($quote = offer_pricing()->quote($p))['price'],
                    // A product with options cannot be added in one tap: the
                    // cart refuses it until one is chosen, so the block opens
                    // the "Choose" pop-up instead (QuickPickData) — as
                    // ProductCard does — rather than firing a Pixel AddToCart
                    // for an add that never happened.
                    'has_variants' => (bool) $p->has_variants,
                    'options_url' => $p->has_variants ? route('product.options', $p) : null,
                    'name' => $p->name,
                    'url' => route('product.show', $p),
                    'thumb' => $p->thumbnail,
                    'price_text' => money($quote['price']),
                    'compare_text' => $quote['was'] !== null ? money($quote['was']) : null,
                    'add_url' => route('cart.add', $p->slug),
                ])->values();

                return $out['items']->isNotEmpty() ? $out : null;

            case 'faq':
                $out['items'] = collect($b['faqs'] ?? [])
                    ->filter(fn ($f) => filled($f['q'] ?? null))->values();

                return $out['items']->isNotEmpty() ? $out : null;

            case 'sticky_cta':
                $s = $b['sticky'] ?? [];
                $out['sticky'] = ['text' => $s['text'] ?? '', 'button' => $s['button'] ?? 'Order now', 'link' => ($s['link'] ?? null) ?: '#buy'];

                return (filled($s['text'] ?? null) || filled($s['button'] ?? null)) ? $out : null;

            case 'richtext':
                $out['html'] = $b['html'] ?? '';

                return filled($out['html']) ? $out : null;
        }

        return null;
    }

    /**
     * "The Earring Edit" (owner, 2026-12-04): picture tiles for the chosen
     * collections, or the four earring collections when none are chosen.
     */
    protected static function collectionEdit(): array
    {
        $show = (bool) home_content('show_collection_edit');
        $ids = collect(range(1, 6))->map(fn ($n) => (int) home_content('collection_edit_'.$n))->filter()->unique()->values();

        $collections = collect();
        if ($show) {
            $collections = $ids->isNotEmpty()
                ? \App\Models\Collection::active()->whereIn('id', $ids)->get()->sortBy(fn ($c) => $ids->search($c->id))->values()
                : \App\Models\Collection::active()->whereIn('slug', $slugs = ['pearl-edit', 'bridal-festive', 'everyday-earrings', 'party-drops'])->get()
                    ->sortBy(fn ($c) => array_search($c->slug, $slugs, true))->values();
        }

        $earrings = \App\Models\Category::active()->where('slug', 'earrings')->first();

        return [
            'show' => $show && $collections->count() >= 2,
            'eyebrow' => home_content('collection_edit_eyebrow'),
            'title' => home_content('collection_edit_title') ?: 'The Earring Edit',
            'subtitle' => home_content('collection_edit_subtitle'),
            'linkLabel' => home_content('collection_edit_link_label') ?: 'View all',
            'link' => home_content('collection_edit_link') ?: ($earrings ? route('category.show', $earrings) : route('shop')),
            'tiles' => $show && $collections->count() >= 2 ? MenuVisuals::collectionTiles($collections) : [],
        ];
    }
}
