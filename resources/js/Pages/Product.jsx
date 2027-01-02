import { forwardRef, useCallback, useEffect, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { tappedImage } from '../Shared/PageGhost';
import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import RichText from '../Shared/RichText';
import Icon, { IconOrGlyph, Star, WhatsApp } from '../Shared/Icons';
import LadderRow from '../Shared/LadderRow';
import OfferCountdown from '../Shared/OfferCountdown';
import SizeFinder from '../Shared/SizeFinder';
import PieceCard from '../Shared/PieceGuide';
import SmartLink from '../Shared/SmartLink';
import { useCart } from '../Shared/CartContext';
import { useLoved } from '../Shared/Loved';
import { useOverlay } from '../Shared/overlay';
import { openBuyNow } from '../Shared/QuickCheckout';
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
                content_type: product.meta_content_type || 'product',
                value: product.price,
                currency: 'BDT',
            }, { eventID: vcEventId });
        }
    }, [product.id, vcEventId]);

    const purchase = usePurchase(pp);
    const lang = props.chrome?.lang || 'en';
    const { gift } = useCart();
    const ladder = useLadderQuote(props, gift);

    // Description, Care instructions and Reviews are tabs side by side
    // (owner, 2026-12-14: "show the Review, Care instruction, Description
    // paralelly rather than vertically"). They had been three folds stacked
    // down the page — reviews folded since 2026-11-27, the description since
    // 2026-09-17. `tab` is null until something picks one (InfoTabs then
    // shows the first it has). The state lives up here so the buy-box star
    // link, "Be the first to review" and any #reviews URL all switch to the
    // Reviews tab; "Be the first to review" also unfolds the write-a-review
    // form, since writing is what that link offers.
    const [tab, setTab] = useState(null);
    // The "what is it?" explainers behind the details card open in English
    // (owner, 2026-12-04, reversing the Bangla-first default of 12-01); the
    // switch inside the sheet flips them to Bangla.
    const [guideLang, setGuideLang] = useState('en');
    const [writeOpen, setWriteOpen] = useState(false);
    const openReviews = useCallback((write = false) => {
        setTab('reviews');
        if (write) setWriteOpen(true);
    }, []);
    useEffect(() => {
        const onHash = () => { if (window.location.hash === '#reviews') setTab('reviews'); };
        onHash();
        window.addEventListener('hashchange', onHash);
        return () => window.removeEventListener('hashchange', onHash);
    }, []);

    return (
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 pt-3 lg:pt-6 pb-8">
            <Breadcrumb product={product} />

            <div className="grid lg:grid-cols-12 gap-6 lg:gap-12 xl:gap-16 items-start">
                <div className="lg:col-span-7">
                    <Gallery
                        product={product} img={purchase.img} setImg={purchase.setImg} variantId={purchase.variantId}
                        discountPct={purchase.discountPct} reviews={props.reviews} onOpenReviews={openReviews}
                    />
                </div>
                <div className="lg:col-span-5 lg:sticky lg:top-28">
                    <BuyBox {...props} ladderQuote={ladder.quote} purchase={purchase} onOpenReviews={openReviews} guideLang={guideLang} setGuideLang={setGuideLang} />
                </div>
            </div>

            {/* Order (owner, 2026-12-14): this piece's own design line — the
                Details moved up into the card beside the buy button — then
                any story rows the owner gave their own picture, then
                Description / Care instructions / Reviews as tabs, then more
                to look at. The product video is a gallery card. "Frequently
                bought together" lives in the bag (MiniCart's "Pairs
                beautifully with"). "How to style it" stood here for a day and
                the owner took it off every product the same evening. */}
            <DesignLine story={product.guide?.story} />
            <StorySections sections={product.sections} name={product.name} />
            <InfoTabs {...props} tab={tab} setTab={setTab} writeOpen={writeOpen} setWriteOpen={setWriteOpen} />
            <CardStrip title="You may also like" products={props.related} cols="grid-cols-2 md:grid-cols-3 lg:grid-cols-5" />
            <CardStrip title="Recently viewed" products={props.recentlyViewed} cols="grid-cols-2 md:grid-cols-4" />
            <StickyBar {...props} purchase={purchase} ladderQuote={ladder.quote} />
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

    const matched = useMemo(() => {
        if (!pp.hasVariants) return null;
        if (attributes.some((a) => !selected[a.name])) return null;
        return variants.find((v) => attributes.every((a) => String(v.attrs[a.name]) === String(selected[a.name]))) || null;
    }, [pp.hasVariants, attributes, variants, selected]);

    // Is what she would buy a pre-order? The whole piece, or only the variation
    // she picked (owner, 2 Jan 2027: black on pre-order, brown as usual). With
    // nothing picked yet, only when pre-orders are all there is to buy.
    const sellable = variants.filter((v) => v.inStock);
    const preorder = !!pp.preorder || (matched
        ? !!matched.preorder
        : !!pp.hasVariants && sellable.length > 0 && sellable.every((v) => v.preorder));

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
    const offers = (pp.offers || [])
        .filter((o) => !o.preorder_only || preorder)
        .map((o) => ({ min_qty: Number(o.min_qty), percent: Number(o.percent) }));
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

    // This value only comes as a pre-order, on a piece where others do not: the
    // button says so before she picks it.
    const valuePreorder = (name, val) => {
        const these = sellable.filter((v) => String(v.attrs[name]) === String(val));
        return !pp.preorder && these.length > 0 && these.every((v) => v.preorder);
    };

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
        img, setImg, qty, setQty, selected, selectAttr, valueInStock, valuePreorder, preorder,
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
        <nav aria-label="Breadcrumb" className="text-[12px] tracking-[0.04em] text-soft mb-3.5 lg:mb-6 flex flex-wrap items-center gap-x-2 gap-y-1">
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

function Gallery({ product, img, setImg, variantId, discountPct = 0, reviews = null, onOpenReviews }) {
    const [cameFrom] = useState(tappedImage);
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
    const [warm, setWarm] = useState(null);         // how much of a clip to fetch ahead: null | 'metadata' | 'auto'
    const track = useRef(null);
    const raf = useRef(0);
    const settle = useRef(0);
    const mounted = useRef(false);
    const players = useRef({});                     // slide index -> GalleryVideo handle

    useEffect(() => () => {
        if (raf.current) cancelAnimationFrame(raf.current);
        clearTimeout(settle.current);
    }, []);

    useEffect(() => {
        if (!videos.length) return undefined;
        const t = setTimeout(() => setWarm((w) => w || 'metadata'), 2000);
        return () => clearTimeout(t);
    }, [videos.length]);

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
        <div onKeyDown={total > 1 ? onKey : undefined} onPointerDown={videos.length ? () => setWarm('auto') : undefined}>
            <div
                className="aspect-square overflow-hidden rounded-[24px] lg:rounded-[28px] bg-sand/50 ring-1 ring-line/60 shadow-[0_30px_60px_-46px_rgb(23_40_61/0.55)] group relative focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-900"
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
                            // The photo she tapped stands in until this one has loaded.
                            <div key={`img-${s.id}`} role="group" aria-roledescription="slide" aria-label={`Photo ${s.n} of ${images.length}`} className="relative h-full w-full shrink-0 snap-center bg-cover bg-center" style={i === 0 && cameFrom ? { backgroundImage: `url("${cameFrom}")` } : undefined}>
                                <img
                                    src={s.url}
                                    alt={s.alt || product.name}
                                    {...(s.srcset ? { srcSet: s.srcset, sizes: '(min-width: 1024px) 50vw, 100vw' } : {})}
                                    {...(i === 0 ? { fetchPriority: 'high' } : { loading: 'lazy' })}
                                    decoding="async"
                                    className="h-full w-full object-cover cursor-zoom-in"
                                    onClick={() => setZoom(s.url)}
                                />
                            </div>
                        ) : (
                            <div key={`vid-${s.n}`} role="group" aria-roledescription="slide" aria-label={`Video ${s.n} of ${videos.length}`} className="relative h-full w-full shrink-0 snap-center bg-ink-900">
                                {s.embed ? (
                                    // Poster + play button until tapped: a live iframe swallows
                                    // touch events and would kill swiping through the track.
                                    embedOn === i ? (
                                        <><VideoLoading /><iframe src={`${s.embed}?autoplay=1`} title={`Video ${s.n}`} className="absolute inset-0 h-full w-full" allow="autoplay; encrypted-media; picture-in-picture" allowFullScreen /></>
                                    ) : (
                                        <button type="button" onClick={() => setEmbedOn(i)} aria-label={`Play video ${s.n}`} className="absolute inset-0 grid place-items-center">
                                            {s.poster && <img src={s.poster} alt="" loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover opacity-80" />}
                                            <span className="relative grid h-14 w-14 place-items-center rounded-full bg-white/90 text-ink-900 shadow">
                                                <PlayGlyph className="w-6 h-6" />
                                            </span>
                                        </button>
                                    )
                                ) : (
                                    <GalleryVideo ref={(h) => { players.current[i] = h; }} src={s.src} poster={s.poster} on={settled === i} warm={warm} label={`${product.name} video`} />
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

                {/* The first phone screen (owner, 17 Dec 2026): Facebook
                    shoppers gave a product page a median 15 seconds, and the
                    rating and the discount sat below the photo where few
                    scrolled. On the photo they are seen with it. Phones only:
                    on a wide screen the buy box beside the photo says both. */}
                {discountPct > 0 && (
                    <span className="lg:hidden absolute top-3 left-3 z-10 rounded-full sun-grad px-3 py-1.5 text-[12px] font-bold shadow-sm pointer-events-none">
                        {discountPct}% OFF
                    </span>
                )}
                {reviews?.count > 0 && (
                    <a
                        href="#reviews"
                        onClick={() => onOpenReviews?.()}
                        aria-label={`Rated ${reviews.avg} out of 5 from ${reviews.count} review${reviews.count > 1 ? 's' : ''}`}
                        className="lg:hidden absolute top-3 right-3 z-10 inline-flex items-center gap-1 rounded-full glass px-2.5 py-1 text-[12px] font-semibold text-ink-900 shadow-sm"
                    >
                        <span className="text-gold-500" aria-hidden="true"><Star className="w-3.5 h-3.5" /></span>
                        {reviews.avg}
                        <span className="font-normal text-ink-700/80">({reviews.count})</span>
                    </a>
                )}
            </div>

            {zoom && (
                <ZoomViewer
                    photos={images}
                    start={Math.max(0, images.findIndex((im) => im.url === zoom))}
                    alt={product.name}
                    onClose={() => setZoom(null)}
                />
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
                            className={`aspect-square overflow-hidden rounded-[14px] bg-sand/50 transition duration-300 ${active === i ? 'ring-2 ring-orange ring-offset-2 ring-offset-gold-50' : 'opacity-60 hover:opacity-100'}`}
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
                            className={`relative aspect-square overflow-hidden rounded-[14px] bg-ink-900 transition duration-300 ${active === i ? 'ring-2 ring-orange ring-offset-2 ring-offset-gold-50' : 'hover:opacity-90'}`}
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
 * The photos full screen, with a real zoom (owner, 17 Dec 2026). The old
 * lightbox showed a phone the same square it already had and closed on any
 * tap, so the zoom shoppers tapped for never came — the photo taps were most
 * of the rage clicks in the session recordings.
 *
 * Swipe between photos (native scroll-snap); double-tap zooms in where you
 * tapped and out again; two fingers pinch; one finger drags a zoomed photo.
 * On a computer a click zooms at the pointer and the photo follows the mouse.
 * While a photo is zoomed the strip stops swiping, so dragging looks around
 * the piece instead of turning the page.
 */
function ZoomViewer({ photos, start = 0, alt, onClose }) {
    const track = useRef(null);
    const [index, setIndex] = useState(start);
    const [zoomed, setZoomed] = useState(false);
    // Back and Escape close the photos, not the page.
    useOverlay(true, onClose);

    useEffect(() => {
        const el = track.current;
        if (el) el.scrollLeft = start * el.clientWidth;
        const onKey = (e) => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                const t = track.current;
                if (t) t.scrollBy({ left: (e.key === 'ArrowRight' ? 1 : -1) * t.clientWidth, behavior: 'smooth' });
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const onScroll = () => {
        const t = track.current;
        if (t && t.clientWidth) setIndex(Math.round(t.scrollLeft / t.clientWidth));
    };

    return (
        <div className="fixed inset-0 z-[80] bg-ink-900 pop-in" role="dialog" aria-modal="true" aria-label={`${alt} photos`}>
            <div
                ref={track}
                onScroll={onScroll}
                className={`flex h-full w-full snap-x snap-mandatory overscroll-contain ${zoomed ? 'overflow-hidden' : 'overflow-x-auto'}`}
                style={{ scrollbarWidth: 'none' }}
            >
                {photos.map((p, i) => (
                    <ZoomPhoto key={p.id ?? i} src={p.url} alt={p.alt || alt} active={i === index} onZoomChange={setZoomed} />
                ))}
            </div>
            {photos.length > 1 && (
                <span className="absolute top-6 left-5 rounded-full bg-white/10 px-3 py-1 text-[12px] font-medium tabular-nums text-white pointer-events-none">
                    {index + 1} / {photos.length}
                </span>
            )}
            <p className={`absolute bottom-6 inset-x-0 text-center text-[12px] text-white/70 pointer-events-none transition-opacity ${zoomed ? 'opacity-0' : 'opacity-100'}`}>
                Double-tap or pinch to zoom
            </p>
            <button type="button" onClick={onClose} aria-label="Close photos" className="absolute top-4 right-4 grid place-items-center w-11 h-11 rounded-full bg-white/10 text-white hover:bg-white hover:text-ink-900 transition-colors">
                <Icon name="close" className="w-5 h-5" strokeWidth={1.8} />
            </button>
        </div>
    );
}

const MAX_ZOOM = 4;
const TAP_ZOOM = 2.5;

function ZoomPhoto({ src, alt, active, onZoomChange }) {
    const box = useRef(null);
    const [view, setView] = useState({ s: 1, x: 0, y: 0 });
    const viewRef = useRef(view);
    viewRef.current = view;
    const gesture = useRef(null);
    const lastTap = useRef({ t: 0, x: 0, y: 0 });

    // Leaving the photo (or a fresh one) starts it at full view.
    useEffect(() => { if (!active) setView({ s: 1, x: 0, y: 0 }); }, [active]);
    useEffect(() => { if (active) onZoomChange(view.s > 1.01); }, [view.s > 1.01, active]);

    // A point relative to the box's centre, and the view kept inside the box.
    const local = (cx, cy) => {
        const r = box.current.getBoundingClientRect();
        return { px: cx - r.left - r.width / 2, py: cy - r.top - r.height / 2, w: r.width, h: r.height };
    };
    const clamp = (s, x, y, w, h) => {
        const mx = ((s - 1) * w) / 2;
        const my = ((s - 1) * h) / 2;
        return { s, x: Math.max(-mx, Math.min(mx, x)), y: Math.max(-my, Math.min(my, y)) };
    };
    // Zoom to `s` keeping the content under (px, py) where it is.
    const zoomAt = (from, s, px, py, w, h) => {
        const k = s / from.s;
        return clamp(s, px - (px - from.x) * k, py - (py - from.y) * k, w, h);
    };
    const toggleAt = (cx, cy) => {
        const { px, py, w, h } = local(cx, cy);
        const v = viewRef.current;
        setView(v.s > 1.01 ? { s: 1, x: 0, y: 0 } : zoomAt(v, TAP_ZOOM, px, py, w, h));
    };

    // Touch: listeners of our own, not passive, so a pinch or a drag of a
    // zoomed photo can keep the page and the strip still.
    useEffect(() => {
        const el = box.current;
        if (!el) return undefined;
        const dist = (a, b) => Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);

        const onStart = (e) => {
            const v = viewRef.current;
            if (e.touches.length === 2) {
                const [a, b] = e.touches;
                const mid = local((a.clientX + b.clientX) / 2, (a.clientY + b.clientY) / 2);
                gesture.current = { kind: 'pinch', d0: dist(a, b), v0: v, cx: (mid.px - v.x) / v.s, cy: (mid.py - v.y) / v.s };
            } else if (e.touches.length === 1) {
                const t = e.touches[0];
                gesture.current = { kind: v.s > 1.01 ? 'pan' : 'tap', x0: t.clientX, y0: t.clientY, v0: v, t0: Date.now(), moved: false };
            }
        };
        const onMove = (e) => {
            const g = gesture.current;
            if (!g) return;
            if (g.kind === 'pinch' && e.touches.length === 2) {
                e.preventDefault();
                const [a, b] = e.touches;
                const mid = local((a.clientX + b.clientX) / 2, (a.clientY + b.clientY) / 2);
                const s = Math.max(1, Math.min(MAX_ZOOM, g.v0.s * (dist(a, b) / g.d0)));
                setView(clamp(s, mid.px - s * g.cx, mid.py - s * g.cy, mid.w, mid.h));
            } else if (g.kind === 'pan' && e.touches.length === 1) {
                e.preventDefault();
                const t = e.touches[0];
                const { w, h } = local(t.clientX, t.clientY);
                setView(clamp(g.v0.s, g.v0.x + t.clientX - g.x0, g.v0.y + t.clientY - g.y0, w, h));
                g.moved = true;
            } else if (g.kind === 'tap') {
                const t = e.touches[0];
                if (t && Math.hypot(t.clientX - g.x0, t.clientY - g.y0) > 10) g.moved = true;
            }
        };
        const onEnd = (e) => {
            const g = gesture.current;
            if (!g) return;
            if (g.kind === 'pinch') {
                // One finger still down: carry on as a drag from here.
                if (e.touches.length === 1) {
                    const t = e.touches[0];
                    gesture.current = { kind: 'pan', x0: t.clientX, y0: t.clientY, v0: viewRef.current, t0: Date.now(), moved: true };
                    return;
                }
                if (viewRef.current.s < 1.05) setView({ s: 1, x: 0, y: 0 });
            } else if (!g.moved && Date.now() - g.t0 < 300) {
                const t = e.changedTouches[0];
                const last = lastTap.current;
                if (Date.now() - last.t < 320 && Math.hypot(t.clientX - last.x, t.clientY - last.y) < 30) {
                    e.preventDefault();   // no synthetic click, no browser zoom
                    toggleAt(t.clientX, t.clientY);
                    lastTap.current = { t: 0, x: 0, y: 0 };
                } else {
                    lastTap.current = { t: Date.now(), x: t.clientX, y: t.clientY };
                }
            }
            if (e.touches.length === 0) gesture.current = null;
        };

        el.addEventListener('touchstart', onStart, { passive: true });
        el.addEventListener('touchmove', onMove, { passive: false });
        el.addEventListener('touchend', onEnd, { passive: false });
        el.addEventListener('touchcancel', onEnd, { passive: false });
        return () => {
            el.removeEventListener('touchstart', onStart);
            el.removeEventListener('touchmove', onMove);
            el.removeEventListener('touchend', onEnd);
            el.removeEventListener('touchcancel', onEnd);
        };
    }, []);

    // Mouse: a click zooms at the pointer; zoomed, the photo follows it.
    const isMouse = (e) => e.nativeEvent?.pointerType === 'mouse' || !('ontouchstart' in window);
    const onClick = (e) => { if (isMouse(e)) toggleAt(e.clientX, e.clientY); };
    const onMouseMove = (e) => {
        const v = viewRef.current;
        if (v.s <= 1.01) return;
        const { px, py, w, h } = local(e.clientX, e.clientY);
        // Pointer at the box's edge shows the photo's edge.
        setView(clamp(v.s, (-px / (w / 2)) * ((v.s - 1) * w) / 2, (-py / (h / 2)) * ((v.s - 1) * h) / 2, w, h));
    };

    const zoomedIn = view.s > 1.01;
    return (
        <div
            ref={box}
            onClick={onClick}
            onMouseMove={onMouseMove}
            className={`relative h-full w-full shrink-0 snap-center overflow-hidden grid place-items-center select-none ${zoomedIn ? 'cursor-zoom-out' : 'cursor-zoom-in'}`}
            style={{ touchAction: zoomedIn ? 'none' : 'pan-x' }}
        >
            <img
                src={src}
                alt={alt}
                draggable={false}
                loading={active ? 'eager' : 'lazy'}
                decoding="async"
                className="max-h-full max-w-full object-contain will-change-transform"
                style={{
                    transform: `translate3d(${view.x}px, ${view.y}px, 0) scale(${view.s})`,
                    transition: gesture.current ? 'none' : 'transform 220ms ease-out',
                }}
            />
        </div>
    );
}

/**
 * "Loading video", over the clip's own picture (owner, 27 Dec 2026: a still
 * picture with nothing happening looked broken). It waits a moment, so a clip
 * that starts at once never shows it, and says so when the network is slow.
 */
function VideoLoading() {
    const [slow, setSlow] = useState(false);
    useEffect(() => {
        const t = setTimeout(() => setSlow(true), 7000);
        return () => clearTimeout(t);
    }, []);
    return (
        <span role="status" className="nc-video-wait pointer-events-none absolute inset-0 grid place-items-center">
            <span className="flex items-center gap-2.5 rounded-full bg-ink-900/75 py-2.5 pl-3 pr-4 text-[13px] font-medium text-white backdrop-blur-sm">
                <span aria-hidden="true" className="h-5 w-5 animate-spin rounded-full border-2 border-white/30 border-t-orange" />
                {slow ? 'Still loading, slow connection…' : 'Loading video…'}
            </span>
        </span>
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
 * anywhere will do. The file itself is not fetched until she touches the
 * gallery, so a shopper who never looks pays next to nothing.
 *
 * `src` is set on the element by hand, never as a prop: React re-setting the
 * attribute would restart the load and cancel a play() already under way.
 */
const GalleryVideo = forwardRef(function GalleryVideo({ src, poster, on, warm, label }, handle) {
    const el = useRef(null);
    const [shown, setShown] = useState(false);     // first frame decoded — fade the clip over the poster
    const [playing, setPlaying] = useState(false);
    const { ref: register, setUserPaused } = useAutoVideo({ enabled: on, autoplay: true, sound: true });
    const { wanted, unlocked } = useSoundPref();
    const audible = wanted && unlocked;
    const [waiting, setWaiting] = useState(false); // playing, but the network has not kept up
    const [failed, setFailed] = useState(false);

    const setEl = useCallback((node) => { el.current = node; register(node); }, [register]);

    const attach = (preload = 'auto') => {
        const v = el.current;
        if (!v) return v;
        if (v.preload !== 'auto') v.preload = preload;
        if (!v.getAttribute('src')) v.src = src;
        return v;
    };

    // A head start (27 Dec 2026: "the video takes time to load"): how the file
    // is laid out once the page is quiet, the clip itself as soon as she
    // touches the gallery. Neither on Save-Data or 2G.
    useEffect(() => {
        if (!warm || !storyAutoplay()) return;
        attach(warm);
    }, [warm]); // eslint-disable-line react-hooks/exhaustive-deps

    const prime = () => {
        const v = attach();
        if (!v) return;
        if (failed) { setFailed(false); v.load(); }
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

    const loading = on && !failed && (!shown || (playing && waiting));

    return (
        <>
            {poster && <img src={poster} alt="" loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover" />}
            <video ref={setEl} muted loop playsInline preload="none" aria-label={label} tabIndex={-1}
                onLoadedData={() => setShown(true)}
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                onWaiting={() => setWaiting(true)}
                onPlaying={() => { setWaiting(false); setFailed(false); }}
                onError={() => setFailed(true)}
                className={`absolute inset-0 h-full w-full object-cover transition-opacity duration-500 ${shown ? 'opacity-100' : 'opacity-0'}`} />
            {loading && <VideoLoading />}
            {failed && (
                <button type="button" onClick={prime} className="absolute inset-0 grid place-items-center">
                    <span className="rounded-full bg-ink-900/80 px-4 py-2.5 text-[13px] font-medium text-white backdrop-blur-sm">The video did not load. Tap to try again</span>
                </button>
            )}
            {!playing && !loading && !failed && (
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
function BuyBox({ product, purchase, offerTiers: allTiers, pdpOffers, myOffers, pdpPoints, pieceCard, guideLang, setGuideLang, sizeGuide, reviews, loved, lovesCount, ui, chrome, ladderQuote, onOpenReviews }) {
    const { add, gift } = useCart();
    const preorder = purchase.preorder ? product.preorder : null;
    const lang = chrome?.lang || 'en';
    const ladderText = ladderPriceLine(ladderQuote, purchase, product, lang);
    const [sizing, setSizing] = useState(false);
    const closeSizing = useCallback(() => setSizing(false), []);

    // A size or colour still to choose: take her to it rather than leave the
    // button dead (the sticky bar does the same).
    const choosing = purchase.hasVariants && !purchase.matched;
    const blocked = !purchase.canBuy && !choosing;

    const addToCart = async () => {
        if (choosing) { showPickers(); return; }
        if (!purchase.canBuy) return;
        await add(product.add_url, buyFields(purchase), purchase.addTrack());
    };

    // Buy now opens the order form over this page at once (QuickCheckout).
    const buyNow = () => {
        if (choosing) { showPickers(); return; }
        if (purchase.canBuy) buyPiece(product, purchase);
    };

    const offerTiers = allTiers.filter((t) => !t.preorder_only || purchase.preorder);
    const hasBundle = offerTiers.some((t) => t.min_qty >= 2);
    const allPreorder = offerTiers.length > 0 && offerTiers.every((t) => t.preorder_only);

    return (
        <div>
            {/* The name, the price, the details: nothing else before the buttons
                (owner, 27 Dec 2026: "as clean and minimal as possible"). The
                category line, "Ask for it as a gift" and the promises under
                the buttons went the same day. */}
            <div className="flex items-start justify-between gap-3">
                <h1 data-fs="product-title" className="display min-w-0 text-[1.65rem] text-navy sm:text-[2.1rem] lg:text-[2.35rem] xl:text-[2.6rem]">{product.name}</h1>
                <LoveButton id={product.id} url={product.love_url} loved={loved} count={lovesCount} />
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                <span data-fs="product-price" className="font-head text-[1.7rem] font-bold leading-none tracking-[-0.035em] text-navy tabular-nums">{purchase.priceText()}</span>
                {purchase.compareText() && (
                    <>
                        <span className="text-[15px] text-soft line-through">{purchase.compareText()}</span>
                        <span className="rounded-full sun-grad px-2.5 py-1 text-[11.5px] font-bold">Save {purchase.discountPct}%</span>
                    </>
                )}
                {purchase.offerPercent > 0 && (
                    <span className="badge bg-success-100 text-success-700">Bundle price · save {money(purchase.savings)}</span>
                )}
                <span className="ml-auto"><StockChip product={product} purchase={purchase} /></span>
            </div>

            {/* Warranty (owner, 2026-11-27): at the price, where the buyer
                weighs cost against risk. */}
            {(reviews.count > 0 || product.warranty) && (
                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[13px]">
                    {reviews.count > 0 && (
                        <a href="#reviews" onClick={() => onOpenReviews?.()} className="flex items-center gap-1.5 group">
                            <span className="flex text-gold-500">
                                {[1, 2, 3, 4, 5].map((i) => <Star key={i} className="w-3.5 h-3.5" off={i > Math.round(reviews.avg)} />)}
                            </span>
                            <span className="text-soft group-hover:text-navy underline-offset-4 group-hover:underline">
                                {reviews.avg} · {reviews.count} review{reviews.count > 1 ? 's' : ''}
                            </span>
                        </a>
                    )}
                    {product.warranty && (
                        <span className="inline-flex items-center gap-1.5 font-medium text-success-700">
                            <Icon name="shieldCheck" className="w-4 h-4 shrink-0" strokeWidth={1.8} />
                            {product.warranty}
                        </span>
                    )}
                </div>
            )}

            {/* The reward ladder on the price — one line, not a panel. */}
            {ladderText && (
                <p className="mt-3 flex items-start gap-1.5 text-[13px] font-medium leading-snug text-navy" lang={lang} aria-live="polite">
                    <Icon name="gift" className="w-4 h-4 shrink-0 mt-px text-ember" strokeWidth={1.8} />
                    <span>{ladderText}</span>
                </p>
            )}

            {/* The details card, on every piece that has Details (PieceCard;
                owner 2026-12-14). Rows with a material note open its
                "what is it?" explainer. */}
            <PieceCard card={pieceCard} guide={product.guide} lang={guideLang} setLang={setGuideLang} />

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

            {/* Counts what is on the shelf, so it says nothing about a pre-order. */}
            {product.low_stock != null && !purchase.preorder && (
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
                <div className="mt-6 space-y-4 scroll-mt-28 rounded-xl transition-shadow" data-option-pickers>
                    <AttributePickers purchase={purchase} sizeAttr={sizeGuide?.attribute} onFindSize={() => setSizing(true)} />
                    {purchase.matched && !purchase.variantInStock && <p className="text-xs text-danger-600 font-medium">This combination is sold out.</p>}
                </div>
            )}
            {sizing && sizeGuide && <SizeFinder guide={sizeGuide} purchase={purchase} onClose={closeSizing} />}

            {/* "Why buy from us" — only where a piece has no Details to show:
                product, else category, else store-wide list. */}
            {!(pieceCard?.items?.length > 0) && pdpPoints?.items?.length > 0 && (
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

            {preorder && (
                <div className="mt-6 rounded-[20px] border border-promo-200 bg-promo-50 p-4 sm:p-5">
                    <p className="text-sm font-semibold text-promo-800 flex items-center gap-1.5"><Icon name="calendar" className="w-4 h-4 shrink-0" />Pre-order item</p>
                    <p className="text-sm text-promo-700/80 mt-1">
                        {preorder.note}
                        <br />Estimated delivery: <strong>{preorder.eta}</strong>.
                    </p>
                </div>
            )}

            {/* Actions: how many, Add to cart with what it comes to, and Buy now
                across the full width (owner, 27 Dec 2026). */}
            {product.available ? (
                <>
                    <div className="mt-6 flex gap-2.5">
                        <QtyBox qty={purchase.qty} setQty={purchase.setQty} />
                        <button type="button" onClick={addToCart} disabled={blocked} className="nc-btn min-w-0 flex-1 !px-3">
                            <span>Add to Cart{!choosing && <span className="max-[359px]:hidden">: {money(purchase.price * purchase.qty)}</span>}</span>
                        </button>
                    </div>
                    <button type="button" data-buy-cta onClick={buyNow} disabled={blocked} aria-haspopup="dialog" className="nc-btn nc-btn-buy mt-2.5 w-full">
                        {preorder ? 'Book Now' : 'Buy Now'} <span aria-hidden="true">→</span>
                    </button>
                    <LadderRow gift={gift} lang={lang} />
                </>
            ) : (
                <>
                    <button disabled className="nc-btn mt-6 w-full">Sold out</button>
                    {ui.webPushReady && <StockNotify productId={product.id} />}
                </>
            )}

            {ui.trust && <TrustPanel />}

            {ui.whatsapp && (
                /* A text link, second to the two buttons (owner, 2026-12-24). On a
                   phone the bottom bar's WhatsApp opens the same message. */
                <a href={ui.whatsapp.url} target="_blank" rel="noopener" className="mt-1.5 mx-auto hidden md:flex w-fit items-center justify-center gap-1.5 min-h-11 px-3 text-[13px] font-medium text-[#0f766a] underline-offset-4 hover:underline">
                    <WhatsApp className="w-4 h-4" />
                    Order or ask on WhatsApp
                </a>
            )}
        </div>
    );
}

const buyFields = (purchase) => ({
    variant_id: purchase.variantId === 'none' ? '' : purchase.variantId,
    qty: purchase.qty,
});

// The Pixel's AddToCart id goes with the post (Meta audit, 2026-09-17): the
// server sends its own AddToCart under it and hands it back for the Pixel only
// if the piece really went in.
function buyPiece(product, purchase) {
    openBuyNow(product.buynow_url, { ...buyFields(purchase), event_id: purchase.makeAddEvent() }, {
        name: product.name,
        image: purchase.matched?.image || purchase.img || product.images?.[0]?.url,
        attributes: [
            ...(purchase.matched ? Object.entries(purchase.selected).map(([k, v]) => `${k}: ${v}`) : []),
            ...(purchase.preorder ? ['Pre-order'] : []),
        ].join(', ') || null,
        qty: purchase.qty,
        price: purchase.price,
    });
}

// Bring the options into view and ring them for a moment.
function showPickers() {
    const pickers = document.querySelector('[data-option-pickers]');
    if (!pickers) return;
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    pickers.scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' });
    pickers.classList.add('ring-2', 'ring-sun', 'ring-offset-8');
    setTimeout(() => pickers.classList.remove('ring-2', 'ring-sun', 'ring-offset-8'), 1800);
}

function StockChip({ product, purchase }) {
    const soldOut = !product.available || (purchase.matched && !purchase.variantInStock);
    const [text, tone, dot] = purchase.preorder
        ? ['Pre-order', 'bg-promo-50 text-promo-700', 'bg-promo-600']
        : soldOut ? ['Sold out', 'bg-danger-50 text-danger-700', 'bg-danger-500'] : ['In stock', 'bg-success-50 text-success-700', 'bg-success-600'];
    return (
        <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] font-semibold ${tone}`} aria-live="polite">
            <span aria-hidden="true" className={`h-1.5 w-1.5 rounded-full ${dot}`} />{text}
        </span>
    );
}

function QtyBox({ qty, setQty }) {
    const btn = 'grid h-full w-9 place-items-center text-navy transition-colors hover:bg-sand active:bg-line/60 disabled:opacity-30 disabled:hover:bg-transparent';
    return (
        <div className="flex h-12 w-[104px] shrink-0 items-center justify-between self-center overflow-hidden rounded-[14px] border border-line bg-white" role="group" aria-label="Quantity">
            <button type="button" onClick={() => setQty(Math.max(1, qty - 1))} disabled={qty <= 1} aria-label="Decrease quantity" className={btn}>
                <svg aria-hidden="true" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" d="M5 12h14" /></svg>
            </button>
            <span key={qty} className="nc-tick min-w-5 text-center text-[15px] font-semibold tabular-nums text-navy" aria-live="polite">{qty}</span>
            <button type="button" onClick={() => setQty(Math.min(99, qty + 1))} disabled={qty >= 99} aria-label="Increase quantity" className={btn}>
                <svg aria-hidden="true" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" d="M12 5v14M5 12h14" /></svg>
            </button>
        </div>
    );
}

/**
 * The three promises under the buy buttons (owner, 27 Dec 2026), in his words,
 * editable in Appearance and off until switched on there: the same day he
 * wanted the page without them. Nothing under them: "Don't have to mention anything
 * under the trust banner like brass or something" (same day).
 */
function TrustPanel() {
    const { trust } = usePage().props.chrome || {};
    if (!trust) return null;
    const rows = [
        { icon: 'shieldCheck', title: trust.quality },
        { icon: 'trackBox', title: trust.returns },
        { icon: 'cash', title: trust.cod },
    ].filter((r) => r.title);
    if (!rows.length) return null;

    return (
        <ul className="mt-4 grid gap-3.5 rounded-[18px] border border-line/60 bg-cream p-4 sm:p-[18px]" aria-label="Shop with confidence">
            {rows.map((r) => (
                <li key={r.icon} className="flex items-center gap-3">
                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white text-ember shadow-[0_6px_16px_-10px_rgb(23_40_61/0.5)] ring-1 ring-line/50"><Icon name={r.icon} className="h-5 w-5" strokeWidth={1.7} /></span>
                    <span className="min-w-0 text-[14px] font-semibold leading-snug text-navy">{r.title}</span>
                </li>
            ))}
        </ul>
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
    const ls = ladderSaving(quote, purchase, product);
    if (!ls) return null;
    const { row, qty, extra, saving } = ls;
    const perks = [
        row.free_delivery_unlocked && rewardPhrase(lang, 'Free delivery'),
        row.gift_unlocked && rewardPhrase(lang, 'Free gift'),
    ].filter(Boolean);
    return ladderWords(row, qty, extra, saving, perks, purchase, lang);
}

/**
 * What the reward ladder takes off this choice, from the quote for this
 * browser's bag. The buy box's "you pay" line and the sticky bar's total both
 * read it, so the two cannot disagree (17 Dec 2026: the bar said "Total
 * ৳1,450" under a line saying "you pay ৳1,400").
 */
function ladderSaving(quote, purchase, product) {
    if (!quote?.by_price || !product.available) return null;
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

    return { row, qty, extra, saving };
}

function ladderWords(row, qty, extra, saving, perks, purchase, lang) {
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
                                    aria-pressed={isSel}
                                    className={`rounded-[14px] border-[1.5px] bg-white min-h-12 min-w-12 px-4 text-[14px] font-medium transition duration-200 ${isSel ? 'border-orange text-navy shadow-[0_0_0_3px_rgb(243_139_24/0.25)]' : 'border-line text-navy hover:border-navy'} ${!inStock ? 'opacity-40 line-through cursor-not-allowed' : ''}`}
                                >
                                    {val}
                                    {purchase.valuePreorder(attr.name, val) && <span className="block text-[11px] font-semibold leading-tight text-promo-700">Pre-order</span>}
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
 * The piece's own design line, large, under the gallery — always English
 * (owner, 2026-12-01: "keep this part english everywhere"). Nothing when the
 * piece has none.
 */
function DesignLine({ story }) {
    if (!story) return null;
    return (
        <section className="mt-14 sm:mt-20 max-w-3xl" aria-label={story.heading || 'The design'}>
            <p className="eyebrow">Know your piece</p>
            <h2 lang="en" className="display text-[2rem] sm:text-[2.6rem] leading-[1.15] mt-2">{story.heading || 'The design'}</h2>
            {story.body && <p lang="en" className="mt-3 text-base leading-[1.75] text-ink-900/75 whitespace-pre-line">{story.body}</p>}
        </section>
    );
}

const LOVES_SHOWN_FROM = 10;

function LoveButton({ id, url, loved: initialLoved, count: initialCount }) {
    const { has, toggle: love } = useLoved();
    const loved = has(id);
    // The page's number counts everyone; hers moves it by one either way.
    const count = Math.max(0, initialCount + (loved ? 1 : 0) - (initialLoved ? 1 : 0));
    const toggle = () => love(id, url, !loved);

    const label = loved ? 'Remove from your wishlist' : 'Save to your wishlist';
    const many = count >= LOVES_SHOWN_FROM;

    return (
        <button
            type="button"
            onClick={toggle}
            className="-mr-2 inline-flex h-10 min-w-10 shrink-0 items-center justify-center gap-1 rounded-full px-2 text-ink-700/80 hover:bg-ink-900/[0.05] hover:text-danger-500 transition"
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

/**
 * Description · Care instructions · Reviews, as tabs side by side (owner,
 * 2026-12-14: "show the Review, Care instruction, Description paralelly
 * rather than vertically"). Until then they were three folds stacked down the
 * page, each shut on arrival: the description since 2026-09-17 (it had gone
 * back and forth: shut 09-10, open 09-14, shut 09-17), care since 09-22,
 * reviews since 11-27.
 *
 *   - The first tab is the one showing; a tap switches. The description leads,
 *     or the reviews when the piece has any and the owner chose that
 *     (Appearance → Product page, `ui.reviewsFirst`; owner, 27 Dec 2026).
 *   - Every panel stays in the DOM behind `hidden`, as the folds did, so
 *     search engines still read the description and a tap fetches nothing.
 *   - `#reviews` is this section: the buy box's star link and "Be the first
 *     to review" land on the tab bar with Reviews selected (Product's `tab`).
 *   - Left / Right / Home / End move between tabs, as a tablist should.
 */
function InfoTabs(props) {
    const { product, reviews, care, tab, setTab, ui } = props;
    const lead = ui.reviewsFirst && reviews.count > 0;
    const tabs = [
        lead && { key: 'reviews', label: 'Reviews' },
        product.description && { key: 'description', label: 'Description' },
        care && { key: 'care', label: 'Care instructions', short: 'Care' },
        !lead && { key: 'reviews', label: 'Reviews' },
    ].filter(Boolean);
    const active = tabs.some((t) => t.key === tab) ? tab : tabs[0].key;

    const onKey = (e) => {
        const i = tabs.findIndex((t) => t.key === active);
        const next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
        if (next === undefined) return;
        e.preventDefault();
        const to = tabs[(next + tabs.length) % tabs.length].key;
        setTab(to);
        document.getElementById(`tab-${to}`)?.focus();
    };

    const panel = (key) => ({
        role: 'tabpanel',
        id: `panel-${key}`,
        'aria-labelledby': `tab-${key}`,
        className: `pt-6 sm:pt-8 ${active === key ? '' : 'hidden'}`,
    });

    return (
        <section id="reviews" className="mt-14 sm:mt-20 scroll-mt-28">
            <div role="tablist" aria-label="About this piece" onKeyDown={onKey} className="flex gap-6 sm:gap-10 border-b border-ink-900/10 overflow-x-auto [scrollbar-width:none]">
                {tabs.map((t) => (
                    <button
                        key={t.key}
                        type="button"
                        role="tab"
                        id={`tab-${t.key}`}
                        aria-selected={active === t.key}
                        aria-controls={`panel-${t.key}`}
                        tabIndex={active === t.key ? 0 : -1}
                        onClick={() => setTab(t.key)}
                        className={`relative shrink-0 flex items-baseline gap-2 pb-3 font-head font-bold tracking-[-0.02em] text-[1.05rem] sm:text-[1.35rem] whitespace-nowrap transition-colors duration-300
                            after:content-[''] after:absolute after:inset-x-0 after:-bottom-px after:h-0.5 after:bg-orange after:origin-left after:transition-transform after:duration-300
                            ${active === t.key ? 'text-ink-900 after:scale-x-100' : 'text-ink-700/55 hover:text-ink-900 after:scale-x-0'}`}
                    >
                        {t.short ? <><span className="sm:hidden">{t.short}</span><span className="hidden sm:inline">{t.label}</span></> : t.label}
                        {t.key === 'reviews' && reviews.count > 0 && (
                            <span className="font-sans text-[12px] sm:text-sm font-normal text-ink-700/70 flex items-center gap-1">
                                <Star className="w-3.5 h-3.5 text-gold-500" />
                                {Number(reviews.avg).toFixed(1)} · {reviews.count}
                            </span>
                        )}
                    </button>
                ))}
            </div>

            {product.description && (
                <div {...panel('description')}>
                    <h2 className="sr-only">Description</h2>
                    <Folded key={product.id}><RichText text={product.description} className="max-w-3xl text-[15px] text-ink-700/85" /></Folded>
                </div>
            )}
            {care && (
                <div {...panel('care')}>
                    <h2 className="sr-only">Care instructions</h2>
                    <RichText text={care} className="max-w-3xl text-[15px] text-ink-700/85" />
                </div>
            )}
            <div {...panel('reviews')}>
                <h2 className="sr-only">Customer reviews</h2>
                <Reviews {...props} onSubmitted={() => setTab('reviews')} />
            </div>
        </section>
    );
}

/**
 * The first lines of a long text, fading out over "Read more" (owner, 27 Dec
 * 2026: "show description by default but minimized"). All of it is on the page
 * from the start, so search engines read it whole. A short one is just shown.
 */
const FOLDED = 132;
function Folded({ children }) {
    const box = useRef(null);
    const [open, setOpen] = useState(false);
    const [long, setLong] = useState(true);

    useEffect(() => {
        const measure = () => { if (box.current?.scrollHeight) setLong(box.current.scrollHeight > FOLDED + 48); };
        measure();
        // Hidden behind another tab it has no height to measure yet.
        if (!('ResizeObserver' in window)) return undefined;
        const ro = new ResizeObserver(measure);
        ro.observe(box.current.firstElementChild || box.current);
        return () => ro.disconnect();
    }, []);

    const folded = long && !open;
    return (
        <>
            <div
                ref={box}
                className="overflow-hidden"
                style={folded ? { maxHeight: FOLDED, WebkitMaskImage: 'linear-gradient(#000 45%, transparent)', maskImage: 'linear-gradient(#000 45%, transparent)' } : undefined}
            >
                {children}
            </div>
            {long && (
                <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="mt-1 inline-flex min-h-11 items-center gap-1 text-[14px] font-semibold text-ember">
                    {open ? 'Show less' : 'Read more'}
                    <Icon name="chevronDown" className={`h-4 w-4 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} strokeWidth={2} />
                </button>
            )}
        </>
    );
}

function Reviews({ product, reviews, storeReviews = [], ui, flash, onSubmitted, writeOpen, setWriteOpen }) {
    // The Reviews tab's panel (InfoTabs). Which tab shows lives in Product, so
    // the buy-box star link and "Be the first to review" can switch to it.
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
            onSuccess: () => onSubmitted?.(),
        });
    };

    return (
        <div className="grid md:grid-cols-3 gap-8">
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
                                            <div className="h-full bg-orange" style={{ width: `${reviews.count ? Math.round(n / reviews.count * 100) : 0}%` }} />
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
    );
}

function CardStrip({ title, products, cols }) {
    if (!products?.length) return null;
    return (
        <section className="mt-14 lg:mt-24">
            <h2 className="display text-navy text-[1.6rem] sm:text-3xl lg:text-4xl mb-5 lg:mb-8">{title}</h2>
            <div className={`grid ${cols} gap-x-4 gap-y-8`}>
                {products.map((p) => <ProductCard key={p.id} product={p} />)}
            </div>
        </section>
    );
}

function StickyBar({ product, purchase, ui, ladderQuote }) {
    const { add } = useCart();
    // What she pays for this choice — the buy box's "you pay" figure, ladder
    // reward off — with the plain total struck beside it when they differ.
    const full = purchase.price * purchase.qty;
    const ls = (!purchase.hasVariants || purchase.matched) ? ladderSaving(ladderQuote, purchase, product) : null;
    const pay = ls && ls.saving > 0 ? Math.max(0, full - ls.saving) : full;
    const [scrolled, setScrolled] = useState(false);
    const preorder = purchase.preorder ? product.preorder : null;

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

    if (!ui.stickyBar || !product.available) return null;

    const visible = !ctaOnScreen && (scrolled || (typeof window !== 'undefined' && window.innerWidth < 768));

    const blocked = !purchase.canBuy && !purchase.hasVariants;

    const addToCart = async () => {
        if (!purchase.canBuy) { showPickers(); return; }
        await add(product.add_url, buyFields(purchase), purchase.addTrack());
    };

    return (
        <>
            <div data-mascot-floor={visible ? '' : undefined} className={`fixed bottom-14 md:bottom-0 inset-x-0 z-40 glass border-t border-ink-900/[0.06] shadow-[0_-12px_30px_-20px_rgb(0_0_0/0.25)] transition-[transform,opacity] duration-500 ease-[var(--ease-lux)] ${visible ? 'translate-y-0' : 'translate-y-[120%] opacity-0 pointer-events-none'}`} aria-hidden={visible ? undefined : 'true'}>
                {/* On a phone: the price, then Add to cart beside Buy now, both
                    full buttons (owner, 2026-12-24: the phone bar only offered
                    Buy now). One row from md up. No terms line and no WhatsApp
                    link here (owner, 2026-12-25); the buy box keeps both. */}
                <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 pt-2.5 pb-5 md:py-3 flex flex-col gap-2 md:flex-row md:items-center md:gap-5">
                    <div className="min-w-0 md:flex-1">
                        <div className="flex items-baseline justify-between gap-3 md:justify-start">
                            <span className="hidden md:block font-medium text-sm truncate max-w-[18rem]">{product.name}</span>
                            <span className="font-semibold tabular-nums text-navy">
                                <span className="sr-only">{pay < full ? 'You pay ' : 'Price '}</span>
                                {money(pay)}
                                {pay < full && <span className="ml-1.5 text-xs font-normal text-ink-500 line-through">{money(full)}</span>}
                            </span>
                        </div>
                    </div>
                    <div className="flex gap-2 md:w-[420px]">
                        <button type="button" onClick={addToCart} disabled={blocked} className="nc-btn nc-btn-light flex-1 !min-h-12 !rounded-[14px] !px-3 !text-[14px]">Add to Cart</button>
                        <button
                            type="button"
                            onClick={() => (purchase.canBuy ? buyPiece(product, purchase) : showPickers())}
                            disabled={blocked}
                            aria-haspopup="dialog"
                            className="nc-btn nc-btn-buy flex-1 !min-h-12 !rounded-[14px] !px-3 !text-[14px]"
                        >
                            {preorder ? 'Book Now' : 'Buy Now'} <span aria-hidden="true">→</span>
                        </button>
                    </div>
                </div>
            </div>
            <div className="md:hidden h-36" />
        </>
    );
}
