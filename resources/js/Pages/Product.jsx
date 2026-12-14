import { forwardRef, useCallback, useEffect, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import RichText from '../Shared/RichText';
import Icon, { IconOrGlyph, Star, WhatsApp } from '../Shared/Icons';
import LadderRow from '../Shared/LadderRow';
import OfferCountdown from '../Shared/OfferCountdown';
import SizeFinder from '../Shared/SizeFinder';
import PieceGuide from '../Shared/PieceGuide';
import { useCart } from '../Shared/CartContext';
import { csrf, fetchJson, money, newEventId } from '../Shared/format';
import { ordinal, rewardLabel, rewardPhrase, t } from '../Shared/i18n';
import { SpeakerGlyph } from '../Shared/AutoVideo';
import { setSoundWanted, useAutoVideo, useSoundPref } from '../Shared/videoSound';

// The React product page — a superset of the Blade "showcase" template:
// swipeable gallery + zoom + videos, conversion buy box (variants, qty tiers,
// offers, trust list), story sections, reviews, FBT bundle, related &
// recently viewed.
export default function Product(props) {
    const { product, pp, vcEventId } = props;

    // ViewContent Pixel event, deduplicated against the server CAPI call via
    // the shared event id — fires again on every SPA product navigation.
    useEffect(() => {
        if (window.track) {
            window.track('ViewContent', {
                content_ids: [product.meta_content_id],
                content_name: product.name,
                content_type: 'product',
                value: product.price,
                currency: 'BDT',
            }, { eventID: vcEventId });
        }
    }, [product.id, vcEventId]);

    const purchase = usePurchase(pp);
    const lang = props.chrome?.lang || 'en';
    const { gift } = useCart();
    const ladder = useLadderQuote(props, gift);

    // Customer reviews start FOLDED, after the care notes (owner, 2026-11-27;
    // they had been open under the story row since 2026-10-24, and folded
    // before that since 2026-09-17). The state lives up here so the buy-box
    // star link, "Be the first to review" and any #reviews URL all (re)open
    // it; "Be the first to review" also unfolds the write-a-review form,
    // since writing is what that link offers.
    const [reviewsOpen, setReviewsOpen] = useState(false);
    // "Know your piece" opens in English (owner, 2026-12-04, reversing the
    // Bangla-first default of 12-01); the switch inside flips it to Bangla.
    const [guideLang, setGuideLang] = useState('en');
    const [writeOpen, setWriteOpen] = useState(false);
    const openReviews = useCallback((write = false) => {
        setReviewsOpen(true);
        if (write) setWriteOpen(true);
    }, []);
    useEffect(() => {
        const onHash = () => { if (window.location.hash === '#reviews') setReviewsOpen(true); };
        onHash();
        window.addEventListener('hashchange', onHash);
        return () => window.removeEventListener('hashchange', onHash);
    }, []);

    return (
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 pt-4 lg:pt-8 pb-8">
            <Breadcrumb product={product} />

            <div className="grid lg:grid-cols-12 gap-8 lg:gap-14 xl:gap-20 items-start">
                <div className="lg:col-span-7">
                    <Gallery product={product} img={purchase.img} setImg={purchase.setImg} variantId={purchase.variantId} />
                </div>
                <div className="lg:col-span-5 lg:sticky lg:top-28">
                    <BuyBox {...props} ladderQuote={ladder.quote} purchase={purchase} onOpenReviews={openReviews} />
                </div>
            </div>

            {/* Order (owner, 2026-12-01): "Know your piece" — this piece's own
                design line and its Details as tap-to-explain tiles — then any
                story rows the owner gave their own picture, the long
                description (folded), care notes and reviews (folded), then
                more to look at. The product video is a gallery card now.
                "Frequently bought together" lives in the bag (MiniCart's
                "Pairs beautifully with"). */}
            <PieceGuide guide={product.guide} lang={guideLang} setLang={setGuideLang} />
            <StorySections sections={product.sections} name={product.name} />
            <Description text={product.description} />
            {!product.guide && <Details specs={product.specs} />}
            <Care text={props.care} />
            <Reviews {...props} reviewsOpen={reviewsOpen} setReviewsOpen={setReviewsOpen} writeOpen={writeOpen} setWriteOpen={setWriteOpen} />
            <CardStrip title="You may also like" products={props.related} cols="grid-cols-2 md:grid-cols-3 lg:grid-cols-5" />
            <CardStrip title="Recently viewed" products={props.recentlyViewed} cols="grid-cols-2 md:grid-cols-4" />
            <StickyBar {...props} purchase={purchase} />
        </div>
    );
}

Product.layout = (page) => <Layout>{page}</Layout>;

/* ── Reward-ladder quote, kept in step with the cart ──────────────────────── */
/**
 * `ladderQuote` and `fbt.ladder` as they stand for the cart right now.
 *
 * Both arrive as props, quoted by the server against the cart at page load
 * (owner, 2026-09-17: the ladder is told on the price and in Frequently bought
 * together, not only in the cart). But most ways into the cart from this page
 * are fetches that never touch Inertia props — Add to cart here and in the
 * sticky bar, the cards in the related strips, a remove in the mini-cart — so
 * after one of those the props would still promise "৳50 off as your 1st
 * piece" to a shopper who already has it. Every one of those responses does
 * refresh useCart().gift, though, and the quote is stamped with the cart it was
 * made for. When the two disagree, the page asks GET /cart/ladder-quote for the
 * same two payloads and swaps them in.
 *
 * - The cart is compared by its signature (`gift.signature` against the
 *   quote's `for_signature`: its lines, quantities and prices), not by the
 *   paid-piece count. A free gift piece is not a paid piece, so adding or
 *   removing one never moved the count, and the page went on promising "you
 *   pay ৳0" for a second gift. The count (`units` / `for_units`) stands in
 *   only if a payload carries no signature.
 * - Fresh props win outright: "Add selected" in Frequently bought together
 *   redirects back here, and that page already carries a new quote.
 * - The first mount is skipped: the cart's `gift` is seeded from the same
 *   request as the props, so there is nothing to catch up on.
 * - `gift` only changes once a cart response has landed, so the quote is only
 *   asked for after the add or remove behind it has been saved — never while
 *   it is still on its way, when it could read the cart from before it.
 * - Every cart change retires the request before it, including a change that
 *   needs no new one. Add a piece and take it straight out again: the cart is
 *   back where the quote on screen was made, so nothing is asked — but the
 *   request the add set off is still out, and when it landed it used to put
 *   up a "2nd piece" quote over an empty cart.
 * - Only the latest request may answer, and never over props newer than it.
 * - A failed refresh drops both quotes rather than leave a stale promise up;
 *   the next cart change tries again.
 */
function useLadderQuote(props, gift) {
    const quoteProp = props.ladderQuote ?? null;
    const fbtProp = props.fbt?.ladder ?? null;
    // The cart a payload describes: its signature, or its paid-piece count if
    // it was built without one.
    const cartOf = (payload) => (payload ? (payload.for_signature ?? payload.for_units) : undefined);
    const cart = gift ? (gift.signature ?? gift.units) : undefined;
    // `forCart`: the cart the quotes were made for. Undefined when there is no
    // ladder to quote (nothing to keep fresh); null after a failed refresh, so
    // the next cart change asks again.
    const seed = () => ({
        quoteProp, fbtProp, quote: quoteProp, fbt: fbtProp,
        forCart: cartOf(quoteProp) ?? cartOf(fbtProp),
    });
    const [state, setState] = useState(seed);

    // New props (a redirect back, another product): re-seed during render, so
    // not even one frame shows the previous page's quote.
    let live = state;
    if (state.quoteProp !== quoteProp || state.fbtProp !== fbtProp) {
        live = seed();
        setState(live);
    }

    const liveRef = useRef(live);
    liveRef.current = live;
    const latest = useRef(0);
    const mounted = useRef(false);

    const productId = props.product.id;
    // The tiles in the order the page shows them: the server splits the bundle
    // saving piece by piece in that order.
    const fbtIds = props.fbt ? (props.fbt.items || []).map((p) => p.id) : [];

    useEffect(() => {
        if (!mounted.current) {
            mounted.current = true;
            return;
        }

        // Before any early return: whatever is still out was asked about a
        // cart that has just changed again.
        const mine = ++latest.current;
        if (cart === undefined || cart === null) return;

        const current = liveRef.current;
        if (current.forCart === undefined || current.forCart === cart) return;

        const { quoteProp: sentQuote, fbtProp: sentFbt } = current;
        const query = new URLSearchParams({ product: String(productId) });
        fbtIds.forEach((id) => query.append('fbt[]', String(id)));

        const settle = (next) => {
            if (mine !== latest.current) return;
            setState((prev) => (prev.quoteProp !== sentQuote || prev.fbtProp !== sentFbt)
                ? prev
                : { ...prev, ...next });
        };

        fetchJson(`/cart/ladder-quote?${query}`)
            .then((data) => {
                const quote = data?.ladderQuote ?? null;
                const fbt = props.fbt ? (data?.fbtLadder ?? null) : null;
                settle({ quote, fbt, forCart: cartOf(quote) ?? cartOf(fbt) });
            })
            .catch(() => settle({ quote: null, fbt: null, forCart: null }));
    }, [cart]);

    return live;
}

/** `unit` less `pct` percent, to the paisa — OfferPricing::less on the server. */
const less = (unit, pct) => (pct > 0
    ? Math.round(Math.max(0, unit - Math.round(unit * pct) / 100) * 100) / 100
    : unit);

/* ── Purchase state: the React port of Alpine's productPage() component ───── */
function usePurchase(pp) {
    const [img, setImg] = useState(pp.image || '');
    const [qty, setQty] = useState(1);
    const [selected, setSelected] = useState(() => {
        const init = {};
        for (const a of pp.attributes || []) {
            if ((a.values || []).length === 1) init[a.name] = a.values[0];
        }
        return init;
    });

    const attributes = pp.attributes || [];
    const variants = pp.variants || [];
    const offers = (pp.offers || []).map((o) => ({ min_qty: Number(o.min_qty), percent: Number(o.percent) }));

    const matched = useMemo(() => {
        if (!pp.hasVariants) return null;
        if (attributes.some((a) => !selected[a.name])) return null;
        return variants.find((v) => attributes.every((a) => String(v.attrs[a.name]) === String(selected[a.name]))) || null;
    }, [pp.hasVariants, attributes, variants, selected]);

    const variantId = pp.hasVariants ? (matched ? String(matched.id) : '') : 'none';
    // The regular unit the cart line carries — the ladder quote is keyed by it.
    const unitPrice = pp.hasVariants ? (matched ? matched.price : pp.price) : pp.price;

    // The live offer from Admin → Offers (19 Sep 2026): the piece lists at its
    // price less the offer, with the regular price struck through. Without one,
    // a compare-at price typed on the product still does the striking.
    const livePct = Number(pp.offer?.percent) || 0;
    const listed = (unit) => less(unit, livePct);
    const compareAt = livePct > 0
        ? unitPrice
        : (pp.hasVariants ? (matched ? (matched.compare || 0) : 0) : (pp.compare || 0));
    const onSale = livePct > 0 || compareAt > unitPrice;
    const discountPct = livePct > 0 ? livePct : (onSale ? Math.round((1 - unitPrice / compareAt) * 100) : 0);

    // A quantity tier comes off the full price on top of the live offer — the
    // cart takes both from the regular price, so they add up.
    const offerPercent = offers.reduce((best, o) => (qty >= o.min_qty && o.percent > best ? o.percent : best), 0);
    const price = less(unitPrice, offerPercent + livePct);
    const savings = Math.round(unitPrice * offerPercent / 100 * qty * 100) / 100;
    const canBuy = !pp.hasVariants || (!!matched && !!matched.inStock);

    const selectAttr = (name, val) => {
        setSelected((prev) => {
            const next = { ...prev, [name]: val };
            const m = variants.find((v) => attributes.every((a) => String(v.attrs[a.name]) === String(next[a.name])));
            if (m && m.image) setImg(m.image);
            return next;
        });
    };

    const valueInStock = (name, val) =>
        variants.some((v) => String(v.attrs[name]) === String(val) && v.inStock);

    // Before the options are chosen: the cheapest variant, as listed.
    const fromPrice = () => {
        const prices = variants.map((v) => v.price).filter((p) => p > 0);
        return prices.length ? Math.min(...prices) : pp.price;
    };

    const priceText = () => {
        if (pp.hasVariants && !matched) {
            return (variants.some((v) => v.price > 0) ? 'From ' : '') + money(listed(fromPrice()));
        }
        return money(price);
    };

    // The struck-through price beside it; with options unchosen, only an offer
    // can say what the cheapest one was.
    const compareText = () => {
        if (pp.hasVariants && !matched) return livePct > 0 ? money(fromPrice()) : null;
        return onSale ? money(compareAt) : null;
    };

    /**
     * What the browser Pixel's AddToCart reports for this choice. It fires
     * only once the server has taken the add (2026-12-07): fired on the tap,
     * a double tap, or Buy now pressed again with the piece already in the
     * bag, reached Meta as an add the store never made.
     */
    const addTrack = useCallback(() => ({
        contentId: (pp.hasVariants && matched) ? `prod-${pp.id}-var-${matched.id}` : `prod-${pp.id}`,
        name: pp.name,
        value: price * qty,
    }), [pp, matched, price, qty]);

    /**
     * The id Buy now's server AddToCart goes out under. No Pixel here: the
     * server hands it back (`metaEvents`) only if the piece really went in,
     * and inertia.jsx fires it on the checkout page.
     */
    const makeAddEvent = useCallback(() => newEventId('AddToCart'), []);

    return {
        img, setImg, qty, setQty, selected, selectAttr, valueInStock,
        matched, variantId, unitPrice, compareAt, onSale, discountPct,
        offerPercent, price, savings, canBuy, priceText, compareText, makeAddEvent, addTrack,
        hasVariants: !!pp.hasVariants,
        attributesList: attributes,
        variantInStock: matched ? !!matched.inStock : null,
    };
}

function Breadcrumb({ product }) {
    const { props } = usePage();
    const home = props.chrome?.urls?.home || '/';

    return (
        <nav aria-label="Breadcrumb" className="text-[12px] tracking-[0.04em] text-ink-700/70 mb-5 lg:mb-8 flex flex-wrap items-center gap-x-2 gap-y-1">
            <a href={home} className="hover:text-ink-900 transition-colors">Home</a><span aria-hidden="true" className="text-ink-900/25">/</span>
            {product.category && (
                <>
                    <Link href={product.category.url} className="hover:text-ink-900 transition-colors">{product.category.name}</Link><span aria-hidden="true" className="text-ink-900/25">/</span>
                </>
            )}
            <span className="text-ink-900 truncate max-w-[60vw]">{product.name}</span>
        </nav>
    );
}

/* ── Gallery: swipeable media track, zoom lightbox, inline video ──────────── */
const PlayGlyph = ({ className }) => (
    <svg aria-hidden="true" className={className} fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z" /></svg>
);

function Gallery({ product, img, setImg, variantId }) {
    const images = product.images;
    const videos = product.videos;
    // One scroll-snap slide per media item. The video is the second slide,
    // right after the main photo (owner, 2026-12-01: shoppers were not
    // scrolling down to the story row that used to play it), so one swipe —
    // or its card in the strip below — finds it.
    const slides = useMemo(() => {
        const photos = images.map((im, n) => ({ kind: 'image', n: n + 1, ...im }));
        const clips = videos.map((v, n) => ({ kind: 'video', n: n + 1, poster: v.thumb || images[0]?.thumb || images[0]?.url || null, ...v }));
        return photos.length ? [photos[0], ...clips, ...photos.slice(1)] : clips;
    }, [images, videos]);
    const total = slides.length;

    const [zoom, setZoom] = useState(null);         // url in the lightbox | null
    const [embedOn, setEmbedOn] = useState(null);   // slide index whose YouTube/Vimeo player is open
    const [active, setActive] = useState(0);        // follows the scroll, frame by frame
    const [settled, setSettled] = useState(0);      // the slide the track came to rest on
    const track = useRef(null);
    const raf = useRef(0);
    const settle = useRef(0);
    const mounted = useRef(false);
    const players = useRef({});                     // slide index -> GalleryVideo handle

    useEffect(() => {
        const esc = (e) => e.key === 'Escape' && setZoom(null);
        window.addEventListener('keydown', esc);
        return () => {
            window.removeEventListener('keydown', esc);
            if (raf.current) cancelAnimationFrame(raf.current);
            clearTimeout(settle.current);
        };
    }, []);

    const current = img || images[0]?.url || '';

    const indexAt = () => {
        const el = track.current;
        if (!el || !el.clientWidth) return null;
        return Math.max(0, Math.min(total - 1, Math.round(el.scrollLeft / el.clientWidth)));
    };

    const scrollTo = useCallback((i, behavior = 'smooth') => {
        const el = track.current;
        if (!el || total === 0) return;
        const next = Math.max(0, Math.min(total - 1, i));
        el.scrollTo({ left: next * el.clientWidth, behavior });
    }, [total]);

    const onScroll = () => {
        // The counter and thumbs follow the scroll position, throttled to a
        // frame so a fast flick does not re-render on every pixel.
        if (!raf.current) {
            raf.current = requestAnimationFrame(() => {
                raf.current = 0;
                const i = indexAt();
                if (i !== null) setActive(i);
            });
        }
        // Everything else waits for the snap to settle: a smooth scroll from
        // slide 0 to slide 3 passes 1 and 2, and reporting those as chosen
        // would re-target the scroll mid-flight — and start a video the
        // shopper was only passing. Landing on a photo keeps the rest of the
        // page in sync; landing on a video plays it; leaving one pauses it.
        clearTimeout(settle.current);
        settle.current = setTimeout(() => {
            const i = indexAt();
            if (i === null) return;
            const slide = slides[i];
            setSettled(i);
            if (slide.kind === 'image' && slide.url !== current) setImg(slide.url);
            if (embedOn !== null && embedOn !== i) setEmbedOn(null);
        }, 120);
    };

    // `img` changed from outside (a variant pick): bring that photo into view.
    // Skipped when the track is already there, so the swipe that set `img`
    // does not fight its own momentum. Keyed on the variant too: parked on a
    // video, picking a variant whose photo is already `current` changes no
    // URL, and the photo would otherwise stay out of view.
    useEffect(() => {
        const i = slides.findIndex((s) => s.kind === 'image' && s.url === current);
        const behavior = mounted.current ? 'smooth' : 'auto';
        mounted.current = true;
        if (i < 0 || indexAt() === null) return;
        if (indexAt() !== i) scrollTo(i, behavior);
    }, [current, variantId]);

    // Arrow keys work from anywhere in the gallery — track, paddles or thumbs.
    const onKey = (e) => {
        if (e.target.tagName === 'VIDEO') return;   // the player's own seek keys
        if (e.key === 'ArrowLeft') { e.preventDefault(); scrollTo(active - 1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); scrollTo(active + 1); }
    };

    return (
        <div onKeyDown={total > 1 ? onKey : undefined}>
            <div
                className="aspect-square overflow-hidden rounded-[22px] lg:rounded-[28px] bg-mist-100 group relative focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-900"
                tabIndex={total > 1 ? 0 : undefined}
            >
                {total > 0 ? (
                    <div
                        ref={track}
                        onScroll={onScroll}
                        role="group"
                        aria-roledescription="carousel"
                        aria-label="Product media"
                        className="flex h-full w-full overflow-x-auto snap-x snap-mandatory overscroll-x-contain"
                        style={{ scrollbarWidth: 'none', msOverflowStyle: 'none', WebkitOverflowScrolling: 'touch' }}
                    >
                        {slides.map((s, i) => s.kind === 'image' ? (
                            <div key={`img-${s.id}`} role="group" aria-roledescription="slide" aria-label={`Photo ${s.n} of ${images.length}`} className="relative h-full w-full shrink-0 snap-center">
                                <img
                                    src={s.url}
                                    alt={s.alt || product.name}
                                    {...(s.thumb ? { srcSet: `${s.thumb} 450w, ${s.url} 1200w`, sizes: '(min-width: 1024px) 50vw, 100vw' } : {})}
                                    {...(i === 0 ? { fetchPriority: 'high' } : { loading: 'lazy' })}
                                    decoding="async"
                                    className="h-full w-full object-cover cursor-zoom-in"
                                    onClick={() => setZoom(s.url)}
                                />
                                <span className="absolute bottom-4 right-4 grid place-items-center w-10 h-10 rounded-full glass text-ink-900 opacity-0 group-hover:opacity-100 transition pointer-events-none">
                                    <Icon name="zoomIn" className="w-4 h-4" />
                                </span>
                            </div>
                        ) : (
                            <div key={`vid-${s.n}`} role="group" aria-roledescription="slide" aria-label={`Video ${s.n} of ${videos.length}`} className="relative h-full w-full shrink-0 snap-center bg-ink-900">
                                {s.embed ? (
                                    // Poster + play button until tapped: a live iframe swallows
                                    // touch events and would kill swiping through the track.
                                    embedOn === i ? (
                                        <iframe src={`${s.embed}?autoplay=1`} title={`Video ${s.n}`} className="absolute inset-0 h-full w-full" allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen />
                                    ) : (
                                        <button type="button" onClick={() => setEmbedOn(i)} aria-label={`Play video ${s.n}`} className="absolute inset-0 grid place-items-center">
                                            {s.poster && <img src={s.poster} alt="" loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover opacity-80" />}
                                            <span className="relative grid h-14 w-14 place-items-center rounded-full bg-white/90 text-ink-900 shadow">
                                                <PlayGlyph className="w-6 h-6" />
                                            </span>
                                        </button>
                                    )
                                ) : (
                                    <GalleryVideo ref={(h) => { players.current[i] = h; }} src={s.src} poster={s.poster} on={settled === i} label={`${product.name} video`} />
                                )}
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="flex h-full items-center justify-center text-ink-300">No image</div>
                )}

                {total > 1 && active > 0 && (
                    <button type="button" onClick={() => scrollTo(active - 1)} aria-label="Previous"
                        className="hidden md:grid place-items-center absolute left-4 top-1/2 -translate-y-1/2 z-10 w-12 h-12 rounded-full glass shadow-[0_10px_30px_-12px_rgb(0_0_0/0.35)] text-ink-900 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 transition hover:scale-105"><Icon name="chevronRight" className="w-4 h-4 rotate-180" strokeWidth={2} /></button>
                )}
                {total > 1 && active < total - 1 && (
                    <button type="button" onClick={() => scrollTo(active + 1)} aria-label="Next"
                        className="hidden md:grid place-items-center absolute right-4 top-1/2 -translate-y-1/2 z-10 w-12 h-12 rounded-full glass shadow-[0_10px_30px_-12px_rgb(0_0_0/0.35)] text-ink-900 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 transition hover:scale-105"><Icon name="chevronRight" className="w-4 h-4" strokeWidth={2} /></button>
                )}

                {total > 1 && (
                    <span className="absolute bottom-4 left-4 z-10 rounded-full glass px-3 py-1 text-[11px] font-medium tracking-[0.1em] tabular-nums text-ink-900 pointer-events-none">
                        {active + 1} / {total}
                    </span>
                )}
            </div>

            {zoom && (
                <div className="fixed inset-0 z-[80] bg-ink-900/90 backdrop-blur-md flex items-center justify-center p-4 pop-in" onClick={() => setZoom(null)}>
                    <img src={zoom} alt={product.name} className="max-h-[90vh] max-w-[92vw] rounded-[20px] object-contain" />
                    <button type="button" aria-label="Close image" className="absolute top-5 right-5 grid place-items-center w-11 h-11 rounded-full bg-white/10 text-white hover:bg-white hover:text-ink-900 transition-colors"><Icon name="close" className="w-5 h-5" strokeWidth={1.8} /></button>
                </div>
            )}

            {total > 1 && (
                <div className="mt-3 lg:mt-4 grid grid-cols-5 sm:grid-cols-6 gap-2 lg:gap-3">
                    {slides.map((s, i) => s.kind === 'image' ? (
                        <button
                            key={`t-img-${s.id}`}
                            type="button"
                            onClick={() => scrollTo(i)}
                            aria-label={`View photo ${s.n}`}
                            aria-current={active === i ? 'true' : undefined}
                            className={`aspect-square overflow-hidden rounded-xl bg-mist-100 transition duration-300 ${active === i ? 'ring-2 ring-ink-900 ring-offset-2 ring-offset-gold-50' : 'opacity-60 hover:opacity-100'}`}
                        >
                            <img src={s.thumb || s.url} alt="" loading="lazy" decoding="async" className="h-full w-full object-cover" />
                        </button>
                    ) : (
                        // The video's card. Tapping it is a tap the browser
                        // counts, so the clip starts with its sound on.
                        <button
                            key={`t-vid-${s.n}`}
                            type="button"
                            onClick={() => { scrollTo(i); if (s.embed) setEmbedOn(i); else players.current[i]?.prime(); }}
                            aria-label={`Play video ${s.n}`}
                            aria-current={active === i ? 'true' : undefined}
                            className={`relative aspect-square overflow-hidden rounded-xl bg-ink-900 transition duration-300 ${active === i ? 'ring-2 ring-ink-900 ring-offset-2 ring-offset-gold-50' : 'hover:opacity-90'}`}
                        >
                            {s.poster && <img src={s.poster} alt="" loading="lazy" decoding="async" className="h-full w-full object-cover opacity-75" />}
                            <span className="absolute inset-0 grid place-items-center">
                                <span className="grid h-8 w-8 place-items-center rounded-full bg-white/95 text-ink-900 shadow">
                                    <PlayGlyph className="w-4 h-4" />
                                </span>
                            </span>
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/**
 * The product's clip as a gallery slide: plays by itself, with sound, the
 * moment its slide is the one on screen, and pauses when the shopper swipes
 * on or scrolls away (owner, 2026-12-01).
 *
 * "With sound" is as far as a browser allows it (videoSound.js). A tap on the
 * video's card or on the slide calls prime(), which starts the clip unmuted
 * inside that tap — the one moment phones accept sound — and after that the
 * site's rules keep it in step. Arriving by swipe before any tap on the page
 * plays it silently, and the "Tap for sound" chip says what the next tap
 * anywhere will do. The file is not fetched until the slide is first chosen,
 * so a shopper who never looks pays nothing.
 *
 * `src` is set on the element by hand, never as a prop: React re-setting the
 * attribute would restart the load and cancel a play() already under way.
 */
const GalleryVideo = forwardRef(function GalleryVideo({ src, poster, on, label }, handle) {
    const el = useRef(null);
    const [shown, setShown] = useState(false);     // first frame decoded — fade the clip over the poster
    const [playing, setPlaying] = useState(false);
    const { ref: register, setUserPaused } = useAutoVideo({ enabled: on, autoplay: true, sound: true });
    const { wanted, unlocked } = useSoundPref();
    const audible = wanted && unlocked;

    const setEl = useCallback((node) => { el.current = node; register(node); }, [register]);

    const attach = () => {
        const v = el.current;
        if (v && !v.getAttribute('src')) v.src = src;
        return v;
    };

    const prime = () => {
        const v = attach();
        if (!v) return;
        setUserPaused(false);
        v.muted = !wanted;
        const p = v.play();
        if (p?.catch) p.catch(() => { v.muted = true; v.play().catch(() => {}); });
    };
    useImperativeHandle(handle, () => ({ prime }));

    useEffect(() => {
        if (!on) return;
        attach();
        setUserPaused(false);   // choosing the slide again plays it again
    }, [on]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <>
            {poster && <img src={poster} alt="" loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover" />}
            <video ref={setEl} muted loop playsInline preload="auto" aria-label={label} tabIndex={-1}
                onLoadedData={() => setShown(true)}
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                className={`absolute inset-0 h-full w-full object-cover transition-opacity duration-500 ${shown ? 'opacity-100' : 'opacity-0'}`} />
            {!playing && (
                <button type="button" onClick={prime} aria-label="Play video" className="absolute inset-0 grid place-items-center">
                    <span className="grid h-14 w-14 place-items-center rounded-full bg-white/90 text-ink-900 shadow"><PlayGlyph className="w-6 h-6" /></span>
                </button>
            )}
            {on && playing && wanted && !unlocked && (
                <span className="pointer-events-none absolute left-1/2 top-4 -translate-x-1/2 rounded-full bg-ink-900/75 px-3 py-1.5 text-[11px] font-medium tracking-wide text-white backdrop-blur-sm">
                    Tap for sound
                </span>
            )}
            <div className="absolute bottom-3 right-3 z-10 flex gap-2">
                <button type="button" onClick={() => setSoundWanted(!audible)} aria-pressed={audible} aria-label={audible ? 'Turn sound off' : 'Turn sound on'}
                    className="grid h-10 w-10 place-items-center rounded-full border border-white/50 bg-ink-900/70 text-white backdrop-blur-sm transition hover:bg-ink-900/85 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <SpeakerGlyph on={audible} className="w-4 h-4" />
                </button>
                <button type="button" onClick={() => (playing ? setUserPaused(true) : prime())} aria-label={playing ? 'Pause video' : 'Play video'}
                    className="grid h-10 w-10 place-items-center rounded-full border border-white/50 bg-ink-900/70 text-white backdrop-blur-sm transition hover:bg-ink-900/85 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    {playing
                        ? <svg aria-hidden="true" className="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M7 5h4v14H7zm6 0h4v14h-4z" /></svg>
                        : <PlayGlyph className="w-4 h-4" />}
                </button>
            </div>
        </>
    );
});

/* ── Buy box ──────────────────────────────────────────────────────────────── */
function BuyBox({ product, purchase, offerTiers, pdpOffers, myOffers, pdpPoints, moissaniteSpecs, sizeGuide, reviews, loved, lovesCount, ui, chrome, ladderQuote, onOpenReviews }) {
    const { add, gift } = useCart();
    const preorder = product.preorder;
    const lang = chrome?.lang || 'en';
    const ladderText = ladderPriceLine(ladderQuote, purchase, product, lang);
    const [sizing, setSizing] = useState(false);
    const closeSizing = useCallback(() => setSizing(false), []);

    const addToCart = async () => {
        if (!purchase.canBuy) return;
        await add(product.add_url, {
            variant_id: purchase.variantId === 'none' ? '' : purchase.variantId,
            qty: purchase.qty,
        }, purchase.addTrack());
    };

    // Buy now → Inertia POST; the server adds the line and redirects to
    // /checkout, which then renders in place (no page reload).
    const [buying, setBuying] = useState(false);
    // The Pixel's AddToCart id goes with the post (Meta audit, 2026-09-17).
    // It used to be made and thrown away, and CartController::buyNow only
    // sends its Conversions API AddToCart when an id arrives to pair it with
    // — so the page's strongest intent reached Meta from the browser alone.
    const buyNow = () => {
        if (!purchase.canBuy || buying) return;
        const eventId = purchase.makeAddEvent();
        setBuying(true);
        router.post(product.buynow_url, {
            variant_id: purchase.variantId === 'none' ? '' : purchase.variantId,
            qty: purchase.qty,
            event_id: eventId,
        }, { onFinish: () => setBuying(false) });
    };

    const hasBundle = offerTiers.some((t) => t.min_qty >= 2);
    const allPreorder = offerTiers.length > 0 && offerTiers.every((t) => t.preorder_only);

    return (
        <div>
            {/* The heart and "Ask for it as a gift" on the eyebrow line (Nov
                2026). They were a row of three words under the stars — Love,
                Share, Drop a hint — and the owner found it busy; Share went,
                and the hint got words that say what it is for. */}
            {/* With "আরও জানুন" added (Dec 2026) a phone has no room left for
                the category beside the buttons — it shrank to "BR…" — so on a
                phone it steps aside; the breadcrumb above already names it. */}
            <div className="mb-4 flex items-center justify-between gap-3">
                {product.category ? <p className={`eyebrow min-w-0 truncate ${product.guide ? 'hidden sm:block' : ''}`}>{product.category.name}</p> : <span />}
                <div className={`-my-2 flex shrink-0 items-center gap-1 ${product.guide ? '-ml-0.5 sm:ml-0 -mr-2' : '-mr-2'}`}>
                    {product.guide && <MoreAbout lang={lang} />}
                    <GiftAsk product={product} storeName={chrome?.storeName} lang={lang} />
                    <LoveButton url={product.love_url} loved={loved} count={lovesCount} />
                </div>
            </div>
            <h1 className="display text-[2.1rem] sm:text-[2.6rem] lg:text-5xl">{product.name}</h1>

            {/* Five grey stars under a heading say "nobody bought this"; with no
                reviews yet the line is just the invitation. */}
            {reviews.count > 0 ? (
                <a href="#reviews" onClick={() => onOpenReviews?.()} className="mt-2 flex items-center gap-2 text-sm group">
                    <span className="flex text-gold-500">
                        {[1, 2, 3, 4, 5].map((i) => <Star key={i} off={i > Math.round(reviews.avg)} />)}
                    </span>
                    <span className="text-ink-700/70 group-hover:text-ink-900 underline-offset-4 group-hover:underline">
                        {reviews.avg} · {reviews.count} review{reviews.count > 1 ? 's' : ''}
                    </span>
                </a>
            ) : (
                <a href="#reviews" onClick={() => onOpenReviews?.(true)} className="mt-3 inline-block text-sm text-ink-700/70 hover:text-ink-900 lux-link">Be the first to review</a>
            )}

            <div className="mt-6 pt-6 border-t border-ink-900/[0.08] flex items-baseline gap-3 flex-wrap">
                <span className="text-[1.9rem] leading-none font-semibold tracking-[-0.02em] text-ink-900">{purchase.priceText()}</span>
                {purchase.compareText() && (
                    <>
                        <span className="text-ink-500 line-through">{purchase.compareText()}</span>
                        <span className="rounded-full bg-gold-500 px-2.5 py-1 text-[11px] font-semibold text-ink-900">Save {purchase.discountPct}%</span>
                    </>
                )}
                {purchase.offerPercent > 0 && (
                    <span className="badge bg-success-100 text-success-700">Bundle price · save {money(purchase.savings)}</span>
                )}
                {/* Warranty (owner, 2026-11-27): at the price, where the buyer
                    weighs cost against risk — the spot marketplaces use. */}
                {product.warranty && (
                    <span className="sm:ml-auto self-center inline-flex items-center gap-1.5 rounded-full border border-success-200 bg-success-50 py-1.5 pl-2 pr-3 text-[12px] font-semibold tracking-[0.01em] text-success-700">
                        <Icon name="shieldCheck" className="w-4 h-4 shrink-0" strokeWidth={1.8} />
                        {product.warranty}
                    </span>
                )}
            </div>

            {/* The reward ladder on the price — one line, not a panel. */}
            {ladderText && (
                <p className="mt-3 flex items-start gap-1.5 text-[13px] font-medium leading-snug text-ink-800" lang={lang} aria-live="polite">
                    <Icon name="gift" className="w-4 h-4 shrink-0 mt-px text-gold-600" strokeWidth={1.8} />
                    <span>{ladderText}</span>
                </p>
            )}

            {product.short_description && <p className="mt-5 text-[15px] leading-relaxed text-ink-700/80">{product.short_description}</p>}

            {/* Quantity / bundle offer tiers */}
            {offerTiers.length > 0 && (
                <div className={`mt-6 rounded-[20px] p-4 sm:p-5 ${allPreorder ? 'border border-promo-200 bg-promo-50/60' : 'bg-mist-50 border border-ink-900/[0.06]'}`}>
                    <p className="text-sm font-semibold text-ink-800 flex items-center gap-1.5">
                        <Icon name={allPreorder ? 'calendar' : 'gift'} className="w-4 h-4 shrink-0" />
                        {allPreorder ? 'Pre-order offer' : hasBundle ? 'Buy more, save more' : 'Offer on this piece'}
                    </p>
                    <div className="mt-3 grid gap-2">
                        {offerTiers.map((tier, i) => {
                            const applied = purchase.qty >= tier.min_qty;
                            return (
                                <button
                                    key={i}
                                    type="button"
                                    onClick={() => purchase.setQty(Math.max(purchase.qty, tier.min_qty))}
                                    className={`relative w-full text-left rounded-2xl border px-4 py-3 text-sm transition-colors duration-300 ${tier.preorder_only ? 'border-promo-300' : (tier.highlight ? 'border-ink-900/40' : 'border-ink-900/10')} ${applied ? '!border-ink-900 bg-white ring-1 ring-ink-900' : 'hover:border-ink-900/50 bg-white'}`}
                                >
                                    {tier.badge && (
                                        <span className={`absolute -top-2.5 right-4 rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-[0.08em] ${tier.preorder_only ? 'bg-promo-600 text-white' : 'bg-gold-500 text-ink-900'}`}>
                                            {tier.badge}
                                        </span>
                                    )}
                                    <span className="flex items-center justify-between gap-3">
                                        <span className="font-medium">{tier.label}</span>
                                        {applied && <span className="text-xs text-ink-900 font-medium shrink-0 inline-flex items-center gap-1"><span className="grid place-items-center w-4 h-4 rounded-full bg-ink-900 text-white"><Icon name="check" className="w-2.5 h-2.5" strokeWidth={3} /></span>applied</span>}
                                    </span>
                                    <span className="mt-0.5 block text-xs text-ink-700/70">
                                        {tier.min_qty >= 2
                                            ? `${tier.each_text} each · save ${tier.save_total_text} on ${tier.min_qty}`
                                            : `${tier.each_text} instead of ${tier.price_text} · you save ${tier.save_each_text}`}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}

            {/* Storewide offers shown on the PDP */}
            {pdpOffers.length > 0 && (
                <ul className="mt-4 flex flex-col gap-2">
                    {pdpOffers.map((o, i) => (
                        <li key={i} className="flex items-start gap-2 text-[13px] text-ink-800">
                            <Icon name="check" className="w-3.5 h-3.5 text-success-600 mt-[3px] shrink-0" strokeWidth={2.5} />
                            <span>
                                {o.badge && <span className="mr-1.5 inline-block rounded-full bg-success-600 px-1.5 py-[2px] text-[9.5px] font-semibold uppercase tracking-[0.06em] text-white align-[1px]">{o.badge}</span>}
                                <strong className="font-semibold">{o.title}</strong>
                                {o.description && <span className="text-ink-700/70"> — {o.description}</span>}
                                {o.ends && (
                                    <span className="ml-1.5 inline-flex items-center gap-1 whitespace-nowrap font-semibold text-danger-600">
                                        <Icon name="clock" className="w-3.5 h-3.5 shrink-0" strokeWidth={2} />
                                        <OfferCountdown ends={o.ends} lang={lang} />
                                    </span>
                                )}
                                {o.members_only && !ui.isMember && <> · <a href={ui.registerUrl} className="text-ink-900 underline underline-offset-2">Register to unlock</a></>}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {/* Personalised offers */}
            {myOffers.length > 0 && (
                <ul className="mt-3 flex flex-col gap-2">
                    {myOffers.map((o, i) => (
                        <li key={i} className="flex items-start gap-2 text-[13px] text-ink-800">
                            <Icon name="gift" className="w-3.5 h-3.5 text-gold-600 mt-[3px] shrink-0" strokeWidth={2} />
                            <span>
                                <span className="mr-1.5 inline-block rounded-full bg-ink-900 px-1.5 py-[2px] text-[9.5px] font-semibold uppercase tracking-[0.06em] text-white align-[1px]">{o.reward}</span>
                                <strong className="font-semibold">{o.title}</strong>
                                {o.message && <span className="text-ink-700/70"> — {o.message}</span>}
                                <span className="text-ink-700/70">{o.until ? ` · until ${o.until}` : ''}</span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {product.low_stock != null && (
                <div className="mt-4 flex items-center gap-2 text-sm text-danger-600 font-medium">
                    <span className="relative flex h-2 w-2">
                        <span className="animate-ping absolute h-2 w-2 rounded-full bg-danger-400 opacity-75"></span>
                        <span className="relative rounded-full h-2 w-2 bg-danger-500"></span>
                    </span>
                    Hurry — only {product.low_stock} left in stock!
                </div>
            )}

            {/* Variant picker */}
            {purchase.hasVariants && (
                <div className="mt-6 space-y-4">
                    <AttributePickers purchase={purchase} sizeAttr={sizeGuide?.attribute} onFindSize={() => setSizing(true)} />
                    {!purchase.matched && <p className="text-xs text-ink-700/70">Select options to see price &amp; availability.</p>}
                    {purchase.matched && !purchase.variantInStock && <p className="text-xs text-danger-600 font-medium">This combination is sold out.</p>}
                </div>
            )}
            {sizing && sizeGuide && <SizeFinder guide={sizeGuide} purchase={purchase} onClose={closeSizing} />}

            {/* A moissanite piece: its carat / metal / weight card in place of
                "why buy from us" (MoissaniteSpecs, owner 2026-12-14). */}
            {moissaniteSpecs?.items?.length > 0 && (
                <div className="mt-7 rounded-[20px] border border-ink-900/10 bg-mist-50 p-4 sm:p-5">
                    <p className="mb-3.5 eyebrow flex items-center gap-2">
                        <Icon name="diamond" className="w-4 h-4 text-ink-900" />
                        {moissaniteSpecs.heading}
                    </p>
                    <dl className="grid grid-cols-2 gap-x-5 gap-y-3.5">
                        {moissaniteSpecs.items.map((s) => (
                            <div key={s.key} className={`min-w-0 ${s.key === 'certificate' ? 'col-span-2' : ''}`}>
                                <dt className="text-[11px] uppercase tracking-[0.08em] text-ink-700/70">{s.label}</dt>
                                <dd className="mt-0.5 text-sm font-semibold leading-snug text-ink-900">{s.value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            )}

            {/* "Why buy from us" — product, else category, else store-wide list */}
            {!(moissaniteSpecs?.items?.length > 0) && pdpPoints?.items?.length > 0 && (
                <div className="mt-7">
                    {pdpPoints.heading && <p className="mb-3 eyebrow" lang={/[ঀ-৿]/.test(pdpPoints.heading) ? 'bn' : undefined}>{pdpPoints.heading}</p>}
                    <ul className="grid gap-2.5">
                        {pdpPoints.items.map((b, i) => (
                            <li key={i} className="flex items-start gap-3 text-sm leading-snug text-ink-800">
                                <IconOrGlyph value={b.icon} fallback="check" className="w-5 h-5 shrink-0 text-ink-900" />
                                <span className="pt-px">{b.title}{b.text ? <span className="text-ink-700/70"> — {b.text}</span> : null}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {/* Quantity */}
            <div className="mt-7 flex items-center justify-between gap-4">
                <span className="eyebrow">Quantity</span>
                <div className="inline-flex items-center rounded-full border border-ink-900/15 h-12">
                    <button type="button" onClick={() => purchase.setQty(Math.max(1, purchase.qty - 1))} aria-label="Decrease quantity" className="grid place-items-center w-12 h-full text-lg text-ink-900 rounded-full hover:bg-ink-900/[0.05]">−</button>
                    <span className="w-8 text-center font-medium tabular-nums" aria-live="polite">{purchase.qty}</span>
                    <button type="button" onClick={() => purchase.setQty(purchase.qty + 1)} aria-label="Increase quantity" className="grid place-items-center w-12 h-full text-lg text-ink-900 rounded-full hover:bg-ink-900/[0.05]">+</button>
                </div>
            </div>

            {preorder && (
                <div className="mt-6 rounded-[20px] border border-promo-200 bg-promo-50 p-4 sm:p-5">
                    <p className="text-sm font-semibold text-promo-800 flex items-center gap-1.5"><Icon name="calendar" className="w-4 h-4 shrink-0" />Pre-order item</p>
                    <p className="text-sm text-promo-700/80 mt-1">
                        {preorder.note}
                        <br />Estimated delivery: <strong>{preorder.eta}</strong>.
                    </p>
                </div>
            )}

            {/* Actions */}
            {(product.available || preorder) ? (
                <>
                    <div className="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <button type="button" onClick={addToCart} disabled={!purchase.canBuy} className="btn-outline w-full !min-h-14 text-[14px]">
                            {preorder ? 'Add pre-order to cart' : 'Add to cart'}
                        </button>
                        <button type="button" data-buy-cta onClick={buyNow} disabled={!purchase.canBuy || buying} className={`w-full !min-h-14 text-[14px] ${preorder ? 'inline-flex items-center justify-center rounded-full bg-promo-600 px-4 font-medium text-white hover:bg-promo-700 transition disabled:opacity-50' : 'btn-primary'}`}>
                            {buying ? 'Taking you to checkout…' : (preorder ? 'Book now (Pre-order)' : 'Buy now')}
                        </button>
                    </div>
                    {!purchase.canBuy && <p className="mt-2 text-xs text-danger-600">Please choose an option above.</p>}
                    <LadderRow gift={gift} lang={lang} />
                </>
            ) : (
                <>
                    <button disabled className="btn-dark w-full mt-5 !min-h-14 opacity-60">Sold out</button>
                    {ui.webPushReady && <StockNotify productId={product.id} />}
                </>
            )}

            {ui.whatsapp && (
                <a href={ui.whatsapp.url} target="_blank" rel="noopener" className="mt-2.5 flex items-center justify-center gap-2 rounded-full border border-[#25D366]/35 bg-[#25D366]/[0.07] px-4 min-h-12 text-sm font-medium text-[#128C7E] hover:bg-[#25D366]/15 transition">
                    <WhatsApp />
                    Order or ask on WhatsApp
                </a>
            )}
        </div>
    );
}

/**
 * The line under the price: "৳50 off as your 1st piece — you pay ৳1,400".
 *
 * The owner's call on 2026-09-17: the ৳50 the ladder takes off a first piece
 * was told nowhere before the cart. The saving is the server's quote (see
 * useLadderQuote) for this many pieces at this price, run through the real
 * ladder against her cart — so with a piece already in, the same page says
 * "৳60 off as your 2nd piece". Nothing about the rungs is assumed here.
 *
 * - Rows are keyed by the unit price the cart would charge (a variant can be
 *   priced differently, and a percent or gift rung then earns differently),
 *   falling back to the product's own price, which is always there.
 * - Past `max_qty` the last row stands, since every rung is climbed by then,
 *   plus the open percent rungs' share (`percent`) of each piece beyond it: a
 *   flat rung is paid once, but a percent rung takes its cut of every piece.
 *   Row two of [1: ৳50 off, 2: 10% off] on a ৳1,000 piece is ৳250, and three
 *   pieces are ৳350, not ৳250 again.
 * - "You pay" is the price printed just above (a quantity offer included,
 *   since the cart takes that on top of the ladder) times the pieces, less
 *   the ladder. It is the ladder's figure, not a checkout total — member
 *   prices, coupons and delivery come later — so it is never labelled one.
 * - Before the options are chosen there is no single price to promise, so
 *   the line names the saving only.
 * - Nothing when the ladder is off, the piece (or the chosen option) cannot be
 *   bought, or this many pieces would earn nothing.
 */
function ladderPriceLine(quote, purchase, product, lang) {
    if (!quote?.by_price || !(product.available || product.preorder)) return null;
    if (purchase.matched && !purchase.variantInStock) return null;

    const rows = quote.by_price[Number(purchase.unitPrice).toFixed(2)] || quote.by_price[quote.default_price_key];
    if (!rows?.length) return null;

    const qty = Math.max(1, Number(purchase.qty) || 1);
    const row = rows[Math.min(qty, Number(quote.max_qty) || rows.length, rows.length) - 1];
    if (!row) return null;

    // Pieces past the last row, each taking the open percent at the price the
    // cart will charge — to the paisa, as the server rounds a rung's amount.
    const beyond = qty - (Number(row.qty) || qty);
    const extra = beyond > 0
        ? Math.round(beyond * (Number(purchase.unitPrice) || 0) * (Number(quote.percent) || 0)) / 100
        : 0;
    const saving = Math.round((Math.max(0, Number(row.saving) || 0) + Math.max(0, extra)) * 100) / 100;
    const perks = [
        row.free_delivery_unlocked && rewardPhrase(lang, 'Free delivery'),
        row.gift_unlocked && rewardPhrase(lang, 'Free gift'),
    ].filter(Boolean);
    if (saving <= 0 && perks.length === 0) return null;

    const one = qty === 1;
    const vars = { n: qty, nth: ordinal(lang, row.first_piece), saving: (extra <= 0 && row.saving_text) || money(saving) };

    if (saving <= 0) {
        return t(lang, one ? 'ladder.piece.perk' : 'ladder.pieces.perk', { ...vars, perks: perks.join(' + ') });
    }

    const line = !purchase.hasVariants || purchase.matched
        ? t(lang, one ? 'ladder.piece' : 'ladder.pieces', { ...vars, pay: money(Math.max(0, purchase.price * qty - saving)) })
        : t(lang, one ? 'ladder.piece.short' : 'ladder.pieces.short', vars);

    return perks.length ? `${line} + ${perks.join(' + ')}` : line;
}

function AttributePickers({ purchase, sizeAttr = null, onFindSize }) {
    return (
        <>
            {(purchase.attributesList || []).map((attr) => (
                <div key={attr.name}>
                    <div className="flex items-baseline justify-between gap-3">
                        <span className="label">
                            {attr.name}: <span className="text-ink-700/70 font-normal">{purchase.selected[attr.name] || 'Choose'}</span>
                        </span>
                        {attr.name === sizeAttr && (
                            <button type="button" onClick={onFindSize} className="shrink-0 inline-flex items-center gap-1.5 text-[13px] text-ink-800 hover:text-ink-900 lux-link">
                                <RulerGlyph className="w-4 h-4" />
                                Find my size
                            </button>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {attr.values.map((val) => {
                            const inStock = purchase.valueInStock(attr.name, val);
                            const isSel = String(purchase.selected[attr.name]) === String(val);
                            return (
                                <button
                                    key={val}
                                    type="button"
                                    disabled={!inStock}
                                    onClick={() => purchase.selectAttr(attr.name, val)}
                                    className={`rounded-full border min-h-11 px-5 text-sm transition-colors duration-300 ${isSel ? 'border-ink-900 bg-ink-900 text-white' : 'border-ink-900/15 text-ink-900 hover:border-ink-900'} ${!inStock ? 'opacity-40 line-through cursor-not-allowed' : ''}`}
                                >
                                    {val}
                                </button>
                            );
                        })}
                    </div>
                </div>
            ))}
        </>
    );
}

// A real count, shown once it is worth showing: "Loved by 2 people" under a
// heading reads as a warning, so the label stays "Love" until then.
const RulerGlyph = ({ className }) => (
    <svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <rect x="2.25" y="8.25" width="19.5" height="7.5" rx="1.5" />
        <path d="M6 8.25v3M9.75 8.25v2M13.5 8.25v3M17.25 8.25v2" />
    </svg>
);

/**
 * "Ask for it as a gift" (Nov 2026; first called "Drop a hint" / "ইঙ্গিত
 * দিন", which the owner found unclear). Jewellery is mostly bought as a gift,
 * and the person who wants it is rarely the one who pays. It opens WhatsApp —
 * how this store's customers talk — with the piece and its link written out,
 * and they choose who gets it (a husband, a parent, a friend). No number of
 * ours is involved and nothing is sent until they press send.
 */
/**
 * "আরও জানুন" beside "উপহার হিসেবে চাই" (owner, 2026-12-01): one tap down to
 * "Know your piece" — the stone, metal and finish tiles and their explainers —
 * for the shopper who wants to know what it is made of before she buys.
 */
function MoreAbout({ lang }) {
    const bn = lang === 'bn';
    const go = () => {
        const target = document.getElementById('know-your-piece');
        if (!target) return;
        const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        target.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
        // Focus follows, for keyboard and screen-reader users, without a second jump.
        target.querySelector('h2')?.focus({ preventScroll: true });
    };

    return (
        <button
            type="button"
            onClick={go}
            lang={bn ? 'bn' : undefined}
            title={bn ? 'পাথর, ধাতু ও ফিনিশের বিস্তারিত দেখুন' : 'See the stone, metal and finish'}
            className="inline-flex h-9 items-center gap-1.5 rounded-full border border-ink-900/10 px-3 text-xs font-medium text-ink-800 hover:border-ink-900/30 hover:text-ink-900 transition"
        >
            <Icon name="diamond" className="w-4 h-4" strokeWidth={1.6} />
            <span>{bn ? 'আরও জানুন' : 'Learn more'}</span>
        </button>
    );
}

function GiftAsk({ product, storeName, lang }) {
    const store = storeName || 'NoyChoy';
    const bn = lang === 'bn';
    const text = bn
        ? `এটা আমার খুব পছন্দ হয়েছে 💛 উপহার হিসেবে পেলে খুশি হব: ${product.name} (${store})
${product.url}`
        : `I'd love this as a gift 💛 ${product.name} from ${store}
${product.url}`;

    return (
        <a
            href={`https://wa.me/?text=${encodeURIComponent(text)}`}
            target="_blank"
            rel="noopener"
            title={bn ? 'WhatsApp-এ কাউকে পাঠান, যাতে তিনি এটা আপনাকে উপহার দিতে পারেন' : 'Send it on WhatsApp to someone who might gift it to you'}
            className="inline-flex h-9 items-center gap-1.5 rounded-full border border-ink-900/10 px-3 text-xs font-medium text-ink-800 hover:border-ink-900/30 hover:text-ink-900 transition"
        >
            <Icon name="gift" className="w-4 h-4" strokeWidth={1.6} />
            <span>{bn ? 'উপহার হিসেবে চাই' : 'Ask for it as a gift'}</span>
        </a>
    );
}

const LOVES_SHOWN_FROM = 10;

function LoveButton({ url, loved: initialLoved, count: initialCount }) {
    const [loved, setLoved] = useState(initialLoved);
    const [count, setCount] = useState(initialCount);
    const [busy, setBusy] = useState(false);

    const toggle = async () => {
        if (busy) return;
        setBusy(true);
        // Optimistic flip; reconciled with the server response.
        setLoved(!loved);
        setCount(count + (loved ? -1 : 1));
        try {
            const data = await fetchJson(url, { method: 'POST' });
            setLoved(data.loved);
            setCount(data.count);
        } catch (e) {
            setLoved(loved);
            setCount(count);
        } finally {
            setBusy(false);
        }
    };

    const label = loved ? 'Remove from your wishlist' : 'Save to your wishlist';
    const many = count >= LOVES_SHOWN_FROM;

    return (
        <button
            type="button"
            onClick={toggle}
            className="inline-flex h-10 min-w-10 items-center justify-center gap-1 rounded-full px-2 text-ink-700/80 hover:bg-ink-900/[0.05] hover:text-danger-500 transition"
            aria-pressed={loved}
            aria-label={many ? `${label} — loved by ${count} people` : label}
            title={many ? `Loved by ${count} people` : label}
        >
            <svg className={`w-[22px] h-[22px] transition ${loved ? 'text-danger-500' : ''}`} fill={loved ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24" aria-hidden="true"><path strokeLinecap="round" strokeLinejoin="round" d="M21 8.25c0-2.485-2.02-4.5-4.5-4.5-1.74 0-3.25.99-4 2.44-.75-1.45-2.26-2.44-4-2.44A4.5 4.5 0 003 8.25c0 7.22 9 12 9 12s9-4.78 9-12z" /></svg>
            {many && <span className="text-xs tabular-nums text-ink-700/70" aria-hidden="true">{count}</span>}
        </button>
    );
}

function StockNotify({ productId }) {
    const [state, setState] = useState('idle');
    const [busy, setBusy] = useState(false);

    const notifyMe = async () => {
        if (busy || !window.wpEnsure) return;
        setBusy(true);
        try {
            const sub = await window.wpEnsure();
            if (!sub) { setState('denied'); return; }
            const res = await fetch('/push/watch-stock', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
                body: JSON.stringify({ product_id: productId, endpoint: sub.endpoint }),
            });
            setState(res.ok ? 'done' : 'idle');
        } catch (e) {
            setState('idle');
        } finally {
            setBusy(false);
        }
    };

    if (state === 'done') {
        return <p className="text-sm text-success-700 text-center mt-3 flex items-center justify-center gap-1.5"><Icon name="check" className="w-4 h-4" />We'll notify you the moment it's back in stock.</p>;
    }

    return (
        <div className="mt-3">
            <button type="button" onClick={notifyMe} disabled={busy} className="btn-outline w-full inline-flex items-center justify-center gap-2 disabled:opacity-50">
                <Icon name="bell" className="w-4 h-4" strokeWidth={1.6} />
                <span>{busy ? 'Setting up…' : 'Notify me when available'}</span>
            </button>
            {state === 'denied' && <p className="text-xs text-ink-700/70 text-center mt-1">Enable notifications in your browser to use this.</p>}
        </div>
    );
}

/* ── Story rows ───────────────────────────────────────────────────────────────
   Large heading + short paragraph beside a photo or the product video, sides
   alternating — the .com store's "Product story rows". Each row is its own
   <section>, so the scroll-reveal fades them in one at a time. The picture
   comes resolved from App\Support\Storefront\StorySections. */
function StorySections({ sections, name }) {
    if (!sections?.length) return null;
    return (
        <div className="mt-14 sm:mt-20 space-y-14 md:space-y-[72px]">
            {sections.map((s, i) => {
                const alt = s.heading || name;
                return (
                    <section key={i} className="grid md:grid-cols-2 gap-6 md:gap-12 lg:gap-20 items-center">
                        {s.media && (
                            // First in the DOM, so a phone always shows the picture
                            // above its copy; only wider screens swap sides.
                            <div className={`relative overflow-hidden rounded-[24px] bg-mist-100 ${s.layout === 'left' ? '' : 'md:order-2'}`}>
                                {s.media.type === 'video'
                                    ? <StoryVideo media={s.media} alt={alt} />
                                    : <StoryImage media={s.media} alt={alt} />}
                            </div>
                        )}
                        <div className={s.media ? 'max-w-[520px] md:px-6' : 'md:col-span-2 text-center max-w-2xl mx-auto'}>
                            {s.heading && <h2 className="font-display font-normal text-ink-900 text-[2.25rem] sm:text-5xl lg:text-[3.25rem] leading-[1.1] mb-3.5">{s.heading}</h2>}
                            {s.body && <p className="text-base leading-[1.75] tracking-[0.03em] text-ink-900/75 whitespace-pre-line">{s.body}</p>}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}

const STORY_SIZES = '(min-width: 1280px) 584px, (min-width: 768px) 46vw, 100vw';

/** Never taller than square: a portrait shot crops a little top and bottom
 *  rather than pushing its copy half a screen away. */
const storyRatio = (w, h) => (w && h ? Math.max(1, w / h) : 1);

function StoryImage({ media, alt }) {
    const [ratio, setRatio] = useState(1);
    return (
        <div className="relative w-full" style={{ aspectRatio: ratio }}>
            <img src={media.src} srcSet={media.srcset || undefined} sizes={STORY_SIZES} alt={alt} loading="lazy" decoding="async"
                onLoad={(e) => setRatio(storyRatio(e.currentTarget.naturalWidth, e.currentTarget.naturalHeight))}
                className="absolute inset-0 h-full w-full object-cover" />
        </div>
    );
}

/** Plays by itself unless the visitor asked for less motion or less data. */
function storyAutoplay() {
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return false;
    const c = navigator.connection;
    return !(c && (c.saveData || /2g$/.test(c.effectiveType || '')));
}

/**
 * The product's own clip, looped, playing only while it is on screen, with
 * sound by the site-wide rules (videoSound.js: audible from the visitor's
 * first tap, or at once where the browser allows; paused when scrolled away).
 * The file (median ~4 MB) is not touched until the row is near the viewport,
 * and then only its metadata, so the box can take the clip's shape before
 * anyone sees it. On Save-Data or 2G it waits for a tap instead.
 */
function StoryVideo({ media, alt }) {
    const box = useRef(null);
    const [auto] = useState(storyAutoplay);
    const [tapped, setTapped] = useState(false);   // Save-Data: started by hand
    const [src, setSrc] = useState(null);
    const [ratio, setRatio] = useState(1);
    const [shown, setShown] = useState(false);     // first frame decoded — fade the clip over the poster
    const [playing, setPlaying] = useState(false);
    const { ref: video, setUserPaused } = useAutoVideo({ autoplay: auto || tapped, sound: true });
    const { wanted, unlocked } = useSoundPref();
    const audible = wanted && unlocked;

    useEffect(() => {
        const el = box.current;
        if (!el || !auto) return undefined;
        if (!('IntersectionObserver' in window)) { setSrc(media.src); return undefined; }
        const near = new IntersectionObserver(([e]) => {
            if (!e.isIntersecting) return;
            setSrc(media.src);
            near.disconnect();
        }, { rootMargin: '600px 0px' });
        near.observe(el);
        return () => near.disconnect();
    }, [media.src, auto]);

    const toggle = () => {
        if (!src) {
            setTapped(true);
            setSrc(media.src);
        } else {
            setUserPaused(playing);
        }
    };

    return (
        <div ref={box} className="relative w-full" style={{ aspectRatio: ratio }}>
            {media.poster && (
                <img src={media.poster.src} srcSet={media.poster.srcset || undefined} sizes={STORY_SIZES} alt="" loading="lazy" decoding="async"
                    className="absolute inset-0 h-full w-full object-cover" />
            )}
            <video ref={video} src={src || undefined} muted loop playsInline preload="metadata" aria-label={alt} tabIndex={-1}
                onLoadedMetadata={(e) => setRatio(storyRatio(e.currentTarget.videoWidth, e.currentTarget.videoHeight))}
                onLoadedData={() => setShown(true)}
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                className={`absolute inset-0 h-full w-full object-cover transition-opacity duration-500 ${shown ? 'opacity-100' : 'opacity-0'}`} />
            <div className="absolute bottom-3 right-3 flex gap-2">
                {src && (
                    <button type="button" onClick={() => setSoundWanted(!audible)} aria-pressed={audible} aria-label={audible ? 'Turn sound off' : 'Turn sound on'}
                        className="grid h-10 w-10 place-items-center rounded-full border border-white/50 bg-ink-900/70 text-white backdrop-blur-sm transition hover:bg-ink-900/85 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <SpeakerGlyph on={audible} className="w-4 h-4" />
                    </button>
                )}
                <button type="button" onClick={toggle} aria-label={playing ? 'Pause video' : 'Play video'}
                    className="grid h-10 w-10 place-items-center rounded-full border border-white/50 bg-ink-900/70 text-white backdrop-blur-sm transition hover:bg-ink-900/85 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    {playing
                        ? <svg aria-hidden="true" className="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M7 5h4v14H7zm6 0h4v14h-4z" /></svg>
                        : <PlayGlyph className="w-4 h-4" />}
                </button>
            </div>
        </div>
    );
}

function Description({ text }) {
    // Collapsed by default, at the owner's request (2026-09-17). This has
    // gone back and forth, so read the history before flipping it again:
    // collapsed on 2026-09-10 (3b873f3) because several paragraphs of copy
    // pushed the Details table, the reviews and the bundle far below the fold
    // on a phone; reopened on 2026-09-14 (8cd1139) when shoppers scrolled past
    // the heading instead of tapping it; collapsed again on 2026-09-17, with
    // the customer reviews, when the owner asked for both to start folded.
    // The copy stays in the DOM behind the `hidden` class either way, so
    // search engines still index it and the tap fetches nothing.
    const [open, setOpen] = useState(false);
    if (!text) return null;
    return (
        <section className="mt-16 max-w-3xl border-t border-ink-900/[0.08] pt-8">
            <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="w-full flex items-center justify-between gap-4 text-left">
                <h2 className="display text-3xl">Description</h2>
                <Icon name="chevronDown" className={`w-6 h-6 shrink-0 text-ink-700/50 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} strokeWidth={2} />
            </button>
            {/* Always in the DOM (collapsed via CSS) so search engines index the copy. */}
            <RichText text={text} className={`text-[15px] text-ink-700/85 mt-3 ${open ? '' : 'hidden'}`} />
        </section>
    );
}

/** The Metal / Stone / Cut / Finish table — the spec chips, grown up. */
function Details({ specs }) {
    if (!specs?.length) return null;
    return (
        <section className="mt-10 max-w-3xl">
            <h2 className="eyebrow mb-2">Details</h2>
            <dl>
                {specs.map((spec, i) => (
                    <div key={i} className="grid grid-cols-[8rem_1fr] sm:grid-cols-[10rem_1fr] gap-4 py-3.5 border-b border-ink-900/[0.08] text-sm">
                        <dt className="text-ink-700/70">{spec.label}</dt>
                        <dd className="text-ink-900">{spec.value}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

/**
 * How to look after the piece — one store-wide text from Appearance, on every
 * product page. Folded shut on arrival (owner, 2026-09-22), built like the
 * Description fold: the copy stays in the DOM behind `hidden`, so the tap
 * fetches nothing and crawlers still read it.
 */
function Care({ text }) {
    const [open, setOpen] = useState(false);
    if (!text) return null;
    return (
        <section className="mt-10 max-w-3xl border-t border-ink-900/[0.08] pt-8">
            <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="w-full flex items-center justify-between gap-4 text-left">
                <h2 className="display text-3xl">Care instructions</h2>
                <Icon name="chevronDown" className={`w-6 h-6 shrink-0 text-ink-700/50 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} strokeWidth={2} />
            </button>
            <RichText text={text} className={`text-[15px] text-ink-700/85 mt-3 ${open ? '' : 'hidden'}`} />
        </section>
    );
}

function Reviews({ product, reviews, storeReviews = [], ui, flash, reviewsOpen: open, setReviewsOpen: setOpen, writeOpen, setWriteOpen }) {
    // Folded by default (owner, 2026-11-27); the open state lives in Product so
    // the buy-box star link and "Be the first to review" can open it.
    const [rating, setRating] = useState(0);
    const [hover, setHover] = useState(0);
    const { props } = usePage();
    const errors = props.errors || {};
    const errorMsg = Object.values(errors)[0]?.[0];

    const submit = (e) => {
        e.preventDefault();
        router.post(product.review_url, new FormData(e.target), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setOpen(true),
        });
    };

    return (
        <section className="mt-10 border-t border-ink-900/[0.08] pt-8 scroll-mt-28" id="reviews">
            <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="w-full flex items-center justify-between gap-4 text-left">
                <h2 className="display text-3xl sm:text-4xl flex flex-wrap items-center gap-x-4 gap-y-1">
                    Customer reviews
                    {reviews.count > 0 && (
                        <span className="text-sm font-normal text-ink-700/70 flex items-center gap-1">
                            <Star className="w-4 h-4 text-gold-500" />
                            {Number(reviews.avg).toFixed(1)} · {reviews.count} review{reviews.count > 1 ? 's' : ''}
                        </span>
                    )}
                </h2>
                <Icon name="chevronDown" className={`w-6 h-6 shrink-0 text-ink-700/50 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} strokeWidth={2} />
            </button>

            <div className={`grid md:grid-cols-3 gap-8 mt-6 ${open ? '' : 'hidden'}`}>
                {reviews.perk > 0 && (
                    <div className="md:col-span-3">
                        {ui.isMember ? (
                            <div className="flex items-start gap-3 rounded-2xl bg-mist-50 border border-ink-900/[0.06] px-4 py-3 text-sm text-ink-800">
                                <Icon name="gift" className="w-5 h-5 shrink-0" />
                                <p><span className="font-semibold">Share a review, earn {reviews.perk.toLocaleString()} bonus points</span>{reviews.photoPerk > 0 ? ` — add a photo for +${reviews.photoPerk.toLocaleString()} more` : ''}. Points are added to your account as soon as your review is approved.</p>
                            </div>
                        ) : (
                            <div className="flex items-start gap-3 rounded-xl border border-ink-100 bg-white px-4 py-3 text-sm text-ink-700/80">
                                <Icon name="gift" className="w-5 h-5 shrink-0" />
                                <p>Members earn <span className="font-semibold text-gold-700">{reviews.perk.toLocaleString()} bonus points</span> for every approved review{reviews.photoPerk > 0 ? ` (+${reviews.photoPerk.toLocaleString()} with a photo)` : ''}. <a href={ui.loginUrl} className="font-medium text-gold-700 underline">Sign in</a> or <a href={ui.registerUrl} className="font-medium text-gold-700 underline">join free</a> to start earning.</p>
                            </div>
                        )}
                    </div>
                )}

                {/* Summary */}
                <div>
                    {reviews.count ? (
                        <>
                            <div className="flex items-end gap-2">
                                <span className="text-4xl font-semibold">{reviews.avg}</span>
                                <span className="text-ink-700/70 mb-1">/ 5</span>
                            </div>
                            <div className="flex text-gold-500 mt-1">
                                {[1, 2, 3, 4, 5].map((i) => <Star key={i} className="w-5 h-5" off={i > Math.round(reviews.avg)} />)}
                            </div>
                            <p className="text-sm text-ink-700/70 mt-1">{reviews.count} review{reviews.count > 1 ? 's' : ''}</p>
                            <div className="mt-4 space-y-1.5">
                                {Object.entries(reviews.dist).sort((a, b) => b[0] - a[0]).map(([star, n]) => (
                                    <div key={star} className="flex items-center gap-2 text-xs">
                                        <span className="w-6 text-ink-700/70">{star}★</span>
                                        <div className="flex-1 h-2 rounded-full bg-ink-100 overflow-hidden">
                                            <div className="h-full bg-ink-900" style={{ width: `${reviews.count ? Math.round(n / reviews.count * 100) : 0}%` }} />
                                        </div>
                                        <span className="w-6 text-right text-ink-700/70">{n}</span>
                                    </div>
                                ))}
                            </div>
                        </>
                    ) : (
                        <>
                            <p className="font-display text-xl text-ink-900">No reviews for this piece yet</p>
                            <p className="text-sm text-ink-700/70 mt-1">Be the first to share how it looks on you.</p>
                            {storeReviews.length > 0 && (
                                <p className="text-sm text-ink-700/70 mt-4">Meanwhile, here is what customers say about our other pieces.</p>
                            )}
                        </>
                    )}
                </div>

                {/* List + write form */}
                <div className="md:col-span-2 space-y-6">
                    {/* No reviews of its own: the store's recent 5-star reviews
                        of other pieces, each naming the piece it is about. */}
                    {reviews.count === 0 && storeReviews.map((review, i) => (
                        <div key={`s${i}`} className="border-b border-ink-100 pb-5 last:border-0">
                            <div className="flex items-center gap-2 flex-wrap">
                                <span className="flex text-gold-500">
                                    {[1, 2, 3, 4, 5].map((s) => <Star key={s} off={s > review.rating} />)}
                                </span>
                                <span className="font-medium text-sm">{review.author}</span>
                                {review.verified && <span className="badge bg-success-100 text-success-700 text-[10px]">Verified buyer</span>}
                                <span className="text-xs text-ink-700/70 ml-auto">{review.date}</span>
                            </div>
                            {review.title && <p className="font-medium mt-2">{review.title}</p>}
                            {review.body && <p className="text-sm text-ink-700/80 mt-1">{review.body}</p>}
                            {review.product && (
                                <Link href={review.product.url} className="mt-2 inline-flex items-center gap-1 text-xs text-ink-700/70 hover:text-ink-900">
                                    On <span className="underline underline-offset-2">{review.product.name}</span>
                                </Link>
                            )}
                        </div>
                    ))}
                    {reviews.items.map((review, i) => (
                        <div key={i} className="border-b border-ink-100 pb-5 last:border-0">
                            <div className="flex items-center gap-2 flex-wrap">
                                <span className="flex text-gold-500">
                                    {[1, 2, 3, 4, 5].map((s) => <Star key={s} off={s > review.rating} />)}
                                </span>
                                <span className="font-medium text-sm">{review.author}</span>
                                {review.verified && <span className="badge bg-success-100 text-success-700 text-[10px]">Verified buyer</span>}
                                <span className="text-xs text-ink-700/70 ml-auto">{review.date}</span>
                            </div>
                            {review.title && <p className="font-medium mt-2">{review.title}</p>}
                            {review.body && <p className="text-sm text-ink-700/80 mt-1">{review.body}</p>}
                            {review.photos.length > 0 && (
                                <div className="mt-3 flex gap-2 flex-wrap">
                                    {review.photos.map((url, j) => <img key={j} src={url} className="w-20 h-20 rounded-lg object-cover border border-ink-100" alt="Customer photo" loading="lazy" />)}
                                </div>
                            )}
                        </div>
                    ))}

                    {/* Controlled so "Be the first to review" can unfold it; the
                        toggle event keeps the state honest when the summary is
                        tapped. */}
                    <details open={writeOpen} onToggle={(e) => setWriteOpen(e.currentTarget.open)} className="rounded-[20px] border border-ink-900/10 p-5 sm:p-6">
                        <summary className="font-medium cursor-pointer">
                            <span className="inline-flex items-center gap-1.5"><Icon name="pen" className="w-4 h-4 shrink-0" />Write a review</span>
                            {reviews.perk > 0 && ui.isMember && <span className="badge bg-ink-900 text-white ml-1">+{reviews.perk.toLocaleString()} points</span>}
                        </summary>
                        {flash?.success && <p className="mt-3 text-sm text-success-700 bg-success-50 rounded p-2">{flash.success}</p>}
                        {errorMsg && <div className="mt-3 text-sm text-danger-700 bg-danger-50 rounded p-2">{errorMsg}</div>}
                        <form onSubmit={submit} className="mt-4 space-y-3" encType="multipart/form-data">
                            <div>
                                <span className="label">Your rating *</span>
                                <div className="flex gap-1" role="group" aria-label="Your rating" onMouseLeave={() => setHover(0)}>
                                    {[1, 2, 3, 4, 5].map((i) => (
                                        <button key={i} type="button" onClick={() => setRating(i)} onMouseEnter={() => setHover(i)} aria-label={`${i} star${i > 1 ? 's' : ''}`} aria-pressed={rating === i} className={`text-2xl transition ${(hover || rating) >= i ? 'text-gold-500' : 'text-ink-200'}`}>★</button>
                                    ))}
                                </div>
                                <input type="hidden" name="rating" value={rating || ''} required />
                            </div>
                            <div className="grid sm:grid-cols-2 gap-3">
                                <input name="author_name" aria-label="Your name" placeholder="Your name *" className="input" required defaultValue={ui.customerName || ''} />
                                <input name="phone" aria-label="Phone" placeholder="Phone (for verified badge)" className="input" />
                            </div>
                            <input name="title" aria-label="Headline" placeholder="Headline (optional)" className="input" />
                            <textarea name="body" aria-label="Your review" rows={3} placeholder="Share your experience…" className="input" />
                            <div>
                                <label className="label" htmlFor="review-photos">Add photos (optional, up to 4)</label>
                                <input id="review-photos" type="file" name="photos[]" accept="image/*" multiple className="input text-sm" />
                            </div>
                            <button className="btn-primary" disabled={!rating}>Submit review</button>
                            <p className="text-xs text-ink-700/70">Reviews appear after approval.</p>
                        </form>
                    </details>
                </div>
            </div>
        </section>
    );
}

function CardStrip({ title, products, cols }) {
    if (!products?.length) return null;
    return (
        <section className="mt-20 lg:mt-28">
            <h2 className="display text-3xl sm:text-4xl lg:text-5xl mb-8 lg:mb-10">{title}</h2>
            <div className={`grid ${cols} gap-x-4 gap-y-8`}>
                {products.map((p) => <ProductCard key={p.id} product={p} />)}
            </div>
        </section>
    );
}

function StickyBar({ product, purchase, ui }) {
    const { add } = useCart();
    const [scrolled, setScrolled] = useState(false);
    // The buy box's guard, which this bar never had: a double tap sent two
    // posts (the server keeps a repeat to one piece either way).
    const [buying, setBuying] = useState(false);
    const preorder = product.preorder;

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 700);
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    // One Buy now at a time (owner, 2026-12-01: "buy now button showing
    // twice"). The bar is the stand-in for the buy box's own button, so it
    // steps aside whenever that button is on screen and comes back the moment
    // it is not — above it while she looks at the photos, below it once she
    // reads on. The bottom 64px is the phone's tab bar, which covers it.
    const [ctaOnScreen, setCtaOnScreen] = useState(false);
    useEffect(() => {
        const cta = document.querySelector('[data-buy-cta]');
        if (!cta || !('IntersectionObserver' in window)) { setCtaOnScreen(false); return undefined; }
        const io = new IntersectionObserver(([e]) => setCtaOnScreen(e.isIntersecting), { rootMargin: '0px 0px -64px 0px' });
        io.observe(cta);
        return () => io.disconnect();
    }, [product.id]);

    if (!ui.stickyBar || (!product.available && !preorder)) return null;

    const visible = !ctaOnScreen && (scrolled || (typeof window !== 'undefined' && window.innerWidth < 768));

    const addToCart = async () => {
        if (!purchase.canBuy) return;
        await add(product.add_url, {
            variant_id: purchase.variantId === 'none' ? '' : purchase.variantId,
            qty: purchase.qty,
        }, purchase.addTrack());
    };

    return (
        <>
            <div className={`fixed bottom-14 md:bottom-0 inset-x-0 z-40 glass border-t border-ink-900/[0.06] shadow-[0_-12px_30px_-20px_rgb(0_0_0/0.25)] transition-[transform,opacity] duration-500 ease-[var(--ease-lux)] ${visible ? 'translate-y-0' : 'translate-y-[120%] opacity-0 pointer-events-none'}`} aria-hidden={visible ? undefined : 'true'}>
                <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 py-3 flex items-center gap-3">
                    <div className="shrink-0 hidden sm:block">
                        <div className="font-medium text-sm truncate max-w-[14rem]">{product.name}</div>
                    </div>
                    <div className="shrink-0">
                        <div className="text-xs text-ink-700/70">Total</div>
                        <div className="font-semibold text-ink-900">{money(purchase.price * purchase.qty)}</div>
                    </div>
                    <button type="button" onClick={addToCart} disabled={!purchase.canBuy} className="btn-outline whitespace-nowrap hidden sm:inline-flex">Add to cart</button>
                    <button
                        type="button"
                        onClick={() => {
                            if (!purchase.canBuy || buying) return;
                            setBuying(true);
                            // Same pairing as the buy box's Buy now: the id
                            // the Pixel used rides along for the server event.
                            const eventId = purchase.makeAddEvent();
                            router.post(product.buynow_url, { variant_id: purchase.variantId === 'none' ? '' : purchase.variantId, qty: purchase.qty, event_id: eventId }, {
                                onFinish: () => setBuying(false),
                            });
                        }}
                        disabled={!purchase.canBuy || buying}
                        className={`flex-1 ${preorder ? 'inline-flex items-center justify-center rounded-full bg-promo-600 px-4 min-h-11 font-medium text-white hover:bg-promo-700 transition disabled:opacity-50' : 'btn-primary'}`}
                    >
                        {preorder ? 'Book now' : 'Buy now'}
                    </button>
                </div>
            </div>
            <div className="md:hidden h-32" />
        </>
    );
}
