import { useEffect, useRef, useState } from 'react';
import { SpinCard } from '../Shared/SpinWheel';
import { Link, router, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import SmartLink from '../Shared/SmartLink';
import GiftLadderBar from '../Shared/GiftLadderBar';
import Icon from '../Shared/Icons';
import MemberPill from '../Shared/MemberPill';
import { t } from '../Shared/i18n';
import OfferCountdown from '../Shared/OfferCountdown';
import BuyPromise from '../Shared/BuyPromise';
import { openBagCheckout } from '../Shared/QuickCheckout';

// Full cart page. Mutations go through Inertia (the server redirects back to
// /cart with fresh props + flash) but never re-mount the page: `preserveState`
// keeps this component alive so the totals update in place instead of the
// whole cart blinking away and coming back.
export default function Cart({ items, summary, coupon, giftBar, freeBar, offersPanel, memberUsage, memberNudge, suggestions, cartUrls }) {
    const { props } = usePage();
    const urls = props.chrome?.urls || {};
    const [code, setCode] = useState('');
    const [busyKey, setBusyKey] = useState(null);
    // Keys hidden the moment Remove is tapped. The server is still the source
    // of truth — this only spares the customer a second of watching a row she
    // has already dismissed.
    const [dropped, setDropped] = useState([]);
    const undrop = (key) => setDropped((d) => d.filter((k) => k !== key));

    // Quantities as tapped, ahead of the server. Each tap used to send its own
    // request computed from the number the server last confirmed, and a new
    // request cancels the one before it: four quick taps on + left the line at
    // 2 (review of 27 Dec 2026). Now the number moves at once, taps add up
    // here, and one request carries where she stopped.
    const [wanted, setWanted] = useState({});
    const timers = useRef({});
    useEffect(() => () => Object.values(timers.current).forEach(clearTimeout), []);

    const qtyOf = (item) => wanted[item.key] ?? item.qty;

    const sendQty = (key, qty) => {
        setBusyKey(key);
        router.patch(cartUrls.update, { key, qty }, {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                setBusyKey((k) => (k === key ? null : k));
                // Let go of the tapped number only if it is still the one that
                // was sent: a tap made while this was in flight has its own
                // request on the way.
                setWanted((w) => {
                    if (w[key] !== qty) return w;
                    const { [key]: _sent, ...rest } = w;
                    return rest;
                });
            },
        });
    };

    const stepQty = (item, by) => {
        const next = Math.min(99, qtyOf(item) + by);
        clearTimeout(timers.current[item.key]);
        if (next < 1) {
            setWanted(({ [item.key]: _gone, ...rest }) => rest);
            removeItem(item.key);
            return;
        }
        setWanted((w) => ({ ...w, [item.key]: next }));
        timers.current[item.key] = setTimeout(() => sendQty(item.key, next), 350);
    };

    const removeItem = (key) => {
        setBusyKey(key);
        setDropped((d) => [...d, key]);
        router.delete(cartUrls.remove, {
            data: { key },
            preserveScroll: true,
            preserveState: true,
            onFinish: () => { setBusyKey(null); undrop(key); },
            onError: () => undrop(key),
        });
    };

    const visibleItems = items.filter((i) => !dropped.includes(i.key));

    // Why a code was refused, said beside the field. The shop's own banner
    // for it sits at the very top of the page, which on a phone is a screen
    // and a half above the coupon box: she tapped Apply, the field emptied,
    // and nothing she could see explained why.
    const [couponError, setCouponError] = useState(null);
    const [applying, setApplying] = useState(false);

    const applyCoupon = (e) => {
        e.preventDefault();
        if (!code.trim() || applying) return;
        setApplying(true);
        router.post(cartUrls.couponApply, { code }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                const refused = page.props?.flash?.error || page.props?.errors?.code;
                setCouponError(refused || null);
                // A refused code stays in the box so she can correct it.
                if (!refused) setCode('');
            },
            onError: (errors) => setCouponError(errors?.code || 'That code could not be checked. Please try again.'),
            onFinish: () => setApplying(false),
        });
    };

    if (!visibleItems.length) {
        return (
            <div className="mx-auto max-w-6xl px-4 sm:px-6 py-10 lg:py-14">
                <h1 className="display text-navy text-[1.9rem] sm:text-4xl mb-6">Your cart</h1>
                <div className="card p-12 text-center">
                    <span className="mx-auto grid h-16 w-16 place-items-center rounded-full bg-sand text-navy"><Icon name="bag" className="h-6 w-6" strokeWidth={1.4} /></span>
                    <p className="mt-5 text-soft">Your cart is empty.</p>
                    <Link href={urls.shop || '/shop'} className="nc-btn mt-5">Start shopping</Link>
                </div>
            </div>
        );
    }

    return (
        <div className="mx-auto max-w-6xl px-4 sm:px-6 pt-6 pb-10 lg:py-12">
            <h1 className="display text-navy text-[1.9rem] sm:text-4xl mb-5">Your cart <span className="font-ui text-[15px] font-medium tracking-normal text-soft tabular-nums">({visibleItems.reduce((n, i) => n + qtyOf(i), 0)})</span></h1>

            <GiftLadderBar gift={giftBar} />

            {/* The spin wheel, before the totals it can change. */}
            <div className="mb-6 empty:hidden"><SpinCard /></div>

            {freeBar && (
                <div className="card p-4 mb-6">
                    {/* Shown only once won — no "add ৳X more" chase. */}
                    <p className="text-sm text-center text-success-700 font-medium inline-flex items-center justify-center gap-1.5 w-full"><Icon name="truck" className="w-4 h-4" /> You've unlocked free delivery!</p>
                </div>
            )}

            {offersPanel && (
                <div className="card p-4 mb-6 space-y-2">
                    {offersPanel.matched.map((o, i) => (
                        <p key={i} className="text-sm text-success-700 flex items-center gap-2"><Icon name="check" className="w-4 h-4 shrink-0" /><strong>{o.title}</strong> applied</p>
                    ))}
                    {offersPanel.nearly && (
                        <>
                            <p className="text-sm">Add <strong>{offersPanel.nearly.remaining_text}</strong> more to unlock <strong>{offersPanel.nearly.title}</strong></p>
                            <div className="h-1.5 rounded-full bg-mist-200 overflow-hidden">
                                <div className="h-full bg-accent transition-all" style={{ width: `${offersPanel.nearly.pct}%` }} />
                            </div>
                        </>
                    )}
                    {offersPanel.register_hint && (
                        <p className="text-sm text-ink-700/70 flex items-center gap-2"><Icon name="bulb" className="w-4 h-4 shrink-0" /><a href={urls.register} className="text-gold-700 underline">Register</a> to unlock members-only savings.</p>
                    )}
                </div>
            )}

            <div className="grid lg:grid-cols-3 gap-8">
                {/* On a phone the stepper and line total sit under the name: on
                    one row they made the page wider than the screen and pushed
                    every amount in the summary off it. */}
                <div className="min-w-0 lg:col-span-2 space-y-4">
                    {visibleItems.map((item) => (
                        <div key={item.key} className={`card p-4 flex flex-wrap sm:flex-nowrap gap-x-4 gap-y-2 items-center transition-opacity ${busyKey === item.key ? 'opacity-60' : ''}`}>
                            <div className="w-20 h-24 rounded-2xl bg-sand/60 overflow-hidden shrink-0">
                                {item.image && <img src={item.image} className="w-full h-full object-cover" alt="" />}
                            </div>
                            <div className="flex-1 basis-[calc(100%-6rem)] sm:basis-0 min-w-0">
                                <Link href={item.url} className="text-[14.5px] font-medium leading-snug text-navy hover:text-ember">{item.name}</Link>
                                {item.attributes && <p className="text-xs text-ink-700/70">{item.attributes}</p>}
                                <p className="text-sm text-ink-900 font-semibold mt-1">{item.price_text}</p>
                                {item.offer && (
                                    <p className="mt-1 inline-block badge bg-success-100 text-success-700 text-[11px]">
                                        {item.offer.label} (you save {item.offer.saving_text})
                                    </p>
                                )}
                                {item.promo && (
                                    <p className="mt-1 inline-block badge bg-success-100 text-success-700 text-[11px]">
                                        {item.promo.label} (you save {item.promo.saving_text})
                                        {item.promo.ends && <OfferCountdown ends={item.promo.ends} lang={props.chrome?.lang} className="ml-1 font-semibold text-danger-600" />}
                                    </p>
                                )}
                            </div>
                            <div className="ml-24 sm:ml-0 inline-flex items-center gap-1" role="group" aria-label={`Quantity of ${item.name}`}>
                                <button type="button" onClick={() => stepQty(item, -1)} className="grid h-10 w-10 place-items-center rounded-[10px] border border-line bg-white text-navy transition hover:border-navy" aria-label={qtyOf(item) > 1 ? 'Decrease quantity' : 'Remove'}>−</button>
                                <span className="w-8 text-center text-sm font-semibold tabular-nums" aria-live="polite">{qtyOf(item)}</span>
                                <button type="button" onClick={() => stepQty(item, 1)} disabled={qtyOf(item) >= 99} className="grid h-10 w-10 place-items-center rounded-[10px] border border-line bg-white text-navy transition hover:border-navy disabled:opacity-40" aria-label="Increase quantity">+</button>
                            </div>
                            <div className="ml-auto sm:ml-0 text-right sm:w-24">
                                <p className="font-semibold">{item.line_total_text}</p>
                                <button type="button" onClick={() => removeItem(item.key)} className="mt-1 min-h-8 text-[13px] text-soft underline decoration-line underline-offset-4 hover:text-danger-600">Remove</button>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="min-w-0 card p-6 h-fit">
                    <h2 className="text-[1.3rem] text-navy mb-4">Summary</h2>

                    {coupon ? (
                        <div className="flex justify-between text-sm mb-2">
                            <span className="text-success-700">Coupon {coupon.code}</span>
                            <button type="button" onClick={() => router.delete(cartUrls.couponRemove, { preserveScroll: true })} className="text-xs text-danger-600 hover:underline">remove</button>
                        </div>
                    ) : (
                        <div className="mb-4">
                            <form onSubmit={applyCoupon} className="flex gap-2">
                                <input value={code} onChange={(e) => { setCode(e.target.value); setCouponError(null); }} placeholder="Coupon code" aria-label="Coupon code" aria-invalid={couponError ? 'true' : undefined} aria-describedby={couponError ? 'cart-coupon-error' : undefined} autoCapitalize="characters" autoComplete="off" className={`input py-2 ${couponError ? 'border-danger-600' : ''}`} />
                                <button className="btn-outline" disabled={applying}>{applying ? 'Checking…' : 'Apply'}</button>
                            </form>
                            {couponError && <p id="cart-coupon-error" role="alert" className="mt-2 text-[13px] leading-snug text-danger-600">{couponError}</p>}
                        </div>
                    )}

                    <dl className="space-y-2 text-sm border-t border-ink-100 pt-4">
                        <div className="flex justify-between"><dt className="text-ink-700/70">Subtotal</dt><dd>{summary.subtotal_text}</dd></div>
                        {summary.discount_lines.map((line, i) => (
                            <div key={i} className="flex justify-between text-success-700"><dt>{line.label}</dt><dd>−{line.amount_text}</dd></div>
                        ))}
                        {summary.free_shipping_offer && (
                            <div className="flex justify-between text-success-700"><dt>Free delivery offer</dt><dd>unlocked</dd></div>
                        )}
                        <div className="flex justify-between">
                            <dt className="text-ink-700/70">Delivery</dt>
                            <dd className="text-ink-700/70 text-right">
                                {summary.free_shipping
                                    ? <span className="text-success-700 font-medium">{summary.delivery_saved_text && <s className="mr-1 font-normal text-ink-700/70"><span className="sr-only">was </span>{summary.delivery_saved_text}</s>}Free</span>
                                    : summary.ship_flat_text
                                        ? summary.ship_flat_text
                                        : <>{summary.ship_inside_text} inside Dhaka<br /><span className="text-xs">{summary.ship_outside_text} outside</span></>}
                            </dd>
                        </div>
                        <div className="flex items-baseline justify-between font-semibold text-navy border-t border-ink-100 pt-3">
                            <dt className="text-[15px]">Total</dt><dd className="font-head text-[1.45rem] font-bold tracking-[-0.03em]">{summary.total_text}</dd>
                        </div>
                        {/* The zones cost different amounts and hers is chosen at
                            checkout: say which one this total is for. */}
                        {summary.outside_extra_text && (
                            <p className="text-right text-xs text-ink-700/70">With delivery inside Dhaka. {summary.outside_extra_text} more outside.</p>
                        )}
                    </dl>

                    {/* Pill + ONE span holding the sentence: bare text beside an
                        element child would become its own flex item and wrap on
                        its own. */}
                    {memberUsage && (
                        <p className={`mt-2 flex items-start gap-1.5 text-xs ${memberUsage.remaining > 0 ? 'text-success-700' : 'text-ink-700/70'}`}>
                            <MemberPill />
                            <span className="min-w-0 leading-relaxed">
                                {memberUsage.remaining > 0
                                    ? <>Member discount: <strong>{memberUsage.remaining} of {memberUsage.max}</strong> uses left{memberUsage.resets ? ` (resets ${memberUsage.resets})` : ''}.</>
                                    : <>Member discount used up for now{memberUsage.resets ? ` — resets ${memberUsage.resets}` : ''}.</>}
                            </span>
                        </p>
                    )}

                    {props.chrome?.membership?.tier?.next && (
                        <p className="mt-2 text-xs text-ink-800">
                            <Icon name="medal" className="w-3.5 h-3.5 inline -mt-0.5 mr-1 text-gold-700" />
                            <strong>{props.chrome.membership.tier.current} member</strong> · {props.chrome.membership.tier.toNextSpendText ? `${props.chrome.membership.tier.toNextSpendText} more in orders` : `${props.chrome.membership.tier.toNextPoints} points`} to reach <strong>{props.chrome.membership.tier.next}</strong>{props.chrome.membership.tier.nextPerk ? ` (${props.chrome.membership.tier.nextPerk})` : ''}.
                        </p>
                    )}

                    {memberNudge && (
                        <a href={urls.register} className="mt-3 flex items-start gap-1.5 rounded-md border border-ink-900/10 bg-mist-50 px-3 py-2.5 text-xs text-ink-800 hover:bg-mist-100" lang={props.chrome?.lang}>
                            <MemberPill />
                            <span className="min-w-0 leading-relaxed">
                                {t(props.chrome?.lang, 'cart.join', { saving: memberNudge.saving_text, pct: memberNudge.pct })}
                                {props.chrome?.membership?.pointsPer1000 ? t(props.chrome?.lang, 'cart.points', { points: props.chrome.membership.pointsPer1000 }) : ''}.
                            </span>
                        </a>
                    )}

                    {summary.hints.map((hint, i) => (
                        <div key={i} className="mt-3 rounded-xl bg-warning-50 border border-warning-200 text-warning-800 px-3 py-2 text-xs flex items-center gap-1.5"><Icon name="gift" className="w-3.5 h-3.5 shrink-0" />{hint}</div>
                    ))}

                    {/* An exclusive code that lost to a better offer is dropped
                        from the totals; without this the shopper thinks the
                        code she was texted is broken. */}
                    {summary.coupon_notice && (
                        <div className="mt-3 rounded-xl bg-mist-50 border border-ink-900/10 text-ink-800 px-3 py-2 text-xs flex items-start gap-1.5">
                            <Icon name="bulb" className="w-3.5 h-3.5 shrink-0 mt-[1px] text-gold-700" />
                            <span>{summary.coupon_notice}</span>
                        </div>
                    )}

                    {/* The order form opens over the cart; the address still works
                        when opened in a new tab. */}
                    <SmartLink
                        href={urls.checkout || '/checkout'}
                        onClick={(e) => {
                            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
                            e.preventDefault();
                            openBagCheckout(visibleItems.map((i) => ({ name: i.name, image: i.image, options: i.attributes, qty: i.qty, price_text: i.line_total_text })));
                        }}
                        className="nc-btn nc-btn-buy w-full mt-6"
                    >
                        Proceed to Checkout →
                    </SmartLink>
                    <BuyPromise delivery={false} className="mt-3 text-center text-xs text-ink-700/80" />
                    <Link href={urls.shop || '/shop'} className="block text-center text-sm text-gold-700 hover:underline mt-3">Continue shopping</Link>
                </div>
            </div>

            {suggestions.length > 0 && (
                <section className="mt-14">
                    <h2 className="display text-navy text-[1.6rem] sm:text-3xl mb-6">You may also like</h2>
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-8">
                        {suggestions.map((p) => <ProductCard key={p.id} product={p} />)}
                    </div>
                </section>
            )}
        </div>
    );
}

Cart.layout = (page) => <Layout>{page}</Layout>;
