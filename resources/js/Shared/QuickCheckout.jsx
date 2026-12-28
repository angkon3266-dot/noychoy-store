import { lazy, Suspense, useCallback, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { fetchJson, money } from './format';
import { isInertiaUrl } from './SmartLink';
import { trapTab } from './focusTrap';
import { useCart } from './CartContext';
import { useOverlay } from './overlay';
import Icon from './Icons';

// The instant checkout (owner, 27 Dec 2026: "study the buy now button … how it
// works with immediate pop up"). Buy now and the bag's checkout button open the
// whole order form over the page she is on, on the tap itself: the piece she
// chose is in it at once and the fields can be typed in, while one request puts
// the piece in the bag and brings back the real totals.
//
// The /checkout page is still there, with the same form (CheckoutForm), for
// links, reminders and anyone whose pop-up could not load.

const CheckoutForm = lazy(() => import('./CheckoutForm'));

const OPEN_EVENT = 'quick-checkout:open';
const LEAVE_MS = 210;

/**
 * Buy now. `piece` is what the page already knows about the choice:
 * { name, image, attributes, qty, price }; `fields` is the post itself.
 */
export function openBuyNow(url, fields, piece) {
    window.dispatchEvent(new CustomEvent(OPEN_EVENT, { detail: { url, fields, piece, trigger: document.activeElement } }));
}

/** The bag's own checkout button: what is in the bag, nothing added. */
export function openBagCheckout(lines = [], total = null) {
    window.dispatchEvent(new CustomEvent(OPEN_EVENT, { detail: { lines, total, trigger: document.activeElement } }));
}

// Before the server has answered.
const EMPTY = {
    summary: {
        sub: 0, rawSubtotal: 0, compareSaving: 0, subtotalText: '', discountText: null, discountLines: [], coupon_notice: null,
        shipInside: 0, shipOutside: 0, zonePicker: true,
    },
    prefill: { name: '', phone: '', address: '', area: '', inside: true },
    ic: { eventId: null }, urls: {}, freeShipping: false,
    loyalty: null, coupon: null, gift: null, spin: null, wallet: null, exitOffer: null,
};

// Pixel events the server handed back, each sent once.
const fired = new Set();

export default function QuickCheckoutHost() {
    const { props: page, url: pageUrl } = usePage();
    const { showToast, refresh: refreshBag } = useCart();
    const endpoint = page.chrome?.urls?.checkoutQuick;

    const [open, setOpen] = useState(false);
    const [closing, setClosing] = useState(false);
    const [guess, setGuess] = useState([]);        // the lines shown until the answer
    const [data, setData] = useState(null);        // the server's checkout
    const [count, setCount] = useState(undefined); // pieces in the bag it was made for
    const [errors, setErrors] = useState({});
    const [failed, setFailed] = useState(null);    // { message, retry? }
    const [leaving, setLeaving] = useState(false); // the order is in; the thank-you page is loading
    const panel = useRef(null);
    const trigger = useRef(null);
    const ask = useRef(null);
    const run = useRef(0);
    const closeTimer = useRef(null);

    const close = useCallback(() => {
        run.current += 1;
        setClosing(true);
        clearTimeout(closeTimer.current);
        closeTimer.current = setTimeout(() => {
            setOpen(false);
            setClosing(false);
            setData(null);
            setErrors({});
            setFailed(null);
            const back = trigger.current;
            trigger.current = null;
            if (back && document.contains(back)) back.focus?.({ preventScroll: true });
        }, LEAVE_MS);
    }, []);
    useOverlay(open && !closing, close);

    const load = useCallback(async (detail) => {
        const mine = ++run.current;
        setFailed(null);
        try {
            let res;
            if (detail.url) {
                const body = new FormData();
                Object.entries(detail.fields).forEach(([k, v]) => body.append(k, v ?? ''));
                res = await fetchJson(detail.url, { method: 'POST', body });
                // Buy now's AddToCart, under the id its server copy went out
                // with, and only if the piece really went in (as inertia.jsx
                // does on the page).
                (res.metaEvents || []).forEach((e) => {
                    if (!e?.event || !e?.id || fired.has(e.id) || !window.track) return;
                    fired.add(e.id);
                    window.track(e.event, e.params || {}, { eventID: e.id });
                });
            } else {
                res = await fetchJson(endpoint);
            }
            refreshBag();
            if (mine !== run.current) return;
            if (!res?.props) {
                close();
                showToast('Your bag is empty.');
                return;
            }
            setCount(res.count);
            setData(res.props);
        } catch (e) {
            if (mine !== run.current) return;
            setFailed({
                message: e.status === 422 && e.body?.message
                    ? e.body.message
                    : (e.status === 404 ? 'Sorry, this piece is no longer available.' : "The checkout didn't load. Please check your connection."),
                retry: !e.status || e.status >= 500 || e.status === 419 || e.status === 429,
            });
        }
    }, [endpoint, refreshBag, showToast, close]);

    useEffect(() => {
        const onOpen = (e) => {
            const d = e.detail || {};
            clearTimeout(closeTimer.current);
            trigger.current = d.trigger || null;
            ask.current = d;
            const p = d.piece;
            setGuess(p
                ? [{ key: null, name: p.name, image: p.image, attributes: p.attributes, qty: p.qty || 1, lineText: money((p.price || 0) * (p.qty || 1)) }]
                : (d.lines || []).map((i) => ({ key: null, name: i.name, image: i.image, attributes: i.options, qty: i.qty, lineText: i.price_text })));
            setData(null);
            setErrors({});
            setLeaving(false);
            setClosing(false);
            setOpen(true);
            load(d);
        };
        window.addEventListener(OPEN_EVENT, onOpen);
        return () => window.removeEventListener(OPEN_EVENT, onOpen);
    }, [load]);

    // The page changed under it (the order went through).
    useEffect(() => { if (open) { run.current += 1; setOpen(false); setClosing(false); setData(null); } }, [pageUrl]);

    // Straight to the first field where there is a real keyboard; on a phone
    // that would throw the on-screen one up over the form she has not seen yet.
    useEffect(() => {
        if (!open) return;
        panel.current?.focus({ preventScroll: true });
        if (window.matchMedia?.('(hover: hover) and (min-width: 640px)').matches) {
            setTimeout(() => document.getElementById('co-phone')?.focus({ preventScroll: true }), 60);
        }
    }, [open]);

    if (!open) return null;

    const host = {
        errors,
        itemCount: count,
        reload: async (cb = {}) => {
            try {
                const res = await fetchJson(`${endpoint}?refresh=1`);
                if (!res?.props) {
                    close();
                    showToast('Your bag is empty.');
                    cb.onSuccess?.();
                    return;
                }
                setCount(res.count);
                setData((d) => ({ ...res.props, ic: d?.ic || res.props.ic }));
                cb.onSuccess?.();
            } catch (e) {
                cb.onError?.();
            } finally {
                cb.onFinish?.();
            }
        },
        submit: async (url, fields, cb = {}) => {
            setErrors({});
            try {
                const res = await fetchJson(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(fields),
                });
                setLeaving(true);
                if (isInertiaUrl(res.redirect, !!page.chrome?.inertiaHome)) {
                    router.visit(res.redirect, { replace: true, onFinish: () => cb.onFinish?.() });
                } else {
                    window.location.assign(res.redirect);
                }
            } catch (e) {
                setErrors(e.body?.errors || {
                    // Pressing again is safe: a second press of an order that
                    // went in lands on its thank-you page (CheckoutController).
                    form: [e.status === 429
                        ? 'Too many tries. Please wait a minute and press Place order again.'
                        : "We couldn't reach the store. Please press Place order again."],
                });
                cb.onError?.();
                cb.onFinish?.();
            }
        },
        removeCoupon: async (url, cb = {}) => {
            try {
                await fetchJson(url, { method: 'DELETE' });
                await host.reload(cb);
            } catch (e) {
                cb.onFinish?.();
            }
        },
    };

    const props = data || { ...EMPTY, items: guess };

    return (
        <div className={`fixed inset-0 z-[65] flex items-end justify-center sm:items-center sm:p-6 ${closing ? 'nc-closing' : ''}`}>
            <div className="nc-fade absolute inset-0 bg-[#17283d]/55 backdrop-blur-[5px]" onClick={() => !leaving && close()} />
            <div
                ref={panel}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby="qc-title"
                onKeyDown={(e) => trapTab(e, panel.current)}
                className="nc-ui nc-sheet relative flex max-h-[94dvh] w-full flex-col overflow-hidden rounded-t-[26px] bg-white text-navy shadow-[0_40px_100px_-30px_rgb(0_0_0/0.6)] outline-none sm:max-h-[92dvh] sm:max-w-[540px] sm:rounded-[24px]"
            >
                <div className="flex shrink-0 items-start justify-between gap-4 border-b border-line/70 px-5 pt-4 pb-3.5 sm:px-7 sm:pt-6">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.1em] text-ember">Cash on delivery</p>
                        <h2 id="qc-title" className="mt-0.5 text-[1.45rem] leading-tight text-navy sm:text-[1.6rem]">Complete your order</h2>
                    </div>
                    <button type="button" onClick={close} disabled={leaving} aria-label="Close checkout" className="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-line text-navy transition hover:rotate-90 hover:bg-sand disabled:opacity-40">
                        <Icon name="close" className="h-4 w-4" strokeWidth={2} />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto overscroll-contain px-5 pt-4 sm:px-7" data-quick-checkout>
                    {failed ? (
                        <div className="py-10 text-center" role="alert">
                            <p className="text-[15px]">{failed.message}</p>
                            <div className="mt-5 flex flex-wrap justify-center gap-2.5">
                                {failed.retry && <button type="button" onClick={() => load(ask.current)} className="nc-btn">Try again</button>}
                                <button type="button" onClick={close} className="nc-btn nc-btn-light">Back to the page</button>
                            </div>
                        </div>
                    ) : (
                        <Suspense fallback={<FormSkeleton />}>
                            <CheckoutForm {...props} host={host} popup loading={!data} leaving={leaving} />
                        </Suspense>
                    )}
                </div>
            </div>
        </div>
    );
}

// Only on the very first tap of a slow visit, before the form's own script.
function FormSkeleton() {
    return (
        <div className="space-y-5 pb-8" aria-busy="true">
            {[0, 1, 2].map((i) => <div key={i}><div className="nc-skel h-4 w-28" /><div className="nc-skel mt-2 h-12 w-full !rounded-xl" /></div>)}
            <div className="nc-skel h-28 w-full !rounded-2xl" />
            <div className="nc-skel h-14 w-full !rounded-2xl" />
        </div>
    );
}
