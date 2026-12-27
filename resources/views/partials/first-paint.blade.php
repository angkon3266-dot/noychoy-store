{{--
    The first paint: the header, and on a product page the photo, drawn by the
    server inside <div id="app"> so they are on screen before React has
    arrived (27 Dec 2026).

    Why. The storefront is client-rendered, so until the bundle had been
    downloaded and run the page was an empty cream screen: on a mid-range phone
    the product photo was already downloaded and waited about four seconds to
    be shown (Lighthouse, same day: largest paint at 5.7 s on a product page,
    3.3 s of it "render delay"). A product page is where an ad lands.

    How it stays honest. This is built from the very props React is about to
    render ($page['props']) with the same class names its components use
    (Shared/Chrome/Header.jsx, AnnouncementBar.jsx, Pages/Product.jsx), so
    what React puts in its place a moment later sits in the same spot at the
    same size. React clears #app when it mounts, exactly as it clears the
    crawlable shell beside this. If you restyle one of those components,
    restyle this to match; nothing breaks if you forget, the page just jumps
    a little as it loads.

    Drawn only where it can be drawn faithfully: the three pages a visitor
    lands on, and not while a pinned message or the member strip is switched
    on (their height depends on things this file does not know).
--}}
@php
    $fpProps = is_array($page['props'] ?? null) ? $page['props'] : [];
    $fpChrome = is_array($fpProps['chrome'] ?? null) ? $fpProps['chrome'] : null;
    $fpComponent = (string) ($page['component'] ?? '');

    $fpDraw = $fpChrome
        && in_array($fpComponent, ['Product', 'Home', 'Catalog'], true)
        && empty($fpChrome['pinned'])
        && empty($fpChrome['memberBar'])
        && blank($fpProps['flash']['success'] ?? null)
        && blank($fpProps['flash']['error'] ?? null);
@endphp
@if($fpDraw)
    @php
        // Layout.jsx: which parts are set in the modern pair.
        $fpUi = ($fpChrome['modernFont'] ?? true) === false ? '' : 'nc-ui';
        $fpGroup = ['Home' => 'home', 'Catalog' => 'shop', 'Product' => 'product'][$fpComponent];
        $fpFonts = $fpChrome['pageFonts'] ?? null;
        $fpPageUi = is_array($fpFonts) ? (! empty($fpFonts[$fpGroup]) ? 'nc-ui' : '') : ($fpComponent === 'Home' ? '' : $fpUi);

        $fpName = (string) ($fpChrome['storeName'] ?? '');
        // Wordmark.jsx: the ending (".com") is set smaller than the name.
        preg_match('/^(.*?)(\.[a-z]{2,6}(?:\.[a-z]{2})?)?$/i', $fpName, $fpMark);
        $fpLogo = is_array($fpChrome['logo'] ?? null) ? $fpChrome['logo'] : [];
        $fpHome = $fpChrome['urls']['home'] ?? '/';

        $fpBar = is_array($fpChrome['announcement'] ?? null) ? $fpChrome['announcement'] : null;
        $fpBarMessages = array_values(array_filter((array) ($fpBar['messages'] ?? []), 'filled'));
        $fpBarGradient = ($fpBar['style'] ?? null) !== 'colour';

        $fpProduct = $fpComponent === 'Product' && is_array($fpProps['product'] ?? null) ? $fpProps['product'] : null;
        $fpPhoto = $fpProduct ? ($fpProduct['images'][0] ?? null) : null;
    @endphp
    <div id="first-paint" aria-hidden="true" class="min-h-screen flex flex-col bg-gold-50 text-ink-800">
        <div class="contents {{ $fpUi }}">
            @if($fpBar && $fpBarMessages)
                <div class="nc-ui {{ $fpBarGradient ? 'brand-grad text-white' : '' }}" @unless($fpBarGradient) style="background: {{ $fpBar['bg'] ?? '' }}; color: {{ $fpBar['color'] ?? '' }}" @endunless>
                    <div class="mx-auto flex max-w-[1440px] items-center justify-between gap-3 py-2 pl-3.5 pr-1.5 sm:justify-center sm:px-10">
                        <div class="grid min-w-0 text-left text-[12px] font-medium leading-[1.4] sm:text-center sm:text-[13px]">
                            @foreach($fpBarMessages as $i => $fpMessage)
                                <p class="col-start-1 row-start-1 self-center text-balance {{ $i === 0 ? 'opacity-100' : 'opacity-0' }}">{{ $fpMessage }}</p>
                            @endforeach
                        </div>
                        <div class="flex shrink-0 items-center">
                            @if(filled($fpBar['button'] ?? null))
                                <span class="relative whitespace-nowrap rounded-full bg-white px-3.5 py-1.5 text-[12px] font-semibold leading-4 text-navy">{{ $fpBar['button'] }}</span>
                            @endif
                            <span class="grid h-9 w-8 place-items-center text-lg leading-none opacity-70">×</span>
                        </div>
                    </div>
                </div>
            @endif
            <header class="sticky top-0 z-40">
                <div class="relative z-[1] border-b bg-cream/95 border-line/70">
                    <div class="mx-auto max-w-[1440px] px-4 sm:px-8 lg:px-10 min-[1440px]:px-[72px]">
                        <div class="relative flex h-16 items-center gap-2 lg:h-[72px] lg:gap-4">
                            <span class="shrink-0 hidden lg:flex items-center gap-2">
                                @if(filled($fpLogo['desktop'] ?? null))<img src="{{ $fpLogo['desktop'] }}" alt="" height="30" decoding="async" class="h-[30px] w-auto">@endif
                                <span class="wordmark text-[28px] leading-[38px] text-navy">{{ $fpMark[1] ?? $fpName }}@if(filled($fpMark[2] ?? null))<span class="wordmark-tld">{{ $fpMark[2] }}</span>@endif</span>
                            </span>
                            @if(filled($fpLogo['center'] ?? null))
                                <span class="lg:hidden absolute left-1/2 flex min-h-11 max-w-[56%] -translate-x-1/2 items-center">
                                    <img src="{{ $fpLogo['center'] }}" alt="" height="{{ (int) ($fpLogo['centerH'] ?? 32) }}" decoding="async" class="logo-center w-auto max-w-full object-contain">
                                </span>
                            @else
                                <span class="lg:hidden absolute left-1/2 flex min-h-11 -translate-x-1/2 items-center gap-1.5">
                                    @if(filled($fpLogo['mobile'] ?? null))<img src="{{ $fpLogo['mobile'] }}" alt="" height="24" decoding="async" class="h-6 w-auto shrink-0 max-[349px]:hidden">@endif
                                    <span class="wordmark text-[19px] leading-[30px] text-navy min-[350px]:text-[21px] min-[380px]:text-[23px]">{{ $fpMark[1] ?? $fpName }}@if(filled($fpMark[2] ?? null))<span class="wordmark-tld">{{ $fpMark[2] }}</span>@endif</span>
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
            </header>
        </div>
        <div class="flex-1 {{ $fpPageUi }}">
            @if($fpProduct && filled($fpPhoto['url'] ?? null))
                {{-- Pages/Product.jsx: the page frame, Breadcrumb, the grid and
                     Gallery's square, class for class. --}}
                <div class="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 pt-3 lg:pt-6 pb-8">
                    <div class="text-[12px] tracking-[0.04em] text-soft mb-3.5 lg:mb-6 flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span>Home</span><span class="text-ink-900/25">/</span>
                        @if(filled($fpProduct['category']['name'] ?? null))
                            <span>{{ $fpProduct['category']['name'] }}</span><span class="text-ink-900/25">/</span>
                        @endif
                        <span class="text-ink-900 truncate max-w-[60vw]">{{ $fpProduct['name'] ?? '' }}</span>
                    </div>
                    <div class="grid lg:grid-cols-12 gap-6 lg:gap-12 xl:gap-16 items-start">
                        <div class="lg:col-span-7">
                            <div class="aspect-square overflow-hidden rounded-[24px] lg:rounded-[28px] bg-sand/50 ring-1 ring-line/60 shadow-[0_30px_60px_-46px_rgb(23_40_61/0.55)] relative">
                                <img src="{{ $fpPhoto['url'] }}" alt=""
                                     @if(filled($fpPhoto['srcset'] ?? null)) srcset="{{ $fpPhoto['srcset'] }}" sizes="(min-width: 1024px) 50vw, 100vw" @endif
                                     fetchpriority="high" decoding="async" class="h-full w-full object-cover">
                            </div>
                        </div>
                        <div class="lg:col-span-5">
                            <p class="display min-w-0 text-[1.65rem] text-navy sm:text-[2.1rem] lg:text-[2.35rem] xl:text-[2.6rem]">{{ $fpProduct['name'] ?? '' }}</p>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
    {{-- With the page already on screen, the crawlable text below it is held
         back for longer: it is still the fallback if the bundle never comes. --}}
    <style>.js #first-paint ~ #seo-shell{animation-delay:8s}</style>
@endif
