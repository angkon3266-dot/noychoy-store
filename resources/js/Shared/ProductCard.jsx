import { Link, usePage } from '@inertiajs/react';
import Icon, { Star } from './Icons';
import { useCart } from './CartContext';
import { money, newEventId } from './format';
import { rewardLabel, t } from './i18n';
import OfferCountdown from './OfferCountdown';
import { openQuickPick } from './QuickPick';
import { openBuyNow } from './QuickCheckout';
import { HeartGlyph, loveUrl, useLoved } from './Loved';

// Storefront product card — data shape comes from ProductCardData::make().
// `priority`: the first cards of a listing are the page's largest paint on a
// phone, so they load eagerly at high priority instead of lazily (2026-11-30).
export default function ProductCard({ product: p, priority = false }) {
    const { add, gift } = useCart();
    const { props } = usePage();
    const lang = props.chrome?.lang || 'en';
    const { has, toggle } = useLoved();
    const loved = has(p.id);

    const soldOut = !p.available && !p.preorder;
    const ladder = soldOut ? null : ladderHint(gift, p, lang);

    const buyNow = () => {
        // The id Buy now's AddToCart goes out under. The server sends it to
        // Meta and hands it back for the Pixel (`metaEvents`, fired by
        // QuickCheckout) only if the piece really went in:
        // pressed again with it already in the bag, nothing is added, and the
        // Pixel used to count an add all the same (2026-12-07).
        const eventId = newEventId('AddToCart');
        openBuyNow(p.buynow_url, { variant_id: '', qty: 1, event_id: eventId }, {
            name: p.name, image: p.thumb450 || p.thumb, qty: 1, price: p.price,
        });
    };
    const quickAdd = () => add(p.add_url, { variant_id: '', qty: 1 }, {
        contentId: `prod-${p.id}`, name: p.name, value: p.price,
    });

    // The two actions, laid out for either place they appear: a glass bar
    // that rises over the photo on desktop hover, and a row under the price on
    // touch screens (where there is no hover to reveal it).
    const actions = (onImage) => {
        const outline = onImage
            ? 'bg-white/85 text-ink-900 hover:bg-white backdrop-blur'
            : 'border border-ink-900/15 text-ink-900 hover:border-ink-900';
        const solid = 'brand-grad text-white hover:brightness-110';
        const btn = 'flex items-center justify-center gap-1.5 rounded-xl h-10 px-3 whitespace-nowrap text-[12.5px] font-semibold transition duration-300';

        if (soldOut) {
            return <button type="button" disabled className={`${btn} w-full ${onImage ? 'bg-white/80 text-ink-500' : 'border border-ink-900/10 text-ink-400'} cursor-not-allowed`}>Sold out</button>;
        }
        // A piece with options opens the "Choose" pop-up over the page
        // (QuickPick) rather than sending her off to the product page.
        if (p.has_variants) {
            return (
                <button type="button" onClick={() => openQuickPick(p)} aria-haspopup="dialog" className={`${btn} w-full ${onImage ? solid : outline}`}>
                    Select options
                    <Icon name="chevronRight" className="w-3.5 h-3.5" strokeWidth={2} />
                </button>
            );
        }
        return (
            <div className="flex gap-1.5">
                <button type="button" onClick={quickAdd} className={`${btn} ${onImage ? 'w-10 shrink-0 px-0' : 'flex-1'} ${outline}`} title="Add to cart" aria-label="Add to cart">
                    <Icon name="bag" className={`w-4 h-4 ${onImage ? '' : 'max-[359px]:hidden'}`} strokeWidth={1.7} />
                    {!onImage && <span>Add</span>}
                </button>
                <button type="button" onClick={buyNow} aria-haspopup="dialog" className={`${btn} flex-1 ${solid}`}>
                    {p.preorder ? 'Book now' : 'Buy now'}
                </button>
            </div>
        );
    };

    return (
        <div className="group relative block" data-card>
            <div className="relative">
                <Link href={p.url} className="block" tabIndex={-1} aria-hidden="true">
                    <div className="lux-card-media relative aspect-[4/5] overflow-hidden rounded-[18px] bg-mist-100">
                        {p.thumb ? (
                            <>
                                <img
                                    src={p.thumb}
                                    alt={p.name}
                                    {...(priority ? { loading: 'eager', fetchPriority: 'high' } : { loading: 'lazy' })}
                                    decoding="async"
                                    width="450"
                                    height="563"
                                    {...(p.srcset
                                        ? { srcSet: p.srcset, sizes: '(min-width: 1024px) 24vw, (min-width: 768px) 30vw, 50vw' }
                                        : (p.thumb450 ? { srcSet: `${p.thumb450} 450w, ${p.thumb} 1200w`, sizes: '(min-width: 768px) 25vw, 50vw' } : {}))}
                                    className={`absolute inset-0 h-full w-full object-cover transition duration-[900ms] ease-[var(--ease-lux)] group-hover:scale-[1.04] ${p.hover ? 'md:group-hover:opacity-0' : ''}`}
                                />
                                {p.hover && (
                                    <img
                                        src={p.hover}
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        width="450"
                                        height="563"
                                        {...(p.hover_srcset ? { srcSet: p.hover_srcset, sizes: '(min-width: 1024px) 24vw, (min-width: 768px) 30vw, 50vw' } : {})}
                                        className="absolute inset-0 hidden md:block h-full w-full object-cover opacity-0 scale-[1.04] transition duration-[900ms] ease-[var(--ease-lux)] group-hover:opacity-100 group-hover:scale-100"
                                    />
                                )}
                            </>
                        ) : (
                            <div className="flex h-full items-center justify-center text-ink-300">
                                <Icon name="diamond" className="w-10 h-10" strokeWidth={1} />
                            </div>
                        )}
                    </div>
                </Link>

                <div className="pointer-events-none absolute top-2.5 left-2.5 right-14 flex items-start gap-2">
                    {soldOut ? (
                        <span className="rounded-full bg-ink-900/85 px-2.5 py-1 text-[10.5px] font-medium tracking-[0.06em] uppercase text-white">Sold out</span>
                    ) : p.preorder ? (
                        <span className="rounded-full bg-white/90 px-2.5 py-1 text-[10.5px] font-semibold tracking-[0.06em] uppercase text-promo-700 backdrop-blur">Pre-order</span>
                    ) : p.on_sale ? (
                        <span className="rounded-full brand-grad px-2.5 py-1 text-[11px] font-semibold text-white">−{p.discount_percent}%</span>
                    ) : null}
                </div>
                {/* The warranty, seen from the grid (owner, 2026-11-27). */}
                {!soldOut && p.warranty && (
                    <span className="pointer-events-none absolute bottom-2.5 left-2.5 inline-flex max-w-[calc(100%-1.25rem)] items-center gap-1 rounded-full bg-white/90 py-1 pl-1.5 pr-2.5 text-[10.5px] font-semibold text-success-700 shadow-sm backdrop-blur transition-opacity duration-300 md:max-w-[calc(100%-4rem)] md:group-hover:opacity-0">
                        <Icon name="shieldCheck" className="w-3.5 h-3.5 shrink-0" strokeWidth={2} />
                        <span className="truncate">{p.warranty}</span>
                    </span>
                )}

                {/* The heart: kept in the header's loved items (27 Dec 2026). */}
                <button
                    type="button"
                    onClick={() => toggle(p.id, loveUrl(p), !loved)}
                    aria-pressed={loved}
                    aria-label={loved ? `Remove ${p.name} from your loved items` : `Love ${p.name}`}
                    className="absolute right-1.5 top-1.5 grid h-11 w-11 place-items-center text-navy"
                >
                    <span className="grid h-9 w-9 place-items-center rounded-full bg-white/90 shadow-sm backdrop-blur transition duration-200 hover:scale-105"><HeartGlyph on={loved} className="h-[18px] w-[18px]" /></span>
                </button>

                {/* Desktop: one quick-add button that is always there (owner,
                    2026-12-24) — the bar below only showed on hover, so a grid at
                    rest had no way to buy. It gives way as the bar rises. */}
                {!soldOut && (
                    <button
                        type="button"
                        onClick={p.has_variants ? () => openQuickPick(p) : quickAdd}
                        aria-haspopup={p.has_variants ? 'dialog' : undefined}
                        aria-label={p.has_variants ? `Choose options for ${p.name}` : `Add ${p.name} to cart`}
                        title={p.has_variants ? 'Select options' : 'Add to cart'}
                        className="absolute bottom-2.5 right-2.5 hidden h-10 w-10 place-items-center rounded-full bg-white/90 text-ink-900 shadow-sm backdrop-blur transition-opacity duration-300 hover:bg-white md:grid group-hover:pointer-events-none group-hover:opacity-0"
                    >
                        <Icon name="bag" className="w-[18px] h-[18px]" strokeWidth={1.7} />
                    </button>
                )}

                {/* Desktop: actions rise over the photo on hover / keyboard focus. */}
                <div className="hidden md:block absolute inset-x-2.5 bottom-2.5 translate-y-2 opacity-0 pointer-events-none transition duration-500 ease-[var(--ease-lux)] group-hover:translate-y-0 group-hover:opacity-100 group-hover:pointer-events-auto group-focus-within:translate-y-0 group-focus-within:opacity-100 group-focus-within:pointer-events-auto">
                    {actions(true)}
                </div>
            </div>

            <Link href={p.url} className="block pt-3.5">
                <h3 className="font-sans text-[13.5px] leading-snug text-ink-800 line-clamp-2 transition-colors group-hover:text-ink-900">{p.name}</h3>
                {p.rating != null && (
                    <div className="mt-1.5 flex items-center gap-1 text-[11px] text-ink-500" aria-label={`Rated ${p.rating} out of 5 from ${p.review_count} reviews`}>
                        <Star className="w-3 h-3 text-gold-500" />
                        <span className="font-medium text-ink-800">{Number(p.rating).toFixed(1)}</span>
                        <span>({p.review_count})</span>
                    </div>
                )}
                <div className="mt-1.5 flex items-baseline gap-2 flex-wrap">
                    {p.member ? (
                        <>
                            <span data-card-price className="text-[15px] font-semibold tracking-[-0.01em] text-ink-900">{p.has_variants ? 'From ' : ''}{p.member.price_text}</span>
                            <span className="text-xs text-ink-500 line-through">{p.price_text}</span>
                            <span className="rounded-full bg-ink-900 px-2 py-0.5 text-[10px] font-medium text-white">Member −{p.member.pct}%</span>
                        </>
                    ) : (
                        <>
                            <span data-card-price className={`text-[15px] font-semibold tracking-[-0.01em] ${p.on_sale ? 'text-danger-600' : 'text-ink-900'}`}>{p.has_variants ? 'From ' : ''}{p.price_text}</span>
                            {p.on_sale && <span className="text-xs text-ink-500 line-through">{p.compare_text}</span>}
                        </>
                    )}
                </div>
                {p.offer_ends && (
                    <p className="mt-1 flex items-center gap-1 text-[11px] font-medium leading-tight text-danger-600">
                        <Icon name="clock" className="w-3 h-3 shrink-0" strokeWidth={2} />
                        <OfferCountdown ends={p.offer_ends} lang={lang} compact />
                    </p>
                )}
                {ladder && (
                    <p className="mt-1 flex min-w-0 items-center gap-1 text-[11px] font-medium leading-tight text-ink-700" lang={lang}>
                        <Icon name="gift" className="w-3 h-3 shrink-0 text-gold-600" strokeWidth={2} />
                        <span className="min-w-0 truncate">{ladder}</span>
                    </p>
                )}
            </Link>

            {/* Touch screens: always visible, under the price. */}
            <div className="mt-2.5 md:hidden">
                {actions(false)}
            </div>
        </div>
    );
}

/**
 * What the next piece in the cart would earn on the ladder, for this card:
 * "৳50 off → ৳1,400", "2% off", "+ Free delivery", "+ Free gift".
 *
 * The owner's call on 2026-09-17: the ladder was told only in the cart, so the
 * first ৳50 off reached nobody browsing the shop. Every card now names the
 * reward the next piece opens. It is worked out here, in the browser, from
 * useCart().gift (the shared ladder progress, refreshed by every add and
 * remove) — never from ProductCardData, whose payloads are cached and shared
 * between visitors (DailyDeals, the assistant), and a cart-shaped number in
 * them would be another shopper's.
 *
 * Only rungs that open at exactly gift.units + 1 count: a rung two pieces away
 * is not what this piece earns. Values, thresholds and types all come from the
 * rungs in Admin → Offers. A flat rung comes off the price the card shows —
 * the member price when there is one — clamped at ৳0. A percent rung applies
 * to the whole cart, not this piece, so it is named rather than priced. A gift
 * rung is only promised when a gift can really be handed out (`gift.available`:
 * a gifts collection with something published in it), the same honesty the
 * server keeps when it quotes the ladder. A collection that is set but empty
 * still has a name and a link, and the card used to promise "+ Free gift" on
 * the strength of that alone.
 */
function ladderHint(gift, p, lang) {
    if (!gift?.tiers?.length) return null;

    const next = Number(gift.units || 0) + 1;
    const rungs = gift.tiers.filter((tier) => Number(tier.threshold) === next);
    if (!rungs.length) return null;

    const sum = (type) => rungs
        .filter((tier) => tier.type === type)
        .reduce((total, tier) => total + (Number(tier.value) || 0), 0);

    const parts = [];

    const flat = sum('flat');
    if (flat > 0) {
        // price_text is what the card prints (whole taka), so the arrow lands
        // on a number the shopper can check against it.
        const shown = (p.member && Number(String(p.member.price_text).replace(/\D/g, ''))) || Number(p.price) || 0;
        parts.push(t(lang, p.has_variants ? 'card.flat.from' : 'card.flat', {
            off: rewardLabel(lang, `${money(flat)} off`),
            price: money(Math.max(0, shown - flat)),
        }));
    }

    const percent = Math.round(sum('percent') * 100) / 100;
    if (percent > 0) {
        parts.push(rewardLabel(lang, `${percent}% off`));
    }

    if (rungs.some((tier) => tier.type === 'free_delivery')) {
        parts.push(`+ ${rewardLabel(lang, 'Free delivery')}`);
    }

    if (rungs.some((tier) => tier.type === 'free_gift') && gift.gift?.available) {
        parts.push(`+ ${rewardLabel(lang, 'Free gift')}`);
    }

    if (!parts.length) return null;

    // "৳50 off → ৳1,400 + 2% off": everything after the first reward joins
    // with a plus, and the switches already carry theirs.
    return parts.map((part, i) => (i === 0 || part.startsWith('+') ? part : `+ ${part}`)).join(' ');
}
