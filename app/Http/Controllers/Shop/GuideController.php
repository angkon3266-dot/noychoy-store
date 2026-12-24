<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Guide;
use App\Support\Seo\Schema;
use Inertia\Inertia;

/** Buying guides: /guides and /guides/{slug} (written in Admin → Guides). */
class GuideController extends Controller
{
    public function index()
    {
        $guides = Guide::published()->inOrder()->get();
        abort_if($guides->isEmpty(), 404);

        $title = 'Jewellery Buying Guides';
        $intro = 'Plain answers to what shoppers in Bangladesh ask before they buy: stones, silver, sizes, prices and care.';

        return Inertia::render('Guides', [
            'pageTitle' => $title,
            'title' => $title,
            'intro' => $intro,
            'guides' => $guides->map(fn (Guide $g) => [
                'title' => $g->title, 'summary' => $g->summary, 'url' => $g->url(),
            ])->values(),
        ])->withViewData([
            'pageTitle' => $title,
            'metaDescription' => $intro,
            'seoHeading' => $title,
            'seoIntro' => $intro,
            'seoGuides' => $guides->map(fn (Guide $g) => ['title' => $g->title, 'url' => $g->url(), 'summary' => $g->summary])->all(),
            'seoBreadcrumbs' => [
                ['name' => 'Home', 'url' => route('home')],
                ['name' => $title, 'url' => route('guides')],
            ],
        ]);
    }

    public function show(string $slug)
    {
        $guide = Guide::with('category')->where('slug', $slug)->firstOrFail();

        // A draft opens only for a signed-in admin, to read it before it is live.
        abort_unless($guide->is_published || auth('web')->check(), 404);

        $cards = $guide->cards();
        $html = $guide->html($cards);
        $seoTitle = $guide->meta_title ?: $guide->title;
        $image = theme_asset($guide->category?->image) ?: ($cards[0]['thumb'] ?? null);
        $others = Guide::published()->whereKeyNot($guide->id)->inOrder()->take(5)->get();
        $links = $others->map(fn (Guide $g) => ['title' => $g->title, 'url' => $g->url(), 'summary' => $g->summary])->values()->all();

        return Inertia::render('Guide', [
            'pageTitle' => $guide->title,
            'seoTitle' => $seoTitle,
            'title' => $guide->title,
            'summary' => $guide->summary,
            'updated' => store_time($guide->updated_at)->format('j F Y'),
            'body' => $html,
            'guidesUrl' => $guide->is_published ? route('guides') : null,
            'shop' => $cards ? [
                'name' => $guide->category->name,
                'url' => route('category.show', $guide->category),
                'products' => array_slice($cards, 0, 4),
            ] : null,
            'others' => $links,
        ])->withViewData([
            'pageTitle' => $seoTitle,
            'metaDescription' => $guide->meta_description ?: $guide->summary,
            'metaRobots' => $guide->is_published ? null : 'noindex, nofollow',
            'ogImage' => $image,
            'seoHeading' => $guide->title,
            'seoIntro' => $guide->summary,
            'seoHtml' => $html,
            'seoItems' => array_slice($cards, 0, 4),
            'seoListName' => $guide->category?->name,
            'seoGuides' => $links,
            'seoArticle' => Schema::article($guide, $image),
            'seoBreadcrumbs' => [
                ['name' => 'Home', 'url' => route('home')],
                ['name' => 'Guides', 'url' => route('guides')],
                ['name' => $guide->title, 'url' => $guide->url()],
            ],
        ]);
    }
}
