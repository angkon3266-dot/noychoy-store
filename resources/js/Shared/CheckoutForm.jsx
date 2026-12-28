import { useEffect, useRef, useState } from 'react';
import { fetchJson, money } from './format';
import Icon from './Icons';
import { useCart } from './CartContext';
import { SpinCard, DONE_EVENT } from './SpinWheel';
import ExitOffer from './ExitOffer';
import AutoTextarea from './AutoTextarea';
import QtyStepper from './QtyStepper';

// Mirrors app/helpers.php bd_phone() so the client and the server agree on
// what "the same number" is — and so "017 1234 5678" is not silently dropped.
export const bdPhone = (v) => {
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

// What she has typed in the pop-up this visit: closed to look at another piece
// and opened again, the form is as she left it.
let draft = {};

// InitiateCheckout ids the Pixel has already sent in this tab.
const firedCheckouts = new Set();

// COD checkout — the money page: live shipping-zone totals, abandoned-cart lead
// capture on phone blur, loyalty point redemption, and the InitiateCheckout
// pixel event.
//
// One form, two places (27 Dec 2026): the /checkout page (Pages/Checkout.jsx)
// and the pop-up over any page (QuickCheckout.jsx). What differs between them
// is how they talk to the server, and that is the `host`:
//   errors         field → message(s) from the server
//   itemCount      pieces in the bag when these props were made
//   reload(cb)     re-read the totals
//   submit(d, cb)  place the order
//   removeCoupon(url, cb)
// each `cb` being { onSuccess, onError, onFinish }.
//
// `loading`: the pop-up opens before the server has answered, with the piece
// she pressed Buy now on and nothing else. The fields work at once; the totals
// and Place order wait for the answer.
export default function CheckoutForm({ host, popup = false, loading = false, leaving = false, items, summary, prefill, loyalty, ic, urls, coupon, freeShipping, gift, spin, wallet, exitOffer }) {
    // A number that can never pass is said at once (2026-12-01), not after a
    // round trip that on a weak mobile connection takes seconds. The server
    // still checks everything; this only answers the common typo sooner.
    const [clientErrors, setClientErrors] = useState({});
    const errors = { ...(host.errors || {}), ...clientErrors };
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
    // Changing a line without leaving the checkout: Remove (owner, 2026-09-17)
    // and − / + (owner, 2026-12-28). Both go through the same call the bag
    // drawer uses, so the header count follows; then only the props that depend
    // on the basket are re-read. A partial reload tells the server this is the
    // same checkout, so it records no second checkout start and sends Meta no
    // second InitiateCheckout. Removing the last piece sends her back to the
    // cart, because the checkout redirects an empty basket there.
    const { setQty: setBagQty, count: bagCount } = useCart();
    // Quantities as tapped, ahead of the server (0 = being removed). The number
    // moves at once and taps add up in `queue`; every figure in taka is the
    // server's, so Place order waits until the new total is on the button.
    const [wanted, setWanted] = useState({});
    const [updating, setUpdating] = useState(false);
    // The change went out but the new total never came back.
    const [stale, setStale] = useState(false);
    const queue = useRef({});
    const sending = useRef(false);
    const sendTimer = useRef(null);
    const gone = useRef(false);
    const cartRev = useRef(0);
    // Every change to the totals the server makes behind this page's back.
    // Each one has to drop the lead capture's copy (`live`) as well: the
    // spread below lets `live` win, so a stale copy kept the old discount on
    // the button, and Place order sent that figure as shown_total — the server
    // then refused the order as "a discount on it has ended" and sent her to
    // the cart (16 Dec 2026 review).
    const refreshTotals = (extra = {}) => host.reload({
        ...extra,
        onSuccess: (...a) => { setLive(null); extra.onSuccess?.(...a); },
    });
    // The cart can still change behind this page (the spin wheel adds a gift),
    // so re-read when the bag's count no longer matches the count this page was
    // rendered with — not on every move of it: arriving from Buy now, the bag
    // catches up with these same props a moment after mount.
    const renderedCount = host.itemCount;
    useEffect(() => {
        if (loading || renderedCount === undefined || bagCount === renderedCount || sending.current) return;
        refreshTotals();
    }, [bagCount]);
    const queued = () => Object.keys(queue.current).length > 0;
    const readTotals = () => new Promise((resolve) => {
        let ok = false;
        refreshTotals({ onSuccess: () => { ok = true; }, onFinish: () => resolve(ok) });
    });
    // One runner at a time: send what was tapped, then re-read the totals, and
    // go round again if she tapped meanwhile.
    const sendQueue = async () => {
        clearTimeout(sendTimer.current);
        if (sending.current || !queued()) return;
        sending.current = true;
        let ok = false;
        do {
            while (queued()) {
                const [key, qty] = Object.entries(queue.current)[0];
                delete queue.current[key];
                await setBagQty(key, qty);
            }
            cartRev.current += 1;
            if (gone.current) break;
            ok = await readTotals();
            if (!ok && !queued() && !gone.current) {
                await new Promise((r) => { setTimeout(r, 1500); });
                ok = await readTotals();
            }
        } while (queued());
        sending.current = false;
        if (gone.current) return;
        if (ok) setWanted({});
        setStale(!ok);
        setUpdating(false);
        // A lead already left for this number keeps the bag as it now is.
        if (ok && leadSent.current) {
            leadSent.current = '';
            captureRef.current?.();
        }
    };
    const changeQty = (key, qty, wait = 350) => {
        if (!key || processing || leaving) return;
        queue.current[key] = qty;
        setWanted((w) => ({ ...w, [key]: qty }));
        setUpdating(true);
        setStale(false);
        clearTimeout(sendTimer.current);
        sendTimer.current = setTimeout(sendQueue, wait);
    };
    // After a lost connection: the same quantities again, which is safe to
    // repeat because each one says how many, not how many more.
    const retryTotals = () => Object.entries(wanted).forEach(([key, qty]) => changeQty(key, qty, 0));
    // Closed straight after a tap: the change still reaches the bag.
    useEffect(() => {
        gone.current = false;
        return () => { gone.current = true; sendQueue(); };
    }, []);
    // The wheel has stopped and its prize is on the cart; the spin dialog has
    // re-read this page's totals, so drop the lead-capture copy of them.
    useEffect(() => {
        const done = () => (popup ? refreshTotals() : setLive(null));
        window.addEventListener(DONE_EVENT, done);
        return () => window.removeEventListener(DONE_EVENT, done);
    }, []);

    // An offer that ends while she is typing takes its price with it. Nothing
    // counts down on this page, so re-read the totals at that moment: Place
    // order would otherwise be refused at a price that has gone.
    const offerEnds = Math.min(...items.map((i) => i.promo?.ends || Infinity));
    useEffect(() => {
        const left = offerEnds * 1000 - Date.now();
        // setTimeout's ceiling is ~24.8 days.
        if (!(left > 0 && left < 2 ** 31)) return undefined;
        const timer = setTimeout(() => refreshTotals(), left + 500);
        return () => clearTimeout(timer);
    }, [offerEnds]);

    const removeCoupon = () => {
        setCouponBusy(true);
        host.removeCoupon(urls.couponRemove, {
            onSuccess: () => setLive(null),
            onFinish: () => setCouponBusy(false),
        });
    };

    const [data, setAll] = useState(() => ({
        name: prefill.name,
        phone: prefill.phone,
        address: prefill.address,
        area: prefill.area,
        is_inside_dhaka: prefill.inside ? '1' : '0',
        notes: '',
        is_gift: false,
        card_message: '',
        use_wallet: true,
        ...(popup ? draft : {}),
    }));
    const [processing, setProcessing] = useState(false);
    const form = { data, processing, setData: (k, v) => { typed.current.add(k); if (popup) draft = { ...draft, [k]: v }; setAll((d) => ({ ...d, [k]: v })); } };
    // The pop-up's fields are on screen before the server has said who she is:
    // fill what it knows (a member's own name and number, a draft from an order
    // that was refused) into the ones she has not touched.
    const typed = useRef(new Set(popup ? Object.keys(draft) : []));
    useEffect(() => {
        if (loading || !popup) return;
        const known = { name: prefill.name, phone: prefill.phone, address: prefill.address, area: prefill.area, is_inside_dhaka: prefill.inside ? '1' : '0' };
        setAll((d) => ({ ...d, ...Object.fromEntries(Object.entries(known).filter(([k, v]) => v && !typed.current.has(k))) }));
    }, [loading]);
    useEffect(() => { if (leaving) draft = {}; }, [leaving]);
    // The note box opens when asked for; nobody has to look past it.
    const [noteOpen, setNoteOpen] = useState(false);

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
    // What she is saving, and the price it came off (owner, 2026-09-19: the
    // original struck through beside the total, and the saving said). The
    // same sum as the header's "saved" badge (CartService::totalSaved): the
    // markdowns off each piece's compare-at price (owner, 2026-12-09: measure
    // the saving from the original price), money off the pieces, plus the
    // delivery charge once delivery is free — at the
    // lower of the two rates, as the badge counts it, since the zone is not
    // asked for then.
    const deliverySaved = freeShip ? Math.min(view.shipInside, view.shipOutside) : 0;
    const piecesSaved = (view.compareSaving || 0) + Math.max(0, (view.rawSubtotal ?? view.sub) - view.sub);
    const saved = piecesSaved + deliverySaved;
    const original = total + saved;
    // Only when something came off the pieces (owner, 2026-12-25): free
    // delivery alone is said on its own line, not as "You're saving". A whole
    // taka at least: money() rounds, and a paisa of saving would strike
    // through the very figure printed beside it.
    const saving = piecesSaved >= 1;

    // Capture the lead the moment a valid phone is typed — a COD order the
    // customer abandons is still a phone number the team can follow up.
    const captureLead = () => {
        if (loading) return;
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
        const rev = cartRev.current;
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
                // Not totals worked out before a quantity changed under them.
                if (res?.summary && rev === cartRev.current && !sending.current) setLive(res.summary);
                if (res && 'wallet' in res) setWalletCard(res.wallet || null);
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
    // the field, so a coupon or credit on it is in the total straight away.
    // Not for the number the page opened with (a member's own): opening the
    // checkout is not leaving a lead.
    useEffect(() => {
        if (loading || form.data.phone === prefill.phone) return;
        if (/^01[3-9]\d{8}$/.test(bdPhone(form.data.phone))) captureLead();
    }, [form.data.phone, loading]);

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
        if (loading || processing || updating) return;
        if (stale) { retryTotals(); return; }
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
        setProcessing(true);
        host.submit(urls.store, {
            ...data,
            // The number exactly as the check above judged it.
            phone: bdPhone(data.phone),
            use_wallet: walletUse > 0,
            shown_total: Math.round(total * 100) / 100,
        }, {
            onError: () => {
                leadRetries.current = 0;
                // By now the number may have been corrected — re-capture it.
                captureLead();
                setErrorNonce((n) => n + 1);
            },
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <>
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

            {/* Only while the owner has the wheel on (Admin → Offers). Above the
                form (owner, 2026-10-31), so the prize is on the total before
                she starts typing. */}
            {spin && <div className="mb-6"><SpinCard spin={spin} /></div>}

            {/* Once, as she goes to leave: one reason to stay (Offers page). */}
            <ExitOffer
                offer={exitOffer}
                url={urls.exitOffer}
                paused={form.processing}
                onClaimed={() => refreshTotals()}
            />

            {/* Number, name, address, zone, what it comes to, Place order — and
                nothing else (owner, 2026-12-25: "completely simple and
                distraction free"). No trust panel, no customer figures, no
                second order summary, and no old address filled in for her. On
                a phone the fields use the full width of the page; the card
                around them only appears where there is room for one. */}
            <form onSubmit={submit} className={`space-y-4 ${popup ? '' : 'sm:rounded-[1.25rem] sm:border sm:border-line sm:bg-white sm:p-8'}`}>
                <Step>Your details</Step>
                {/* data-rec-show: the owner sees what is typed in these three
                    in a session replay (sessionRecorder.js); every other
                    field is recorded as asterisks. */}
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
                        enterKeyHint="next"
                    />
                    {err('phone') && <p id="co-phone-error" className="text-xs text-danger-600 mt-1">{err('phone')}</p>}
                </div>
                <div data-field="name" data-rec-show>
                    <label className="label" htmlFor="co-name">Full name *</label>
                    <input {...a11y('name')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} onBlur={captureLead} className="input" required autoComplete="name" autoCapitalize="words" enterKeyHint="next" />
                    {err('name') && <p id="co-name-error" className="text-xs text-danger-600 mt-1">{err('name')}</p>}
                </div>
                <div data-field="address" data-rec-show>
                    <label className="label" htmlFor="co-address">Full address *</label>
                    <AutoTextarea {...a11y('address')} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} onBlur={captureLead} rows={2} className="input" required autoComplete="street-address" />
                    {err('address') && <p id="co-address-error" className="text-xs text-danger-600 mt-1">{err('address')}</p>}
                </div>
                {/* Free delivery leaves nothing to choose between, and the
                    owner can switch the picker off (Admin → Settings) so
                    one flat charge is simply added. */}
                {!freeShip && view.zonePicker !== false && (
                    <div data-field="is_inside_dhaka">
                        <Step>Delivery</Step>
                        <div className="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Delivery zone">
                            {[['1', 'Inside Dhaka', view.shipInside], ['0', 'Outside Dhaka', view.shipOutside]].map(([value, label, rate]) => {
                                const on = form.data.is_inside_dhaka === value;
                                return (
                                    <label key={value} className={`cursor-pointer flex items-center gap-3 rounded-2xl border-[1.5px] px-3.5 py-3 text-sm leading-snug transition duration-200 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-navy/50 ${on ? 'border-orange bg-cream shadow-[0_0_0_3px_rgb(217_186_130/0.35)]' : 'border-line hover:border-navy/40'}`}>
                                        <input id={value === '1' ? 'co-is_inside_dhaka' : undefined} aria-invalid={err('is_inside_dhaka') ? 'true' : undefined} type="radio" name="is_inside_dhaka" value={value} checked={on} onChange={() => form.setData('is_inside_dhaka', value)} className="sr-only" />
                                        <span aria-hidden="true" className={`grid h-[18px] w-[18px] shrink-0 place-items-center rounded-full border-[1.5px] transition-colors ${on ? 'border-orange' : 'border-line'}`}><span className={`h-2.5 w-2.5 rounded-full bg-orange transition-transform duration-200 ${on ? 'scale-100' : 'scale-0'}`} /></span>
                                        <span className="min-w-0">
                                            <span className="block font-semibold text-navy">{label}</span>
                                            {loading ? <span className="nc-skel mt-1 block h-3.5 w-10" /> : <span className="block text-soft">{money(rate)}</span>}
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                        {/* The radios are sr-only, so the effect scrolls to the
                            [data-field] wrapper and focuses the input separately. */}
                        {err('is_inside_dhaka') && <p id="co-is_inside_dhaka-error" className="text-xs text-danger-600 mt-1">{err('is_inside_dhaka')}</p>}
                    </div>
                )}

                {/* The two optional things, one quiet line each until wanted.
                    Every gift string is editable in Appearance → Gift orders,
                    including the character limit. The message is stored on the
                    order (card_message) and printed on the card the team packs. */}
                <div>
                    <div className="flex flex-wrap items-center justify-between gap-x-4 text-sm text-ink-800">
                        {gift && (
                            <label className="flex min-h-11 cursor-pointer items-center gap-2.5">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_gift}
                                    onChange={(e) => form.setData('is_gift', e.target.checked)}
                                    className="h-5 w-5 shrink-0 accent-ink-900"
                                />
                                {gift.title}
                            </label>
                        )}
                        {!noteOpen && !err('notes') && (
                            <button type="button" onClick={() => { setNoteOpen(true); setTimeout(() => document.getElementById('co-notes')?.focus(), 0); }} className="min-h-11 underline decoration-ink-900/25 underline-offset-4 hover:decoration-ink-900">
                                Add a note
                            </button>
                        )}
                    </div>
                    {gift && form.data.is_gift && (
                        <div className="mt-1" data-field="card_message">
                            <p className="mb-3 text-xs text-ink-700/80">{gift.note}</p>
                            <label className="label" htmlFor="co-card_message">{gift.messageLabel}</label>
                            <AutoTextarea
                                {...a11y('card_message')}
                                value={form.data.card_message}
                                onChange={(e) => form.setData('card_message', e.target.value.slice(0, gift.max))}
                                rows={3}
                                maxLength={gift.max}
                                placeholder={gift.messagePlaceholder}
                                className="input"
                            />
                            <div className="mt-1 flex items-center justify-between gap-3 text-xs text-ink-700/80">
                                <span>{gift.messageHelp}</span>
                                <span className={form.data.card_message.length >= gift.max ? 'text-gold-700 font-medium' : ''}>
                                    {form.data.card_message.length}/{gift.max}
                                </span>
                            </div>
                            {err('card_message') && <p id="co-card_message-error" className="text-xs text-danger-600 mt-1">{err('card_message')}</p>}
                        </div>
                    )}
                    {(noteOpen || err('notes')) && (
                        <div className="mt-3" data-field="notes">
                            <label className="label" htmlFor="co-notes">Order note (optional)</label>
                            <AutoTextarea {...a11y('notes')} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} className="input" />
                            {err('notes') && <p id="co-notes-error" className="text-xs text-danger-600 mt-1">{err('notes')}</p>}
                        </div>
                    )}
                </div>

                {/* Money she already has here: only for a number or a member
                    that holds some. */}
                {walletFits && (
                    <WalletCard
                        card={walletCard}
                        use={walletUse}
                        short={walletShort}
                        on={form.data.use_wallet}
                        onChange={(on) => form.setData('use_wallet', on)}
                    />
                )}
                {loyalty && <Points loyalty={loyalty} onChanged={refreshTotals} />}

                <Step>Your order</Step>
                <OrderSummary loading={loading}
                    items={items} view={view} walletUse={walletUse} ship={ship} deliverySaved={deliverySaved}
                    payable={payable} saved={saving ? saved : 0} original={original}
                    coupon={coupon} couponBusy={couponBusy} onRemoveCoupon={removeCoupon}
                    wanted={wanted} updating={updating} onQty={changeQty}
                    locked={loading || processing || leaving}
                />

                {/* The button carries the total too — nobody should have to
                    scroll to know what they are agreeing to pay. In the pop-up
                    it stays in reach at the foot of the sheet. */}
                <div className={popup ? 'sticky bottom-0 -mx-5 bg-white/95 px-5 pt-3 backdrop-blur sm:-mx-7 sm:px-7 pb-[max(1rem,env(safe-area-inset-bottom))]' : ''}>
                    {stale && <p role="alert" className="mb-2 text-center text-xs text-danger-600">The new total didn't load. Please check your connection.</p>}
                    {/* Not a submit while it only re-reads the total: the browser would
                        stop it at the first empty field. The key keeps the two apart, so
                        a press on one can never land as the other. */}
                    <button key={stale ? 'total' : 'order'} type={stale ? 'button' : 'submit'} onClick={stale ? retryTotals : undefined} className="nc-btn nc-btn-buy w-full !text-base" disabled={form.processing || loading || leaving || updating} aria-busy={loading || form.processing || updating}>
                        {updating ? 'Updating total…' : stale ? 'Update the total' : leaving ? 'Order placed ✓' : form.processing ? 'Placing order…' : loading ? 'Place order' : <>Place order: {money(payable)}</>}
                    </button>
                </div>
            </form>
        </>
    );
}

// No 1, 2, 3 discs in front (owner, 27 Dec 2026): the form is short enough to
// read as one thing.
function Step({ children }) {
    return <h3 className="pt-1 pb-1 font-head text-[15px] font-bold tracking-[-0.01em] text-navy">{children}</h3>;
}

// The one order summary (owner, 2026-12-25), right above Place order: every
// piece with its own quantity and Remove, what came off, delivery and the total. The
// "Order details" card that said the same again under the button is gone.
function OrderSummary({ loading, items, view, walletUse, ship, deliverySaved, payable, saved, original, coupon, couponBusy, onRemoveCoupon, wanted, updating, locked, onQty }) {
    const lines = view.discountLines.length
        ? view.discountLines
        : (view.discountText ? [{ label: 'Discount', amount_text: view.discountText }] : []);
    const textBtn = 'underline decoration-ink-900/25 underline-offset-4 hover:text-danger-600 disabled:opacity-50';
    const wait = <span className="nc-skel inline-block h-4 w-16 align-middle" />;
    // Figures about to change stand back until the new ones are here.
    const fade = `transition-opacity duration-200 ${updating ? 'opacity-40' : ''}`;
    return (
        <section aria-label="Order summary" aria-busy={loading || undefined} className="rounded-2xl border border-line/70 bg-cream px-4 py-4 text-sm">
            <ul className="space-y-3">
                {items.map((item, i) => {
                    const qty = wanted[item.key] ?? item.qty;
                    const max = item.maxQty ?? null;
                    const leavingBag = qty === 0;
                    return (
                        <li key={item.key || i} className={`flex items-start gap-3 transition-opacity ${leavingBag ? 'opacity-50' : ''}`}>
                            <span className="h-14 w-12 shrink-0 overflow-hidden rounded-lg bg-mist-200">
                                {item.image && <img src={item.image} alt="" width="48" height="56" decoding="async" className="h-full w-full object-cover" />}
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex items-start gap-3">
                                    <span className="min-w-0 flex-1">
                                        <span className="line-clamp-2 leading-snug text-ink-900">{item.name}</span>
                                        {item.attributes && <span className="block text-xs text-ink-700/80">{item.attributes}</span>}
                                    </span>
                                    <span key={item.lineText} className={`shrink-0 text-right text-ink-900 ${loading ? '' : 'nc-tick'} transition-opacity duration-200 ${qty !== item.qty ? 'opacity-40' : ''}`}>
                                        {item.compareText && <s className="block text-xs text-ink-700/70"><span className="sr-only">was </span>{item.compareText}</s>}
                                        {item.lineText}
                                    </span>
                                </div>
                                <div className="mt-2 flex items-center justify-between gap-2">
                                    {/* The number stays as it was while the line is on its way out. */}
                                    <QtyStepper qty={qty || item.qty} max={max} name={item.name} disabled={locked || !item.key || leavingBag} onChange={(n) => onQty(item.key, n)} />
                                    {item.key && (
                                        <button type="button" onClick={() => onQty(item.key, 0, 0)} disabled={locked || leavingBag} aria-label={`Remove ${item.name}`} className={`-mr-1 min-h-10 px-1 text-xs text-ink-700/80 ${textBtn}`}>
                                            {leavingBag ? 'Removing…' : 'Remove'}
                                        </button>
                                    )}
                                </div>
                                {max !== null && qty >= max && !leavingBag && (
                                    <p className={`mt-1 text-xs ${max === 0 ? 'font-medium text-danger-600' : 'text-ink-700/80'}`}>
                                        {max === 0 ? 'Sold out. Please remove it.' : `Only ${max} in stock`}
                                    </p>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <dl className={`mt-3 space-y-1.5 border-t border-ink-900/10 pt-3 ${fade}`}>
                <div className="flex justify-between gap-3"><dt className="text-ink-700/80">Subtotal</dt><dd className="text-ink-900">{loading ? wait : view.subtotalText}</dd></div>
                {lines.map((line, i) => (
                    <div key={i} className="flex justify-between gap-3 text-success-700">
                        <dt>
                            {line.label}
                            {/* A code is entered on the cart page; here it can be undone. */}
                            {coupon && line.label === `Coupon ${coupon.code}` && (
                                <button type="button" onClick={onRemoveCoupon} disabled={couponBusy} aria-label={`Remove coupon ${coupon.code}`} className={`-my-2 ml-2 min-h-9 px-1 text-xs text-ink-700/80 ${textBtn}`}>Remove</button>
                            )}
                        </dt>
                        <dd className="shrink-0">−{line.amount_text}</dd>
                    </div>
                ))}
                {walletUse > 0 && (
                    <div className="flex justify-between gap-3 text-success-700"><dt>Wallet credit</dt><dd>−{money(walletUse)}</dd></div>
                )}
                <div className="flex justify-between gap-3">
                    <dt className="text-ink-700/80">Delivery</dt>
                    <dd className="text-ink-900">{loading ? wait : ship > 0
                        ? money(ship)
                        : <>{deliverySaved > 0 && <s className="mr-1 text-ink-700/70"><span className="sr-only">was </span>{money(deliverySaved)}</s>}<span className="text-success-700">Free</span></>}</dd>
                </div>
            </dl>
            <div className="mt-3 flex items-baseline justify-between gap-3 border-t border-ink-900/10 pt-3" aria-live="polite">
                <p className="text-ink-900"><strong className="text-base font-semibold">Total</strong> <span className="whitespace-nowrap text-xs text-ink-700/80">Cash on delivery</span></p>
                <p key={payable} className={`${loading ? '' : 'nc-tick'} text-right text-lg font-semibold leading-tight text-ink-900 ${fade}`}>
                    {saved > 0 && <s className="mr-1.5 text-sm font-normal text-ink-700/70"><span className="sr-only">was </span>{money(original)}</s>}
                    {loading ? wait : money(payable)}
                </p>
            </div>
            {saved > 0 && <p className="mt-0.5 text-right font-medium text-success-700">You're saving {money(saved)}</p>}
            {/* Why a code she entered is not in the figures above. */}
            {view.coupon_notice && <p className="mt-2 text-xs text-ink-800">{view.coupon_notice}</p>}
        </section>
    );
}

// Credit the shop put on this number. On by default — it is her money — and
// one tick box to keep it for later.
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
