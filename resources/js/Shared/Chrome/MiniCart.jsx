import { useEffect, useRef, useState } from 'react';
import { SpinMenuButton } from '../SpinWheel';
import { usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { useCart } from '../CartContext';
import SmartLink from '../SmartLink';
import GiftLadderBar from '../GiftLadderBar';
import Icon from '../Icons';
import { trapTab } from '../focusTrap';
import { t } from '../i18n';
import OfferCountdown from '../OfferCountdown';
import { openQuickPick } from '../QuickPick';
import BuyPromise from '../BuyPromise';
import { useOverlay } from '../overlay';
import { openBagCheckout } from '../QuickCheckout';

// Mini-cart slide-over — same /cart/mini data contract as the Alpine drawer.
export default function MiniCart() {
    const { props } = usePage();
    const urls = props.chrome?.urls || {};
    const { drawer, setDrawer, count, items, subtotalText, total, discountLines, hints, gift, couponNotice, freeShipping, deliverySavedText, remove, setQty, cartTrigger, pairs } = useCart();
    const panelRef = useRef(null);

    useEffect(() => {
        if (drawer) {
            panelRef.current?.focus();
        } else if (cartTrigger?.current) {
            // Back to the cart button that opened this, not the top of the page.
            cartTrigger.current.focus?.();
            cartTrigger.current = null;
        }
    }, [drawer, cartTrigger]);

    // Back and Escape close the bag, not the page behind it.
    useOverlay(drawer, () => setDrawer(false));

    // The order form opens over the page (QuickCheckout); the bag gives way to it.
    const checkout = () => {
        openBagCheckout(items);
        setDrawer(false);
    };

    return (
        // aria-hidden alone was a violation while the subtree stayed
        // focusable: the drawer announced itself as hidden and was still
        // reachable by Tab on every page. `inert` is what makes the pair legal.
        <div className={`fixed inset-0 z-[60] ${drawer ? '' : 'pointer-events-none'}`} inert={!drawer} aria-hidden={!drawer}>
            <div
                className={`absolute inset-0 bg-navy/45 backdrop-blur-[4px] transition-opacity duration-300 ${drawer ? 'opacity-100' : 'opacity-0'}`}
                onClick={() => setDrawer(false)}
            />
            <div
                ref={panelRef}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-label="Your cart"
                onKeyDown={(e) => trapTab(e, panelRef.current)}
                className={`absolute right-0 top-0 h-[100dvh] w-[92%] max-w-[440px] bg-white shadow-[0_40px_80px_-30px_rgb(0_0_0/0.45)] flex flex-col outline-none transition-transform duration-[360ms] ease-[cubic-bezier(.22,1,.36,1)] ${drawer ? 'translate-x-0' : 'translate-x-[110%]'}`}
            >
                <div className="flex items-center justify-between px-5 pt-4 pb-3.5 border-b border-line/70">
                    <h2 className="text-[1.4rem] text-navy">Your cart <span className="font-ui text-[15px] font-medium tracking-normal text-soft tabular-nums">({count})</span></h2>
                    <button type="button" onClick={() => setDrawer(false)} aria-label="Close cart" className="grid place-items-center w-11 h-11 rounded-full border border-line text-navy transition hover:rotate-90 hover:bg-sand"><Icon name="close" className="w-4 h-4" strokeWidth={1.8} /></button>
                </div>
                <div className="flex-1 overflow-y-auto overscroll-contain px-5 py-4 divide-y divide-line/60 [&>*]:py-4 [&>*:first-child]:pt-0">
                    {/* The bag's count comes with every page; its lines only
                        once the drawer has asked for them. Until they come —
                        or if asking failed — a bag holding pieces must not say
                        it is empty (16 Dec 2026: "Your bag (1)" above "Your
                        bag is empty" on a checkout with an item). */}
                    {!items.length && count > 0 && (
                        <div className="text-center py-16" aria-live="polite">
                            <span className="mx-auto grid place-items-center w-16 h-16 rounded-full bg-mist-100 text-ink-900 motion-safe:animate-pulse"><Icon name="bag" className="w-6 h-6" strokeWidth={1.4} /></span>
                            <p className="mt-5 text-sm text-ink-700/70">Loading your cart…</p>
                            <SmartLink href={urls.cart || '/cart'} onClick={() => setDrawer(false)} className="btn-outline mt-6">Open the cart page</SmartLink>
                        </div>
                    )}
                    {!items.length && count === 0 && (
                        <div className="text-center py-16">
                            <span className="mx-auto grid place-items-center w-16 h-16 rounded-full bg-mist-100 text-ink-900"><Icon name="bag" className="w-6 h-6" strokeWidth={1.4} /></span>
                            <p className="mt-5 font-display text-xl text-ink-900">Your cart is empty</p>
                            <p className="mt-1.5 text-sm text-ink-700/70">Pieces you add will wait for you here.</p>
                            <SmartLink href={urls.shop || '/shop'} onClick={() => setDrawer(false)} className="btn-primary mt-6">Start shopping</SmartLink>
                        </div>
                    )}
                    {/* Each line can be changed here (owner, 2026-12-14): − and +
                        for the quantity, the bin to take it out. It used to say
                        "Qty 2" and nothing else, and the only way to change it
                        was the full cart page. */}
                    {items.map((item) => (
                        <div key={item.key} className="flex gap-3">
                            <SmartLink href={item.url} onClick={() => setDrawer(false)} className="w-20 h-24 rounded-2xl bg-sand/60 overflow-hidden shrink-0" aria-label={item.name}>
                                {item.image && <img src={item.image} className="w-full h-full object-cover" alt="" />}
                            </SmartLink>
                            <div className="flex-1 min-w-0">
                                <SmartLink href={item.url} onClick={() => setDrawer(false)} className="block text-[14px] font-medium leading-snug text-navy line-clamp-2 hover:text-bronze">{item.name}</SmartLink>
                                {item.options && <p className="text-xs text-ink-700/70 mt-0.5">{item.options}</p>}
                                <p className={`text-[14px] font-semibold text-ink-900 mt-1 transition-opacity ${item.pending ? 'opacity-40' : ''}`}>{item.price_text}</p>
                                {item.promo && (
                                    <p className="text-[11px] text-success-700">
                                        {item.promo.label} · you save {item.promo.saving_text}
                                        {item.promo.ends && <OfferCountdown ends={item.promo.ends} className="ml-1 font-semibold text-danger-600" />}
                                    </p>
                                )}
                                <div className="mt-2 flex items-center justify-between gap-2">
                                    <div className="inline-flex items-center gap-1" role="group" aria-label={`Quantity of ${item.name}`}>
                                        <button
                                            type="button"
                                            onClick={() => setQty(item.key, item.qty - 1)}
                                            className="grid place-items-center w-9 h-9 rounded-[10px] border border-line bg-white text-navy transition hover:border-navy active:scale-90"
                                            aria-label={item.qty > 1 ? `One fewer ${item.name}` : `Remove ${item.name}`}
                                        >
                                            <svg aria-hidden="true" className="w-3.5 h-3.5" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" d="M5 12h14" /></svg>
                                        </button>
                                        <span className="w-8 text-center text-sm font-semibold tabular-nums text-navy" aria-live="polite">{item.qty}</span>
                                        <button
                                            type="button"
                                            onClick={() => setQty(item.key, item.qty + 1)}
                                            disabled={item.qty >= (item.max_qty ?? 99)}
                                            className="grid place-items-center w-9 h-9 rounded-[10px] border border-line bg-white text-navy transition hover:border-navy active:scale-90 disabled:opacity-30 disabled:hover:bg-transparent"
                                            aria-label={`One more ${item.name}`}
                                        >
                                            <svg aria-hidden="true" className="w-3.5 h-3.5" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" d="M12 5v14M5 12h14" /></svg>
                                        </button>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => remove(item.key)}
                                        className="h-9 px-2 -mr-2 text-[13px] text-soft underline decoration-line underline-offset-4 transition-colors hover:text-danger-600 hover:decoration-current"
                                        aria-label={`Remove ${item.name}`}
                                    >
                                        Remove
                                    </button>
                                </div>
                                {item.max_qty != null && item.qty >= item.max_qty && (
                                    <p className={`mt-1 text-[11px] ${item.max_qty === 0 ? 'font-medium text-danger-600' : 'text-ink-700/70'}`}>
                                        {item.max_qty === 0 ? 'Sold out — please remove it' : `Only ${item.max_qty} in stock`}
                                    </p>
                                )}
                            </div>
                        </div>
                    ))}

                    {items.length > 0 && pairs?.length > 0 && <PairsRow pairs={pairs} onNavigate={() => setDrawer(false)} />}
                </div>
                {items.length > 0 && (
                    <div className="border-t border-line/70 px-5 pt-4 space-y-2.5 bg-cream pb-[max(1rem,env(safe-area-inset-bottom))]">
                        <GiftLadderBar gift={gift} compact />
                        <div className="flex justify-between text-sm"><span className="text-ink-700/70">Subtotal</span><span className="text-ink-900">{subtotalText}</span></div>
                        {discountLines.map((d) => (
                            <div key={d.label} className="flex justify-between text-sm text-success-700"><span>{d.label}</span><span>−{d.amount_text}</span></div>
                        ))}
                        {/* Delivery is in the total here, as on the cart page and
                            at checkout (owner, 2026-12-24): the bag used to stop
                            at the subtotal and checkout then asked for more. */}
                        {freeShipping ? (
                            <div className="flex justify-between text-sm text-success-700"><span>Delivery</span><span>{deliverySavedText && <s className="mr-1 text-ink-700/50"><span className="sr-only">was </span>{deliverySavedText}</s>}Free</span></div>
                        ) : total && (
                            <div className="flex justify-between text-sm"><span className="text-ink-700/70">{total.outsideExtra ? 'Delivery inside Dhaka' : 'Delivery'}</span><span className="text-ink-900">{total.delivery}</span></div>
                        )}
                        {total && (
                            <div className="border-t border-ink-900/[0.07] pt-3">
                                <div className="flex justify-between items-baseline"><span className="text-[15px] font-semibold text-navy">Total</span><span className="font-head text-[1.45rem] font-bold tracking-[-0.03em] text-navy" aria-live="polite">{total.text}</span></div>
                                {total.outsideExtra && <p className="mt-0.5 text-right text-xs text-ink-700/70">{total.outsideExtra} more outside Dhaka</p>}
                            </div>
                        )}
                        {hints.map((h) => (
                            <div key={h} className="rounded-xl bg-warning-50 border border-warning-200 text-warning-800 px-3 py-2 text-xs flex items-center gap-1.5"><Icon name="gift" className="w-3.5 h-3.5 shrink-0" />{h}</div>
                        ))}
                        {couponNotice && (
                            <div className="rounded-xl bg-mist-50 border border-ink-900/10 text-ink-800 px-3 py-2 text-xs flex items-start gap-1.5">
                                <Icon name="bulb" className="w-3.5 h-3.5 shrink-0 mt-[1px] text-gold-700" />
                                <span>{couponNotice}</span>
                            </div>
                        )}
                        {props.customer && props.chrome?.membership?.tier?.next && (
                            <p className="text-xs text-ink-800 rounded-xl bg-mist-50 border border-ink-900/[0.06] px-3 py-2">
                                <Icon name="medal" className="w-3.5 h-3.5 inline -mt-0.5 mr-1 text-gold-700" />
                                {props.chrome.membership.tier.toNextSpendText ? `${props.chrome.membership.tier.toNextSpendText} more in orders` : `${props.chrome.membership.tier.toNextPoints} points`} to reach <strong>{props.chrome.membership.tier.next}</strong>.
                            </p>
                        )}
                        {!props.customer && props.chrome?.membership?.pct && (
                            <a href={urls.register} onClick={() => setDrawer(false)} className="block rounded-md border border-ink-900/10 bg-mist-50 px-3 py-2 text-xs text-ink-800 hover:bg-mist-100" lang={props.chrome.lang}>
                                <Icon name="diamond" className="w-3.5 h-3.5 inline -mt-0.5 mr-1 text-gold-700" />
                                {t(props.chrome.lang, 'minicart.save', { pct: props.chrome.membership.pct })}
                                {props.chrome.membership.pointsPer1000 ? t(props.chrome.lang, 'minicart.points', { points: props.chrome.membership.pointsPer1000 }) : ''}
                                {' — '}<span className="underline font-medium">{t(props.chrome.lang, 'minicart.join')}</span>
                            </a>
                        )}
                        <SpinMenuButton onClick={() => setDrawer(false)} className="flex w-full items-center gap-2 rounded-md bg-ink-900 px-3 py-2 text-xs font-medium text-white hover:bg-ink-800" />
                        <button type="button" onClick={checkout} className="nc-btn nc-btn-buy w-full">Proceed to Checkout →</button>
                        <Link href={urls.cart || '/cart'} onClick={() => setDrawer(false)} className="block py-1 text-center text-[13px] font-medium text-soft underline decoration-line underline-offset-4 hover:text-navy">View full cart</Link>
                        <BuyPromise delivery={false} className="text-center text-xs text-ink-700/80" />
                    </div>
                )}
            </div>
        </div>
    );
}

// "Pairs beautifully with" — the frequently-bought-together picks, moved off
// the product page into the bag (owner, 2026-10-24). A swipeable row of small
// cards; a simple piece goes straight into the bag with one tap, a piece with
// options opens the "Choose" pop-up over the bag (QuickPick, Nov 2026).
function PairsRow({ pairs, onNavigate }) {
    const { add } = useCart();
    const [adding, setAdding] = useState(null);

    const quickAdd = async (p) => {
        if (adding) return;
        setAdding(p.id);
        try {
            await add(p.add_url, { variant_id: '', qty: 1 }, { contentId: `prod-${p.id}`, name: p.name, value: p.price });
        } finally {
            setAdding(null);
        }
    };

    return (
        <section className="" aria-labelledby="pairs-heading">
            <div className="flex items-baseline justify-between">
                <h3 id="pairs-heading" className="font-display text-lg tracking-[-0.01em] text-ink-900">Pairs beautifully with</h3>
                <span className="text-[11px] text-ink-700/50">Swipe</span>
            </div>
            <div className="mt-3 -mx-5 px-5 scroll-pl-5 flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar pb-1">
                {pairs.map((p) => (
                    <div key={p.id} className="snap-start shrink-0 w-[38%] min-w-[124px]">
                        <div className="relative">
                            <SmartLink href={p.url} onClick={onNavigate} className="block overflow-hidden rounded-2xl bg-mist-100 aspect-[4/5]">
                                {p.thumb && <img src={p.thumb450 || p.thumb} alt="" loading="lazy" className="w-full h-full object-cover transition duration-700 hover:scale-105" />}
                            </SmartLink>
                            {p.has_variants ? (
                                <button type="button" onClick={() => openQuickPick(p)} aria-haspopup="dialog" aria-label={`Choose options for ${p.name}`} className="absolute bottom-2 right-2 h-8 px-3 rounded-full bg-white/90 backdrop-blur text-[11px] font-medium text-ink-900 grid place-items-center shadow-sm">Choose</button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => quickAdd(p)}
                                    disabled={adding === p.id}
                                    aria-label={`Add ${p.name} to the bag`}
                                    className="absolute bottom-2 right-2 w-9 h-9 rounded-full bg-ink-900 text-white grid place-items-center shadow-[0_8px_20px_-8px_rgb(0_0_0/0.6)] transition hover:scale-105 disabled:opacity-60"
                                >
                                    {adding === p.id
                                        ? <span className="w-3.5 h-3.5 rounded-full border-2 border-white/40 border-t-white animate-spin" />
                                        : <svg aria-hidden="true" className="w-4 h-4" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" d="M12 5v14M5 12h14" /></svg>}
                                </button>
                            )}
                        </div>
                        <SmartLink href={p.url} onClick={onNavigate} className="block mt-2">
                            <span className="block text-[12px] leading-snug text-ink-800 line-clamp-2">{p.name}</span>
                            <span className="block mt-0.5 text-[13px] font-semibold text-ink-900">
                                {p.price_text}
                                {p.on_sale && <span className="ml-1.5 text-[11px] font-normal text-ink-500 line-through">{p.compare_text}</span>}
                            </span>
                        </SmartLink>
                    </div>
                ))}
            </div>
        </section>
    );
}
