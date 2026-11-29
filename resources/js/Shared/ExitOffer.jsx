import { useEffect, useRef, useState } from 'react';
import { fetchJson } from './format';
import Icon from './Icons';
import { trapTab } from './focusTrap';

// The checkout's last-chance offer (owner, 2026-11-29) — app/Support/ExitOffer.
//
// Shown once, only to someone who has started on the checkout, at the moment
// she looks like leaving:
//  - a mouse heading out of the top of the window (to the tab bar or back);
//  - on a phone, coming back to the tab after switching away for a while
//    (to WhatsApp, to compare prices) — the page cannot speak while hidden,
//    so it speaks the moment she returns;
//  - or a phone sitting untouched for a long stretch mid-form.
// Claiming it puts a single-use code on the cart; `onClaimed` re-reads the page.
const SEEN_KEY = 'exit_offer_seen';
const ARM_AFTER_MS = 8000;       // not the instant the page opens
const AWAY_MS = 4000;            // a glance at a notification is not leaving
const IDLE_MS = 45000;           // touch screens only

export default function ExitOffer({ offer, url, paused, onClaimed }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [done, setDone] = useState('');
    const panelRef = useRef(null);
    const armed = useRef(false);
    const pausedRef = useRef(paused);
    pausedRef.current = paused;

    useEffect(() => {
        if (!offer || !url) return undefined;
        let seen = false;
        try { seen = sessionStorage.getItem(SEEN_KEY) === '1'; } catch (e) { /* private mode */ }
        if (seen) return undefined;

        const show = () => {
            if (!armed.current || pausedRef.current) return;
            try { sessionStorage.setItem(SEEN_KEY, '1'); } catch (e) { /* private mode */ }
            armed.current = false;
            cleanup();
            setOpen(true);
        };

        // Armed once she has typed something, or after a few seconds here.
        const arm = () => { armed.current = true; };
        const armTimer = setTimeout(arm, ARM_AFTER_MS);
        const onInput = () => { arm(); bumpIdle(); };

        const onMouseOut = (e) => {
            if (!e.relatedTarget && e.clientY <= 0) show();
        };

        let hiddenAt = 0;
        const onVisibility = () => {
            if (document.visibilityState === 'hidden') {
                hiddenAt = Date.now();
            } else if (hiddenAt && Date.now() - hiddenAt >= AWAY_MS) {
                show();
            }
        };

        const touch = window.matchMedia?.('(hover: none)').matches;
        let idleTimer = null;
        const bumpIdle = () => {
            if (!touch) return;
            clearTimeout(idleTimer);
            idleTimer = setTimeout(show, IDLE_MS);
        };

        document.addEventListener('input', onInput, true);
        document.addEventListener('mouseout', onMouseOut);
        document.addEventListener('visibilitychange', onVisibility);
        window.addEventListener('scroll', bumpIdle, { passive: true });
        window.addEventListener('touchstart', bumpIdle, { passive: true });
        bumpIdle();

        function cleanup() {
            clearTimeout(armTimer);
            clearTimeout(idleTimer);
            document.removeEventListener('input', onInput, true);
            document.removeEventListener('mouseout', onMouseOut);
            document.removeEventListener('visibilitychange', onVisibility);
            window.removeEventListener('scroll', bumpIdle);
            window.removeEventListener('touchstart', bumpIdle);
        }

        return cleanup;
    }, [offer, url]);

    useEffect(() => {
        if (!open) return undefined;
        panelRef.current?.focus();
        const onKey = (e) => { if (e.key === 'Escape' && !busy) setOpen(false); };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [open, busy]);

    if (!open || !offer) return null;

    const claim = async () => {
        setBusy(true);
        setError('');
        try {
            const res = await fetchJson(url, { method: 'POST' });
            if (!res.ok) {
                setError(res.message || 'This offer is no longer available.');
                return;
            }
            setDone(res.message || 'Added to your order.');
            onClaimed?.();
            setTimeout(() => setOpen(false), 1800);
        } catch (e) {
            setError("Couldn't reach the store — please try again.");
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-4">
            <div className="absolute inset-0 bg-ink-900/60 backdrop-blur-[2px]" onClick={() => !busy && setOpen(false)} />
            <div
                ref={panelRef}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby="exit-offer-title"
                onKeyDown={(e) => trapTab(e, panelRef.current)}
                className="pop-in relative w-full max-w-sm rounded-[28px] bg-white px-6 pt-7 pb-6 text-center shadow-2xl outline-none"
            >
                <button type="button" onClick={() => setOpen(false)} disabled={busy} aria-label="Close"
                        className="absolute right-3 top-3 grid h-9 w-9 place-items-center rounded-full text-ink-700/60 hover:bg-ink-900/5 disabled:opacity-40">
                    <Icon name="close" className="w-4 h-4" />
                </button>
                <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-gold-100 text-gold-700">
                    <Icon name="gift" className="w-7 h-7" />
                </span>
                <h2 id="exit-offer-title" className="mt-3 font-display text-3xl tracking-[-0.01em] text-ink-900">{offer.headline}</h2>
                <p className="mx-auto mt-2 max-w-[19rem] text-sm text-ink-700/80">{offer.body}</p>
                {offer.minOrder && (
                    <p className="mt-1 text-xs text-ink-700/60">On orders of {offer.minOrder} or more.</p>
                )}

                <div className="mt-5" aria-live="polite">
                    {done ? (
                        <p className="flex items-center justify-center gap-1.5 rounded-full bg-success-50 py-3 text-sm font-semibold text-success-700">
                            <Icon name="check" className="w-4 h-4" />{done}
                        </p>
                    ) : (
                        <>
                            <button type="button" onClick={claim} disabled={busy}
                                    className="btn-primary w-full disabled:opacity-70">
                                {busy ? 'Adding…' : offer.cta}
                            </button>
                            {error && <p className="mt-2 text-sm text-danger-600">{error}</p>}
                            <button type="button" onClick={() => setOpen(false)} disabled={busy}
                                    className="mt-3 text-xs text-ink-700/60 underline-offset-2 hover:underline">
                                No thanks
                            </button>
                        </>
                    )}
                </div>
                <p className="mt-4 flex items-center justify-center gap-1.5 text-[11px] text-ink-700/60">
                    <Icon name="cash" className="w-3.5 h-3.5" />Cash on delivery · good for {offer.minutes} minutes
                </p>
            </div>
        </div>
    );
}
