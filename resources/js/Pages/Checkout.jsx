import { useEffect, useRef, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import { fetchJson, money } from '../Shared/format';
import Icon from '../Shared/Icons';
import MemberPill from '../Shared/MemberPill';
import { useCart } from '../Shared/CartContext';
import OfferCountdown from '../Shared/OfferCountdown';
import { SpinCard, DONE_EVENT } from '../Shared/SpinWheel';
import ExitOffer from '../Shared/ExitOffer';
import AutoTextarea from '../Shared/AutoTextarea';

// Mirrors app/helpers.php bd_phone() so the client and the server agree on
// what "the same number" is — and so "017 1234 5678" is not silently dropped.
const bdPhone = (v) => {
    // A Bangla keyboard types ০১৭…; read those (and Arabic-Indic ٠–٩ / ۰–۹)
    // as 0–9 first, or \D strips them all and a real number is "invalid"
    // (4 Dec 2026). The server does the same (NormalizeDigits, ascii_digits()).
    let d = String(v || '')
        .replace(/[০-৯]/g, (c) => c.charCodeAt(0) - 0x09E6)
        .replace(/[٠-٩]/g, (c) => c.charCodeAt(0) - 0x0660)
        .replace(/[۰-۹]/g, (c) => c.charCodeAt(0) - 0x06F0)
        .replace(/\D/g, '');
    if (d.startsWith('880')) d = d.slice(3);
    if (d.length === 10 && d.startsWith('1')) d = '0' + d;
    return d;
};

// InitiateCheckout ids the Pixel has already sent in this tab.
const firedCheckouts = new Set();

// COD checkout — the money page. Faithful port of shop/checkout.blade.php:
// live shipping-zone totals, abandoned-cart lead capture on phone blur,
// loyalty point redemption, and the InitiateCheckout pixel event.
export default function Checkout({ items, summary, prefill, loyalty, earnPoints, registerPct, ic, urls, coupon, freeShipping, gift, spin, wallet, exitOffer, trust, cashback }) {
    const { props } = usePage();
    const chromeUrls = props.chrome?.urls || {};
    // A number that can never pass is said at once (2026-12-01), not after a
    // round trip that on a weak mobile connection takes seconds. The server
    // still checks everything; this only answers the common typo sooner.
    const [clientErrors, setClientErrors] = useState({});
    const errors = { ...(props.errors || {}), ...clientErrors };
    // Per-field messages, the way Account/Profile.jsx:22 already does it — the
    // middleware shares MessageBag::getMessages(), so each value is an array.
    // The old code flattened these into one banner, throwing away which field
    // each message belonged to.
    const err = (k) => [].concat(errors[k] ?? [])[0];
    // DOM order of the form's fields — decides which one gets focus on failure.
    const FIELD_ORDER = ['phone', 'name', 'address', 'is_inside_dhaka', 'is_gift', 'card_message', 'notes'];
    // `email`, `district` and `area` are validated server-side but have no
    // input here; without this they would fail silently.
    const unmapped = Object.keys(errors).filter((k) => !FIELD_ORDER.includes(k));
    const [errorNonce, setErrorNonce] = useState(0);
    // id + invalid flag + describedby, keeping any pre-existing helper id.
    const a11y = (k, help) => ({
        id: `co-${k}`,
        'aria-invalid': err(k) ? 'true' : undefined,
        'aria-describedby': [help, err(k) ? `co-${k}-error` : null].filter(Boolean).join(' ') || undefined,
    });
    // The value last stored, not a boolean: a customer who typos their number
    // and corrects it is the exact case abandoned-cart capture exists for, so a
    // materially different number must re-send. Identical ones do not.
    const leadSent = useRef('');
    const leadBusy = useRef(false);
    const leadRetries = useRef(0);
    const captureRef = useRef(null);
    // Totals recomputed by the server once it knows who is checking out: a
    // coupon assigned to her phone applies the moment she finishes typing it,
    // rather than appearing out of nowhere on the confirmation screen. Null
    // until then, so the page starts from the props it was rendered with.
    const [live, setLive] = useState(null);
    const [couponBusy, setCouponBusy] = useState(false);
    // Wallet credit on a number (WalletService) — from the page for a number
    // already in the form, then from the lead capture whenever the phone field
    // is left with a different one. Null when that number holds nothing.
    const [walletCard, setWalletCard] = useState(wallet || null);
    useEffect(() => { setWalletCard(wallet || null); }, [wallet]);
    // The pieces, the savings, the delivery charge and the total now stand
    // right above Place order (OrderGlance, owner 2026-12-24), so this card —
    // removing a piece, the coupon, points and cashback — starts folded. It was
    // open from 2026-09-19, when it was the only place that said them.
    const [summaryOpen, setSummaryOpen] = useState(false);

    // Taking a piece out without leaving the checkout (owner, 2026-09-17).
    // The line goes through the same remove the mini-cart uses, so the header
    // count follows; then only the props that depend on the basket are
    // re-read. A partial reload tells the server this is the same checkout, so
    // it records no second checkout start and sends Meta no second
    // InitiateCheckout. Removing the last piece sends her back to the cart,
    // because the checkout redirects an empty basket there.
    const { remove: removeFromCart, count: bagCount } = useCart();
    const [removing, setRemoving] = useState(null);
    const RELOAD_ONLY = ['items', 'summary', 'coupon', 'freeShipping', 'gift', 'loyalty', 'cart', 'ladder', 'flash', 'errors', 'spin', 'wallet', 'exitOffer'];
    // Every change to the totals the server makes behind this page's back.
    // Each one has to drop the lead capture's copy (`live`) as well: the
    // spread below lets `live` win, so a stale copy kept the old discount on
    // the button, and Place order sent that figure as shown_total — the server
    // then refused the order as "a discount on it has ended" and sent her to
    // the cart (16 Dec 2026 review).
    const refreshTotals = (extra = {}) => router.reload({
        only: RELOAD_ONLY,
        preserveScroll: true,
        ...extra,
        onSuccess: (...a) => { setLive(null); extra.onSuccess?.(...a); },
    });
    // The bag drawer is open on this page too (header and bottom bar), and
    // its +, − and "Pairs beautifully with" change the cart without telling
    // the checkout. Re-read when the bag's count no longer matches the count
    // this page was rendered with — not on every move of it: arriving from
    // Buy now, the bag catches up with these same props a moment after mount.
    const renderedCount = props.cart?.count;
    useEffect(() => {
        if (renderedCount === undefined || bagCount === renderedCount || removing) return;
        refreshTotals();
    }, [bagCount]);
    const removeItem = async (key) => {
        if (!key || removing) return;
        setRemoving(key);
        await removeFromCart(key);
        router.reload({
            only: RELOAD_ONLY,
            preserveScroll: true,
            onSuccess: () => setLive(null),
            onFinish: () => setRemoving(null),
        });
    };
    // The wheel has stopped and its prize is on the cart; the spin dialog has
    // re-read this page's totals, so drop the lead-capture copy of them.
    useEffect(() => {
        const done = () => setLive(null);
        window.addEventListener(DONE_EVENT, done);
        return () => window.removeEventListener(DONE_EVENT, done);
    }, []);

    // A coupon applied or rejected answers back into this card, so never leave
    // the verdict behind a fold the customer just closed by navigating.
    const flash = props.flash || {};
    useEffect(() => {
        if (flash.success || flash.error) setSummaryOpen(true);
    }, [flash.success, flash.error]);

    // Removing a coupon goes through Inertia: the server answers with
    // back() → this page re-renders with the new totals + a flash message.
    const removeCoupon = () => {
        setCouponBusy(true);
        router.delete(urls.couponRemove, {
            preserveScroll: true,
            onSuccess: () => setLive(null),
            onFinish: () => setCouponBusy(false),
        });
    };

    const form = useForm({
        name: prefill.name,
        phone: prefill.phone,
        address: prefill.address,
        area: prefill.area,
        is_inside_dhaka: prefill.inside ? '1' : '0',
        notes: '',
        is_gift: false,
        card_message: '',
        use_wallet: true,
        // "Deliver here" on a returning customer's masked preview: the server
        // fills the name and address from its own copy (ReturningCustomer).
        use_saved: false,
    });
    // The form as of the latest render, for callbacks of an older one.
    const latestForm = useRef(form.data);
    latestForm.current = form.data;

    // Returning customer (owner, 2026-12-10): the lead capture answers a
    // number that has ordered before with its last delivery details. In full
    // for a browser with a claim on the number, which fills the form; masked
    // for any other, which offers "Deliver here" and keeps the details on
    // the server. Keyed to the number it answered, so editing the number
    // drops it.
    const [returning, setReturning] = useState(null);
    const [filled, setFilled] = useState(null);
    const returningFits = !!returning && bdPhone(form.data.phone) === returning.phone;
    const usingSaved = returningFits && returning.mode === 'saved' && form.data.use_saved;
    const offerSaved = returningFits && returning.mode === 'saved' && !form.data.use_saved && !returning.dismissed;
    const onReturning = (r) => {
        if (!r) { setReturning(null); return; }
        if (returning && returning.phone === r.phone) return;   // already answered
        setReturning(r);
        if (r.mode !== 'full') return;
        // Only the boxes she has not typed in: her own words win. Read from
        // the form as it is now, not as it was when the save was sent — she
        // may have started on her name while the answer was on its way.
        const now = latestForm.current;
        const fill = {};
        if (!(now.name || '').trim() && r.name) fill.name = r.name;
        if (!(now.address || '').trim() && r.address) fill.address = r.address;
        if (!(now.area || '').trim() && r.area) fill.area = r.area;
        if (!zoneTouched.current && fill.address) fill.is_inside_dhaka = r.inside ? '1' : '0';
        if (Object.keys(fill).length) {
            form.setData((d) => {
                const next = { ...d };
                for (const [k, v] of Object.entries(fill)) {
                    if (k === 'is_inside_dhaka' || !(d[k] || '').trim()) next[k] = v;
                }
                return next;
            });
            setFilled(fill);
        }
    };
    const useSaved = (on) => {
        form.setData((d) => ({
            ...d,
            use_saved: on,
            ...(on && !zoneTouched.current ? { is_inside_dhaka: returning.inside ? '1' : '0' } : {}),
        }));
        if (!on) {
            setReturning((r) => (r ? { ...r, dismissed: true } : r));
            setTimeout(() => document.getElementById('co-name')?.focus(), 0);
        }
    };
    const clearFilled = () => {
        form.setData((d) => ({ ...d, ...Object.fromEntries(Object.keys(filled).map((k) => [k, k === 'is_inside_dhaka' ? d[k] : ''])) }));
        setFilled(null);
        setTimeout(() => document.getElementById('co-name')?.focus(), 0);
    };
    // A name or address the server could not fill (the number changed, the
    // session expired) comes back as a blank-field error: show the boxes.
    useEffect(() => {
        if (form.data.use_saved && (errors.name || errors.address)) form.setData('use_saved', false);
    }, [errors.name, errors.address]);

    // InitiateCheckout — same event id as the server's CAPI call (dedup).
    // Once per id: Back to the checkout remounts the page with its old props,
    // which used to send the Pixel's copy a second time.
    useEffect(() => {
        // No id: a re-render of the same checkout (CheckoutController::show).
        if (!ic.eventId || firedCheckouts.has(ic.eventId)) return;
        firedCheckouts.add(ic.eventId);
        if (window.track) {
            window.track('InitiateCheckout', {
                content_ids: ic.contentIds,
                content_type: 'product',
                value: ic.value,
                currency: 'BDT',
                num_items: ic.numItems,
            }, { eventID: ic.eventId });
        }
    }, [ic.eventId]);

    const inside = form.data.is_inside_dhaka === '1';

    // The picker opens on Inside Dhaka (owner, 2026-09-23), so this is left
    // only with the returning customer whose saved address is outside Dhaka
    // and who then types a Dhaka one. She can still override, and the server
    // charges by the picker either way.
    const zoneTouched = useRef(false);
    useEffect(() => {
        if (zoneTouched.current) return;
        if (/\bdhaka\b/i.test(form.data.address) && form.data.is_inside_dhaka !== '1') form.setData('is_inside_dhaka', '1');
    }, [form.data.address]);
    // The server is the authority on free delivery (threshold, coupon, offer
    // or a per-customer perk) — mirror its verdict rather than re-deriving it.
    const view = live ? { ...summary, ...live } : summary;
    const freeShip = live ? live.freeShipping : freeShipping;
    const ship = freeShip ? 0 : (inside ? view.shipInside : view.shipOutside);
    const total = view.sub + ship;
    // Wallet credit pays for the pieces only, never delivery (owner,
    // 2026-11-03), and only for the number it belongs to — a number changed
    // after the card appeared has not been looked up yet, so it gets nothing.
    const walletFits = !!walletCard && bdPhone(form.data.phone) === walletCard.phone;
    // A minimum spend on the credit (owner, 2026-12-13): below it, nothing.
    const walletShort = walletFits && walletCard.minSpend ? Math.max(0, walletCard.minSpend - view.sub) : 0;
    const walletUse = walletFits && form.data.use_wallet && walletShort < 0.005
        ? Math.round(Math.min(walletCard.balance, Math.max(0, view.sub)) * 100) / 100 : 0;
    const payable = Math.max(0, total - walletUse);
    // Wallet cashback earned on delivery (WalletService::cashbackFor): a reward
    // per full step of what she pays for the pieces — wallet credit used here
    // and delivery not counted.
    const cashbackBase = Math.max(0, view.sub - walletUse);
    const cashbackEarn = cashback ? Math.floor((cashbackBase + 0.005) / cashback.per) * cashback.amount : 0;
    const cashbackShort = cashback && cashbackEarn === 0 && cashbackBase > 0 ? cashback.per - cashbackBase : 0;
    // What she is saving, and the price it came off (owner, 2026-09-19: the
    // original struck through beside the total, and the saving said). The
    // same sum as the header's "saved" badge (CartService::totalSaved): the
    // markdowns off each piece's compare-at price (owner, 2026-12-09: measure
    // the saving from the original price), money off the pieces, plus the
    // delivery charge once delivery is free — at the
    // lower of the two rates, as the badge counts it, since the zone is not
    // asked for then.
    const deliverySaved = freeShip ? Math.min(view.shipInside, view.shipOutside) : 0;
    const saved = (view.compareSaving || 0) + Math.max(0, (view.rawSubtotal ?? view.sub) - view.sub) + deliverySaved;
    const original = total + saved;
    // A whole taka at least: money() rounds, and a paisa of saving would
    // strike through the very figure printed beside it.
    const saving = saved >= 1;
    const wasPrice = saving && (
        <s className="mr-1 font-normal opacity-70"><span className="sr-only">was </span>{money(original)}</s>
    );
    // Pieces, not lines: "2 items" for one product bought twice.
    const itemCount = items.reduce((n, i) => n + i.qty, 0);

    // Capture the lead the moment a valid phone is typed — a COD order the
    // customer abandons is still a phone number the team can follow up.
    const captureLead = () => {
        const phone = bdPhone(form.data.phone);
        // App\Rules\BdPhone's pattern, applied after canonicalisation.
        if (!/^01[3-9]\d{8}$/.test(phone)) return;
        const name = (form.data.name || '').trim();
        const address = (form.data.address || '').trim();
        const area = (form.data.area || '').trim();
        const inDhaka = form.data.is_inside_dhaka === '1';
        // Every captured field belongs in the key. Leave one out and the
        // customer who types her phone (lead sent, latch set) and *then* her
        // address never sends the address — the key would not have changed.
        const key = `${phone}|${name}|${address}|${area}|${inDhaka}`;
        if (key === leadSent.current || leadBusy.current) return;
        leadBusy.current = true;
        // fetchJson throws on any non-2xx, so a 429 from the endpoint's own
        // throttle leaves leadSent untouched and the next blur retries. The old
        // bare fetch() set the latch before the request and never cleared it on
        // an HTTP-level failure.
        fetchJson(urls.lead, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            // A blank field is sent as null and the server leaves the stored
            // value alone, so an early name-blur cannot wipe a later address.
            body: JSON.stringify({
                phone, name: name || null, email: null,
                address: address || null,
                area: area || null,
                is_inside_dhaka: address || area ? inDhaka : null,
                // What this page is showing her. The server prefers its own
                // cart and reads these only when the save lands in a session
                // that has none (LeadController::linesFromCheckout).
                lines: items.map((i) => ({ key: i.key, qty: i.qty })),
            }),
        })
            .then((res) => {
                leadSent.current = key;
                leadRetries.current = 0;
                if (res?.summary) setLive(res.summary);
                if (res && 'wallet' in res) setWalletCard(res.wallet || null);
                if (res && 'returning' in res) onReturning(res.returning);
            })
            .catch(() => {
                // An autofilled form is never blurred, so "the next blur
                // retries" may never come: try again shortly, twice at most.
                if (leadRetries.current < 2) {
                    leadRetries.current += 1;
                    setTimeout(() => { if (leadRetries.current < 99) captureRef.current?.(); }, 4000 * leadRetries.current);
                }
            })
            .finally(() => { leadBusy.current = false; });
    };
    // The retry runs the latest captureLead, with the form as it is by then.
    captureRef.current = captureLead;

    // The number is captured the moment it is whole, not only when she leaves
    // the field: a returning customer's details then appear as she finishes
    // typing it, before she has started on her name (2026-12-10).
    // Not for the number the page opened with (a member's own): opening the
    // checkout is not leaving a lead, and her details are already filled.
    useEffect(() => {
        if (form.data.phone === prefill.phone) return;
        if (/^01[3-9]\d{8}$/.test(bdPhone(form.data.phone))) captureLead();
    }, [form.data.phone]);

    // Send the customer straight to the first thing that needs fixing, rather
    // than making them hunt for it under a list at the top of the page.
    useEffect(() => {
        if (!errorNonce) return;
        const first = FIELD_ORDER.find((k) => errors[k]);
        const row = first ? document.querySelector(`[data-field="${first}"]`) : null;
        const input = first ? document.getElementById(`co-${first}`) : null;
        // No `behavior` key: app.css owns smooth scroll and already disables it
        // under prefers-reduced-motion.
        (row || input || document.getElementById('checkout-errors'))?.scrollIntoView({ block: 'center' });
        input?.focus({ preventScroll: true });
    }, [errorNonce]);

    const submit = (e) => {
        e.preventDefault();
        // App\Rules\BdPhone's pattern, after the same canonicalisation.
        if (!/^01[3-9]\d{8}$/.test(bdPhone(form.data.phone))) {
            setClientErrors({ phone: ['Please enter a valid Bangladeshi mobile number (01XXXXXXXXX).'] });
            setErrorNonce((n) => n + 1);
            return;
        }
        setClientErrors({});
        // A lead retry still waiting must not fire after she has ordered.
        leadRetries.current = 99;
        // Only credit she was shown: a number changed since its card appeared
        // places the order without it rather than at a total nobody saw.
        // shown_total: what the summary said before wallet credit. The server
        // refuses to write the order at more than that — a spin prize or an
        // offer that ran out while she typed sends her back to look first.
        form.transform((data) => ({
            ...data,
            // The number exactly as the check above judged it.
            phone: bdPhone(data.phone),
            use_wallet: walletUse > 0,
            shown_total: Math.round(total * 100) / 100,
            // Only for the number the preview was for.
            use_saved: usingSaved,
            ...(usingSaved ? { name: '', address: '' } : {}),
        }));
        form.post(urls.store, {
            // Hold scroll only when we stay on this page; a placed order
            // redirects to the confirmation, which must open at the top.
            preserveScroll: (page) => Object.keys(page.props.errors || {}).length > 0,
            onError: () => {
                leadRetries.current = 0;
                // By now the number may have been corrected — re-capture it.
                captureLead();
                setErrorNonce((n) => n + 1);
            },
        });
    };

    return (
        <div className="mx-auto max-w-2xl px-4 py-8">
            <h1 className="display text-4xl sm:text-5xl mb-6">Checkout</h1>

            {Object.keys(errors).length > 0 && (
                <div id="checkout-errors" role="alert" tabIndex={-1} className="rounded-md bg-danger-50 border border-danger-200 text-danger-800 px-4 py-3 text-sm mb-6">
                    {/* Only when a field is at fault: a lone "please wait" (a rate
                        limit) or another form-wide message stands on its own. */}
                    {unmapped.length < Object.keys(errors).length && (
                        <p className="font-medium">Please check the highlighted {Object.keys(errors).length - unmapped.length === 1 ? 'field' : 'fields'} below.</p>
                    )}
                    {/* Anything with no input on this page still has to be shown. */}
                    {unmapped.length > 0 && (
                        <ul className="list-disc list-inside mt-1">
                            {unmapped.map((k) => <li key={k}>{err(k)}</li>)}
                        </ul>
                    )}
                </div>
            )}

            <Reassurance trust={trust} />

            {/* One column, and the submit button sits four fields in: the
                fastest path to a COD order is name, number, address, thana,
                place order. Everything that is not needed to get there — the
                zone, the gift card, the note, the summary itself — lives below
                the button for whoever wants it. */}
            {/* Above the form (owner, 2026-10-31): the wheel is the first thing
                she sees, so the prize is on the total before she starts typing. */}
            {spin && <div className="mb-6"><SpinCard spin={spin} /></div>}

            {/* Once, as she goes to leave: one reason to stay (Offers page). */}
            <ExitOffer
                offer={exitOffer}
                url={urls.exitOffer}
                paused={form.processing}
                onClaimed={() => router.reload({ only: RELOAD_ONLY, preserveScroll: true, onSuccess: () => setLive(null) })}
            />

            <form onSubmit={submit} className="space-y-6">
                <div className="card p-6 space-y-4">
                    <h2 className="font-display text-2xl tracking-[-0.01em] text-ink-900">Delivery details</h2>

                    {/* data-rec-show: the owner sees what is typed in these three
                        in a session replay (sessionRecorder.js); every other
                        field is recorded as asterisks. */}
                    <div className="grid sm:grid-cols-2 gap-4">
                        <div data-field="phone" data-rec-show>
                            {/* The phone gets the numeric keypad — this form is filled
                                one-thumbed on a phone, and a COD order lives or dies
                                on this field. */}
                            <label className="label" htmlFor="co-phone">Mobile number *</label>
                            <input
                                {...a11y('phone')}
                                type="tel"
                                value={form.data.phone}
                                onChange={(e) => { form.setData('phone', e.target.value); if (clientErrors.phone) setClientErrors({}); }}
                                onBlur={captureLead}
                                placeholder="01XXXXXXXXX"
                                className="input"
                                required
                                autoComplete="tel"
                                inputMode="numeric"
                            />
                            {err('phone') && <p id="co-phone-error" className="text-xs text-danger-600 mt-1">{err('phone')}</p>}
                        </div>
                        {/* Second, after the number (2026-12-10): a returning
                            customer's number fills this in for her. */}
                        {!usingSaved && (
                        <div data-field="name" data-rec-show>
                            <label className="label" htmlFor="co-name">Full name *</label>
                            <input {...a11y('name')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} onBlur={captureLead} className="input" required autoComplete="name" />
                            {err('name') && <p id="co-name-error" className="text-xs text-danger-600 mt-1">{err('name')}</p>}
                        </div>
                        )}
                    </div>
                    {offerSaved && <SavedOffer saved={returning} onUse={() => useSaved(true)} onSkip={() => useSaved(false)} />}
                    {usingSaved && <SavedAddress saved={returning} onChange={() => useSaved(false)} />}
                    {filled && returningFits && returning.mode === 'full' && (
                        <p className="flex items-center gap-1.5 text-xs text-ink-700/80 motion-safe:animate-[fadeUp_.35s_ease-out_both]" aria-live="polite">
                            <Icon name="sparkle" className="w-3.5 h-3.5 shrink-0 text-gold-600" />
                            <span>Welcome back! We filled in your last delivery details.</span>
                            <button type="button" onClick={clearFilled} className="underline underline-offset-2 hover:text-ink-900">Clear</button>
                        </p>
                    )}
                    {walletFits && (
                        <WalletCard
                            card={walletCard}
                            use={walletUse}
                            short={walletShort}
                            on={form.data.use_wallet}
                            onChange={(on) => form.setData('use_wallet', on)}
                        />
                    )}
                    {!usingSaved && (
                    <div data-field="address" data-rec-show>
                        <label className="label" htmlFor="co-address">Full address *</label>
                        <AutoTextarea {...a11y('address')} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} onBlur={captureLead} rows={2} className="input" required autoComplete="street-address" />
                        {err('address') && <p id="co-address-error" className="text-xs text-danger-600 mt-1">{err('address')}</p>}
                    </div>
                    )}
                    {/* Free delivery leaves nothing to choose between, and the
                        owner can switch the picker off (Admin → Settings) so
                        one flat charge is simply added. Either way the zone
                        still travels with the order, inferred from the address
                        above. */}
                    {!freeShip && view.zonePicker !== false && (
                    <div data-field="is_inside_dhaka">
                        <span className="label">Delivery zone</span>
                        <div className="flex gap-3" role="radiogroup" aria-label="Delivery zone">
                            <label className={`flex-1 cursor-pointer rounded-2xl border px-4 py-3.5 text-sm transition-colors ${inside ? 'border-ink-900 bg-mist-50 ring-1 ring-ink-900' : 'border-ink-900/15 hover:border-ink-900/40'}`}>
                                <input id="co-is_inside_dhaka" aria-invalid={err('is_inside_dhaka') ? 'true' : undefined} type="radio" name="is_inside_dhaka" value="1" checked={inside} onChange={() => { zoneTouched.current = true; form.setData('is_inside_dhaka', '1'); }} className="sr-only" />
                                Inside Dhaka — ৳{view.shipInside}
                            </label>
                            <label className={`flex-1 cursor-pointer rounded-2xl border px-4 py-3.5 text-sm transition-colors ${!inside ? 'border-ink-900 bg-mist-50 ring-1 ring-ink-900' : 'border-ink-900/15 hover:border-ink-900/40'}`}>
                                <input type="radio" name="is_inside_dhaka" value="0" checked={!inside} onChange={() => { zoneTouched.current = true; form.setData('is_inside_dhaka', '0'); }} className="sr-only" />
                                Outside Dhaka — ৳{view.shipOutside}
                            </label>
                        </div>
                        {/* The radios are sr-only, so the effect scrolls to the
                            [data-field] wrapper and focuses the input separately. */}
                        {err('is_inside_dhaka') && <p id="co-is_inside_dhaka-error" className="text-xs text-danger-600 mt-1">{err('is_inside_dhaka')}</p>}
                    </div>
                    )}
                    <OrderGlance items={items} view={view} walletUse={walletUse} ship={ship} deliverySaved={deliverySaved} payable={payable} />

                    {/* The button carries the total too — nobody should have
                        to scroll or open anything to know what they are
                        agreeing to pay. */}
                    <div className="pt-1">
                        <button type="submit" className="btn-primary w-full" disabled={form.processing}>
                            {form.processing ? 'Placing order…' : <>Place order · {wasPrice}{money(payable)}</>}
                        </button>
                        {saving && (
                            <p className="mt-2 flex items-center justify-center gap-1.5 text-center text-sm font-semibold text-success-700" aria-live="polite">
                                <Icon name="tag" className="w-4 h-4 shrink-0" />
                                <span>You're saving {money(saved)}</span>
                            </p>
                        )}
                        <TrustStrip trust={trust} inside={inside} />
                    </div>

                    {/* Gift option. Every string here is editable in
                        Appearance → Gift orders, including the character
                        limit. The message is stored on the order
                        (card_message) and printed on the card the team packs. */}
                    {gift && (
                        <div className={`rounded-xl border p-4 transition-colors ${form.data.is_gift ? 'border-gold-400 bg-gold-50/60' : 'border-ink-100'}`}>
                            <label className="flex items-start gap-3 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_gift}
                                    onChange={(e) => form.setData('is_gift', e.target.checked)}
                                    className="mt-1 h-4 w-4 accent-gold-600"
                                />
                                <span>
                                    <span className="flex items-center gap-1.5 text-sm font-semibold"><Icon name="gift" className="w-4 h-4 shrink-0" />{gift.title}</span>
                                    <span className="block text-xs text-ink-700/70 mt-0.5">{gift.note}</span>
                                </span>
                            </label>
                            {form.data.is_gift && (
                                <div className="mt-3" data-field="card_message">
                                    <label className="label text-xs" htmlFor="co-card_message">{gift.messageLabel}</label>
                                    <AutoTextarea
                                        {...a11y('card_message')}
                                        value={form.data.card_message}
                                        onChange={(e) => form.setData('card_message', e.target.value.slice(0, gift.max))}
                                        rows={3}
                                        maxLength={gift.max}
                                        placeholder={gift.messagePlaceholder}
                                        className="input"
                                    />
                                    <div className="flex items-center justify-between mt-1 text-[11px] text-ink-700/70">
                                        <span>{gift.messageHelp}</span>
                                        <span className={form.data.card_message.length >= gift.max ? 'text-gold-700 font-medium' : ''}>
                                            {form.data.card_message.length}/{gift.max}
                                        </span>
                                    </div>
                                    {err('card_message') && <p id="co-card_message-error" className="text-xs text-danger-600 mt-1">{err('card_message')}</p>}
                                </div>
                            )}
                        </div>
                    )}

                    <div data-field="notes">
                        <label className="label" htmlFor="co-notes">Order note (optional)</label>
                        <AutoTextarea {...a11y('notes')} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} className="input" />
                        {err('notes') && <p id="co-notes-error" className="text-xs text-danger-600 mt-1">{err('notes')}</p>}
                    </div>
                </div>

                {/* Order summary — open on arrival (owner, 2026-09-19). The
                    header keeps the two things that matter at a glance (how
                    many items and what it comes to) and still folds the
                    breakdown, the coupon box and the offer notices away. */}
                <div className="card overflow-hidden">
                    <h2>
                        <button
                            type="button"
                            onClick={() => setSummaryOpen((open) => !open)}
                            aria-expanded={summaryOpen}
                            aria-controls="order-summary"
                            className="w-full flex items-center justify-between gap-3 px-6 py-4 text-left"
                        >
                            {/* The item count drops under the title on a small
                                phone, so a folded header with its total still
                                fits a 320px screen. */}
                            <span className="min-w-0 font-display text-xl font-semibold text-ink-900">
                                <span className="whitespace-nowrap">Order details</span>
                                <span className="block font-sans text-xs font-normal text-ink-700/70 sm:inline sm:ml-2">
                                    {itemCount} {itemCount === 1 ? 'item' : 'items'} · change or remove
                                </span>
                            </span>
                            <span className="flex shrink-0 items-center gap-2">
                                {/* Shown while folded; open, the large Total below says it. */}
                                {!summaryOpen && (
                                    <span className="text-right font-semibold whitespace-nowrap">
                                        {wasPrice && <span className="hidden sm:inline">{wasPrice}</span>}
                                        {money(payable)}
                                    </span>
                                )}
                                <Icon name="chevronDown" className={`w-4 h-4 text-ink-700/70 transition-transform ${summaryOpen ? 'rotate-180' : ''}`} />
                            </span>
                        </button>
                    </h2>

                    {summaryOpen && (
                        <div id="order-summary" className="px-6 pt-1 pb-6">
                            {flash.success && (
                                <div className="mb-3 rounded-md bg-success-50 border border-success-200 text-success-800 px-3 py-2 text-sm">{flash.success}</div>
                            )}
                            {flash.error && (
                                <div className="mb-3 rounded-md bg-danger-50 border border-danger-200 text-danger-800 px-3 py-2 text-sm">{flash.error}</div>
                            )}
                            {/* One row per line (restyle, 2026-12-05): thumbnail
                                with the quantity on a badge, name over the
                                variant, the line price on the right. */}
                            <ul className="space-y-4 max-h-80 overflow-y-auto pt-2">
                                {items.map((item, i) => (
                                    <li key={item.key || i} className={`flex items-start gap-3.5 text-sm ${removing === item.key ? 'opacity-50' : ''}`}>
                                        <div className="relative shrink-0">
                                            <div className="w-14 h-14 sm:w-16 sm:h-16 rounded-xl bg-mist-100 border border-ink-900/10 overflow-hidden">
                                                {item.image && <img src={item.image} alt="" loading="lazy" className="w-full h-full object-cover" />}
                                            </div>
                                            <span className="absolute -top-2 -right-2 min-w-5 h-5 px-1 rounded-full bg-ink-900 text-gold-50 text-[11px] font-semibold leading-5 text-center ring-2 ring-white" aria-hidden="true">{item.qty}</span>
                                        </div>
                                        <div className="min-w-0 flex-1 pt-0.5">
                                            <p className="font-semibold text-ink-900 leading-snug line-clamp-2" title={item.name}>
                                                {item.name}
                                                <span className="sr-only">, quantity {item.qty}</span>
                                            </p>
                                            {item.attributes && <p className="mt-0.5 text-xs text-ink-700/70">{item.attributes}</p>}
                                            {item.promo && (
                                                <p className="mt-1 text-[11px] text-success-700">
                                                    {item.promo.label} · you save {item.promo.saving_text}
                                                    {item.promo.ends && <OfferCountdown ends={item.promo.ends} className="ml-1 font-semibold text-danger-600" />}
                                                </p>
                                            )}
                                            {item.key && (
                                                <button type="button" onClick={() => removeItem(item.key)} disabled={!!removing}
                                                        aria-label={`Remove ${item.name}`}
                                                        className="mt-0.5 -ml-1 inline-flex items-center gap-1 rounded px-1 py-1 text-xs text-ink-700/60 hover:text-danger-600 hover:underline disabled:opacity-50">
                                                    <Icon name="close" className="w-3 h-3 shrink-0" />{removing === item.key ? 'Removing…' : 'Remove'}
                                                </button>
                                            )}
                                        </div>
                                        <span className="shrink-0 pt-0.5 text-right">
                                            {item.compareText && <s className="block text-xs text-ink-700/50"><span className="sr-only">was </span>{item.compareText}</s>}
                                            <span className="font-semibold text-ink-900">{item.lineText}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>

                            {/* No coupon box here (owner, 2026-09-23) — a code is
                                entered on the cart page. One already applied
                                still says so, so the discount line below is
                                accounted for and can be undone. */}
                            {coupon && (
                                <div className="mt-4 pt-4 border-t border-ink-100">
                                    <div className="flex items-center justify-between text-sm rounded-md bg-success-50 border border-success-200 px-3 py-2">
                                        <span className="text-success-800 inline-flex items-center gap-1.5"><Icon name="tag" className="w-4 h-4 shrink-0" /><span className="min-w-0">Coupon <strong className="font-mono">{coupon.code}</strong> applied</span></span>
                                        <button type="button" onClick={removeCoupon} disabled={couponBusy} className="text-xs text-danger-600 hover:underline disabled:opacity-50">Remove</button>
                                    </div>
                                </div>
                            )}

                            <dl className="space-y-2.5 text-sm border-t border-ink-900/10 mt-5 pt-4">
                                <div className="flex justify-between"><dt className="text-ink-700/80">Subtotal</dt><dd className="text-ink-900">{view.subtotalText}</dd></div>
                                {view.discountLines.length ? view.discountLines.map((line, i) => (
                                    <div key={i} className="flex justify-between text-success-700"><dt>{line.label}</dt><dd>−{line.amount_text}</dd></div>
                                )) : (view.discountText && (
                                    <div className="flex justify-between text-success-700"><dt>Discount</dt><dd>−{view.discountText}</dd></div>
                                ))}
                                {walletUse > 0 && (
                                    <div className="flex justify-between text-success-700"><dt>Wallet credit</dt><dd>−{money(walletUse)}</dd></div>
                                )}
                                <div className="flex justify-between">
                                    <dt className="text-ink-700/80">Delivery</dt>
                                    <dd className="text-ink-900">{deliverySaved > 0
                                        ? <><s className="mr-1 text-ink-700/50"><span className="sr-only">was </span>{money(deliverySaved)}</s><span className="text-success-700">Free</span></>
                                        : money(ship)}</dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-3 border-t border-ink-900/10 mt-4! pt-4">
                                    <dt className="text-base font-semibold text-ink-900">Total</dt>
                                    <dd className="text-right">
                                        {saving && <span className="mr-2 text-sm text-ink-700/60">{wasPrice}</span>}
                                        <span className="font-display text-2xl sm:text-[1.75rem] font-bold tracking-tight text-ink-900">{money(payable)}</span>
                                    </dd>
                                </div>
                            </dl>

                            {/* The whole saving, delivery included — the same figure
                                as the line under Place order. The percentage is
                                off what the order would have cost. */}
                            {saving && (
                                <div className="mt-4 rounded-xl bg-success-50 border border-success-200 text-success-800 px-3.5 py-2.5 text-sm font-medium">
                                    You're saving {money(saved)}{original > 0 && Math.round(saved / original * 100) > 0 ? ` (${Math.round(saved / original * 100)}% off)` : ''}
                                </div>
                            )}

                            {view.hints.map((hint, i) => (
                                <div key={i} className="mt-3 rounded-xl bg-warning-50 border border-warning-200 text-warning-800 px-3 py-2 text-xs flex items-center gap-1.5"><Icon name="gift" className="w-3.5 h-3.5 shrink-0" />{hint}</div>
                            ))}

                            {view.coupon_notice && (
                                <div className="mt-3 rounded-xl bg-mist-50 border border-ink-900/10 text-ink-800 px-3 py-2 text-xs flex items-start gap-1.5">
                                    <Icon name="bulb" className="w-3.5 h-3.5 shrink-0 mt-[1px] text-gold-700" />
                                    <span>{view.coupon_notice}</span>
                                </div>
                            )}

                            {/* Wallet cashback (owner, 2026-12-13): what this order
                                puts in her wallet once delivered, or how far
                                the first step is. */}
                            {cashbackEarn > 0 ? (
                                <p className="mt-4 flex items-center gap-2 rounded-xl bg-success-50 border border-success-200 px-3.5 py-2.5 text-xs text-success-800">
                                    <Icon name="cash" className="w-4 h-4 shrink-0" />
                                    <span>You'll get <strong className="font-semibold">{money(cashbackEarn)} cashback</strong> in your wallet when this order is delivered</span>
                                </p>
                            ) : cashbackShort > 0 && (
                                <p className="mt-4 flex items-center gap-2 rounded-xl bg-mist-100 px-3.5 py-2.5 text-xs text-ink-800">
                                    <Icon name="cash" className="w-4 h-4 shrink-0 text-gold-700" />
                                    <span>Add {money(cashbackShort)} more to get <strong className="font-semibold text-ink-900">{money(cashback.amount)} cashback</strong> in your wallet</span>
                                </p>
                            )}

                            {/* Real points only (LoyaltyService::awardForOrder),
                                credited when the order is delivered. */}
                            {earnPoints > 0 && (
                                <p className="mt-4 flex items-center gap-2 rounded-xl bg-mist-100 px-3.5 py-2.5 text-xs text-ink-800">
                                    <Icon name="check" className="w-4 h-4 shrink-0 text-gold-700" />
                                    <span>You'll earn <strong className="font-semibold text-ink-900">{earnPoints.toLocaleString('en-US')} points</strong> when this order is delivered</span>
                                </p>
                            )}
                        </div>
                    )}
                </div>

                {loyalty && <Points loyalty={loyalty} onChanged={refreshTotals} />}

                {registerPct && (
                    /* The pill and ONE paragraph holding the whole sentence are
                       the only flex items. Bare text either side of an element
                       child becomes its own anonymous flex item, and with
                       `items-center` each one is then a rigid column that wraps
                       independently — which is why this row used to read "Get
                       an" / "2%" / "off — plus…" stacked. `min-w-0` lets that
                       span shrink below its min-content width so the text
                       reflows normally. Same shape as Product.jsx:336. */
                    <div className="rounded-md bg-ink-900 text-white px-3 py-2.5 text-xs">
                        <div className="flex items-start gap-2">
                            <MemberPill />
                            <p className="min-w-0 leading-relaxed">
                                {registerPct.saving >= 50 ? (
                                    <>Save <strong className="font-semibold">{registerPct.savingText}</strong> on this order</>
                                ) : (
                                    <>Get <strong className="font-semibold">{registerPct.pct}%</strong> off this order</>
                                )}
                                <span className="text-white/65"> — member price, plus loyalty points on every order.</span>
                            </p>
                        </div>
                        <a href={chromeUrls.register} className="mt-2 inline-flex items-center gap-1 rounded bg-white/10 px-2.5 py-1 font-medium hover:bg-white/20">
                            Create account <span aria-hidden="true">→</span>
                        </a>
                    </div>
                )}
            </form>
        </div>
    );
}

// Right above Place order (owner, 2026-12-24): what she is ordering and what it
// comes to, at a glance — photo, quantity, subtotal, delivery, total. Reads the
// same figures as the button and the Order details card below, so the three can
// never disagree.
function OrderGlance({ items, view, walletUse, ship, deliverySaved, payable }) {
    const shown = items.slice(0, 3);
    const more = items.length - shown.length;
    const lines = view.discountLines.length
        ? view.discountLines
        : (view.discountText ? [{ label: 'Discount', amount_text: view.discountText }] : []);
    return (
        <section aria-label="Order summary" className="rounded-2xl border border-ink-900/15 bg-mist-50 px-4 py-4 text-sm">
            <ul className="space-y-3">
                {shown.map((item, i) => (
                    <li key={item.key || i} className="flex items-center gap-3">
                        <span className="h-14 w-12 shrink-0 overflow-hidden rounded-lg bg-mist-200">
                            {item.image && <img src={item.image} alt="" className="h-full w-full object-cover" />}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-ink-900">{item.name}</span>
                            <span className="block text-xs text-ink-700/80">{item.attributes ? `${item.attributes} · ` : ''}Qty {item.qty}</span>
                        </span>
                        <span className="shrink-0 text-ink-900">{item.lineText}</span>
                    </li>
                ))}
            </ul>
            {more > 0 && <p className="mt-2 text-xs text-ink-700/80">and {more} more {more === 1 ? 'piece' : 'pieces'}, listed below</p>}
            <dl className="mt-3 space-y-1.5 border-t border-ink-900/10 pt-3">
                <div className="flex justify-between gap-3"><dt className="text-ink-700/80">Subtotal</dt><dd className="text-ink-900">{view.subtotalText}</dd></div>
                {lines.map((line, i) => (
                    <div key={i} className="flex justify-between gap-3 text-success-700"><dt>{line.label}</dt><dd>−{line.amount_text}</dd></div>
                ))}
                {walletUse > 0 && (
                    <div className="flex justify-between gap-3 text-success-700"><dt>Wallet credit</dt><dd>−{money(walletUse)}</dd></div>
                )}
                <div className="flex justify-between gap-3">
                    <dt className="text-ink-700/80">Delivery</dt>
                    <dd className="text-ink-900">{ship > 0
                        ? money(ship)
                        : <>{deliverySaved > 0 && <s className="mr-1 text-ink-700/50"><span className="sr-only">was </span>{money(deliverySaved)}</s>}<span className="text-success-700">Free</span></>}</dd>
                </div>
                <div className="flex justify-between gap-3 pt-1 text-base font-semibold text-ink-900" aria-live="polite"><dt>Total</dt><dd>{money(payable)}</dd></div>
            </dl>
        </section>
    );
}

const bnNum = (n) => String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);

// Above the form (owner, 2026-12-24). Most shoppers who left the checkout had
// typed nothing and stayed under twenty seconds, so what settles the decision
// (pay on delivery, the return promise, who else buys here) is said before the
// first field rather than under the button. Kept short: the number box has to
// stay on the first screen.
function Reassurance({ trust }) {
    const served = trust?.customers?.served;
    return (
        <section lang="bn" className="mb-6 rounded-2xl border border-gold-300 bg-gold-50/60 px-4 py-3.5 text-ink-900">
            <h2 className="font-sans text-base font-semibold leading-snug">নিশ্চিন্তে অর্ডার করুন, আমরা আছি আপনার পাশে</h2>
            <ul className="mt-2 space-y-1.5 text-sm leading-snug">
                <li className="flex items-start gap-2">
                    <Icon name="cash" className="mt-0.5 w-4 h-4 shrink-0 text-gold-700" />
                    <span>টাকা দেবেন হাতে পেয়ে, কোনো অগ্রিম নেই</span>
                </li>
                {trust?.returnText && (
                    <li className="flex items-start gap-2">
                        <Icon name="shieldCheck" className="mt-0.5 w-4 h-4 shrink-0 text-gold-700" />
                        <a href={trust.returnUrl} target="_blank" rel="noopener" className="underline decoration-ink-900/25 underline-offset-4 hover:decoration-ink-900">{trust.returnText}</a>
                    </li>
                )}
                {served > 0 && (
                    <li className="flex items-start gap-2">
                        <Icon name="check" className="mt-0.5 w-4 h-4 shrink-0 text-gold-700" />
                        <span>{bnNum(served)}+ কাস্টমার আমাদের থেকে কিনেছেন</span>
                    </li>
                )}
            </ul>
        </section>
    );
}

// Under Place order: when it arrives, who already buys here and where they
// live, and a person to ask.
function TrustStrip({ trust, inside }) {
    if (!trust) return null;
    const arrives = inside ? trust.arrives?.inside : trust.arrives?.outside;
    return (
        <div className="mt-3 space-y-3">
            {arrives && (
                <p lang="bn" className="flex items-center justify-center gap-2 text-center text-sm text-ink-800">
                    <Icon name="truck" className="w-4 h-4 shrink-0 text-gold-700" />
                    <span>{inside ? 'ঢাকায়' : 'ঢাকার বাইরে'} পৌঁছাবে <strong className="font-semibold">{arrives}</strong></span>
                </p>
            )}
            {trust.customers && <CustomerZones customers={trust.customers} />}
            {trust.whatsapp && (
                <a href={trust.whatsapp} target="_blank" rel="noopener" lang="bn"
                   className="flex min-h-11 items-center justify-center gap-1.5 text-sm font-medium text-success-700 hover:underline">
                    <Icon name="chat" className="w-4 h-4 shrink-0" />কোনো প্রশ্ন আছে? WhatsApp-এ লিখুন
                </a>
            )}
        </div>
    );
}

// Counted from real orders (Storefront\CustomerProof). The bars compare the
// zones with each other, so the longest one fills the row; the figure beside
// each is its true share of the buyers.
function CustomerZones({ customers }) {
    const { served, repeat, zones } = customers;
    const top = Math.max(1, ...zones.map((z) => z.pct));
    return (
        <section aria-labelledby="co-customers" className="rounded-2xl border border-ink-900/10 bg-mist-50/60 px-4 py-4">
            <h2 id="co-customers" lang="bn" className="font-sans text-base font-semibold leading-snug text-ink-900">{bnNum(served)}+ কাস্টমার আমাদের থেকে কিনেছেন</h2>
            {repeat > 0 && <p lang="bn" className="mt-1 text-sm text-ink-800"><strong className="font-semibold">{bnNum(repeat)}%</strong> কাস্টমার আবার ফিরে এসে কিনেছেন</p>}
            {zones.length > 0 && (
                <>
                    <ul className="mt-3 space-y-2 text-sm">
                        {zones.map((z) => (
                            <li key={z.label} className="grid grid-cols-[6.5rem_1fr_2.5rem] min-[380px]:grid-cols-[10rem_1fr_2.5rem] items-center gap-2.5">
                                <span className={z.premium ? 'font-semibold text-ink-900' : 'text-ink-800'}>{z.label}</span>
                                <span className="h-2 overflow-hidden rounded-full bg-ink-900/10" aria-hidden="true">
                                    <span className={`block h-full rounded-full ${z.premium ? 'bg-gold-500' : 'bg-ink-900/35'}`} style={{ width: `${(z.pct / top) * 100}%` }} />
                                </span>
                                <span className="text-right tabular-nums text-ink-900">{z.pct}%</span>
                            </li>
                        ))}
                    </ul>
                    <p lang="bn" className="mt-3 text-xs text-ink-700/80">এই ওয়েবসাইটের অর্ডারের ঠিকানা থেকে হিসাব করা</p>
                </>
            )}
        </section>
    );
}

// Credit the shop put on this number. On by default — it is her money — and
// one tick box to keep it for later.
// A number that has ordered here before, on a browser with no claim on it:
// the name and address masked, so she can recognise them and nobody else can
// read them (ReturningCustomer).
function SavedOffer({ saved, onUse, onSkip }) {
    return (
        <div className="rounded-xl border border-gold-300 bg-gold-50/60 p-4 motion-safe:animate-[fadeUp_.35s_ease-out_both]" aria-live="polite">
            <p className="flex items-center gap-1.5 text-sm font-semibold text-ink-900">
                <Icon name="sparkle" className="w-4 h-4 shrink-0 text-gold-600" />
                Welcome back! Deliver to your last address?
            </p>
            <p className="mt-1.5 text-sm text-ink-800 break-words">
                <span className="font-medium">{saved.nameMasked}</span>
                <span className="block text-ink-700/80">{saved.addressMasked}</span>
            </p>
            <p className="mt-1 text-xs text-ink-700/60">Hidden for your privacy. We use the full address you gave us last time.</p>
            <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" onClick={onUse} className="btn-primary !py-2 !px-4 text-sm">Deliver here</button>
                <button type="button" onClick={onSkip} className="rounded-full border border-ink-900/15 px-4 py-2 text-sm hover:border-ink-900/40">Use a new address</button>
            </div>
        </div>
    );
}

// "Deliver here" chosen: this stands in for the name and address boxes.
function SavedAddress({ saved, onChange }) {
    return (
        <div data-field="address" className="flex items-start gap-3 rounded-xl border border-success-200 bg-success-50 p-4 motion-safe:animate-[fadeUp_.35s_ease-out_both]">
            <Icon name="pin" className="w-4 h-4 mt-0.5 shrink-0 text-success-700" />
            <div className="min-w-0 flex-1 text-sm">
                <p className="font-semibold text-ink-900">Delivering to your saved address</p>
                <p className="mt-0.5 text-ink-800 break-words">{saved.nameMasked}<span className="block text-ink-700/80">{saved.addressMasked}</span></p>
            </div>
            <button type="button" onClick={onChange} className="shrink-0 text-sm underline underline-offset-2 text-ink-700 hover:text-ink-900">Change</button>
        </div>
    );
}

function WalletCard({ card, use, short, on, onChange }) {
    const left = Math.max(0, card.balance - use);
    if (short >= 0.005) {
        // Below the wallet's minimum spend: say how far, nothing to tick.
        return (
            <div className="flex items-start gap-3 rounded-xl border border-ink-100 p-4">
                <Icon name="cash" className="w-4 h-4 mt-0.5 shrink-0 text-ink-700/60" />
                <span className="text-sm">
                    <span className="block font-semibold text-ink-900">You have {card.balanceText} wallet credit</span>
                    <span className="block text-xs text-ink-700/70 mt-0.5">
                        It is used on orders of {card.minSpendText} or more — add {money(short)} more and it comes off automatically.
                    </span>
                </span>
            </div>
        );
    }
    return (
        <label className={`flex items-start gap-3 cursor-pointer rounded-xl border p-4 transition-colors ${on ? 'border-success-200 bg-success-50' : 'border-ink-100'}`}>
            <input
                type="checkbox"
                checked={on}
                onChange={(e) => onChange(e.target.checked)}
                className="mt-1 h-4 w-4 accent-success-600"
            />
            <span className="text-sm">
                <span className="flex items-center gap-1.5 font-semibold text-ink-900">
                    <Icon name="cash" className="w-4 h-4 shrink-0" />
                    Use your {card.balanceText} wallet credit
                </span>
                <span className="block text-xs text-ink-700/70 mt-0.5">
                    {on && use > 0
                        ? <>{money(use)} off the products on this order{left >= 1 ? <> · {money(left)} stays in your wallet</> : null}. Delivery is paid on delivery.</>
                        : <>Pays for products, not delivery.{card.minSpendText ? <> On orders of {card.minSpendText} or more.</> : null}</>}
                </span>
            </span>
        </label>
    );
}

function Points({ loyalty, onChanged }) {
    const [busy, setBusy] = useState(false);
    const [pts, setPts] = useState(loyalty.defaultRedeem);
    const [error, setError] = useState(null);

    const apply = async (remove) => {
        setBusy(true);
        setError(null);
        try {
            const res = remove
                ? await fetchJson(loyalty.pointsUrl, { method: 'DELETE' })
                : await fetchJson(loyalty.pointsUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ points: pts }),
                });
            // "Not enough points…" comes back as ok:false with a reason.
            if (res && res.ok === false) {
                setError(res.message || 'Those points could not be applied.');
                setBusy(false);
                return;
            }
            // A partial reload: a full one was a second checkout start, with
            // a second InitiateCheckout sent to Meta.
            onChanged({ onFinish: () => setBusy(false) });
        } catch (e) {
            setError('Something went wrong — please try again.');
            setBusy(false);
        }
    };

    return (
        <div className="rounded-md border border-gold-200 bg-gold-50 p-3 text-sm">
            {loyalty.applied > 0 ? (
                <div className="flex items-center justify-between">
                    <span className="inline-flex items-center gap-1.5"><Icon name="check" className="w-4 h-4 shrink-0" /><strong>{loyalty.applied}</strong> points redeemed (−{loyalty.appliedDiscountText})</span>
                    <button type="button" onClick={() => apply(true)} disabled={busy} className="text-xs text-danger-600 hover:underline">Remove</button>
                </div>
            ) : (
                <>
                    <p className="mb-2">You have <strong>{loyalty.points}</strong> points (worth {loyalty.pointsValueText}). Redeem in steps of {loyalty.step}.</p>
                    <div className="flex items-center gap-2">
                        <input
                            type="number"
                            min={loyalty.minRedeem}
                            step={loyalty.step}
                            max={loyalty.points}
                            value={pts}
                            onChange={(e) => setPts(e.target.value)}
                            aria-label="Points to redeem"
                            className="input py-1.5 w-28 text-sm"
                        />
                        <button type="button" onClick={() => apply(false)} disabled={busy} className="btn-outline text-xs py-1.5 px-3">Apply points</button>
                    </div>
                </>
            )}
            {error && <p className="mt-2 text-xs text-danger-600" role="alert">{error}</p>}
        </div>
    );
}

Checkout.layout = (page) => <Layout minimalFooter>{page}</Layout>;
