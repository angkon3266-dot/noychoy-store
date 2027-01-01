import { lazy, Suspense, useEffect } from 'react';
import { Link, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import SmartLink from '../Shared/SmartLink';
import usePhone from '../Shared/usePhone';
import Icon from '../Shared/Icons';

// The girl and the delivery boy, celebrating (Shared/Mascot/Celebrate).
const Party = lazy(() => import('../Shared/Mascot').then((m) => ({ default: m.Party })));

export default function Confirmation({ order, purchase, trackUrl, estimate, storePhone, wallet }) {
    const { props } = usePage();
    const phone = usePhone();
    // An order was placed: the checkout was not walked away from.
    useEffect(() => { try { sessionStorage.removeItem('nc_m_co'); } catch (e) { /* private mode */ } }, []);
    const urls = props.chrome?.urls || {};

    // Purchase Pixel — eventID is the order number so Meta dedups it against
    // the server CAPI Purchase (and against a page refresh).
    //
    // The fourth argument is Google's alone: the Pixel never sees it. It
    // carries the per-line breakdown so GA4 can report revenue per product
    // rather than one lump sum against the order.
    // No event at all when the server sends none: an order that is not
    // counted yet (App\Support\OrderScreening) must not reach Meta or Google
    // from the browser either.
    useEffect(() => {
        if (window.track && purchase) {
            // Who bought, hashed by the server, so Meta can match this copy too.
            if (window.metaBuyer) window.metaBuyer(purchase.buyer);
            window.track('Purchase', {
                value: purchase.value,
                currency: 'BDT',
                content_type: 'product',
                content_ids: purchase.contentIds,
                num_items: purchase.numItems,
            }, { eventID: purchase.eventId }, { items: purchase.items });
        }
    }, [purchase?.eventId]);

    return (
        <div className="mx-auto max-w-2xl px-4 py-12">
            <div className="card p-8 text-center">
                {phone && props.chrome?.mascot?.party ? (
                    <div className="h-[104px]"><Suspense fallback={null}><Party girl={!!props.chrome?.mascot?.girl} /></Suspense></div>
                ) : (
                    <div className="mx-auto w-16 h-16 rounded-full bg-success-100 flex items-center justify-center">
                        <svg className="w-8 h-8 text-success-600" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                    </div>
                )}
                {/* No name after an order from a masked preview (before 25 Dec 2026). */}
                <h1 className="display text-4xl sm:text-5xl mt-4">{order.name ? <>Thank you, {order.name}!</> : <>Thank you!</>}</h1>
                <p className="text-ink-700/70 mt-2">Your order <strong>{order.number}</strong> has been placed. We'll call you shortly to confirm.</p>
                {order.isGift && (
                    <div className="mt-4 rounded-xl border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-left">
                        <p className="font-semibold text-gold-800 flex items-center gap-1.5"><Icon name="gift" className="w-4 h-4 shrink-0" /> Packed as a gift</p>
                        <p className="text-ink-700/70 mt-0.5">
                            No price slip goes in the box.
                            {order.cardMessage ? <> Your card will read: <em>“{order.cardMessage}”</em></> : ' You can still call us to add a card message.'}
                        </p>
                    </div>
                )}

                <div className="text-left mt-8 border-t border-ink-100 pt-6 space-y-3">
                    {order.items.map((item, i) => (
                        <div key={i} className="flex items-center gap-3 text-sm">
                            {item.image ? (
                                <img src={item.image} alt="" width="48" height="48" loading="lazy" decoding="async"
                                     className="h-12 w-12 shrink-0 rounded-lg object-cover bg-mist-50" />
                            ) : (
                                <span aria-hidden="true" className="h-12 w-12 shrink-0 rounded-lg bg-mist-50" />
                            )}
                            <span className="min-w-0 flex-1">{item.name} <span className="text-ink-700/70">× {item.qty}</span></span>
                            <span className="font-medium shrink-0">{item.subtotalText}</span>
                        </div>
                    ))}
                    <dl className="border-t border-ink-100 pt-3 space-y-1 text-sm">
                        <div className="flex justify-between"><dt className="text-ink-700/70">Subtotal</dt><dd>{order.subtotalText}</dd></div>
                        {order.discountText && <div className="flex justify-between text-success-700"><dt>Discount</dt><dd>−{order.discountText}</dd></div>}
                        {order.walletText && <div className="flex justify-between text-success-700"><dt>Wallet credit</dt><dd>−{order.walletText}</dd></div>}
                        {order.ladderText && <div className="text-xs text-success-700/80 text-left">{order.ladderText}</div>}
                        <div className="flex justify-between"><dt className="text-ink-700/70">Shipping</dt><dd>{order.shippingText}</dd></div>
                        <div className="flex justify-between font-semibold text-base"><dt>Total (COD)</dt><dd>{order.totalText}</dd></div>
                    </dl>
                </div>

                {wallet && <WalletCashback wallet={wallet} />}

                {/* What actually happens next. Without this the page ends the
                    conversation at "thank you" — and a cash-on-delivery buyer
                    still has two things to do: take a call, and have the money
                    ready on the day. Both are worth saying plainly. */}
                <div className="text-left mt-6 rounded-xl border border-gold-200 bg-gold-50/60 p-5">
                    <h2 className="font-semibold text-sm">What happens next</h2>
                    <ol className="mt-3 space-y-3 text-sm">
                        <li className="flex gap-3">
                            <span aria-hidden="true" className="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-gold-200 text-[11px] font-semibold text-gold-800">1</span>
                            <span className="min-w-0">
                                We call you to confirm the order
                                {storePhone && <> — from <a href={`tel:${storePhone.tel}`} className="font-semibold whitespace-nowrap hover:underline">{storePhone.text}</a></>}.
                            </span>
                        </li>
                        {estimate && (
                            <li className="flex gap-3">
                                <span aria-hidden="true" className="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-gold-200 text-[11px] font-semibold text-gold-800">2</span>
                                <span className="min-w-0">
                                    The courier delivers <strong>{estimate.label}</strong>
                                    <span className="text-ink-700/70"> ({estimate.zoneText}). Fridays excluded.</span>
                                </span>
                            </li>
                        )}
                        <li className="flex gap-3">
                            <span aria-hidden="true" className="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-gold-200 text-[11px] font-semibold text-gold-800">{estimate ? 3 : 2}</span>
                            <span className="min-w-0">
                                Keep <strong className="whitespace-nowrap">{order.totalText}</strong> ready for the courier — payment is on delivery.
                            </span>
                        </li>
                    </ol>
                </div>

                <div className="mt-8 flex justify-center gap-3">
                    <Link href={urls.shop || '/shop'} className="btn-primary">Continue shopping</Link>
                    <SmartLink href={trackUrl} className="btn-outline">Track order</SmartLink>
                </div>
            </div>
        </div>
    );
}

// Wallet cashback (owner, 2026-12-13): what this order earns, and what the
// wallet on her number holds now.
function WalletCashback({ wallet }) {
    const { earnText, added, cancelled, balanceText, rateText } = wallet;

    return (
        <div className="text-left mt-6 rounded-xl border border-success-200 bg-success-50/60 p-5">
            <div className="flex items-start gap-3">
                <Icon name="cash" className="w-5 h-5 mt-0.5 shrink-0 text-success-700" />
                <div className="min-w-0 flex-1">
                    {earnText && ! cancelled ? (
                        <p className="font-semibold text-sm text-ink-900">
                            {added
                                ? <>{earnText} cashback was added to your wallet for this order.</>
                                : <>This order earns you {earnText} cashback in your wallet.</>}
                        </p>
                    ) : (
                        <p className="font-semibold text-sm text-ink-900">Your wallet</p>
                    )}
                    {earnText && ! added && ! cancelled && (
                        <p className="text-xs text-ink-700/70 mt-0.5">It's added as soon as the order is delivered.</p>
                    )}
                    {rateText && (
                        <p className="text-xs text-ink-700/70 mt-1">
                            You get {rateText} you spend. Your wallet money comes off automatically when you order again with this number.
                        </p>
                    )}
                </div>
            </div>
            {balanceText && (
                <div className="mt-4 flex items-center justify-between border-t border-success-200 pt-3 text-sm">
                    <span className="text-ink-700/70">Your wallet balance now</span>
                    <span className="text-lg font-semibold text-success-700">{balanceText}</span>
                </div>
            )}
        </div>
    );
}

Confirmation.layout = (page) => <Layout>{page}</Layout>;
