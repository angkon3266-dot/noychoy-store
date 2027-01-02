<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Jobs\Meta\SendDeferredBrowserEvent;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CollectionService;
use App\Models\ProductLove;
use App\Services\Meta\MetaTrackingService;
use App\Services\StorefrontFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function __construct(
        protected StorefrontFilters $filters,
        protected MetaTrackingService $tracking,
    ) {}

    public function index(Request $request)
    {
        // The gift finder's answers arrive on its budget links; remember them
        // and let the occasion narrow the grid to its tag.
        \App\Support\GiftProfile::rememberFromRequest($request);
        if ($request->filled('occasion') && ! $request->query('tags')
            && ($tag = \App\Support\GiftProfile::occasionTag(['occasion' => (string) $request->query('occasion')]))) {
            $request->query->set('tags', [$tag]);
        }

        // Shop All leaves out the categories marked "Hide from Shop All". A
        // search still finds their pieces: it asks for one by name.
        $base = $request->filled('q')
            ? Product::published()->search($request->query('q'))
            : Product::inShopAll();

        return $this->renderCatalog(
            $request, $base, 'shop',
            $request->filled('q') ? 'Search: '.$request->query('q') : 'All Jewelry',
            seoTitle: 'Buy Jewelry Online in Bangladesh',
        );
    }

    /** Curated best-sellers — the products you've flagged as bestsellers. */
    public function bestSellers(Request $request)
    {
        $base = Product::inShopAll()->bestsellers()->search($request->query('q'));

        return $this->renderCatalog(
            $request, $base, 'shop', 'Best Sellers',
            seoTitle: 'Best Selling Jewelry in Bangladesh',
        );
    }

    /** Shared Inertia response for the shop / best-sellers / category grids. */
    protected function renderCatalog(
        Request $request,
        Builder $base,
        string $filterKey,
        string $title,
        ?Category $category = null,
        ?string $description = null,
        ?string $seoTitle = null,
        ?array $ownFilters = null,
        ?string $defaultSort = null,
        ?\Illuminate\Database\Eloquent\Model $showFirst = null,
        // The category or collection whose SEO title and description apply.
        ?\Illuminate\Database\Eloquent\Model $seo = null,
    ) {
        $description ??= $category?->description;

        $products = $this->paginate($base, $request, $ownFilters, $defaultSort, $showFirst);
        $cards = \App\Support\Storefront\ProductCardData::collection($products->items());

        // The search-facing title, shared with the React layout so an SPA
        // navigation writes the same <title> the server would have.
        // The page's own "SEO title" (Categories / Collections → edit) wins.
        $resolvedSeoTitle = $seoTitle ?: ($seo?->meta_title ?: \App\Support\Seo\Meta::catalogTitle($title));
        $guides = $category ? \App\Models\Guide::linksFor($category) : [];
        $groups = $ownFilters['groups'] ?? $this->filters->groups($request, clone $base, $filterKey);

        // The card the preload below names: the first one, on the first page,
        // and only when it has the sizes its <img> will ask for.
        $lead = $products->currentPage() === 1 && filled($cards[0]['srcset'] ?? null) ? $cards[0] : null;

        return \Inertia\Inertia::render('Catalog', [
            'pageTitle' => $title,
            'seoTitle' => $resolvedSeoTitle,
            'title' => $title,
            'description' => $description,
            'guides' => $guides,
            'products' => [
                'data' => $cards,
                'links' => $products->linkCollection(),
                'total' => $products->total(),
                'current_page' => $products->currentPage(),
            ],
            'filters' => $groups,
            // The menu, one step down from this page, as pictures above the grid.
            'pictures' => app(\App\Services\PictureFilters::class)->for($request),
            'sort' => $this->sortProp($request, $defaultSort),
            // The page has "Show these first" picks, so its sort menu offers
            // "Featured" — the way back to them after trying another sort.
            'canFeature' => (bool) $showFirst?->firstIds(),
            'searchQuery' => $request->query('q') ?: null,
            // A search that found nothing used to be the end of the visit: one
            // generic line and a "browse all" button. Give it somewhere to go.
            'noResults' => $this->searchRecovery($request, $products->total()),
        ])->withViewData([
            // The visible <h1> stays the plain name; only the <title> carries
            // the market qualifier, because "rings price in bangladesh" is the
            // query and "Rings" is the heading.
            'pageTitle' => $resolvedSeoTitle,
            'metaDescription' => \App\Support\Seo\Meta::catalogDescription(
                $title, $seo?->meta_description ?: $description, $products->total(),
            ),
            // A category with nothing in it is not worth a search result.
            'metaRobots' => $seo && $products->total() === 0 ? 'noindex, follow' : null,
            'seoGuides' => $guides,
            // A category's own picture makes the best sharing card; the shop
            // and best-sellers grids fall back to the shop logo in the layout.
            'ogImage' => $category?->image
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($category->image)
                : ($cards[0]['thumb'] ?? null),
            // Feeds the pre-hydration shell and the ItemList JSON-LD, so the
            // grid's contents are crawlable without running React.
            'seoHeading' => $title,
            'seoIntro' => $description,
            'seoItems' => $cards,
            // The first card's photo is the largest thing a phone paints here,
            // and the browser only learned of it once React had drawn the
            // grid (Lighthouse, 27 Dec 2026: "request is not discoverable in
            // the initial document"). Named exactly as ProductCard.jsx asks
            // for it, or the browser would fetch one size and show another.
            'preloadImage' => $lead['thumb'] ?? null,
            'preloadSrcset' => $lead['srcset'] ?? null,
            'preloadSizes' => \App\Support\Storefront\ProductCardData::SIZES,
            'seoListName' => $title,
            'seoBreadcrumbs' => array_values(array_filter([
                ['name' => 'Home', 'url' => route('home')],
                $category?->parent
                    ? ['name' => $category->parent->name, 'url' => route('category.show', $category->parent->slug)]
                    : null,
                ['name' => $title, 'url' => \App\Support\Seo\Meta::canonical($request)],
            ])),
        ]);
    }

    /**
     * Apply filters + sort to a base query and paginate. A collection with its
     * own sidebar has already worked out which pieces match (CollectionFilters);
     * everything else runs the store-wide filters.
     */
    protected function paginate(Builder $base, Request $request, ?array $ownFilters = null, ?string $defaultSort = null, ?\Illuminate\Database\Eloquent\Model $showFirst = null)
    {
        $query = (clone $base)->with('images', 'approvedReviews', 'category');
        if ($ownFilters !== null) {
            if ($ownFilters['ids'] !== null) {
                $query->whereIn('products.id', $ownFilters['ids'] ?: [0]);
            }
        } else {
            $this->filters->apply($query, $request);
        }
        $this->applySort($query, $request, $defaultSort, $showFirst);

        // Fixed by the admin (Appearance → Catalog). No visitor override.
        $perPage = (int) theme('products_per_page', 20);
        if ($perPage < 1) {
            $perPage = 20;
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * The order a grid opens in when the visitor hasn't picked one: the page's
     * own (a collection's "Default sort"), else the store-wide default
     * (Appearance → Catalog).
     */
    protected function defaultSort(?string $own = null): string
    {
        return $own ?: theme('default_sort', 'new');
    }

    /**
     * Whether this request opens on the owner's "Show these first" picks
     * (Collections / Categories → edit). Only while the shopper has not picked
     * a sort of their own, or has picked "Featured": someone who asked for
     * "Price: low to high" gets exactly that. A search opens on best match.
     */
    protected bool $featuredOn = false;

    /** The sort the page's dropdown shows as chosen. */
    protected function sortProp(Request $request, ?string $defaultSort = null): string
    {
        if ($this->featuredOn) {
            return 'featured';
        }

        $sort = $request->query('sort') ?: $this->defaultSort($defaultSort);

        return $sort === 'featured' ? $this->defaultSort($defaultSort) : $sort;
    }

    protected function applySort($query, Request $request, ?string $defaultSort = null, ?\Illuminate\Database\Eloquent\Model $showFirst = null): void
    {
        $this->featuredOn = false;

        // Visitor's choice wins; otherwise the page's own default, then the store's.
        $sort = $request->query('sort') ?: $this->defaultSort($defaultSort);

        // "Featured" = the owner's picks first, then the page's own default
        // order. One ordered query, so pagination stays honest: the picks land
        // on page 1, never repeat on page 2, and a filter that rules one out
        // simply leaves it out.
        if ($sort === 'featured' || ! $request->query('sort')) {
            $searching = filled($request->query('q')) && ! $request->query('sort');
            if (! $searching && $showFirst && method_exists($showFirst, 'orderShowFirst')) {
                $this->featuredOn = $showFirst->orderShowFirst($query);
            }
            if ($sort === 'featured') {
                $sort = $this->defaultSort($defaultSort);
            }
        }

        // While searching, "best match" is the only sensible default — results
        // used to fall through to "newest", so someone searching "ring" got
        // whatever was added last rather than the rings.
        if (filled($request->query('q')) && ! $request->query('sort')) {
            \App\Support\ProductSearch::orderByRelevance($query, $request->query('q'));
            view()->share('shopSort', 'relevance');

            return;
        }

        // Price sorts go by the listed price — live offer off — as the cards print it.
        match ($sort) {
            'price_asc' => $query->orderByRaw(offer_pricing()->listedPriceSql().' asc'),
            'price_desc' => $query->orderByRaw(offer_pricing()->listedPriceSql().' desc'),
            'name' => $query->orderBy('name'),
            'popular' => $query->orderByDesc('views'),
            // Real units sold (cancelled/returned/deleted orders excluded) —
            // distinct from the curated is_bestseller flag.
            'best_selling' => $query->orderByDesc(
                \App\Models\OrderItem::query()
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->whereNull('orders.deleted_at')
                    ->whereNotIn('orders.status', \App\Models\Order::NOT_SALES)
                    ->whereColumn('order_items.product_id', 'products.id')
                    ->selectRaw('COALESCE(SUM(order_items.quantity), 0)')
            ),
            default => $query->latest(),   // 'new'
        };

        // Let the catalog view reflect the effective sort in its dropdown.
        view()->share('shopSort', $this->featuredOn ? 'featured' : $sort);
    }

    /**
     * What to show when a search matched nothing.
     *
     * Three ladders down, in order of how close they are to what was asked
     * for: the same words spelled the way the catalogue spells them, then any
     * ONE of the words instead of all of them, then simply what sells. Null
     * when there is nothing to recover from.
     */
    protected function searchRecovery(Request $request, int $total): ?array
    {
        $term = $request->query('q');

        if ($total > 0 || blank($term)) {
            return null;
        }

        $suggestion = \App\Support\ProductSearch::didYouMean($term);

        // "Any word" rather than "every word" — someone who typed one word too
        // many still gets the pieces that match the rest.
        $nearest = Product::published()
            ->searchLoosely($term)
            ->with('images', 'approvedReviews', 'category')
            ->take(4)->get();

        $nearest = \App\Support\ProductSearch::orderByRelevance(
            Product::published()->whereIn('id', $nearest->pluck('id')), $term
        )->with('images', 'approvedReviews', 'category')->get();

        $popular = collect();

        if ($nearest->isEmpty()) {
            $popular = Product::published()->bestsellers()
                ->with('images', 'approvedReviews', 'category')->take(4)->get();

            // A shop that has not flagged any bestsellers yet would otherwise
            // show a bare page — which is the dead end this whole block exists
            // to remove. Anything real beats nothing.
            if ($popular->isEmpty()) {
                $popular = Product::published()
                    ->with('images', 'approvedReviews', 'category')
                    ->latest()->take(4)->get();
            }
        }

        return [
            'term' => $term,
            'didYouMean' => $suggestion,
            'didYouMeanUrl' => $suggestion ? route('shop', ['q' => $suggestion]) : null,
            'nearest' => \App\Support\Storefront\ProductCardData::collection($nearest),
            'popular' => \App\Support\Storefront\ProductCardData::collection($popular),
        ];
    }

    /** JSON type-ahead suggestions for the header search box. */
    public function suggest(Request $request)
    {
        $term = trim((string) $request->query('q'));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $products = Product::published()
            ->search($term)
            ->with('images', 'approvedReviews', 'category')
            ->take(6)
            ->get();

        return response()->json($products->map(fn ($p) => [
            'name' => $p->name,
            // As the card and the product page list it, live offer off.
            'price' => money(offer_pricing()->priceFor($p)),
            'thumb' => $p->thumbnail,
            'url' => route('product.show', $p),
        ]));
    }

    public function category(Request $request, Category $category)
    {
        abort_unless($category->is_active, 404);

        // One page, one address: the printed one.
        if ($category->isPrebook()) {
            return redirect()->route('pre-book', $request->query(), 301, ['Cache-Control' => 'no-store']);
        }

        return $this->categoryPage($request, $category);
    }

    /**
     * /pre-book, the address on the printed thank-you card. It must never be a
     * dead end: with the category hidden, the shop opens instead.
     */
    public function preBook(Request $request)
    {
        $category = Category::active()->firstWhere('slug', Category::PREBOOK);

        return $category
            ? $this->categoryPage($request, $category)
            : redirect()->route('shop', [], 302, ['Cache-Control' => 'no-store']);
    }

    protected function categoryPage(Request $request, Category $category)
    {
        $base = $category->shopQuery()->search($request->query('q'));

        // Its own sidebar when the owner has given it one (Categories → edit →
        // Shopper filters) — Earrings filters by its collections that way.
        $own = app(\App\Services\CollectionFilters::class);

        return $this->renderCatalog(
            $request, $base, 'category:'.$category->id, $category->name, $category,
            ownFilters: $own->active($category) ? $own->resolve($category, $base, $request) : null,
            // Categories → edit → Show these first.
            showFirst: $category,
            seo: $category,
        );
    }

    /**
     * A collection page. Reuses the catalog grid wholesale — a collection is
     * just a different way of choosing which products are in the base query.
     */
    public function collection(Request $request, \App\Models\Collection $collection, CollectionService $collections)
    {
        if (! $collection->is_active) {
            $into = \App\Models\Collection::active()
                ->firstWhere('slug', config('seo.merged_collections')[$collection->slug] ?? '');
            abort_unless($into, 404);

            return redirect()->route('collection.show', $into, 301, ['Cache-Control' => 'no-store']);
        }

        $base = $collections->query($collection)->search($request->query('q'));

        // Its own sidebar, when the owner has given it one (Collections → edit
        // → Shopper filters); otherwise the store-wide filters, as before.
        $own = app(\App\Services\CollectionFilters::class);

        return $this->renderCatalog(
            $request,
            $base,
            'collection:'.$collection->id,
            $collection->name,
            null,
            $collection->description,
            ownFilters: $own->active($collection) ? $own->resolve($collection, $base, $request) : null,
            // Collections → edit → Default sort (Premium opens best-selling first).
            defaultSort: $collection->sort,
            // Collections → edit → Show these first.
            showFirst: $collection,
            seo: $collection,
        );
    }

    public function show(Request $request, Product $product)
    {
        // A product taken down — drafted or archived — still has links out
        // there: ad site links, old posts, shared chats. In the first week of
        // Oct 2026 shoppers followed them into an error page 150+ times, most
        // from paid Facebook ads. Send them on, keeping the ad's tracking so
        // the visit is still credited to it.
        //
        // Permanent (301), so Google drops the old address and hands its
        // ranking on; as a 302 it kept 46 dead products (Dec 2026). A draft
        // can still come back, so no browser may remember the move.
        //
        // To pieces like it (owner, 17 Dec 2026): its own category, with a
        // line saying why — someone who tapped an ad for a ring wants rings,
        // and the whole shop was a page of everything. The whole shop only
        // when its categories have nothing on sale.
        if ($product->trashed() || $product->status !== 'published') {
            $tracking = array_filter(
                $request->query(),
                fn ($value, $key) => is_string($value) && (str_starts_with($key, 'utm_') || in_array($key, ['fbclid', 'gclid', 'ttclid'], true)),
                ARRAY_FILTER_USE_BOTH,
            );

            $similar = collect([$product->category])->merge($product->categories)
                ->filter(fn ($c) => $c && $c->is_active)
                ->unique('id')
                ->first(fn (Category $c) => $c->shopQuery()->exists());

            if (! $similar) {
                return redirect()->route('shop', $tracking, 301, ['Cache-Control' => 'no-store']);
            }

            return redirect()->route('category.show', ['category' => $similar->slug] + $tracking, 301, ['Cache-Control' => 'no-store'])
                ->with('success', "That piece isn't available right now. Here are more {$similar->name} you may like.");
        }

        $product->load(['images', 'variants' => fn ($q) => $q->where('is_active', true), 'category', 'categories', 'approvedReviews']);

        // Count a view once per session per product — avoids a DB write on every
        // refresh and stops bots/reloads skewing the "popular" sort.
        $viewed = (array) session('viewed_products', []);
        if (! in_array($product->id, $viewed, true)) {
            // Query-builder increment: no model events (won't bust the homepage
            // cache or trigger the Meta sync observer for a mere view count).
            Product::whereKey($product->id)->increment('views');
            session()->put('viewed_products', array_slice([...$viewed, $product->id], -100));
        }

        // "Frequently bought together": real co-purchase pairs from past orders,
        // falling back to manual cross-sells, then same-category products.
        $crossSells = $this->frequentlyBoughtTogether($product);
        $upsells = $product->upsells();

        // Love reaction state for this visitor.
        $lovesCount = (int) $product->loves_count;
        $loved = false;
        if ($token = $request->cookie('visitor_token')) {
            $loved = ProductLove::where('product_id', $product->id)->where('visitor_token', $token)->exists();
        }

        // "You may also like": the admin's picks lead, then relevance fill to 5.
        $related = $this->fillRelated($product, $upsells, 5);

        // Track recently viewed (session, max 8).
        $recent = collect(session('recently_viewed', []))
            ->reject(fn ($id) => $id === $product->id)
            ->prepend($product->id)
            ->take(8)->values()->all();
        session(['recently_viewed' => $recent]);

        // ViewContent — fire server-side (CAPI) and hand the SAME event id to the
        // React page so the browser Pixel dedups against it. content_ids match
        // the catalog retailer_id via meta_content_id().
        //
        // Sent after the response is flushed, not before the controller returns:
        // this is a POST to graph.facebook.com and it used to sit ahead of the
        // HTML on every single product view. Same move, and the same reason, as
        // TrackVisit's pageview insert. The browser signals are snapshotted here
        // so the payload cannot depend on how much of the request is still
        // standing by the time the callback runs. The event id itself stays
        // synchronous — the page below needs it for Pixel dedup.
        //
        // On the first page of a visit it waits a few seconds in the queue
        // instead, for the IPv6 address the browser is about to report
        // (SendDeferredBrowserEvent explains why).
        $vcEventId = MetaTrackingService::newEventId('ViewContent');
        $vcUser = $this->trackingUser($request);
        $vcContext = MetaTrackingService::captureClientContext();
        SendDeferredBrowserEvent::sendOrDefer('ViewContent', $vcEventId, $vcUser, $vcContext, $product);

        // The live offer this piece lists under (App\Support\OfferPricing). The
        // page takes it off every price it prints and strikes the regular one
        // through; `price` below stays the regular unit the cart line carries.
        $offer = offer_pricing()->offerFor($product);

        // Shared Alpine config for the product page (built once, used by every template).
        $pp = [
            'id' => $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'compare' => (float) $product->compare_at_price,
            'offer' => $offer ? [
                'percent' => (float) $offer->percent,
                'label' => $offer->badge_label ?: $offer->title,
            ] : null,
            'hasVariants' => (bool) $product->has_variants,
            // The whole piece is a pre-order; `variants.*.preorder` is one choice.
            'preorder' => $product->isPreorder(),
            'image' => $product->images->first()?->url ?? '',
            'attributes' => $product->options ?? [],   // [{name, values:[]}]
            'variants' => $product->variants->map(fn ($v) => [
                'id' => $v->id,
                'attrs' => $v->attributes ?? [],
                'price' => (float) ($v->price ?? $product->price),
                'compare' => (float) $v->compare_at_price,
                // Can be bought: on the shelf, or on pre-order.
                // Boolean only. The UI never shows a per-variant count, and
                // the exact number is competitor-readable inventory. PlaceOrder
                // re-validates the real quantity server-side, so a client that
                // no longer knows it cannot over-order.
                'inStock' => $product->canBuyVariant($v),
                'preorder' => $product->isPreorderFor($v),
                // Variation photo — the gallery jumps to it when this variant is picked.
                'image' => $v->image_id ? $product->images->firstWhere('id', $v->image_id)?->url : null,
            ])->values(),
            // The pre-order-only ones too; the page counts those only for a pre-order.
            'offers' => $product->allOfferTiers(),
        ];

        // "Recently viewed" strip (was computed inline in the Blade partial).
        $recentlyViewed = collect();
        if (theme('show_recently_viewed')) {
            $recentIds = collect(session('recently_viewed', []))->reject(fn ($id) => $id === $product->id)->take(4);
            if ($recentIds->isNotEmpty()) {
                $recentlyViewed = Product::published()->whereIn('id', $recentIds)
                    // category: the card asks isPreorder(), which reads it.
                    ->with('images', 'approvedReviews', 'category')->get()
                    ->sortBy(fn ($p) => $recentIds->search($p->id))->values();
            }
        }

        // One React product page replaces the Blade template variants
        // (showcase/classic/minimal/luxe/sticky) — a superset of showcase.
        return \Inertia\Inertia::render('Product', [
            'pageTitle' => $product->meta_title ?: $product->name,
            'seoTitle' => \App\Support\Seo\Meta::productTitle($product),
        ] + \App\Support\Storefront\ProductPageData::make(
            $product, $related, $crossSells, $pp, $lovesCount, $loved, $vcEventId, $recentlyViewed,
        ))->withViewData([
            // Falls back to "<name>" (plus config('seo.title_qualifier'), if
            // one is set) when the admin has not written a meta title, which
            // is most products.
            'pageTitle' => \App\Support\Seo\Meta::productTitle($product),
            'product' => $product,
            // "You may also like", server-rendered into the pre-hydration shell
            // so a crawler following this product has somewhere to go next.
            'seoItems' => $related instanceof \Illuminate\Support\Collection
                ? $related->map(fn ($p) => [
                    'url' => route('product.show', $p),
                    'name' => $p->name,
                ])->all()
                : [],
            // The main product photo is the LCP element here.
            'preloadImage' => $mainImage = $product->images->first()?->url,
            // The gallery's own srcset, so the photo preloaded is the one used.
            'preloadSrcset' => image_srcset($mainImage),
            'preloadSizes' => '(min-width: 1024px) 50vw, 100vw',
        ]);
    }

    /**
     * The "Choose" pop-up: a piece's options, each variant's listed price and
     * stock, as JSON (QuickPickData). Not a product view — no view count, no
     * ViewContent, no recently-viewed entry — only what adding it needs. Never
     * cached: a member sees her own price here.
     */
    public function options(Product $product)
    {
        abort_unless($product->status === 'published', 404);

        return response()->json(\App\Support\Storefront\QuickPickData::make($product))
            ->header('Cache-Control', 'no-store, private')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache')
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Identifiable fields for CAPI user_data, taken from the logged-in customer
     * when present. Hashing happens inside MetaTrackingService; guests just yield
     * an empty array (IP / user-agent / fbp still provide match quality).
     *
     * @return array<string,?string>
     */
    protected function trackingUser(Request $request): array
    {
        return $this->tracking->customerMatchData(
            $request->user('customer') ?? auth('customer')->user(),
        );
    }

    /**
     * Products most often purchased in the same orders as $product.
     * Falls back to the admin's manual cross-sells, then same-category items.
     */
    /**
     * Top a recommendation row up to $limit with genuinely relevant products,
     * so the row is never short (or empty) when the admin hasn't picked enough.
     *
     * Tiers, best first: same category → shares a tag → most viewed. Each tier
     * is ordered by a day-stable pseudo-random key, so the row looks freshly
     * mixed and rotates daily without reshuffling on every refresh.
     */
    protected function fillRelated(Product $product, \Illuminate\Support\Collection $picked, int $limit = 5): \Illuminate\Support\Collection
    {
        $picked = $picked->take($limit)->values();
        if ($picked->count() >= $limit) {
            return $picked;
        }

        $exclude = $picked->pluck('id')->push($product->id)->all();
        $tags = collect($product->tag_list ?? [])->filter()->take(5);
        $seed = now()->toDateString().'|'.$product->id;

        $tiers = [
            fn () => Product::published()->where('category_id', $product->category_id),
            fn () => $tags->isEmpty() ? null : Product::published()->where(function ($q) use ($tags) {
                foreach ($tags as $t) {
                    $q->orWhere('tags', 'like', '%'.$t.'%');
                }
            }),
            fn () => Product::published()->orderByDesc('views'),
        ];

        foreach ($tiers as $makeQuery) {
            if ($picked->count() >= $limit) {
                break;
            }
            $query = $makeQuery();
            if (! $query) {
                continue;
            }

            // Ids first, then hydrate only the winners. This used to pull 24
            // full products with their images and approved reviews per tier —
            // and run twice per page view — to keep three to five of them. The
            // crc32 shuffle only ever needed the id.
            $need = max(0, $limit - $picked->count());

            $ids = $query->whereNotIn('id', $exclude)
                ->take(24)->pluck('id')
                ->sortBy(fn ($id) => crc32($seed.'|'.$id))
                ->take($need)
                ->values();

            $pool = $ids->isEmpty() ? collect() : Product::whereIn('id', $ids)
                ->with('images', 'approvedReviews', 'category')->get()
                ->sortBy(fn ($p) => $ids->search($p->id))
                ->values();

            $picked = $picked->concat($pool);
            $exclude = array_merge($exclude, $pool->pluck('id')->all());
        }

        return $picked->values();
    }

    /**
     * Companions for the bundle. The block shows this product plus these, so
     * the default of 3 keeps the whole "frequently bought together" row at 4
     * items — past that the checkboxes stop reading as one buyable bundle.
     */
    protected function frequentlyBoughtTogether(Product $product, int $limit = 3): \Illuminate\Support\Collection
    {
        // Shared with the cart, and capped: scanning every order line a
        // product ever appeared in made the best-selling piece the slowest
        // page, degrading as it sold more.
        $ids = \App\Support\CoPurchase::idsFor([$product->id], [], $limit);

        // The admin's manual cross-sells lead (they're a deliberate choice),
        // then real co-purchase pairs, then relevance fill — always $limit items.
        $picked = $product->crossSells();

        if ($ids->isNotEmpty()) {
            $chosen = $picked->pluck('id')->all();
            $coPurchased = Product::published()->whereIn('id', $ids)->whereNotIn('id', $chosen)
                ->with('images', 'approvedReviews', 'category')->get()
                ->sortBy(fn ($p) => $ids->search($p->id))->values();
            $picked = $picked->concat($coPurchased);
        }

        return $this->fillRelated($product, $picked, $limit);
    }
}
