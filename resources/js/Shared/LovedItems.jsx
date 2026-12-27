import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useCart } from './CartContext';
import { useLoved, loveUrl } from './Loved';
import { fetchJson } from './format';
import { trapTab } from './focusTrap';
import { useOverlay } from './overlay';
import { openQuickPick } from './QuickPick';
import SmartLink from './SmartLink';
import Icon from './Icons';

// The heart in the header (owner, 27 Dec 2026): the pieces she loved, over the
// page she is on, each one a tap away from the cart. The full page, with
// sharing, is still at /wishlist.
export default function LovedItems() {
    const { props, url: pageUrl } = usePage();
    const urls = props.chrome?.urls || {};
    const { ids, open, setOpen, toggle } = useLoved();
    const { add } = useCart();
    const [items, setItems] = useState(null);   // null: still asking
    const [failed, setFailed] = useState(false);
    const [adding, setAdding] = useState(null);
    const [closing, setClosing] = useState(false);
    const panel = useRef(null);
    const trigger = useRef(null);

    const close = () => {
        setClosing(true);
        setTimeout(() => {
            setOpen(false);
            setClosing(false);
            const back = trigger.current;
            if (back && document.contains(back)) back.focus?.({ preventScroll: true });
        }, 200);
    };
    useOverlay(open && !closing, close);

    const load = async () => {
        setFailed(false);
        try {
            setItems((await fetchJson(urls.wishlistMini || '/wishlist/mini')).items || []);
        } catch (e) {
            setFailed(true);
        }
    };

    useEffect(() => {
        if (!open) return;
        trigger.current = document.activeElement;
        panel.current?.focus({ preventScroll: true });
        load();
    }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

    // A link inside it was followed.
    useEffect(() => { setOpen(false); setClosing(false); }, [pageUrl, setOpen]);

    if (!open) return null;

    const list = items?.filter((p) => ids.includes(p.id));

    const addOne = async (p) => {
        if (p.has_variants) { openQuickPick(p); return; }
        if (adding) return;
        setAdding(p.id);
        await add(p.add_url, { variant_id: '', qty: 1 }, { contentId: `prod-${p.id}`, name: p.name, value: p.price });
        setAdding(null);
    };

    return (
        <div className={`fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-6 ${closing ? 'nc-closing' : ''}`}>
            <div className="nc-fade absolute inset-0 bg-navy/45 backdrop-blur-[4px]" onClick={close} />
            <div
                ref={panel}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby="loved-title"
                onKeyDown={(e) => trapTab(e, panel.current)}
                className="nc-sheet relative flex max-h-[88dvh] w-full flex-col overflow-hidden rounded-t-[26px] bg-white text-navy shadow-[0_40px_100px_-30px_rgb(0_0_0/0.6)] outline-none sm:max-w-[520px] sm:rounded-[24px]"
            >
                <div className="flex shrink-0 items-start justify-between gap-4 border-b border-line/70 px-5 pt-4 pb-3.5 sm:px-6 sm:pt-5">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.1em] text-bronze">Saved selection</p>
                        <h2 id="loved-title" className="mt-0.5 text-[1.45rem] leading-tight text-navy">Your loved items</h2>
                    </div>
                    <button type="button" onClick={close} aria-label="Close loved items" className="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-line text-navy transition hover:rotate-90 hover:bg-sand">
                        <Icon name="close" className="h-4 w-4" strokeWidth={1.8} />
                    </button>
                </div>

                <div className="min-h-[180px] flex-1 overflow-y-auto overscroll-contain px-5 sm:px-6" aria-busy={!items && !failed}>
                    {failed && (
                        <div className="py-12 text-center" role="alert">
                            <p className="text-[15px]">Your loved items didn&apos;t load.</p>
                            <button type="button" onClick={load} className="nc-btn mt-5">Try again</button>
                        </div>
                    )}
                    {!failed && !items && Array.from({ length: Math.min(4, Math.max(1, ids.length)) }, (_, i) => (
                        <div key={i} className="flex gap-3.5 border-b border-line/50 py-4 last:border-0">
                            <div className="nc-skel h-[88px] w-[74px] !rounded-2xl" />
                            <div className="flex-1 space-y-2.5 pt-1"><div className="nc-skel h-4 w-4/5" /><div className="nc-skel h-4 w-20" /><div className="nc-skel h-9 w-32 !rounded-xl" /></div>
                        </div>
                    ))}
                    {!failed && list?.length === 0 && (
                        <div className="py-14 text-center">
                            <span className="mx-auto grid h-16 w-16 place-items-center rounded-full bg-sand text-navy"><Icon name="heart" className="h-6 w-6" strokeWidth={1.4} /></span>
                            <p className="mt-5 font-head text-lg font-bold tracking-[-0.02em]">Nothing loved yet</p>
                            <p className="mt-1.5 text-sm text-soft">Tap the heart on any piece to keep it here.</p>
                            <SmartLink href={urls.shop || '/shop'} className="nc-btn mt-6">Start shopping</SmartLink>
                        </div>
                    )}
                    {!failed && list?.map((p, i) => {
                        const soldOut = !p.available && !p.preorder;
                        return (
                            <div key={p.id} className="nc-in flex gap-3.5 border-b border-line/50 py-4 last:border-0" style={{ '--i': i }}>
                                <SmartLink href={p.url} className="h-[88px] w-[74px] shrink-0 overflow-hidden rounded-2xl bg-sand/60" aria-label={p.name}>
                                    {p.thumb && <img src={p.thumb450 || p.thumb} alt="" className="h-full w-full object-cover" />}
                                </SmartLink>
                                <div className="min-w-0 flex-1">
                                    <SmartLink href={p.url} className="block text-[14px] font-medium leading-snug line-clamp-2 hover:text-bronze">{p.name}</SmartLink>
                                    <p className="mt-1 text-[14px] font-semibold tabular-nums">
                                        {p.has_variants ? 'From ' : ''}{p.member?.price_text || p.price_text}
                                        {!p.member && p.on_sale && <s className="ml-1.5 text-xs font-normal text-soft">{p.compare_text}</s>}
                                    </p>
                                    <div className="mt-2 flex items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            onClick={() => addOne(p)}
                                            disabled={soldOut || adding === p.id}
                                            aria-haspopup={p.has_variants ? 'dialog' : undefined}
                                            aria-label={p.has_variants ? `Choose options for ${p.name}` : `Add ${p.name} to cart`}
                                            className="nc-btn !min-h-10 !rounded-xl !px-4 !text-[13px]"
                                        >
                                            {soldOut ? 'Sold out' : adding === p.id ? 'Adding…' : p.has_variants ? 'Choose options' : 'Add to Cart'}
                                        </button>
                                        <button type="button" onClick={() => toggle(p.id, loveUrl(p), false)} aria-label={`Remove ${p.name}`} className="-mr-2 h-10 px-2 text-[13px] text-soft underline decoration-line underline-offset-4 hover:text-danger-600 hover:decoration-current">Remove</button>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {list?.length > 0 && (
                    <div className="shrink-0 border-t border-line/70 bg-cream px-5 py-3.5 pb-[max(0.9rem,env(safe-area-inset-bottom))] text-center sm:px-6">
                        <SmartLink href={urls.wishlist || '/wishlist'} className="text-[13.5px] font-medium text-navy underline decoration-line underline-offset-4 hover:decoration-current">See the full list and share it</SmartLink>
                    </div>
                )}
            </div>
        </div>
    );
}
