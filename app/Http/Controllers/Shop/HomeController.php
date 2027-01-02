<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Cache key for the homepage id-plan (bumped on product/category/appearance saves). */
    public const CACHE_KEY = 'home.plan.v2';

    /** Cache prefix for the homepage builder's unsaved live-preview drafts. */
    public const PREVIEW_KEY = 'home.preview.';

    public function index(Request $request)
    {
        // The homepage builder's live preview (Admin → Appearance → Homepage):
        // an unsaved draft, opened only by the admin who made it. Everything
        // below reads home_content(), which then reads the draft.
        app()->forgetInstance('home_content.preview');   // a draft never outlives its own request
        $preview = false;
        if (filled($token = $request->query('home_preview')) && auth('web')->check()) {
            $draft = \Illuminate\Support\Facades\Cache::get(self::PREVIEW_KEY.$token);
            if (is_array($draft) && ($draft['user'] ?? null) === auth('web')->id()) {
                app()->instance('home_content.preview', $draft['home']);
                $preview = true;
                $previewTemplate = $draft['template'] ?? null;
            }
        }

        // The expensive part of the homepage is DECIDING what to show (several
        // product queries incl. a SUM over order_items for auto-bestsellers).
        // We cache that decision as plain ids — the app's cache store refuses to
        // serialize objects (cache.serializable_classes = false) — then hydrate
        // everything with one indexed whereIn query, so prices/stock stay live.
        $buildPlan = function () {
            $sectionBlocks = collect(\App\Support\HomeLayout::withIds(home_content('sections') ?? []))
                ->filter(fn ($b) => ($b['enabled'] ?? true) && filled($b['type'] ?? null))
                ->map(function ($b) {
                    if (in_array($b['type'], ['product_carousel', 'banner_carousel'], true)) {
                        $b['product_ids'] = $this->sourceProductIds($b['source'] ?? 'new', $b['category_id'] ?? null, (int) ($b['limit'] ?? 10));
                    }

                    return $b;
                })->values()->all();

            // Each product section takes its products from wherever the owner
            // pointed it in Admin → Appearance → Homepage; "auto" is what the
            // section always did.
            return [
                'featured' => $this->sectionProductIds('featured', fn ($n) => Product::inShopAll()->featured()->latest()->take($n)->pluck('id')->all()),
                'new' => $this->sectionProductIds('new', fn ($n) => Product::inShopAll()->latest()->take($n)->pluck('id')->all()),
                'best' => $this->sectionProductIds('best', fn ($n) => $this->bestSellerIds($n)),
                // The collection spotlight's own row; "auto" there is newest first.
                'spotlight' => home_content('show_spotlight')
                    ? $this->sectionProductIds('spotlight', fn ($n) => Product::inShopAll()->latest()->take($n)->pluck('id')->all())
                    : [],
                // The hero band's product cards (when it shows products).
                'hero' => home_content('hero_mode') === 'products' ? $this->heroProductIds() : [],
                'featured_lead' => home_content('featured_lead_mode') === 'product'
                    ? ((int) home_content('featured_lead_product_id') ?: null) : null,
                'sections' => $sectionBlocks,
            ];
        };
        // A preview decides from the draft every time; the shared plan cache
        // only ever holds the saved homepage.
        $plan = $preview ? $buildPlan() : \Illuminate\Support\Facades\Cache::remember(self::CACHE_KEY, 600, $buildPlan);

        // Per-visitor rows — decided OUTSIDE the shared plan cache (they come
        // from this session's history, loves and gift-finder answers), but
        // hydrated in the same single query as everything else.
        // A piece from a category kept off the homepage is not brought back by
        // having been looked at.
        $recentIds = \App\Support\Storefront\Recommendations::recentlyViewedIds(30);
        $shown = $recentIds ? Product::inShopAll()->whereIn('id', $recentIds)->pluck('id')->flip() : collect();
        $recentIds = collect($recentIds)->filter(fn ($id) => $shown->has($id))->take(8)->values()->all();
        $pickedIds = \App\Support\Storefront\Recommendations::pickedForYouIds(8, $recentIds);

        // One query hydrates every product used anywhere on the page.
        $with = ['images', 'approvedReviews', 'category'];
        $allIds = collect([$plan['featured'], $plan['new'], $plan['best'], $plan['spotlight'] ?? [], $plan['hero'] ?? [], [$plan['featured_lead'] ?? null], $recentIds, $pickedIds])
            ->flatten()
            ->merge(collect($plan['sections'])->pluck('product_ids')->flatten())
            ->filter()->unique()->values();
        $pool = Product::published()->with($with)->whereIn('id', $allIds)->get()->keyBy('id');
        $pick = fn (array $ids) => collect($ids)->map(fn ($id) => $pool->get($id))->filter()->values();

        $featured = $pick($plan['featured']);
        $featuredLead = ($plan['featured_lead'] ?? null) ? $pool->get($plan['featured_lead']) : null;
        $newArrivals = $pick($plan['new']);
        $bestSellers = $pick($plan['best']);
        $recentlyViewed = $pick($recentIds);
        $pickedForYou = $pick($pickedIds);
        $spotlight = $pick($plan['spotlight'] ?? []);
        $heroProducts = $pick($plan['hero'] ?? []);

        // Category scroller — admin-chosen categories in order, else auto (top parents).
        $scrollerIds = collect(home_content('category_scroller_ids') ?? [])->map(fn ($i) => (int) $i)->filter();
        $categories = $scrollerIds->isNotEmpty()
            ? Category::active()->whereIn('id', $scrollerIds)->get()
                ->sortBy(fn ($c) => $scrollerIds->search($c->id))->values()
            : Category::active()->whereNull('parent_id')->orderBy('position')->take(10)->get();

        // Custom section blocks: hydrate products + video meta from the plan.
        $sections = collect($plan['sections'])->map(function ($b) use ($pick) {
            if (isset($b['product_ids'])) {
                $b['products'] = $pick($b['product_ids']);
            }
            if ($b['type'] === 'reviews') {
                $ids = collect($b['review_ids'] ?? [])->map(fn ($i) => (int) $i)->filter()->values();
                $b['reviews'] = $ids->isEmpty() ? collect() : \App\Models\Review::approved()
                    ->with('product:id,name,slug')->whereIn('id', $ids)->get()
                    ->sortBy(fn ($r) => $ids->search($r->id))->values();
            }
            if ($b['type'] === 'video') {
                $b['videos'] = collect($b['videos'] ?? [])
                    ->map(fn ($v) => ['title' => $v['title'] ?? '', 'meta' => video_meta($v['url'] ?? '')])
                    ->filter(fn ($v) => $v['meta'] !== null)->values();
            }

            return $b;
        })->values();

        // Logged-in admins can preview any template via ?preview_home=KEY without saving it,
        // and the builder's live preview shows the design picked in the form.
        $key = theme('homepage_template');
        if ($preview && config('theme.homepage_templates.'.($previewTemplate ?? ''))) {
            $key = $previewTemplate;
        }
        if ($request->filled('preview_home') && auth('web')->check()
            && config('theme.homepage_templates.'.$request->query('preview_home'))) {
            $key = $request->query('preview_home');
        }

        // The live "couture" design is served by the React homepage; other
        // template choices keep their Blade views until they are ported.
        //
        // Decided on the template NAME, via HomePage::isReact(), which
        // HandleInertiaRequests calls too. It used to be decided by comparing a
        // resolved view name — after falling back when the file was missing —
        // which meant the React homepage hung off the existence of a Blade file
        // it never renders, and deleting that file would have quietly served
        // the old Blade homepage instead.
        if (\App\Support\HomePage::isReact($key)) {
            $data = \App\Support\Storefront\HomePageData::make(
                $featured, $newArrivals, $bestSellers, $categories, $sections, $recentlyViewed, $pickedForYou, $featuredLead, $spotlight, $heroProducts,
            );

            // First hero slide is the LCP element on almost every home visit.
            // For a video slide that is its poster (HomePageData::heroSlides),
            // which a phone shows on its own and a desktop shows first.
            $lcp = collect($data['hero']['slides'] ?? [])->first();
            $lcpImage = $lcp['image'] ?? null;
            // The same srcset and sizes as the <img> Home.jsx renders for the
            // slide, or the browser preloads one width and paints another.
            $lcpSrcset = ($lcpImage && ($lcp['image900'] ?? null))
                ? collect([
                    (($lcp['video']['type'] ?? null) === 'file' && ($lcp['image450'] ?? null)) ? $lcp['image450'].' 450w' : null,
                    $lcp['image900'].' 900w',
                    $lcpImage.' 1600w',
                ])->filter()->implode(', ')
                : null;
            $lcpSizes = '(min-width: 1024px) 58vw, 100vw';
            // Product cards in the band: the first card's photo instead, at
            // the srcset and sizes HeroProductCard asks for. (The Editorial
            // design keeps its slides.)
            // Signature shows the first slide in its photo panel: half the
            // width on a computer, the full width on a phone.
            if ($key === 'signature') {
                $lcpSizes = '(min-width: 1024px) 50vw, 100vw';
            }
            if (($data['hero']['mode'] ?? null) === 'products' && ! in_array($key, ['editorial', 'signature'], true) && ($card = $data['hero']['cards'][0] ?? null)) {
                $lcpImage = $card['thumb450'] ?: $card['thumb'];
                $lcpSrcset = $card['srcset'];
                $lcpSizes = '(min-width: 1536px) 470px, (min-width: 1024px) 420px, (min-width: 640px) 360px, 300px';
            }

            $page = \Inertia\Inertia::render('Home', $data + [
                'seoTitle' => home_content('seo_title'),
                'preview' => $preview,
                // Which React design lays the page out (couture | editorial).
                'template' => $key,
            ])->withViewData([
                // A preview is the owner looking at a draft: no Pixel, no
                // Google tag, no push prompt, no chat — nothing reaches Meta.
                'noTracking' => $preview,
                // Default in config/home.php, overridable in Admin → Appearance
                // → Homepage content (a field that until now was silently
                // discarded on save).
                'pageTitle' => home_content('seo_title'),
                'metaDescription' => home_content('seo_description') ?: home_content('hero_subtitle'),
                // Featured products, server-rendered into the pre-hydration
                // shell: the homepage is where crawl depth is decided, and it
                // previously linked to nothing without JavaScript.
                'seoHeading' => home_content('hero_heading') ?: store_name(),
                'seoItems' => collect($featured)->take(12)->map(fn ($p) => [
                    'url' => route('product.show', $p),
                    'name' => $p->name,
                ])->all(),
                'seoListName' => 'Featured jewelry',
                'preloadImage' => $lcpImage,
                'preloadSrcset' => $lcpSrcset,
                'preloadSizes' => $lcpSizes,
            ]);

            if (! $preview) {
                return $page;
            }

            // Never cached by LiteSpeed or the browser: a draft is private.
            return $page->toResponse($request)
                ->header('Cache-Control', 'no-store, private')
                ->header('X-LiteSpeed-Cache-Control', 'no-cache')
                ->header('X-Robots-Tag', 'noindex');
        }

        $view = config('theme.homepage_templates.'.$key.'.view');

        if (! $view || ! view()->exists($view)) {
            $view = 'shop.templates.home.storefront';
        }

        // Highlighted categories (large editorial tiles), in the admin-chosen
        // order. Only the Blade templates render these — computing them above
        // cost the React homepage a query it never used.
        $highlightIds = collect(home_content('highlight_category_ids') ?? [])->map(fn ($i) => (int) $i)->filter();
        $highlightCategories = $highlightIds->isEmpty() ? collect() : Category::whereIn('id', $highlightIds)->get()
            ->sortBy(fn ($c) => $highlightIds->search($c->id))->values();

        return view($view, compact(
            'featured', 'newArrivals', 'bestSellers', 'categories', 'highlightCategories', 'sections'
        ));
    }

    /**
     * The ordered product ids for one of the homepage's product sections
     * ("featured", "best", "new"), from the source chosen for it in the admin:
     * hand-picked products, a collection, a category, or its automatic rule.
     *
     * A category hidden from the homepage (Product::scopeInShopAll) stays out
     * of every one of these, except where the owner points the section at that
     * very category or ticks the piece by hand: that is asking for it.
     */
    protected function sectionProductIds(string $key, \Closure $auto): array
    {
        $limit = max(1, min(24, (int) (home_content($key.'_limit') ?: 8)));

        return match (home_content($key.'_source') ?: 'auto') {
            'products' => collect(home_content($key.'_product_ids') ?? [])
                ->map(fn ($id) => (int) $id)->filter()->unique()->take($limit)->values()->all(),
            'collection' => ($collection = \App\Models\Collection::active()->find((int) home_content($key.'_collection_id')))
                ? app(\App\Services\CollectionService::class)->query($collection)->inShopAll()
                    ->orderByDesc('products.created_at')->take($limit)->pluck('products.id')->all()
                : [],
            'category' => $this->sourceProductIds('category', (int) home_content($key.'_category_id') ?: null, $limit),
            default => $auto($limit),
        };
    }

    /** Most cards the hero band shows (owner, 2026-12-05: "max 15 card"). */
    public const HERO_MAX = 15;

    /**
     * The hero band's product cards, in order, from the source chosen in
     * Admin → Appearance → Homepage → Hero: best sellers (auto), a tag, a
     * category, a collection, or hand-picked products. At most 15.
     */
    protected function heroProductIds(): array
    {
        $limit = max(1, min(self::HERO_MAX, (int) (home_content('hero_limit') ?: 12)));
        // Only pieces with a picture: a card without one would be a grey box
        // at the very top of the page.
        $withPicture = fn ($q) => $q->whereHas('images');

        $ids = match (home_content('hero_source') ?: 'auto') {
            'products' => collect(home_content('hero_product_ids') ?? [])
                ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all(),
            'collection' => ($collection = \App\Models\Collection::active()->find((int) home_content('hero_collection_id')))
                ? app(\App\Services\CollectionService::class)->query($collection)->inShopAll()
                    ->orderByDesc('products.created_at')->take(self::HERO_MAX * 2)->pluck('products.id')->all()
                : [],
            'category' => ($cat = (int) home_content('hero_category_id'))
                ? $this->categoryPool($cat)->tap($withPicture)
                    ->where(fn ($w) => $w->where('category_id', $cat)
                        ->orWhereHas('categories', fn ($c) => $c->where('categories.id', $cat)))
                    ->latest()->take($limit)->pluck('id')->all()
                : [],
            'tag' => $this->taggedProductIds((string) home_content('hero_tag'), $limit),
            default => $this->bestSellerIds(self::HERO_MAX * 2),
        };

        if (! $ids) {
            return [];
        }

        // Keep the chosen order; drop anything unpublished or without a picture.
        $ok = Product::published()->tap($withPicture)->whereIn('id', $ids)->pluck('id')->flip();

        return collect($ids)->filter(fn ($id) => $ok->has($id))->take($limit)->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Published products carrying a tag (tags are a comma-separated list on
     * the product), newest first. Matched whole and case-blind, so "gold"
     * does not also pick up "rose-gold".
     */
    protected function taggedProductIds(string $tag, int $limit): array
    {
        $tag = mb_strtolower(trim($tag));
        if ($tag === '') {
            return [];
        }

        return Product::inShopAll()
            ->where('tags', 'like', '%'.addcslashes($tag, '%_\\').'%')
            ->latest()->get(['id', 'tags'])
            ->filter(fn ($p) => in_array($tag, array_map('mb_strtolower', $p->tag_list), true))
            ->take($limit)->pluck('id')->all();
    }

    /** What a section pointed at one category picks from. */
    protected function categoryPool(int $categoryId): \Illuminate\Database\Eloquent\Builder
    {
        return in_array($categoryId, Category::hiddenFromShopIds(), true) ? Product::published() : Product::inShopAll();
    }

    /** Resolve a builder block's product source keyword to an ordered id list. */
    protected function sourceProductIds(string $source, $categoryId, int $limit): array
    {
        $limit = max(1, min(20, $limit));

        return match ($source) {
            'best' => $this->bestSellerIds($limit),
            'featured' => Product::inShopAll()->featured()->latest()->take($limit)->pluck('id')->all(),
            'category' => $categoryId
                ? $this->categoryPool((int) $categoryId)
                    ->where(fn ($w) => $w->where('category_id', $categoryId)
                        ->orWhereHas('categories', fn ($c) => $c->where('categories.id', $categoryId)))
                    ->latest()->take($limit)->pluck('id')->all()
                : [],
            default => Product::inShopAll()->latest()->take($limit)->pluck('id')->all(), // new
        };
    }

    /**
     * Best sellers: admin-flagged products first, then the top auto-sellers
     * (by units sold), finally newest published products to fill the row.
     */
    protected function bestSellerIds(int $limit): array
    {
        $best = Product::inShopAll()->bestsellers()->latest()->take($limit)->pluck('id');

        if ($best->count() < $limit) {
            $topIds = OrderItem::query()
                ->whereHas('order', fn ($q) => $q->whereNotIn('status', \App\Models\Order::NOT_SALES))
                ->whereNotNull('product_id')
                ->select('product_id', DB::raw('SUM(quantity) as q'))
                ->groupBy('product_id')->orderByDesc('q')
                ->pluck('product_id')
                ->reject(fn ($id) => $best->contains($id));

            if ($topIds->isNotEmpty()) {
                // Keep only ids that may show here, preserving sales order. Cut
                // to length after that, or a clearance piece that sold well
                // would cost the next best seller its place.
                $shown = Product::inShopAll()->whereIn('id', $topIds)->pluck('id')->flip();
                $best = $best->concat($topIds->filter(fn ($id) => $shown->has($id))->take($limit - $best->count()));
            }
        }

        if ($best->count() < $limit) {
            $fill = Product::inShopAll()->whereNotIn('id', $best)->latest()
                ->take($limit - $best->count())->pluck('id');
            $best = $best->concat($fill);
        }

        return $best->take($limit)->map(fn ($id) => (int) $id)->values()->all();
    }
}
