import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { fetchJson } from './format';
import { trapTab } from './focusTrap';
import { overlayOpen, useOverlay } from './overlay';
import SmartLink from './SmartLink';
import Icon from './Icons';

// The pop-up docked on the edge of the page (owner, 27 Dec 2026: "with new
// arrivals or whatever I want"). What it shows, says and links to is set in
// Admin → Side pop-up (App\Support\Storefront\SidePop). A slim handle rests on
// the edge, slides out now and then to show its words, and opens the panel.

// Browsing pages only: never beside a cart, an order or an account.
const PAGES = ['Home', 'Catalog', 'Product', 'Discover', 'Story', 'Guide', 'Guides', 'Wishlist'];
const PEEKS = 3;
// On a phone the words come out over the page's own edge: once is enough, and
// not where they would lie on the quantity and buy buttons.
const narrow = () => window.matchMedia('(max-width: 767px)').matches;

// One request per visit, whatever pages she goes through.
const feeds = {};
const store = {
    get: (k) => { try { return sessionStorage.getItem(k); } catch (e) { return null; } },
    set: (k, v) => { try { sessionStorage.setItem(k, v); } catch (e) { /* private mode */ } },
};

// Is she in the middle of something?
const busy = () => overlayOpen()
    || document.hidden
    || document.documentElement.style.overflow === 'hidden'
    || document.body.style.overflow === 'hidden'
    || !!document.activeElement?.matches?.('input, textarea, select, [contenteditable]');

export default function SidePop({ config }) {
    const { component, url } = usePage();
    const on = !!config && PAGES.includes(component);
    const [items, setItems] = useState(() => feeds[config?.key] || null);
    const [out, setOut] = useState(false);
    const [open, setOpen] = useState(false);
    const [closing, setClosing] = useState(false);
    const panel = useRef(null);
    const trigger = useRef(null);
    const seenKey = `nc-side-${config?.key}`;

    const show = () => {
        trigger.current = document.activeElement;
        store.set(seenKey, 'open');
        setOut(false);
        setOpen(true);
    };
    const close = () => {
        setClosing(true);
        setTimeout(() => {
            setOpen(false);
            setClosing(false);
            const back = trigger.current;
            if (back && back !== document.body && document.contains(back)) back.focus?.({ preventScroll: true });
        }, 180);
    };
    useOverlay(open && !closing, close);

    // The pieces, once the page has gone quiet.
    useEffect(() => {
        if (!on || !config.feed || items) return undefined;
        const ask = setTimeout(async () => {
            try {
                const res = await fetchJson(config.feed);
                feeds[config.key] = res.items || [];
                setItems(feeds[config.key]);
            } catch (e) { /* the page is complete without it */ }
        }, 2200);
        return () => clearTimeout(ask);
    }, [on, config?.key]); // eslint-disable-line react-hooks/exhaustive-deps

    const list = (items || []).filter((p) => new URL(p.url, window.location.origin).pathname !== window.location.pathname);
    const ready = on && (config.feed ? list.length > 0 || (items && (config.message || config.image)) : !!(config.message || config.image || config.button));

    // Slide out to show the words, a few times a visit, until it is opened once.
    useEffect(() => {
        if (!ready || !config.peek || open) return undefined;
        let back;
        const peek = () => {
            const n = Number(store.get(`${seenKey}-n`) || 0);
            if (store.get(seenKey) || n >= (narrow() ? 1 : PEEKS) || (narrow() && component === 'Product') || busy()) return;
            store.set(`${seenKey}-n`, String(n + 1));
            setOut(true);
            back = setTimeout(() => setOut(false), 2800);
        };
        const first = setTimeout(peek, 3500);
        const again = setInterval(peek, 40000);
        return () => { clearTimeout(first); clearInterval(again); clearTimeout(back); };
    }, [ready, open, component, config?.key]); // eslint-disable-line react-hooks/exhaustive-deps

    // "Open by itself after … seconds", once a visit and never over anything.
    useEffect(() => {
        if (!ready || !config.autoOpen || store.get(seenKey)) return undefined;
        let timer;
        const attempt = () => {
            if (store.get(seenKey)) return;
            if (busy()) { timer = setTimeout(attempt, 5000); return; }
            show();
        };
        timer = setTimeout(attempt, config.autoOpen * 1000);
        return () => clearTimeout(timer);
    }, [ready, config?.key]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => { setOpen(false); setClosing(false); setOut(false); }, [url]);
    useEffect(() => { if (open) panel.current?.focus({ preventScroll: true }); }, [open]);

    if (!ready) return null;
    const { side } = config;

    return (
        <>
            <div className="nc-side" data-side={side} {...(out ? { 'data-out': '' } : {})}>
                <button type="button" onClick={show} aria-haspopup="dialog" className="nc-side-handle" aria-label={`Open ${config.label}`} inert={open}>
                    <span className="nc-side-words" aria-hidden="true">{config.label}</span>
                </button>
            </div>

            {open && (
                <div className={`fixed inset-0 z-[58] ${closing ? 'nc-closing' : ''}`}>
                    <div className="nc-fade absolute inset-0 bg-navy/30 backdrop-blur-[2px]" onClick={close} />
                    <div className={`pointer-events-none absolute inset-0 flex items-center ${side === 'right' ? 'justify-end' : ''} p-3.5`}>
                        <div
                            ref={panel}
                            tabIndex={-1}
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="side-pop-title"
                            onKeyDown={(e) => trapTab(e, panel.current)}
                            data-side={side}
                            className="nc-side-panel pointer-events-auto flex max-h-[84dvh] w-full max-w-[370px] flex-col overflow-hidden rounded-[26px] bg-white text-navy shadow-[0_40px_90px_-30px_rgb(23_40_61/0.7)] outline-none"
                        >
                            <div className="flex shrink-0 items-center justify-between gap-3 px-5 pt-4 pb-3">
                                <h2 id="side-pop-title" className="text-[1.35rem] leading-tight">{config.title}</h2>
                                <button type="button" onClick={close} aria-label="Close" className="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-line transition hover:rotate-90 hover:bg-sand">
                                    <Icon name="close" className="h-4 w-4" strokeWidth={1.8} />
                                </button>
                            </div>
                            <div className="flex-1 space-y-2.5 overflow-y-auto overscroll-contain px-4 pb-4">
                                {config.image && <img src={config.image} alt="" className="nc-in w-full rounded-[18px] object-cover" />}
                                {config.message && <p className="nc-in px-1 text-[14px] leading-relaxed text-soft whitespace-pre-line">{config.message}</p>}
                                {list.map((p, i) => (
                                    <SmartLink
                                        key={p.id}
                                        href={p.url}
                                        data-card
                                        style={{ '--i': i + 1 }}
                                        className="nc-in group flex items-center gap-3 rounded-[18px] border border-line/60 bg-white p-2 pr-3.5 transition-[border-color,box-shadow] duration-200 hover:border-bronze/60 hover:shadow-[0_12px_26px_-18px_rgb(23_40_61/0.6)]"
                                    >
                                        <span className="h-[68px] w-[60px] shrink-0 overflow-hidden rounded-[13px] bg-sand/60">
                                            {p.thumb && <img src={p.thumb450 || p.thumb} alt="" className="h-full w-full object-cover" />}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span data-card-name className="block text-[13.5px] font-medium leading-snug line-clamp-2">{p.name}</span>
                                            <span className="mt-1 block text-[13.5px] font-semibold tabular-nums">
                                                <span data-card-price>{p.has_variants ? 'From ' : ''}{p.member?.price_text || p.price_text}</span>
                                                {!p.member && p.on_sale && <s className="ml-1.5 text-xs font-normal text-soft">{p.compare_text}</s>}
                                            </span>
                                        </span>
                                        <Icon name="chevronRight" className="h-4 w-4 shrink-0 text-bronze transition-transform duration-200 group-hover:translate-x-0.5" strokeWidth={2} />
                                    </SmartLink>
                                ))}
                            </div>
                            {config.button && (
                                <div className="shrink-0 px-4 pb-4">
                                    <SmartLink href={config.button.url} onClick={close} className="nc-btn nc-btn-buy w-full !min-h-12">{config.button.text} <span aria-hidden="true">→</span></SmartLink>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
