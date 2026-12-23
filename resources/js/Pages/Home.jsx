import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import Carousel from '../Shared/Carousel';
import { HomeBlock } from '../Shared/HomeBlocks';
import { Arrow, Heading, ViewAll, shell } from '../Shared/HomeKit';
import { EdCategories, EdFeatured, EdGiftFinder, EdHero, EdOccasions, EdPromise, EdRail, EdRanked, EdReviews, EdRibbon } from '../Shared/HomeEditorial';
import SignatureHome from '../Shared/HomeSignature';
import SmartLink from '../Shared/SmartLink';
import BuyPromise from '../Shared/BuyPromise';
import useCountdown from '../Shared/useCountdown';
import Icon, { IconOrGlyph, Star } from '../Shared/Icons';
import { t } from '../Shared/i18n';
import { SpinBand } from '../Shared/SpinWheel';
import AutoVideo, { SpeakerGlyph } from '../Shared/AutoVideo';
import { setSoundWanted, useSoundPref } from '../Shared/videoSound';

// The homepage — editorial, conversion-first and gift-led (redesigned
// 2026-10-24).
//
// The hero always opens the page. Everything under it comes in the order the
// owner arranged in Admin → Appearance → Homepage (`order`, built by
// App\Support\HomeLayout): built-in sections by key, the owner's custom
// sections as "block:<id>". Every section has an on/off switch and its words,
// links and products are editable there; copy falls back to sensible defaults.
const DEFAULT_ORDER = ['ribbon', 'spotlight', 'categories', 'collection_edit', 'picked', 'occasions', 'deals', 'spin_wheel', 'membership', 'best', 'recent', 'gift_finder', 'featured', 'gifting_steps', 'reviews', 'promise', 'new'];

export default function Home(props) {
    const { hero, featureStrip, occasions, deals, bestSellers, giftFinder, categoriesSection, featured, reviews, promise, newArrivals, blocks = [], heroTrust, pickedForYou, recentlyViewed, order, membershipBand, spinBand, reviewsSection, template, spotlight, collectionEdit } = props;
    // Editorial (2026-10-28) restyles these sections; the rest are shared.
    const ed = template === 'editorial';

    // Per-visitor rows (picked / recent) hide themselves until there is a
    // real signal; every other section hides when switched off or empty.
    const sections = {
        ribbon: () => (ed ? <EdRibbon strip={featureStrip} /> : <Ribbon strip={featureStrip} trust={heroTrust} />),
        spotlight: () => <Spotlight spot={spotlight} />,
        categories: () => (ed ? <EdCategories section={categoriesSection} /> : <Categories section={categoriesSection} />),
        collection_edit: () => <CollectionEdit section={collectionEdit} />,
        picked: () => <CardSection section={pickedForYou} rail />,
        occasions: () => (ed ? <EdOccasions section={occasions} /> : <Occasions section={occasions} />),
        deals: () => <Deals deals={deals} />,
        spin_wheel: () => (spinBand?.show === false ? null : <SpinBand />),
        membership: () => (membershipBand?.show === false ? null : <MembershipBand />),
        best: () => (ed ? <EdRanked section={bestSellers} /> : <CardSection section={bestSellers} />),
        recent: () => <CardSection section={recentlyViewed} rail />,
        gift_finder: () => (ed ? <EdGiftFinder finder={giftFinder} /> : <GiftFinder finder={giftFinder} />),
        featured: () => (ed ? <EdFeatured featured={featured} /> : <Featured featured={featured} />),
        gifting_steps: () => <GiftingSteps giftFinder={giftFinder} />,
        reviews: () => (reviewsSection?.show === false ? null : (ed ? <EdReviews reviews={reviews} section={reviewsSection} /> : <ReviewsBand reviews={reviews} section={reviewsSection} />)),
        promise: () => (ed ? <EdPromise promise={promise} /> : <Promise promise={promise} />),
        new: () => (ed ? <EdRail section={newArrivals} /> : <CardSection section={newArrivals} rail />),
    };
    const blockById = Object.fromEntries(blocks.map((b) => [String(b.id), b]));
    const keys = order?.length ? order : [...DEFAULT_ORDER, ...blocks.map((b) => `block:${b.id}`)];

    // Signature (2026-12-14, from the owner's Figma) lays out its own page.
    if (template === 'signature') return <SignatureHome props={props} keys={keys} blockById={blockById} />;

    return (
        <>
            {/* data-home-section lets the admin's live preview scroll to the
                section being edited. */}
            <div data-home-section="hero">
                {ed
                    ? <EdHero hero={hero} trust={heroTrust} giftFinder={giftFinder} />
                    : <Hero hero={hero} hasReviews={reviews?.length > 0} trust={heroTrust} giftFinder={giftFinder} />}
                <BuyPromise className="px-4 py-3 text-center text-[13px] leading-5 text-ink-800 border-b border-ink-900/[0.08]" />
            </div>
            {keys.map((key) => {
                if (key.startsWith('block:')) {
                    const block = blockById[key.slice(6)];
                    return block ? <div key={key} data-home-section={key}><HomeBlock block={block} /></div> : null;
                }
                const render = sections[key];
                return render ? <div key={key} data-home-section={key}>{render()}</div> : null;
            })}
        </>
    );
}

Home.layout = (page) => <Layout>{page}</Layout>;

/* ── Hero: a full-width "screensaver" band, then the words ─────────────────── */
// Owner, 2026-12-04: "rather than story type image/video, keep it flowing like
// a screensaver - take the full landscape. customer will be able to click any
// image still and go to that page." So the hero slides (Admin → Appearance →
// Homepage → Hero) drift right-to-left edge to edge, endlessly, each one a
// link to its slide's page. Hover (or keyboard focus) holds the flow still.
//
// Owner, 2026-12-04: "I need to be able to swipe it faster, move it back or
// forward". So the band is steered by hand as well (HeroBand): a swipe or a
// mouse drag moves it at once, 1:1 with the finger, and a flick carries on
// with momentum in either direction; on larger screens round arrows step it
// one tile back or forward. The drift picks up again shortly after.
// Reduced-motion visitors get no drift, only the hand controls.
//
// The set is repeated until it is wide enough to cover a large screen, then
// doubled, and the band wraps by exactly half its width, so the seam never
// shows. The copies are hidden from screen readers and tabbing.
const HERO_MIN_TILES = 8;      // fewer slides are repeated up to this
const HERO_TILE_SECONDS = 7;   // drift time per tile: slow, like a screensaver

function Hero({ hero, hasReviews = false, trust = [], giftFinder }) {
    // Owner, 2026-12-05: product cards in the band instead of pictures —
    // photo, name, price and (real) rating — chosen in Admin → Appearance →
    // Homepage → Hero: best sellers, a tag, a category, a collection or
    // hand-picked, at most 15. The server falls back to the slides when
    // nothing matched.
    const cards = hero.mode === 'products' ? (hero.cards || []) : [];
    const productMode = cards.length > 0;
    const slides = productMode ? cards : (hero.slides || []).filter((s) => s.image || (s.type === 'video' && s.video?.type === 'file'));
    const showFinder = giftFinder?.show && giftFinder.budgets?.length;

    // An uploaded clip plays (muted) in its tile. Desktop: at once. Phone:
    // after the page has loaded and a moment of quiet, and only on a
    // connection that is not saving data or crawling on 2G/3G — otherwise the
    // poster is the tile (31 Oct 2026 audit: the bare <video> was the mobile
    // LCP at 5.7 s).
    const [clipReady, setClipReady] = useState(false);
    useEffect(() => {
        if (typeof window === 'undefined') return;
        if (window.matchMedia('(min-width: 768px)').matches) { setClipReady(true); return; }
        const c = navigator.connection;
        if (c && (c.saveData || /(^|[^4-9])(slow-2g|2g|3g)$/.test(c.effectiveType || ''))) return;
        if (window.matchMedia('(prefers-reduced-data: reduce)').matches) return;
        let timer;
        const arm = () => { timer = setTimeout(() => setClipReady(true), 2500); };
        if (document.readyState === 'complete') arm(); else window.addEventListener('load', arm, { once: true });
        return () => { clearTimeout(timer); window.removeEventListener('load', arm); };
    }, []);

    const set = [];
    if (slides.length) while (set.length < Math.max(HERO_MIN_TILES, slides.length)) set.push(...slides);
    const moving = slides.length > 1;
    const tiles = moving ? [...set, ...set] : slides;

    const tile = (s, k) => {
        const copy = k >= slides.length;  // a repeat: not announced, not tabbable
        const first = k === 0;
        const eager = k < 4;
        const picture = s.image && (
            <img
                src={s.image900 || s.image}
                alt={copy ? '' : s.alt}
                decoding="async"
                draggable={false}
                {...(first ? { fetchPriority: 'high' } : eager ? {} : { loading: 'lazy' })}
                {...(s.image900 ? { srcSet: `${s.image450 ? `${s.image450} 450w, ` : ''}${s.image900} 900w, ${s.image} 1600w`, sizes: '(min-width: 1536px) 470px, (min-width: 1024px) 400px, (min-width: 640px) 340px, 270px' } : {})}
                className="absolute inset-0 w-full h-full object-cover object-[50%_30%] transition-transform duration-[1200ms] ease-[var(--ease-lux)] group-hover/tile:scale-[1.04]"
            />
        );
        const inner = (
            <>
                {picture}
                {s.type === 'video' && s.video?.type === 'file' && (!s.image || clipReady) && (
                    <AutoVideo sound={false} managesSound={false} src={s.video.src} poster={s.image || undefined} muted loop playsInline preload={s.image ? 'metadata' : 'auto'} className="absolute inset-0 w-full h-full object-cover" />
                )}
                <span aria-hidden="true" className="absolute inset-x-0 bottom-0 h-2/5 bg-gradient-to-t from-black/45 to-transparent pointer-events-none" />
                {/* No caption: most slides have no description, and one
                    captioned tile in eight reads as a mistake. The arrow says
                    "this goes somewhere" on hover. */}
                {s.link && (
                    <span aria-hidden="true" className="absolute right-3.5 bottom-3.5 sm:right-5 sm:bottom-5 inline-flex items-center gap-2 rounded-full bg-white/95 pl-3.5 pr-1.5 py-1.5 text-[11px] font-medium uppercase tracking-[0.12em] text-ink-900 opacity-0 translate-y-1 transition duration-300 group-hover/tile:opacity-100 group-hover/tile:translate-y-0">
                        Shop
                        <span className="grid place-items-center w-6 h-6 rounded-full bg-ink-900 text-white"><Arrow className="w-3 h-3" /></span>
                    </span>
                )}
            </>
        );
        const cls = `group/tile relative shrink-0 block h-[330px] sm:h-[420px] lg:h-[460px] xl:h-[500px] 2xl:h-[580px] aspect-[4/5] overflow-hidden rounded-[22px] lg:rounded-[28px] bg-mist-100`;

        return s.link ? (
            <SmartLink key={k} href={s.link} className={cls} draggable={false} aria-label={copy ? undefined : (s.alt || 'View this piece')} aria-hidden={copy || undefined} tabIndex={copy ? -1 : undefined}>{inner}</SmartLink>
        ) : (
            <div key={k} className={cls} aria-hidden={copy || undefined}>{inner}</div>
        );
    };

    const render = productMode ? (c, k) => <HeroProductCard key={k} card={c} k={k} copy={k >= slides.length} /> : tile;

    return (
        <section className="relative pt-3 sm:pt-5" aria-label={productMode ? 'Featured pieces' : 'Featured'}>
            {slides.length > 0 && (moving
                ? <HeroBand tiles={tiles} perSet={set.length} render={render} fx={productMode} />
                : <div className="flex justify-center">{tiles.map(render)}</div>)}

            <div className={`${shell} mt-8 sm:mt-10 lg:mt-12 grid lg:grid-cols-12 gap-6 lg:gap-12 items-start`}>
                <div className="lg:col-span-7">
                    <p className="eyebrow flex items-center gap-3 rise-in" style={{ '--d': '.05s' }}>
                        <span className="h-px w-8 bg-ink-900/25" aria-hidden="true" />
                        {hero.eyebrow}
                    </p>
                    <h1 className="display mt-4 lg:mt-6 text-[2.6rem] sm:text-6xl lg:text-[4.4rem] xl:text-[5rem] rise-in [&_span]:italic [&_span]:text-gold-600" style={{ '--d': '.12s' }} dangerouslySetInnerHTML={{ __html: hero.headingHtml }} />
                </div>

                <div className="lg:col-span-5 lg:pt-10">
                    <p className="max-w-md text-[15px] sm:text-base lg:text-[17px] leading-relaxed text-ink-700/75 rise-in" style={{ '--d': '.2s' }}>{hero.subtitle}</p>
                    <div className="mt-6 flex flex-wrap gap-3 rise-in" style={{ '--d': '.28s' }}>
                        <SmartLink href={hero.ctaLink} className="lux-btn">
                            {hero.ctaText}
                            <Arrow />
                        </SmartLink>
                        {/* Gift entry point: scrolls to the finder below. */}
                        {showFinder ? (
                            <a href="#gift-finder" className="lux-btn-ghost">
                                <Icon name="gift" className="w-4 h-4" strokeWidth={1.6} /> {hero.finderLabel || 'Shopping for someone?'}
                            </a>
                        ) : hero.secondaryText ? (
                            <a href={hero.secondaryLink} className="lux-btn-ghost">{hero.secondaryText}</a>
                        ) : null}
                    </div>
                    {showFinder && hero.secondaryText && (
                        <a href={hero.secondaryLink} className="inline-block mt-4 text-[13px] text-ink-700/80 lux-link lux-link-on rise-in" style={{ '--d': '.34s' }}>{hero.secondaryText}</a>
                    )}
                    <div className="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-[12px] text-ink-700/75 border-t border-ink-900/10 pt-4 rise-in" style={{ '--d': '.4s' }}>
                        {hasReviews
                            ? <span className="inline-flex items-center gap-1.5"><span className="flex text-gold-500">{[1, 2, 3, 4, 5].map((n) => <Star key={n} className="w-3.5 h-3.5" />)}</span> Loved by customers</span>
                            : <span className="inline-flex items-center gap-1.5"><Icon name="shieldCheck" className="w-4 h-4 text-ink-900" strokeWidth={1.5} /> Hand-checked before it ships</span>}
                        {trust.map((line, k) => (
                            <span key={k} className="inline-flex items-center gap-1.5">
                                <Icon name="check" className="w-3.5 h-3.5 text-ink-900" strokeWidth={2} />
                                {line}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
        </section>
    );
}

/* ── A product card in the hero band ──────────────────────────────────────── */
// The photo fills the tile; a frosted panel at the foot carries the category,
// name, price and rating. The rating is shown only when the piece has approved
// reviews (rating is null otherwise): nothing is invented to fill the space.
// Hover: the photo eases in, the second photo (when there is one) cross-fades
// over it, and the panel lifts. In motion, HeroBand sets --p on each card (its
// distance from the middle of the screen, -1 to 1) for a gentle parallax.
function HeroProductCard({ card: c, k, copy }) {
    const eager = k < 4;
    const soldOut = c.available === false && !c.preorder;
    const price = c.member ? c.member.price_text : c.price_text;
    const was = c.member ? c.price_text : (c.on_sale ? c.compare_text : null);
    const label = [c.name, price, c.rating != null ? `rated ${Number(c.rating).toFixed(1)} out of 5` : null].filter(Boolean).join(', ');

    return (
        <SmartLink
            href={c.url}
            draggable={false}
            aria-label={copy ? undefined : label}
            aria-hidden={copy || undefined}
            tabIndex={copy ? -1 : undefined}
            data-hero-card
            className="group/tile relative shrink-0 block h-[360px] sm:h-[420px] lg:h-[460px] xl:h-[500px] 2xl:h-[560px] aspect-[4/5] overflow-hidden rounded-[22px] lg:rounded-[28px] bg-mist-100 shadow-[0_18px_40px_-28px_rgba(20,16,10,.55)] origin-bottom transition-shadow duration-500 hover:shadow-[0_28px_60px_-28px_rgba(20,16,10,.6)] rise-in"
            style={{ '--d': `${Math.min(k, 6) * 0.07}s` }}
        >
            {/* The parallax layer: a touch wider than the tile, slid by --p. */}
            <span aria-hidden="true" className="absolute inset-y-0 -inset-x-[6%] block will-change-transform" style={{ transform: 'translate3d(calc(var(--p, 0) * -4%), 0, 0)' }}>
                {c.thumb && (
                    <img
                        src={c.thumb450 || c.thumb}
                        srcSet={c.srcset || undefined}
                        sizes="(min-width: 1536px) 470px, (min-width: 1024px) 420px, (min-width: 640px) 360px, 300px"
                        alt=""
                        decoding="async"
                        draggable={false}
                        {...(k === 0 ? { fetchPriority: 'high' } : eager ? {} : { loading: 'lazy' })}
                        className="absolute inset-0 w-full h-full object-cover transition duration-[1200ms] ease-[var(--ease-lux)] group-hover/tile:scale-[1.05]"
                    />
                )}
                {c.hover && (
                    <img
                        src={c.hover}
                        srcSet={c.hover_srcset || undefined}
                        sizes="(min-width: 1536px) 470px, (min-width: 1024px) 420px, (min-width: 640px) 360px, 300px"
                        alt=""
                        decoding="async"
                        loading="lazy"
                        draggable={false}
                        className="absolute inset-0 w-full h-full object-cover opacity-0 scale-[1.05] transition duration-700 ease-[var(--ease-lux)] group-hover/tile:opacity-100 group-hover/tile:scale-100"
                    />
                )}
            </span>
            <span aria-hidden="true" className="absolute inset-x-0 bottom-0 h-1/2 bg-gradient-to-t from-black/35 via-black/10 to-transparent pointer-events-none" />

            {/* Badges */}
            <span className="pointer-events-none absolute top-3 left-3 right-3 sm:top-4 sm:left-4 sm:right-4 flex items-start justify-between gap-2">
                {c.preorder ? (
                    <span className="rounded-full bg-white/90 px-2.5 py-1 text-[10.5px] font-semibold tracking-[0.06em] uppercase text-promo-700 backdrop-blur">Pre-order</span>
                ) : c.on_sale && c.discount_percent ? (
                    <span className="rounded-full bg-gold-500 px-2.5 py-1 text-[11px] font-semibold text-ink-900 shadow-sm">−{c.discount_percent}%</span>
                ) : <span />}
                {soldOut && <span className="rounded-full bg-ink-900/85 px-2.5 py-1 text-[10.5px] font-medium tracking-[0.06em] uppercase text-white">Sold out</span>}
            </span>

            {/* The frosted panel */}
            <span className="absolute inset-x-2.5 bottom-2.5 sm:inset-x-3 sm:bottom-3 flex items-end gap-3 rounded-[16px] lg:rounded-[20px] bg-white/80 backdrop-blur-md ring-1 ring-white/60 px-3.5 py-3 sm:px-4 sm:py-3.5 shadow-[0_10px_30px_-18px_rgba(0,0,0,.5)] transition duration-500 ease-[var(--ease-lux)] group-hover/tile:-translate-y-1 group-hover/tile:bg-white/90">
                <span className="min-w-0 flex-1">
                    {c.category && <span className="block text-[10px] font-medium uppercase tracking-[0.16em] text-ink-700/60 truncate">{c.category}</span>}
                    <span className="mt-0.5 block font-display text-[16px] sm:text-[17px] lg:text-[19px] leading-snug text-ink-900 line-clamp-2">{c.name}</span>
                    <span className="mt-1.5 flex items-center gap-x-2.5 gap-y-1 flex-wrap">
                        <span className="flex items-baseline gap-1.5">
                            <span className={`text-[14px] sm:text-[15px] font-semibold tracking-[-0.01em] ${was && !c.member ? 'text-danger-600' : 'text-ink-900'}`}>{c.has_variants ? 'From ' : ''}{price}</span>
                            {was && <span className="text-[11.5px] text-ink-500 line-through">{was}</span>}
                        </span>
                        {c.rating != null && (
                            <span className="inline-flex items-center gap-1 text-[11.5px] text-ink-600">
                                <Star className="w-3.5 h-3.5 text-gold-500" />
                                <span className="font-semibold text-ink-900">{Number(c.rating).toFixed(1)}</span>
                                <span className="text-ink-500">({c.review_count})</span>
                            </span>
                        )}
                    </span>
                </span>
                <span aria-hidden="true" className="shrink-0 grid place-items-center w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-ink-900 text-white transition duration-500 ease-[var(--ease-lux)] group-hover/tile:bg-gold-500 group-hover/tile:text-ink-900 group-hover/tile:-rotate-45">
                    <Arrow className="w-3.5 h-3.5" />
                </span>
            </span>
        </SmartLink>
    );
}

/* ── The hero band's motion: drift, swipe, drag, arrows ───────────────────── */
// The track is moved with a transform from one requestAnimationFrame loop, not
// a CSS animation, so a finger can take over mid-drift and let go into
// momentum. `x` is how far the track has travelled left; it wraps by the width
// of one set (half the track), so the loop is endless both ways.
const BAND_FRICTION = 0.0045;   // momentum decay per ms (higher stops sooner)
const BAND_RESUME_MS = 1800;    // quiet time after a touch before the drift resumes
const BAND_STEP_MS = 420;       // an arrow press glides one tile in this long

function HeroBand({ tiles, perSet, render, fx = false }) {
    const view = useRef(null);
    const track = useRef(null);
    const m = useRef({
        x: 0, v: 0, half: 0, step: 0, speed: 0,
        drag: null, hover: false, focus: false, glide: null, quietUntil: 0, moved: false, still: false, onScreen: true,
    });

    useEffect(() => {
        const st = m.current;
        const el = view.current;
        const tr = track.current;
        if (!el || !tr) return undefined;
        st.still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const measure = () => {
            st.half = tr.scrollWidth / 2;
            const first = tr.children[0];
            const second = tr.children[1];
            st.step = first && second ? second.offsetLeft - first.offsetLeft : (first?.offsetWidth || 300);
            st.speed = st.half / (perSet * HERO_TILE_SECONDS * 1000);   // px per ms, as before
            // For the product cards' depth effect: each card's middle on the
            // track, read once here, so the frame loop never reads layout.
            st.mids = Array.from(tr.children, (c) => c.offsetLeft + c.offsetWidth / 2);
            st.vw = el.clientWidth;
        };
        measure();
        const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
        ro?.observe(tr);

        // Nothing to animate while the band is off screen.
        const io = typeof IntersectionObserver !== 'undefined'
            ? new IntersectionObserver(([e]) => { st.onScreen = e.isIntersecting; })
            : null;
        io?.observe(el);

        let raf = 0;
        let last = performance.now();
        const frame = (now) => {
            const dt = Math.min(48, now - last);
            last = now;
            if (st.onScreen && st.half > 0) {
                if (st.drag) {
                    // the finger owns it
                } else if (st.glide) {
                    const g = st.glide;
                    const t = Math.min(1, (now - g.t0) / BAND_STEP_MS);
                    const ease = 1 - Math.pow(1 - t, 3);
                    st.x = g.from + (g.to - g.from) * ease;
                    if (t >= 1) { st.glide = null; st.quietUntil = now + BAND_RESUME_MS; }
                } else if (Math.abs(st.v) > 0.02) {
                    st.x += st.v * dt;
                    st.v *= Math.exp(-BAND_FRICTION * dt);
                    if (Math.abs(st.v) <= 0.02) st.quietUntil = now + BAND_RESUME_MS;
                } else if (!st.still && !st.hover && !st.focus && now >= st.quietUntil) {
                    st.x += st.speed * dt;
                }
                const shown = ((st.x % st.half) + st.half) % st.half;
                tr.style.transform = `translate3d(${-shown}px,0,0)`;
                // Product cards: the ones off to the sides sit a touch
                // smaller and lower, the middle ones full size, and each
                // photo slides a little against its card (parallax).
                if (fx && !st.still && st.vw) {
                    const half = st.vw / 2;
                    const kids = tr.children;
                    for (let i = 0; i < kids.length; i += 1) {
                        const p = Math.max(-1, Math.min(1, (st.mids[i] - shown - half) / (half + 200)));
                        const fall = Math.abs(p);
                        if (st.mids[i] - shown < -800 || st.mids[i] - shown > st.vw + 800) continue;   // far off screen
                        kids[i].style.setProperty('--p', p.toFixed(3));
                        kids[i].style.scale = (1 - fall * 0.06).toFixed(4);   // not transform: rise-in owns that
                    }
                }
            }
            raf = requestAnimationFrame(frame);
        };
        raf = requestAnimationFrame(frame);

        return () => { cancelAnimationFrame(raf); ro?.disconnect(); io?.disconnect(); };
    }, [perSet, tiles.length, fx]);

    // ── Hand controls ──────────────────────────────────────────────────────
    // touch-action: pan-y leaves vertical page scrolling to the browser and
    // hands sideways movement to us. A press only becomes a drag once it has
    // moved sideways, so a plain tap still opens the tile's page.
    const onPointerDown = (e) => {
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        const st = m.current;
        st.drag = { id: e.pointerId, x0: e.clientX, y0: e.clientY, start: st.x, live: false, pts: [[e.timeStamp, e.clientX]] };
        st.moved = false;
    };
    const onPointerMove = (e) => {
        const st = m.current;
        const d = st.drag;
        if (!d || d.id !== e.pointerId) return;
        const dx = e.clientX - d.x0;
        if (!d.live) {
            if (Math.abs(dx) < 6) return;
            if (Math.abs(e.clientY - d.y0) > Math.abs(dx)) { st.drag = null; return; }   // a vertical scroll
            d.live = true;
            st.moved = true;
            st.glide = null;
            st.v = 0;
            d.start = st.x;
            d.x0 = e.clientX;
            try { view.current.setPointerCapture(e.pointerId); } catch { /* ignore */ }
        }
        st.x = d.start - (e.clientX - d.x0);
        d.pts.push([e.timeStamp, e.clientX]);
        if (d.pts.length > 6) d.pts.shift();
    };
    const onPointerUp = (e) => {
        const st = m.current;
        const d = st.drag;
        if (!d || d.id !== e.pointerId) return;
        st.drag = null;
        if (!d.live) return;
        // Flick speed from the last ~100ms of movement.
        const recent = d.pts.filter(([t]) => e.timeStamp - t < 100);
        const pts = recent.length > 1 ? recent : d.pts.slice(-2);
        if (pts.length > 1) {
            const [t0, x0] = pts[0];
            const [t1, x1] = pts[pts.length - 1];
            const v = t1 > t0 ? -(x1 - x0) / (t1 - t0) : 0;
            st.v = Math.max(-6, Math.min(6, v));
        }
        st.quietUntil = performance.now() + BAND_RESUME_MS;
    };
    // A drag must not also open the tile it started on.
    const onClickCapture = (e) => {
        if (m.current.moved) { e.preventDefault(); e.stopPropagation(); m.current.moved = false; }
    };

    const nudge = (dir) => {
        const st = m.current;
        st.v = 0;
        const from = st.x;
        // Land on a tile edge so the arrows step cleanly, one tile at a time.
        const base = st.step ? Math.round((st.glide ? st.glide.to : from) / st.step) * st.step : from;
        st.glide = { from, to: base + dir * (st.step || 300), t0: performance.now() };
    };

    const arrow = (dir) => (
        <button
            type="button"
            onClick={() => nudge(dir)}
            aria-label={dir < 0 ? 'Previous' : 'Next'}
            className={`hidden sm:grid absolute top-1/2 -translate-y-1/2 ${dir < 0 ? 'left-3 lg:left-5' : 'right-3 lg:right-5'} z-10 place-items-center w-11 h-11 rounded-full bg-white/90 text-ink-900 shadow-[0_6px_20px_-6px_rgba(0,0,0,.35)] backdrop-blur transition hover:bg-white hover:scale-105 focus-visible:outline-2 focus-visible:outline-ink-900`}
        >
            <Arrow className={`w-4 h-4 ${dir < 0 ? 'rotate-180' : ''}`} />
        </button>
    );

    return (
        <div
            className="relative"
            onPointerEnter={(e) => { if (e.pointerType === 'mouse') m.current.hover = true; }}
            onPointerLeave={(e) => { if (e.pointerType === 'mouse') m.current.hover = false; }}
            // Keyboard focus holds the drift (a mouse click on an arrow does not).
            onFocus={(e) => { let kb = true; try { kb = e.target.matches(':focus-visible'); } catch { /* old browser */ } m.current.focus = kb; }}
            onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) m.current.focus = false; }}
            onKeyDown={(e) => {
                if (e.key === 'ArrowLeft') { e.preventDefault(); nudge(-1); }
                if (e.key === 'ArrowRight') { e.preventDefault(); nudge(1); }
            }}
        >
            <div
                ref={view}
                className="overflow-hidden touch-pan-y select-none cursor-grab active:cursor-grabbing"
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
                onClickCapture={onClickCapture}
                onDragStart={(e) => e.preventDefault()}
                // Keyboard focus on a tile scrolls this box natively; the
                // transform does the moving, so keep that scroll at zero.
                onScroll={(e) => { e.currentTarget.scrollLeft = 0; }}
            >
                <div ref={track} className="flex w-max gap-3 sm:gap-4 pr-3 sm:pr-4 will-change-transform">
                    {tiles.map(render)}
                </div>
            </div>
            {arrow(-1)}
            {arrow(1)}
        </div>
    );
}

/* ── Collection spotlight: a dark, cinematic campaign band ──────────────── */
// Written out in full so Tailwind sees every class it needs.
const STAT_COLS = { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-3', 4: 'grid-cols-2 sm:grid-cols-4' };
// Hairlines between the figures: four sit 2×2 on a phone and in one row
// from small screens up; fewer always share one row.
const statCell = (k, n) => (n < 4
    ? (k > 0 ? 'pl-4 border-l border-white/10' : '')
    : [
        k % 2 ? 'pl-4 border-l border-white/10' : '',
        k === 2 ? 'sm:pl-4 sm:border-l sm:border-white/10' : '',
        k >= 2 ? 'border-t border-white/10 sm:border-t-0' : '',
    ].join(' '));

// One collection presented like a launch (2026-11-27, the Moissanite Edit): a
// looping film beside a large serif headline with one italic phrase in
// champagne, the collection's figures, and a button carrying its lowest price;
// the pieces themselves follow as a row on the page ground.
//
// The film is only fetched once the band is near the screen, and never on a
// connection asking to save data — the poster stands in, as on the hero.
function Spotlight({ spot }) {
    const band = useRef(null);
    const [near, setNear] = useState(false);
    const [allowed, setAllowed] = useState(true);
    const pref = useSoundPref();
    const audible = pref.wanted && pref.unlocked;

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        const c = navigator.connection;
        if ((c && (c.saveData || /(^|[^4-9])(slow-2g|2g)$/.test(c.effectiveType || '')))
            || window.matchMedia('(prefers-reduced-data: reduce)').matches) {
            setAllowed(false);
            return undefined;
        }
        const el = band.current;
        if (!el || typeof IntersectionObserver === 'undefined') { setNear(true); return undefined; }
        // On screen, after the page has loaded: with a 400px margin the band
        // (right under the hero on a phone) started its 6 MB film during the
        // first paint for everyone, scrolling or not (2026-11-30).
        const io = new IntersectionObserver(([e]) => { if (e.isIntersecting) { setNear(true); io.disconnect(); } }, { threshold: 0.3 });
        const watch = () => io.observe(el);
        if (document.readyState === 'complete') watch(); else window.addEventListener('load', watch, { once: true });
        return () => { io.disconnect(); window.removeEventListener('load', watch); };
    }, []);

    if (!spot?.show) return null;
    const playing = spot.video && near && allowed;
    const stats = spot.stats || [];

    return (
        <section ref={band} className="pt-14 sm:pt-20 lg:pt-24" aria-label={spot.title}>
            <div className={shell}>
                <div className="relative isolate overflow-hidden rounded-[28px] lg:rounded-[40px] bg-[#0c0b0a] text-white">
                    {/* Light, the way a stone throws it: a soft bloom behind the
                        copy and a hairline of champagne along the top edge. */}
                    <div aria-hidden="true" className="pointer-events-none absolute -left-40 -top-48 h-[620px] w-[620px] rounded-full bg-[radial-gradient(closest-side,rgba(233,220,196,0.16),transparent)]" />
                    <div aria-hidden="true" className="pointer-events-none absolute inset-x-10 top-0 h-px bg-gradient-to-r from-transparent via-[#e9dcc4]/50 to-transparent" />

                    <div className="grid lg:grid-cols-12">
                        {/* The film */}
                        <div className="relative lg:order-2 lg:col-span-7 aspect-[4/5] sm:aspect-[16/11] lg:aspect-auto lg:min-h-[680px] overflow-hidden">
                            {(spot.image900 || spot.image) && (
                                <img
                                    src={spot.image900 || spot.image}
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    className="absolute inset-0 h-full w-full object-cover"
                                />
                            )}
                            {playing && (
                                // Sound, play and pause follow videoSound.js:
                                // it plays (with sound where allowed) while on
                                // screen and pauses once scrolled away.
                                <AutoVideo
                                    sound={!!spot.sound}
                                    src={spot.video.src}
                                    poster={spot.image900 || spot.image || undefined}
                                    loop
                                    playsInline
                                    preload="metadata"
                                    className="absolute inset-0 h-full w-full object-cover"
                                />
                            )}
                            {/* Fade the film into the dark: up on a phone, left on a desktop. */}
                            <div aria-hidden="true" className="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0c0b0a] via-[#0c0b0a]/10 to-transparent lg:bg-gradient-to-r lg:from-[#0c0b0a] lg:via-[#0c0b0a]/5 lg:to-transparent" />
                            <div aria-hidden="true" className="pointer-events-none absolute inset-0 bg-[radial-gradient(120%_90%_at_70%_40%,transparent_55%,rgba(12,11,10,0.55))]" />

                            {playing && spot.sound && (
                                <button
                                    type="button"
                                    onClick={() => setSoundWanted(!audible)}
                                    aria-pressed={audible}
                                    aria-label={audible ? 'Turn sound off' : 'Turn sound on'}
                                    className="absolute right-4 top-4 lg:right-7 lg:top-7 grid h-11 w-11 place-items-center rounded-full glass-dark text-white transition-colors hover:bg-white hover:text-ink-900"
                                >
                                    <SpeakerGlyph on={audible} />
                                </button>
                            )}
                        </div>

                        {/* The words */}
                        <div className="relative lg:order-1 lg:col-span-5 flex flex-col justify-center px-6 pb-10 -mt-24 sm:-mt-28 sm:px-10 sm:pb-12 lg:mt-0 lg:py-20 lg:pl-16 lg:pr-4 xl:pl-20">
                            {spot.eyebrow && (
                                <p className="eyebrow flex items-center gap-3 !text-[#e9dcc4]/80">
                                    <span className="h-px w-8 bg-[#e9dcc4]/50" aria-hidden="true" />
                                    {spot.eyebrow}
                                </p>
                            )}
                            <h2
                                className="display mt-5 lg:mt-7 !text-white text-[2.9rem] leading-[1.02] sm:text-6xl lg:text-[4.4rem] xl:text-[5.1rem] [&_em]:bg-gradient-to-r [&_em]:from-[#f6eedd] [&_em]:via-[#e3cfa6] [&_em]:to-[#b89a68] [&_em]:bg-clip-text [&_em]:text-transparent [&_em]:pr-1"
                                dangerouslySetInnerHTML={{ __html: spot.headingHtml }}
                            />
                            {spot.text && <p className="mt-5 lg:mt-7 max-w-md text-[15px] lg:text-base leading-relaxed text-white/65">{spot.text}</p>}

                            {stats.length > 0 && (
                                <dl className={`mt-8 lg:mt-10 grid border-y border-white/10 ${STAT_COLS[stats.length] || STAT_COLS[4]}`}>
                                    {stats.map((s, k) => (
                                        <div key={k} className={`py-4 lg:py-5 ${statCell(k, stats.length)}`}>
                                            <dt className="sr-only">{s.label}</dt>
                                            <dd>
                                                <span className="block font-display text-[1.9rem] lg:text-[2.15rem] leading-none text-white">{s.value}</span>
                                                {s.label && <span className="mt-2 block text-[10px] font-medium uppercase tracking-[0.2em] text-white/45">{s.label}</span>}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            )}

                            <div className="mt-8 lg:mt-10 flex flex-wrap items-center gap-x-6 gap-y-4">
                                <SmartLink href={spot.ctaLink} className="lux-btn-light">
                                    {spot.ctaText}
                                    <Arrow />
                                </SmartLink>
                                {spot.fromLabel && <span className="text-[13px] tracking-[0.06em] text-white/55">{spot.fromLabel}</span>}
                            </div>
                        </div>
                    </div>
                </div>

                {spot.cards?.length > 0 && (
                    <div className="mt-10 lg:mt-14">
                        <div className="mb-6 lg:mb-8 flex items-end justify-between gap-6">
                            <h3 className="display text-[1.75rem] sm:text-4xl">{spot.railTitle}</h3>
                            <ViewAll href={spot.ctaLink}>View all</ViewAll>
                        </div>
                        <Carousel>
                            {spot.cards.map((p) => (
                                <div key={p.id} className="snap-start shrink-0 w-[46%] sm:w-[31%] lg:w-[23.4%]"><ProductCard product={p} /></div>
                            ))}
                        </Carousel>
                    </div>
                )}
            </div>
        </section>
    );
}

/* ── Reassurance ribbon (a slow ticker) ─────────────────────────────────── */
function Ribbon({ strip, trust = [] }) {
    if (!strip?.show || !strip.items?.length) return null;
    const items = strip.items;
    // Enough copies that one half of the track is wider than any screen.
    const reps = Math.max(2, Math.ceil(8 / items.length));
    const half = Array.from({ length: reps }, () => items).flat();

    const row = (hidden) => (
        <div className="flex shrink-0 items-center" aria-hidden={hidden || undefined}>
            {half.map((f, k) => (
                <span key={k} className="flex items-center gap-3 px-7 sm:px-10 whitespace-nowrap">
                    <IconOrGlyph value={f.icon} fallback="check" className="w-[18px] h-[18px] text-gold-600" />
                    <span className="text-[12px] sm:text-[13px] tracking-[0.18em] uppercase font-medium text-ink-900">{f.title}</span>
                    {f.text && <span className="text-[12px] text-ink-700/60 normal-case tracking-normal">— {f.text}</span>}
                    <span className="ml-7 sm:ml-10 text-ink-900/20" aria-hidden="true">✦</span>
                </span>
            ))}
        </div>
    );

    return (
        <section className="mt-10 lg:mt-14 border-y border-ink-900/[0.07] bg-gold-50" aria-label="Why shop with us">
            <ul className="sr-only">
                {items.map((f, k) => <li key={k}>{f.title}{f.text ? ` — ${f.text}` : ''}</li>)}
                {trust.map((line, k) => <li key={`t${k}`}>{line}</li>)}
            </ul>
            <div className="marquee overflow-hidden py-4 sm:py-5" aria-hidden="true">
                <div className="marquee-track" style={{ '--marquee-dur': `${Math.max(30, half.length * 5)}s` }}>
                    {row(false)}
                    {row(true)}
                </div>
            </div>
        </section>
    );
}

/* ── Categories: tall editorial tiles ───────────────────────────────────── */
function Categories({ section }) {
    if (!section?.show || !section.items?.length) return null;
    const n = section.items.length;
    // Up to six tiles share one row on desktop; more than that stays a
    // swipeable row at every width rather than wrapping an orphan.
    const cols = { 1: 'lg:grid-cols-1', 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4', 5: 'lg:grid-cols-5', 6: 'lg:grid-cols-6' }[n];
    const layout = cols ? `lg:grid ${cols} lg:overflow-visible` : '';

    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <Heading eyebrow={section.eyebrow || 'Explore'} title={section.title} action={<ViewAll href={section.link || '/shop'}>{section.linkLabel || 'View all'}</ViewAll>} />
            </div>
            <div className={`${shell} flex ${layout} gap-3 sm:gap-4 lg:gap-5 overflow-x-auto snap-x snap-mandatory scroll-pl-4 sm:scroll-pl-6 lg:scroll-pl-10 no-scrollbar -mb-2 pb-2`}>
                {section.items.map((cat, k) => (
                    <SmartLink
                        key={cat.url}
                        href={cat.url}
                        className={`group relative block shrink-0 w-[64%] sm:w-[40%] ${cols ? 'lg:w-auto' : 'lg:w-[19%]'} snap-start overflow-hidden rounded-[22px] bg-mist-100 aspect-[3/4]`}
                    >
                        {cat.image && (
                            <img
                                src={cat.image}
                                {...(cat.srcset ? { srcSet: cat.srcset, sizes: '(min-width: 1024px) 22vw, 64vw' } : {})}
                                alt={cat.name || ''} loading="lazy" decoding="async"
                                className="absolute inset-0 w-full h-full object-cover transition duration-[1200ms] ease-[var(--ease-lux)] group-hover:scale-[1.06]"
                            />
                        )}
                        <div className="absolute inset-0 bg-gradient-to-t from-black/65 via-black/5 to-transparent" />
                        <span className="absolute top-4 left-4 text-[11px] tracking-[0.2em] text-white/80 tabular-nums">{String(k + 1).padStart(2, '0')}</span>
                        <div className="absolute inset-x-0 bottom-0 p-5 lg:p-6 flex items-end justify-between gap-3">
                            <h3 className="display !text-white text-2xl lg:text-[1.9rem]">{cat.name}</h3>
                            <span className="grid place-items-center w-10 h-10 shrink-0 rounded-full glass-dark text-white transition duration-500 group-hover:bg-white group-hover:text-ink-900 group-hover:-rotate-45">
                                <Arrow className="w-4 h-4" />
                            </span>
                        </div>
                    </SmartLink>
                ))}
                <span className={`shrink-0 w-1 ${cols ? 'lg:hidden' : ''}`} aria-hidden="true" />
            </div>
        </section>
    );
}

/* ── Collection edit: "The Earring Edit" (2026-12-04) ──────────────────────── */
// A bento of picture tiles, one per chosen collection: the first is the large
// one. Each carries the collection's own description and how many pieces it
// holds. Phones get a swipeable row. Shared by both homepage designs.
const EDIT_SPANS = {
    2: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-2 lg:row-span-2'],
    3: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-2', 'lg:col-span-2'],
    4: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-2'],
    5: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-1'],
    6: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-1', 'lg:col-span-4'],
};

function CollectionEdit({ section }) {
    if (!section?.show || !(section.tiles?.length >= 2)) return null;
    const tiles = section.tiles.slice(0, 6);
    const spans = EDIT_SPANS[tiles.length];

    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <Heading
                    eyebrow={section.eyebrow}
                    title={section.title}
                    subtitle={section.subtitle}
                    action={<ViewAll href={section.link}>{section.linkLabel}</ViewAll>}
                />
            </div>
            <div className={`${shell} flex lg:grid lg:grid-cols-4 lg:auto-rows-[280px] xl:auto-rows-[320px] gap-3 sm:gap-4 lg:gap-5 overflow-x-auto lg:overflow-visible snap-x snap-mandatory scroll-pl-4 sm:scroll-pl-6 no-scrollbar -mb-2 pb-2`}>
                {tiles.map((tile, k) => {
                    const lead = k === 0;
                    return (
                        <SmartLink
                            key={tile.url}
                            href={tile.url}
                            className={`group relative block shrink-0 w-[78%] sm:w-[44%] lg:w-auto aspect-[4/5] lg:aspect-auto snap-start overflow-hidden rounded-[22px] bg-mist-100 isolate ${spans[k]}`}
                        >
                            {tile.image && (
                                <img
                                    src={tile.image}
                                    {...(tile.srcset ? { srcSet: tile.srcset, sizes: lead ? '(min-width: 1024px) 48vw, 78vw' : '(min-width: 1024px) 24vw, 78vw' } : {})}
                                    alt={tile.name} loading="lazy" decoding="async"
                                    className="absolute inset-0 w-full h-full object-cover transition duration-[1200ms] ease-[var(--ease-lux)] group-hover:scale-[1.05]"
                                />
                            )}
                            <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-black/0" />
                            <div className="absolute top-4 left-4 right-4 flex items-center justify-between text-white">
                                <span className="text-[11px] tracking-[0.2em] text-white/80 tabular-nums">{String(k + 1).padStart(2, '0')}</span>
                                {tile.count > 0 && (
                                    <span className="rounded-full glass-dark px-2.5 py-1 text-[10.5px] tracking-[0.12em] uppercase">{tile.count} {tile.count === 1 ? 'piece' : 'pieces'}</span>
                                )}
                            </div>
                            <div className={`absolute inset-x-0 bottom-0 ${lead ? 'p-6 lg:p-9' : 'p-5 lg:p-6'} flex items-end justify-between gap-4`}>
                                <div className="min-w-0">
                                    <h3 className={`display !text-white ${lead ? 'text-[2rem] lg:text-[3.2rem]' : 'text-2xl lg:text-[1.75rem]'}`}>{tile.name}</h3>
                                    {tile.text && (
                                        <p className={`mt-2 text-white/80 leading-relaxed line-clamp-2 ${lead ? 'text-[14px] lg:text-[15px] max-w-md' : 'text-[13px]'}`}>{tile.text}</p>
                                    )}
                                </div>
                                <span className="grid place-items-center w-10 h-10 shrink-0 rounded-full glass-dark text-white transition duration-500 group-hover:bg-white group-hover:text-ink-900 group-hover:-rotate-45">
                                    <Arrow className="w-4 h-4" />
                                </span>
                            </div>
                        </SmartLink>
                    );
                })}
                <span className="shrink-0 w-1 lg:hidden" aria-hidden="true" />
            </div>
        </section>
    );
}

/* ── Shop by occasion: the gift path ────────────────────────────────────── */
// Desktop: a typographic index — hovering a line brings its photograph up
// beside it. Phones: a swipeable row of cards. Typographic tiles stand in
// when an occasion has no photo.
const TILE_PALETTES = [
    'bg-ink-900 text-white',
    'bg-mist-100 text-ink-900',
    'bg-gold-600 text-white',
    'bg-mist-200 text-ink-900',
];

function Occasions({ section }) {
    const [hover, setHover] = useState(0);
    if (!section?.show || !section.items?.length) return null;
    const items = section.items;

    return (
        <section className="py-16 lg:py-24 bg-mist-50">
            <div className={shell}>
                <Heading eyebrow={section.eyebrow || 'For every moment'} title={section.title} subtitle={section.subtitle} />

                {/* Desktop index */}
                <div className="hidden lg:grid grid-cols-12 gap-12 items-start">
                    <ol className="col-span-7 border-t border-ink-900/10">
                        {items.map((o, k) => (
                            <li key={k}>
                                <SmartLink
                                    href={o.link}
                                    onMouseEnter={() => setHover(k)}
                                    onFocus={() => setHover(k)}
                                    className="group flex items-center gap-8 py-6 border-b border-ink-900/10"
                                >
                                    <span className="w-10 text-[12px] tabular-nums tracking-[0.18em] text-ink-700/50">{String(k + 1).padStart(2, '0')}</span>
                                    <span className="flex-1 min-w-0">
                                        <span className={`display block text-[2.6rem] xl:text-[3.1rem] transition-[color,transform] duration-500 ease-[var(--ease-lux)] ${hover === k ? 'translate-x-3 !text-ink-900' : '!text-ink-900/35 group-hover:!text-ink-900'}`}>{o.label}</span>
                                        {o.tagline && <span className={`block mt-1 text-sm text-ink-700/70 transition-[opacity,transform] duration-500 ${hover === k ? 'opacity-100 translate-x-3' : 'opacity-0'}`}>{o.tagline}</span>}
                                    </span>
                                    <span className={`grid place-items-center w-12 h-12 rounded-full border transition duration-500 ${hover === k ? 'bg-ink-900 border-ink-900 text-white -rotate-45' : 'border-ink-900/15 text-ink-900'}`}>
                                        <Arrow />
                                    </span>
                                </SmartLink>
                            </li>
                        ))}
                    </ol>
                    <div className="col-span-5 sticky top-28">
                        <div className="relative aspect-[4/5] overflow-hidden rounded-[28px] bg-mist-200">
                            {items.map((o, k) => (
                                o.image ? (
                                    <img
                                        key={k}
                                        src={o.image}
                                        alt={o.title || o.name || ''}
                                        loading="lazy"
                                        decoding="async"
                                        className={`absolute inset-0 w-full h-full object-cover transition duration-[900ms] ease-[var(--ease-lux)] ${hover === k ? 'opacity-100 scale-100' : 'opacity-0 scale-[1.06]'}`}
                                    />
                                ) : (
                                    <div key={k} className={`absolute inset-0 grid place-items-center p-10 text-center transition-opacity duration-700 ${TILE_PALETTES[k % TILE_PALETTES.length]} ${hover === k ? 'opacity-100' : 'opacity-0'}`}>
                                        <span className="display !text-current text-5xl">{o.label}</span>
                                    </div>
                                )
                            ))}
                            <div className="absolute inset-x-0 bottom-0 p-6 bg-gradient-to-t from-black/50 to-transparent">
                                <p className="text-white/90 text-[12px] tracking-[0.2em] uppercase">Gift idea · {items[hover]?.label}</p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Phones + tablets: swipe row */}
                <div className="lg:hidden -mx-4 sm:-mx-6 px-4 sm:px-6 scroll-pl-4 sm:scroll-pl-6 flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar pb-2">
                    {items.map((o, k) => (
                        <SmartLink key={k} href={o.link} className="group relative shrink-0 w-[62%] sm:w-[38%] snap-start">
                            <div className={`relative aspect-[4/5] overflow-hidden rounded-[22px] ${o.image ? 'bg-mist-200' : TILE_PALETTES[k % TILE_PALETTES.length]}`}>
                                {o.image ? (
                                    <>
                                        <img
                                            src={o.image} alt={o.title || o.name || ''} loading="lazy" width="450" height="562"
                                            {...(o.image450 ? { srcSet: `${o.image450} 450w, ${o.image} 1200w`, sizes: '62vw' } : {})}
                                            className="absolute inset-0 w-full h-full object-cover"
                                        />
                                        <div className="absolute inset-0 bg-gradient-to-t from-black/70 via-black/10 to-transparent" />
                                    </>
                                ) : null}
                                <div className="absolute inset-x-0 bottom-0 p-4">
                                    <span className={`text-[10px] tracking-[0.2em] ${o.image ? 'text-white/70' : 'opacity-60'}`}>{String(k + 1).padStart(2, '0')}</span>
                                    <h3 className={`display text-[1.6rem] mt-1 ${o.image ? '!text-white' : '!text-current'}`}>{o.label}</h3>
                                    {o.tagline && <p className={`text-[12px] mt-1 leading-snug ${o.image ? 'text-white/75' : 'opacity-70'}`}>{o.tagline}</p>}
                                </div>
                            </div>
                        </SmartLink>
                    ))}
                    <span className="shrink-0 w-1" aria-hidden="true" />
                </div>
            </div>
        </section>
    );
}

/* ── Deals of the Day ─────────────────────────────────────────────────────── */
function Deals({ deals }) {
    if (!deals) return null;
    return <DealsInner deals={deals} />;
}

function DealsInner({ deals }) {
    const { expired, units } = useCountdown(deals.endsAt);
    if (deals.endsAt && expired) return null;

    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <div className="flex flex-wrap items-end justify-between gap-6 mb-10 lg:mb-14">
                    <div>
                        <p className="eyebrow flex items-center gap-3"><span className="h-px w-8 bg-ink-900/25" aria-hidden="true" />{deals.eyebrow || 'Today only'}</p>
                        <h2 className="display mt-4 text-[2.1rem] sm:text-5xl lg:text-[3.5rem]">{deals.title}</h2>
                        {deals.subtitle && <p className="mt-3 text-ink-700/75">{deals.subtitle}</p>}
                    </div>
                    {deals.endsAt && (
                        <div className="flex items-center gap-2" role="timer" aria-label="Time left">
                            {units.map((u, k) => (
                                <div key={u.label} className="flex items-center gap-2">
                                    <div className="rounded-2xl bg-ink-900 text-white w-16 py-2.5 text-center">
                                        <div className="text-xl font-semibold tabular-nums tracking-tight">{String(u.value).padStart(2, '0')}</div>
                                        <div className="text-[9px] uppercase tracking-[0.2em] text-white/50 mt-0.5">{u.label}</div>
                                    </div>
                                    {k < units.length - 1 && <span className="text-ink-900/30 text-lg">:</span>}
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <Carousel>
                    {deals.cards.map((card, k) => (
                        <SmartLink key={k} href={card.href}
                            className="group snap-start shrink-0 w-[78%] sm:w-[44%] lg:w-[31.5%] rounded-[22px] overflow-hidden bg-white border border-ink-900/[0.07] flex flex-col transition duration-500 hover:shadow-[0_30px_60px_-35px_rgb(0_0_0/0.4)]">
                            <div className="relative aspect-[16/11] bg-mist-100 overflow-hidden shrink-0">
                                {card.image && <img src={card.image} alt={card.title || card.name || ''} loading="lazy" className="w-full h-full object-cover transition-transform duration-[1200ms] ease-[var(--ease-lux)] group-hover:scale-105" />}
                                {card.discount && <span className="absolute top-3 left-3 rounded-full bg-gold-500 text-ink-900 text-[11px] font-semibold px-3 py-1">{card.discount}</span>}
                            </div>
                            <div className="flex-1 p-6 flex flex-col justify-between gap-5">
                                <div className="space-y-2">
                                    <p className="eyebrow">{card.tag}</p>
                                    <h3 className="font-display text-xl text-ink-900 leading-snug">{card.title}</h3>
                                    {card.description && <p className="text-sm text-ink-700/70 line-clamp-2">{card.description}</p>}
                                </div>
                                <div className="flex items-center justify-between pt-4 border-t border-ink-900/[0.07]">
                                    <span className="text-[12px] tracking-[0.12em] uppercase text-ink-900">Shop this deal</span>
                                    <span className="w-9 h-9 rounded-full border border-ink-900/15 grid place-items-center transition duration-500 group-hover:-rotate-45 group-hover:bg-ink-900 group-hover:text-white group-hover:border-ink-900">
                                        <Arrow className="w-3.5 h-3.5" />
                                    </span>
                                </div>
                            </div>
                        </SmartLink>
                    ))}
                </Carousel>
            </div>
        </section>
    );
}

/* ── Membership: what joining is worth ──────────────────────────────────── */
// The store had member prices, points and tiers, and the home page never
// mentioned any of it. Facts come from chrome.membership, the same source
// the header, cart and checkout nudges read, so the numbers cannot drift.
function MembershipBand() {
    const { props } = usePage();
    const m = props.chrome?.membership;
    const urls = props.chrome?.urls || {};
    const lang = props.chrome?.lang || 'en';
    if (!m || (!m.pct && !m.pointsPer1000)) return null;

    const topTier = m.tiers?.length ? m.tiers[m.tiers.length - 1] : null;
    const tiles = [
        m.pct ? { icon: 'tag', title: `${m.pct}% member price`, text: 'On every piece, applied at checkout' } : null,
        m.pointsPer1000 ? { icon: 'medal', title: `${m.pointsPer1000} points per ৳1,000`, text: 'Redeem points for taka off your next order' } : null,
        topTier ? { icon: 'diamond', title: `${m.tiers.map((x) => x.label).join(' · ')}`, text: topTier.perk } : null,
    ].filter(Boolean);

    return (
        <section className="py-10 lg:py-14" aria-labelledby="membership-heading">
            <div className={shell}>
                <div className="grain relative overflow-hidden rounded-[32px] bg-ink-900 text-white px-6 py-10 sm:px-10 lg:px-16 lg:py-16 flex flex-col lg:flex-row lg:items-center gap-10">
                    <div className="pointer-events-none absolute -top-40 -right-24 w-[520px] h-[520px] rounded-full opacity-40 blur-3xl" style={{ background: 'radial-gradient(circle, var(--color-gold-500), transparent 65%)' }} aria-hidden="true" />
                    <div className="relative flex-1 min-w-0">
                        <p className="eyebrow !text-white/60" lang={lang}>{t(lang, m.isMember ? 'band.eyebrow.member' : 'band.eyebrow.guest')}</p>
                        <h2 id="membership-heading" className="display !text-white mt-4 text-4xl sm:text-5xl" lang={lang}>
                            {m.pct ? <>{t(lang, 'band.title')} <em className="text-gold-400">{m.pct}%</em> {t(lang, 'band.title.tail')}</> : t(lang, 'band.title.nopct')}
                        </h2>
                        <p className="mt-4 text-white/65 max-w-xl">{m.text || m.pitch}</p>
                        <SmartLink href={m.isMember ? urls.account : urls.register} className="lux-btn-light mt-8" lang={lang}>
                            {t(lang, m.isMember ? 'band.cta.member' : 'band.cta.guest')}
                            <Arrow />
                        </SmartLink>
                    </div>
                    <ul className="relative grid sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3 gap-3 lg:w-[50%]">
                        {tiles.map((x) => (
                            <li key={x.title} className="rounded-2xl bg-white/[0.06] border border-white/10 p-5">
                                <Icon name={x.icon} className="w-5 h-5 text-gold-400" />
                                <p className="mt-3 font-semibold text-sm">{x.title}</p>
                                <p className="mt-1 text-xs text-white/55 leading-relaxed">{x.text}</p>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </section>
    );
}

/* ── Product rows (best sellers / new arrivals / per-visitor rows) ───────── */
// `rail` lays the cards out as a swipeable row instead of a grid.
function CardSection({ section, rail = false }) {
    if (!section?.show || !section.cards?.length) return null;
    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <Heading eyebrow={section.eyebrow} title={section.title} action={section.link && section.linkLabel ? <ViewAll href={section.link}>{section.linkLabel}</ViewAll> : null} />
                {rail ? (
                    <Carousel>
                        {section.cards.map((p) => (
                            <div key={p.id} className="snap-start shrink-0 w-[46%] sm:w-[31%] lg:w-[23.4%]"><ProductCard product={p} /></div>
                        ))}
                    </Carousel>
                ) : (
                    <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-x-3 sm:gap-x-5 gap-y-10 lg:gap-y-14">
                        {section.cards.map((p) => <ProductCard key={p.id} product={p} />)}
                    </div>
                )}
            </div>
        </section>
    );
}

/* ── Gift finder: occasion + budget, on a dark aurora panel ─────────────── */
function GiftFinder({ finder }) {
    // The occasion — remembered by the shop (session, and the account for
    // members) so "Picked for you", pushes and the assistant can use it.
    const [occasion, setOccasion] = useState(finder?.profile?.occasion || '');
    if (!finder?.show || !finder.budgets?.length) return null;

    const withProfile = (url) => {
        const extra = ['gift=1', occasion ? `occasion=${occasion}` : null].filter(Boolean).join('&');
        return url + (url.includes('?') ? '&' : '?') + extra;
    };
    const chip = (on) => `rounded-full px-4 h-10 text-[13px] border transition-colors duration-300 ${on ? 'bg-white text-ink-900 border-white' : 'border-white/20 text-white/80 hover:border-white/60 hover:text-white'}`;

    return (
        <section id="gift-finder" className="py-10 lg:py-14 scroll-mt-28">
            <div className={shell}>
                <div className="grain relative overflow-hidden rounded-[32px] bg-ink-900 text-white px-6 py-12 sm:px-10 lg:px-16 lg:py-20">
                    <div className="pointer-events-none absolute -top-48 -left-40 w-[640px] h-[640px] rounded-full opacity-60 blur-3xl" style={{ background: 'radial-gradient(circle, var(--color-accent), transparent 62%)' }} aria-hidden="true" />
                    <div className="pointer-events-none absolute -bottom-56 -right-40 w-[560px] h-[560px] rounded-full opacity-35 blur-3xl" style={{ background: 'radial-gradient(circle, var(--color-gold-500), transparent 62%)' }} aria-hidden="true" />

                    <div className="relative grid lg:grid-cols-12 gap-12 lg:gap-16 items-center">
                        <div className="lg:col-span-5">
                            <p className="eyebrow !text-white/60 flex items-center gap-3"><span className="h-px w-8 bg-white/40" aria-hidden="true" />{finder.eyebrow || 'Gift finder'}</p>
                            <h2 className="display !text-white mt-4 text-[2.4rem] sm:text-5xl lg:text-6xl">{finder.title}</h2>
                            {finder.text && <p className="mt-5 text-white/65 leading-relaxed max-w-md">{finder.text}</p>}
                            {(finder.promises || []).length > 0 && (
                                <ul className="mt-9 space-y-4">
                                    {finder.promises.map(({ icon, title, text }) => (
                                        <li key={title} className="flex items-start gap-4">
                                            <span className="grid place-items-center w-10 h-10 shrink-0 rounded-full bg-white/[0.08] border border-white/10 text-gold-400"><IconOrGlyph value={icon} fallback="gift" className="w-[18px] h-[18px]" /></span>
                                            <span>
                                                <span className="block text-sm font-medium">{title}</span>
                                                <span className="block text-[12px] text-white/50 mt-0.5">{text}</span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        <div className="lg:col-span-7">
                            <div className="rounded-[26px] bg-white/[0.05] border border-white/10 p-6 sm:p-8 backdrop-blur">
                                {finder.occasions?.length > 0 && (
                                    <>
                                        <p className="text-[11px] uppercase tracking-[0.24em] text-white/50"><span className="text-white/90 tabular-nums mr-2">01</span>What's the occasion?</p>
                                        <div className="mt-4 flex flex-wrap gap-2" role="group" aria-label="What is the occasion?">
                                            {finder.occasions.map(([key, label]) => (
                                                <button key={key} type="button" onClick={() => setOccasion(occasion === key ? '' : key)} className={chip(occasion === key)} aria-pressed={occasion === key}>{label}</button>
                                            ))}
                                        </div>
                                        <div className="my-7 h-px bg-white/10" />
                                    </>
                                )}
                                <p className="text-[11px] uppercase tracking-[0.24em] text-white/50"><span className="text-white/90 tabular-nums mr-2">{finder.occasions?.length ? '02' : '01'}</span>Pick a budget</p>
                                <div className="mt-4 grid sm:grid-cols-3 gap-3">
                                    {finder.budgets.map((b, k) => (
                                        <SmartLink key={k} href={withProfile(b.url)} className="group flex sm:flex-col items-center sm:items-start justify-between gap-4 rounded-2xl border border-white/15 px-5 py-4 sm:py-6 hover:bg-white hover:text-ink-900 hover:border-white transition-colors duration-300">
                                            <span className="font-display text-xl sm:text-2xl tracking-[-0.01em]">{b.label}</span>
                                            <span className="grid place-items-center w-9 h-9 rounded-full border border-white/25 group-hover:border-ink-900/20 transition duration-500 group-hover:-rotate-45"><Arrow className="w-3.5 h-3.5" /></span>
                                        </SmartLink>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

/* ── Featured edit: one hero piece + the rest ───────────────────────────── */
function Featured({ featured }) {
    if (!featured || featured.show === false) return null;
    const lead = featured.lead;
    const cards = featured.cards || [];
    if (!lead && !cards.length) return null;

    // The large tile: a product (the first, or one the owner chose) or the
    // owner's own image and words. With no tile the grid takes the full width.
    const piece = lead?.type === 'product' ? lead.card : null;
    const tile = lead && (
        <SmartLink href={piece ? piece.url : lead.url} className="group lg:col-span-5 relative block overflow-hidden rounded-[28px] bg-mist-100 aspect-[4/5] lg:aspect-auto lg:min-h-full">
            {(piece ? piece.thumb : lead.image) && (
                <img
                    src={piece ? piece.thumb : lead.image} alt={piece ? piece.name : (lead.title || '')} loading="lazy" decoding="async"
                    {...((piece ? piece.srcset : lead.srcset) ? { srcSet: piece ? piece.srcset : lead.srcset, sizes: '(min-width: 1024px) 40vw, 100vw' } : {})}
                    className="absolute inset-0 w-full h-full object-cover transition duration-[1400ms] ease-[var(--ease-lux)] group-hover:scale-105"
                />
            )}
            <div className="absolute inset-0 bg-gradient-to-t from-black/70 via-black/0 to-transparent" />
            <div className="absolute inset-x-0 bottom-0 p-6 lg:p-8 text-white">
                {lead.eyebrow && <p className="text-[11px] tracking-[0.24em] uppercase text-white/70">{lead.eyebrow}</p>}
                {(piece ? piece.name : lead.heading) && <h3 className="display !text-white text-3xl lg:text-[2.6rem] mt-3">{piece ? piece.name : lead.heading}</h3>}
                {!piece && lead.text && <p className="mt-3 text-white/80 text-[15px] leading-relaxed max-w-md">{lead.text}</p>}
                <div className="mt-5 flex items-center justify-between gap-4">
                    {piece ? (
                        <span className="text-lg font-semibold">
                            {piece.price_text}
                            {piece.on_sale && <span className="ml-2 text-sm font-normal text-white/60 line-through">{piece.compare_text}</span>}
                        </span>
                    ) : <span />}
                    <span className="lux-btn-light !min-h-11 !px-5">{lead.button || 'Discover'} <Arrow /></span>
                </div>
            </div>
        </SmartLink>
    );

    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <Heading eyebrow={featured.eyebrow} title={featured.title} subtitle={featured.subtitle} action={featured.link && featured.linkLabel ? <ViewAll href={featured.link}>{featured.linkLabel}</ViewAll> : null} />
                {tile ? (
                    <div className="grid lg:grid-cols-12 gap-x-5 gap-y-10">
                        {tile}
                        {cards.length > 0 && (
                            <div className="lg:col-span-7 grid grid-cols-2 md:grid-cols-3 gap-x-3 sm:gap-x-5 gap-y-10">
                                {cards.slice(0, 6).map((p) => <ProductCard key={p.id} product={p} />)}
                            </div>
                        )}
                    </div>
                ) : (
                    <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-x-3 sm:gap-x-5 gap-y-10 lg:gap-y-14">
                        {cards.map((p) => <ProductCard key={p.id} product={p} />)}
                    </div>
                )}
            </div>
        </section>
    );
}

/* ── How gifting works ────────────────────────────────────────────────────── */
function GiftingSteps({ giftFinder }) {
    const steps = giftFinder?.steps || [];
    if (steps.length === 0) return null;
    return (
        <section className="py-16 lg:py-20 bg-mist-50">
            <div className={shell}>
                <Heading eyebrow={giftFinder.stepsEyebrow || 'Gifting, made effortless'} title={giftFinder.stepsTitle || 'Send it straight to them — we handle the rest'} center />
                <ol className="grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-10">
                    {steps.map(({ title, text }, n) => (
                        <li key={title} className="relative pt-6 border-t border-ink-900/15">
                            <span className="display text-5xl !text-ink-900/15">{String(n + 1).padStart(2, '0')}</span>
                            <h3 className="mt-3 font-medium text-ink-900">{title}</h3>
                            <p className="text-sm text-ink-700/70 mt-1.5 leading-relaxed">{text}</p>
                        </li>
                    ))}
                </ol>
                <div className="text-center mt-12">
                    {/* Only jump to the finder when it is actually on the page;
                        otherwise send them somewhere real. */}
                    {giftFinder?.show && giftFinder.budgets?.length ? (
                        <a href="#gift-finder" className="lux-btn">Find a gift by budget <Arrow /></a>
                    ) : (
                        <SmartLink href="/shop" className="lux-btn">Browse the collection <Arrow /></SmartLink>
                    )}
                </div>
            </div>
        </section>
    );
}

/* ── Customer love (sitewide recent 4–5★ reviews) ────────────────────────── */
function ReviewsBand({ reviews, section = {} }) {
    if (!reviews?.length) return null;
    const avg = reviews.reduce((s, r) => s + (Number(r.rating) || 0), 0) / reviews.length;

    return (
        <section className="py-16 lg:py-24 bg-mist-50 overflow-hidden">
            <div className={shell}>
                <div className="grid lg:grid-cols-12 gap-10 lg:gap-14">
                    <div className="lg:col-span-4">
                        <p className="eyebrow flex items-center gap-3"><span className="h-px w-8 bg-ink-900/25" aria-hidden="true" />{section.eyebrow || 'Customer love'}</p>
                        <h2 className="display mt-4 text-[2.1rem] sm:text-5xl lg:text-[3.5rem]">{section.title || "What they're saying"}</h2>
                        <div className="mt-8 flex items-center gap-4">
                            <span className="display text-6xl">{avg.toFixed(1)}</span>
                            <span>
                                <span className="flex text-gold-500">{[1, 2, 3, 4, 5].map((s) => <Star key={s} className="w-4 h-4" off={s > Math.round(avg)} />)}</span>
                                {section.caption && <span className="block text-[12px] text-ink-700/70 mt-1">{section.caption}</span>}
                            </span>
                        </div>
                    </div>
                    <div className="lg:col-span-8 min-w-0">
                        <Carousel>
                            {reviews.map((r, k) => (
                                <figure key={k} className="snap-start shrink-0 w-[86%] sm:w-[48%] rounded-[24px] bg-white p-7 lg:p-8 flex flex-col shadow-[0_1px_2px_rgb(0_0_0/0.04)]">
                                    <div className="flex text-gold-500" aria-label={`${r.rating} star review`}>
                                        {[1, 2, 3, 4, 5].map((s) => <Star key={s} className="w-4 h-4" off={s > r.rating} />)}
                                    </div>
                                    <blockquote className="mt-5 flex-1 font-display text-[1.3rem] leading-snug tracking-[-0.01em] text-ink-900 line-clamp-6">“{r.quote}”</blockquote>
                                    <figcaption className="flex items-center gap-3 mt-7 pt-5 border-t border-ink-900/[0.07]">
                                        <span className="w-10 h-10 rounded-full bg-ink-900 text-white text-xs font-semibold grid place-items-center shrink-0">
                                            {(r.author || '').trim().split(/\s+/).map((w) => w[0]).slice(0, 2).join('')}
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block text-sm font-semibold text-ink-900">{r.author}</span>
                                            {r.product && <SmartLink href={r.product.url} className="block text-xs text-ink-700/70 hover:text-ink-900 truncate">{r.product.name}</SmartLink>}
                                        </span>
                                    </figcaption>
                                </figure>
                            ))}
                        </Carousel>
                    </div>
                </div>
            </div>
        </section>
    );
}

/* ── Our promise ────────────────────────────────────────────────────────── */
function Promise({ promise }) {
    if (!promise?.show) return null;
    return (
        <section className="py-16 lg:py-24">
            <div className={shell}>
                <div className="grid lg:grid-cols-12 gap-10 lg:gap-16 items-center">
                    <div className="lg:col-span-6 relative">
                        <div className="relative aspect-[4/5] sm:aspect-[5/4] lg:aspect-[4/5] rounded-[28px] overflow-hidden bg-mist-100">
                            {promise.image && (
                                <img
                                    src={promise.image}
                                    {...(promise.imageSrcset ? { srcSet: promise.imageSrcset, sizes: '(min-width: 1024px) 50vw, 100vw' } : {})}
                                    alt="" className="w-full h-full object-cover" loading="lazy" decoding="async"
                                />
                            )}
                        </div>
                        {/* A slowly turning seal over the photo's corner. */}
                        <div className="hidden sm:grid absolute -bottom-8 -right-6 lg:-right-10 w-36 h-36 place-items-center rounded-full bg-gold-50 shadow-[0_20px_50px_-25px_rgb(0_0_0/0.4)]" aria-hidden="true">
                            <svg viewBox="0 0 100 100" className="absolute inset-2 slow-spin text-ink-900">
                                <defs><path id="seal" d="M50,50 m-38,0 a38,38 0 1,1 76,0 a38,38 0 1,1 -76,0" /></defs>
                                <text fontSize="8.6" fill="currentColor" fontFamily="inherit"><textPath href="#seal" textLength="236" lengthAdjust="spacing">HANDPICKED · CHECKED · DELIVERED ·</textPath></text>
                            </svg>
                            <Icon name="diamond" className="w-7 h-7 text-gold-600" strokeWidth={1.3} />
                        </div>
                    </div>
                    <div className="lg:col-span-6 lg:pl-6">
                        <p className="eyebrow flex items-center gap-3"><span className="h-px w-8 bg-ink-900/25" aria-hidden="true" />{promise.eyebrow}</p>
                        <h2 className="display mt-4 text-[2.4rem] sm:text-5xl lg:text-6xl">{promise.title}</h2>
                        <p className="mt-6 text-ink-700/75 text-[16px] leading-relaxed max-w-lg">{promise.text}</p>
                        <dl className="mt-10 grid grid-cols-3 divide-x divide-ink-900/10 border-y border-ink-900/10">
                            {promise.badges.map((b, k) => (
                                <div key={k} className="py-6 px-3 sm:px-5 first:pl-0">
                                    <dt className="font-display text-lg sm:text-xl text-ink-900 leading-tight">{b.title}</dt>
                                    <dd className="text-[12px] text-ink-700/65 mt-1.5">{b.text}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </div>
            </div>
        </section>
    );
}
