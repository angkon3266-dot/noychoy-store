import { useEffect, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import SmartLink from '../Shared/SmartLink';
import Icon from '../Shared/Icons';

export default function Confirmation({ order, purchase, trackUrl, estimate, storePhone, fixUrl = null, claimAccount = null }) {
    const { props } = usePage();
    const urls = props.chrome?.urls || {};

    // Purchase Pixel — eventID is the order number so Meta dedups it against
    // the server CAPI Purchase (and against a page refresh).
    //
    // The fourth argument is Google's alone: the Pixel never sees it. It
    // carries the per-line breakdown so GA4 can report revenue per product
    // rather than one lump sum against the order.
    useEffect(() => {
        if (window.track) {
            window.track('Purchase', {
                value: purchase.value,
                currency: 'BDT',
                content_type: 'product',
                content_ids: purchase.contentIds,
                num_items: purchase.numItems,
            }, { eventID: purchase.eventId }, { items: purchase.items });
        }
    }, [purchase.eventId]);

    return (
        <div className="mx-auto max-w-2xl px-4 py-12">
            <div className="card p-8 text-center">
                <div className="mx-auto w-16 h-16 rounded-full bg-success-100 flex items-center justify-center">
                    <svg className="w-8 h-8 text-success-600" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                </div>
                <h1 className="display text-4xl sm:text-5xl mt-4">Thank you, {order.name}!</h1>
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

                {/* Read back where it is going, so a typo is caught now rather
                    than on the confirmation call or at the door. */}
                {(order.address || order.phone) && (
                    <div className="text-left mt-6 rounded-xl border border-ink-900/10 bg-mist-50/60 p-5 text-sm">
                        <h2 className="font-semibold flex items-center gap-1.5"><Icon name="truck" className="w-4 h-4 shrink-0 text-gold-700" />Delivering to</h2>
                        <p className="mt-2 font-medium">{order.name}{order.phone && <span className="font-normal text-ink-700/80"> · {order.phone}</span>}</p>
                        {order.address && <p className="mt-0.5 text-ink-700/80 break-words">{order.address}</p>}
                        <p className="mt-3 text-xs text-ink-700/70">
                            Wrong number or address?{' '}
                            {fixUrl ? (
                                <a href={fixUrl} target="_blank" rel="noopener" className="font-medium text-success-700 hover:underline">Tell us on WhatsApp</a>
                            ) : storePhone ? (
                                <a href={`tel:${storePhone.tel}`} className="font-medium text-ink-900 hover:underline">Call {storePhone.text}</a>
                            ) : 'Tell us when we call.'}
                        </p>
                    </div>
                )}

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

                {claimAccount && <ClaimAccount offer={claimAccount} />}

                <div className="mt-8 flex justify-center gap-3">
                    <Link href={urls.shop || '/shop'} className="btn-primary">Continue shopping</Link>
                    <SmartLink href={trackUrl} className="btn-outline">Track order</SmartLink>
                </div>
            </div>
        </div>
    );
}

Confirmation.layout = (page) => <Layout>{page}</Layout>;

/**
 * Set a password on the customer row this order already created.
 *
 * Right after buying is the best moment this shop gets to ask for an account,
 * and it was the one moment it never did — normal registration would reject
 * them anyway, because checkout has already taken their phone number.
 */
function ClaimAccount({ offer }) {
    const { data, setData, post, processing, errors } = useForm({ password: '', password_confirmation: '' });
    const [open, setOpen] = useState(false);

    const submit = (e) => {
        e.preventDefault();
        post(offer.url);
    };

    return (
        <div className="mt-6 rounded-xl border border-gold-300 bg-gold-50/60 p-5 text-left">
            <h2 className="font-semibold text-sm">Save your details for next time</h2>
            <p className="mt-1 text-sm text-ink-700/70">
                Track this order, reorder in a tap
                {offer.pct && <> and get <strong>{offer.pct}% off</strong> as a member</>}.
                We already have your name and number — just pick a password.
            </p>

            {!open ? (
                <button type="button" onClick={() => setOpen(true)} className="btn-outline mt-3 text-sm">
                    Create my account
                </button>
            ) : (
                <form onSubmit={submit} className="mt-3 space-y-2 max-w-sm">
                    <p className="text-xs text-ink-700/70">Signing in as <strong>{offer.phone}</strong></p>
                    <div>
                        <label className="label text-xs" htmlFor="claim-password">Choose a password</label>
                        <input
                            id="claim-password" type="password" className="input" required minLength={6}
                            autoComplete="new-password"
                            aria-invalid={errors.password ? 'true' : undefined}
                            value={data.password} onChange={(e) => setData('password', e.target.value)}
                        />
                        {errors.password && <p className="text-xs text-danger-600 mt-1">{errors.password}</p>}
                    </div>
                    <div>
                        <label className="label text-xs" htmlFor="claim-password-confirm">Repeat it</label>
                        <input
                            id="claim-password-confirm" type="password" className="input" required minLength={6}
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                        />
                    </div>
                    <button className="btn-primary" disabled={processing}>
                        {processing ? 'Saving…' : 'Save and sign in'}
                    </button>
                </form>
            )}
        </div>
    );
}
