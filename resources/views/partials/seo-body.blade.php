{{--
    The pre-hydration shell: real HTML, rendered inside <div id="app">.

    Why this exists. The storefront's browsing pages are React over Inertia, so
    the document that came off the server was a JSON blob and an empty div —
    literally zero <h1> elements and zero <a href> on a product page. Everything
    a crawler is supposed to read (the heading, the copy, the price, the links
    to the other 130 pages) existed only after JavaScript ran.

    Google will render JavaScript, eventually and inconsistently. Bing largely
    will not, and the AI answer engines that increasingly sit between a shopper
    and a shop do not render at all. A site with no server-rendered links also
    has no crawlable link graph, so internal linking — the main thing that
    tells Google which of 100 products matter — was doing nothing.

    React replaces this the moment it mounts (createRoot().render() clears the
    container), so it is a genuine fallback and not hidden text: no cloaking,
    the crawler and a JS-less visitor see exactly the same thing. On a slow
    Bangladeshi mobile connection it also means the page shows its heading,
    price and links while the bundle is still downloading, instead of the blank
    white screen it showed before.

    Server-side rendering the real React tree would be better still, but it
    needs a Node process the shared host does not have. This is the honest
    version of that, at no runtime cost.
--}}
@php
    use Illuminate\Support\Str;

    $isProductPage = isset($product)
        && $product instanceof \App\Models\Product
        && request()->routeIs('product.show');

    $heading = $seoHeading ?? ($isProductPage ? $product->name : ($pageTitle ?? store_name()));

    // Top-level categories, cached — the crawlable spine of the site, present
    // on every page so no product is more than two hops from the homepage.
    $seoNav = \Illuminate\Support\Facades\Cache::remember('seo.nav.categories.v2', 3600, function () {
        // Not the empty ones: a link is a vote, and theirs are noindex pages.
        return \App\Models\Category::active()
            ->whereNull('parent_id')
            ->orderBy('position')
            ->get(['id', 'name', 'slug'])
            ->filter(fn ($c) => $c->shopQuery()->exists())->values()
            ->map(fn ($c) => ['name' => $c->name, 'url' => route('category.show', $c->slug)])
            ->all();
    });

    // The gift collections. They are linked only from the homepage's "shop by
    // occasion" tiles, which React draws — so to a crawler these four pages had
    // no inbound links at all, and an unlinked page is one Google has little
    // reason to rank. They are also the pages carrying the gift intent
    // ("birthday gift", "anniversary gift") the product pages cannot.
    $seoCollections = \Illuminate\Support\Facades\Cache::remember('seo.nav.collections', 3600, function () {
        return \App\Models\Collection::active()
            ->orderBy('position')
            ->get(['name', 'slug'])
            ->map(fn ($c) => ['name' => $c->name, 'url' => route('collection.show', $c->slug)])
            ->all();
    });
@endphp
{{-- email_off: Cloudflare otherwise swaps every address in here for a link
     that crawlers find broken (/cdn-cgi/l/email-protection). --}}
<!--email_off-->
{{-- System fonts on purpose (27 Dec 2026): set in the brand fonts, this block made every
     page download Playfair Display and Instrument Sans for text almost nobody sees. --}}
<div id="seo-shell" style="max-width:64rem;margin:0 auto;padding:2rem 1.25rem;font-family:system-ui,sans-serif;color:var(--color-ink-900,#2a1a00);line-height:1.6">
    <p style="font-size:.95rem;margin:0 0 1.25rem">
        <a href="{{ route('home') }}" style="color:inherit">{{ store_name() }}</a>
        @if($isProductPage && $product->category)
            <span aria-hidden="true"> › </span>
            <a href="{{ route('category.show', $product->category->slug) }}" style="color:inherit">{{ $product->category->name }}</a>
        @elseif(! request()->routeIs('home'))
            <span aria-hidden="true"> › </span>
            <a href="{{ route('shop') }}" style="color:inherit">Shop</a>
        @endif
    </p>

    <h1 style="font-family:Georgia,serif;font-size:1.9rem;font-weight:600;margin:0 0 .75rem">{{ $heading }}</h1>

    @if($isProductPage)
        <p style="font-size:1.35rem;font-weight:600;margin:0 0 .5rem">
            {{ config('store.currency_symbol', '৳') }}{{ number_format(offer_pricing()->priceFor($product)) }}
            <span style="font-size:.85rem;font-weight:400">
                — {{ ($product->isAvailable() || $product->isPreorder()) ? 'In stock' : 'Out of stock' }},
                cash on delivery all over Bangladesh
            </span>
        </p>
        @if($body = plain_copy(strip_tags((string) ($product->description ?: $product->short_description))))
            <p style="margin:0 0 1rem;white-space:pre-line">{{ Str::limit($body, 1200) }}</p>
        @endif
        {{-- The story rows are the one block of copy written for this piece
             alone; React draws them, so crawlers need them here too. --}}
        @foreach(\App\Models\ContentTemplate::cleanSections($product->content_sections ?? []) as $story)
            @if($story['heading'] !== '')
                <h2 style="font-family:Georgia,serif;font-size:1.25rem;margin:1.25rem 0 .35rem">{{ $story['heading'] }}</h2>
            @endif
            @if($story['body'] !== '')
                <p style="margin:0 0 1rem">{{ $story['body'] }}</p>
            @endif
        @endforeach
        {{-- The Details and the reviews, as the React page shows them. --}}
        @php
            $seoSpecs = collect($product->customFieldList())->where('show', true);
            $seoReviews = $product->shownReviews()->filter(fn ($r) => filled($r->title) || filled($r->body));
        @endphp
        @if($seoSpecs->isNotEmpty())
            <h2 style="font-family:Georgia,serif;font-size:1.25rem;margin:1.25rem 0 .35rem">Details</h2>
            <ul style="padding:0 0 0 1.1rem;margin:0 0 1rem">
                @foreach($seoSpecs as $spec)
                    <li>{{ $spec['label'] }}: {{ $spec['value'] }}</li>
                @endforeach
            </ul>
        @endif
        @if($seoReviews->isNotEmpty())
            <h2 style="font-family:Georgia,serif;font-size:1.25rem;margin:1.25rem 0 .35rem">Customer reviews</h2>
            <p style="margin:0 0 .5rem">{{ $product->average_rating }} out of 5, from {{ $product->review_count }} {{ Str::plural('review', $product->review_count) }}</p>
            <ul style="padding:0 0 0 1.1rem;margin:0 0 1rem">
                @foreach($seoReviews as $review)
                    <li>{{ $review->author_name }}, {{ (int) $review->rating }}/5: {{ trim($review->title.' '.$review->body) }}</li>
                @endforeach
            </ul>
        @endif
    @else
        {{-- Only a page's own copy, never the meta description: repeating the
             description as body text is thin duplication, and on the homepage
             it printed the hero subtitle a second time. --}}
        @if(filled($seoIntro ?? null))
            <p style="margin:0 0 1.25rem">{{ Str::limit(trim(strip_tags((string) $seoIntro)), 2000) }}</p>
        @endif
    @endif

    {{-- The ways to reach the shop, as the Contact page lists them. --}}
    @if(array_filter($seoContact ?? []))
        <ul style="list-style:none;padding:0;margin:0 0 1.5rem;display:grid;gap:.4rem">
            @if(filled($seoContact['whatsapp']))<li>WhatsApp: <a href="https://wa.me/{{ preg_replace('/\D/', '', $seoContact['whatsapp']) }}" style="color:inherit">+{{ preg_replace('/\D/', '', $seoContact['whatsapp']) }}</a></li>@endif
            @if(filled($seoContact['messenger']))<li><a href="{{ $seoContact['messenger'] }}" style="color:inherit">Message us on Messenger</a></li>@endif
            @if(filled($seoContact['email']))<li>Email: <a href="mailto:{{ $seoContact['email'] }}" style="color:inherit">{{ $seoContact['email'] }}</a></li>@endif
            @if(filled($seoContact['address']))<li>Address: {{ $seoContact['address'] }}</li>@endif
        </ul>
    @endif

    {{-- A guide's whole text, admin-authored HTML: the tables and headings are
         what a search engine quotes. --}}
    @if(filled($seoHtml ?? null))
        <div class="rich-text" style="margin:0 0 1.5rem">{!! $seoHtml !!}</div>
    @endif

    @if(! empty($seoItems))
        <h2 style="font-family:Georgia,serif;font-size:1.25rem;margin:1.75rem 0 .75rem">
            {{ $isProductPage ? 'You may also like' : (filled($seoHtml ?? null) ? 'Shop '.$seoListName : $heading) }}
        </h2>
        <ul style="list-style:none;padding:0;margin:0 0 1.5rem;display:grid;gap:.4rem">
            @foreach($seoItems as $item)
                @continue(empty($item['url']))
                <li>
                    <a href="{{ $item['url'] }}" style="color:inherit">{{ $item['name'] ?? $item['url'] }}</a>
                    @if(! empty($item['price_text'])) — {{ $item['price_text'] }}@endif
                </li>
            @endforeach
        </ul>
    @endif

    @if(! empty($seoGuides))
        <h2 style="font-family:Georgia,serif;font-size:1.1rem;margin:1.75rem 0 .5rem">Buying guides</h2>
        <ul style="list-style:none;padding:0;margin:0 0 1.5rem;display:grid;gap:.4rem">
            @foreach($seoGuides as $item)
                <li><a href="{{ $item['url'] }}" style="color:inherit">{{ $item['title'] }}</a></li>
            @endforeach
        </ul>
    @endif

    @if($seoNav)
        <h2 style="font-family:Georgia,serif;font-size:1.1rem;margin:1.75rem 0 .5rem">Shop by category</h2>
        <ul style="list-style:none;padding:0;margin:0 0 1.5rem;display:flex;flex-wrap:wrap;gap:.35rem 1rem">
            @foreach($seoNav as $item)
                <li><a href="{{ $item['url'] }}" style="color:inherit">{{ $item['name'] }}</a></li>
            @endforeach
        </ul>
    @endif

    @if($seoCollections)
        <h2 style="font-family:Georgia,serif;font-size:1.1rem;margin:1.75rem 0 .5rem">Shop by occasion</h2>
        <ul style="list-style:none;padding:0;margin:0 0 1.5rem;display:flex;flex-wrap:wrap;gap:.35rem 1rem">
            @foreach($seoCollections as $item)
                <li><a href="{{ $item['url'] }}" style="color:inherit">{{ $item['name'] }}</a></li>
            @endforeach
        </ul>
    @endif

    <ul style="list-style:none;padding:0;margin:0;display:flex;flex-wrap:wrap;gap:.35rem 1rem;font-size:.9rem">
        <li><a href="{{ route('shop') }}" style="color:inherit">All jewelry</a></li>
        <li><a href="{{ route('best-sellers') }}" style="color:inherit">Best sellers</a></li>
        @if(\App\Support\GuideLinks::any())<li><a href="{{ route('guides') }}" style="color:inherit">Buying guides</a></li>@endif
        <li><a href="{{ route('page.about') }}" style="color:inherit">About us</a></li>
        <li><a href="{{ route('page.contact') }}" style="color:inherit">Contact</a></li>
        <li><a href="{{ route('page.refund') }}" style="color:inherit">Refund policy</a></li>
        <li><a href="{{ route('page.terms') }}" style="color:inherit">Terms</a></li>
        <li><a href="{{ route('page.privacy') }}" style="color:inherit">Privacy</a></li>
    </ul>
</div>
<!--/email_off-->
