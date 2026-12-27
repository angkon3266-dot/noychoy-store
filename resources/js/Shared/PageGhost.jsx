import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

// The next page, at once (27 Dec 2026: "like an app"). A tap on a piece slides
// its page in from the right, as an iPhone does, with the picture, name and
// price already in the product page's own places; a tap on a listing slides in
// the shape of its grid. That slide is the only movement: the real page takes
// the stand-in's place underneath, at its top, and the stand-in melts away
// (owner, the same day: "it shows a product then do some transition … simplify
// this like iphone transition"). Nothing is asked of the server ahead of the
// tap, which would count views nobody made.

const SLIDE = 380;  // .nc-push in app.css
const MELT = 140;   // .nc-push-out

const LISTING = /^\/(shop|best-sellers|category\/|collection\/)/;

// What was tapped last: the card's picture and words.
let tapped = null;
if (typeof document !== 'undefined') {
    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        if (!a) return;
        const card = a.closest('[data-card]') || a;
        const img = card.querySelector('img');
        tapped = {
            at: Date.now(),
            href: a.href,
            image: img?.currentSrc || img?.src || null,
            many: !!card.querySelector('[data-rec-block]'),   // more photos than one
            name: (card.querySelector('[data-card-name], h3')?.textContent || '').trim(),
            price: (card.querySelector('[data-card-price]')?.textContent || '').trim(),
        };
    }, true);
}

const Bar = ({ className }) => <div className={`nc-skel ${className}`} />;

// What a visit to this address slides in: { kind, card }, or null.
function standIn(path) {
    if (!path || path === window.location.pathname) return null;
    const card = tapped && Date.now() - tapped.at < 1500 && new URL(tapped.href).pathname === path ? tapped : null;
    if (LISTING.test(path)) return { kind: 'grid', card: null };
    // A piece without its picture has nothing to show yet.
    return path.startsWith('/product/') && card?.image ? { kind: 'product', card } : null;
}

/** Asked by inertia.jsx: such a visit needs no cross-fade of its own. */
export const slidesIn = (href) => {
    try { return !!standIn(new URL(href, window.location.href).pathname); } catch (e) { return false; }
};

/** The picture the shopper has just tapped to come to this page, if she did. */
export const tappedImage = () => (tapped?.image && new URL(tapped.href).pathname === window.location.pathname ? tapped.image : null);

// A picture of the bars above every page, as they stand at a page's top: the
// message bar back and the search field out, though she has scrolled past both.
// Without them the page she lands on sat a hundred pixels lower than the
// stand-in, and jumped.
function chromeAtTop() {
    return [...document.querySelectorAll('[data-site-top] > *')]
        .filter((el) => el.offsetHeight > 0 && getComputedStyle(el).position !== 'fixed')
        .map((el) => {
            const copy = el.cloneNode(true);
            copy.querySelectorAll('[data-header-panel]').forEach((panel) => panel.remove());
            copy.querySelectorAll('[id]').forEach((n) => n.removeAttribute('id'));
            const search = copy.querySelector('[data-search-bar]');
            search?.classList.remove('-translate-y-full', 'opacity-0');
            return copy;
        });
}

export default function PageGhost() {
    const [ghost, setGhost] = useState(null);
    const timer = useRef(null);
    const since = useRef(0);

    useEffect(() => {
        const start = router.on('start', (e) => {
            const v = e.detail.visit;
            if (v.prefetch || v.only?.length || v.except?.length) return;
            clearTimeout(timer.current);
            const next = v.method === 'get' && !v.preserveState ? standIn(v.url?.pathname) : null;
            if (!next) { setGhost(null); return; }
            since.current = performance.now();
            setGhost({ ...next, chrome: chromeAtTop(), out: false });
        });
        // The real page is in place. Let the slide end, then melt into it.
        const finish = router.on('finish', () => {
            clearTimeout(timer.current);
            timer.current = setTimeout(() => {
                setGhost((g) => (g ? { ...g, out: true } : null));
                timer.current = setTimeout(() => setGhost(null), MELT);
            }, Math.max(40, since.current + SLIDE - performance.now()));
        });
        return () => { start(); finish(); clearTimeout(timer.current); };
    }, []);

    // The floating buttons step aside: the page coming in starts at its top.
    const showing = !!ghost;
    useEffect(() => {
        document.documentElement.classList.toggle('nc-opening', showing);
        return () => document.documentElement.classList.remove('nc-opening');
    }, [showing]);

    const bars = useCallback((el) => { if (el && ghost?.chrome) el.replaceChildren(...ghost.chrome); }, [ghost?.chrome]);

    if (!ghost) return null;
    const { card } = ghost;

    return (
        // Over the whole page, its header and its buy bar; under the bottom bar.
        <div className={`fixed inset-0 z-40 overflow-hidden ${ghost.out ? 'nc-push-out' : ''}`} aria-hidden="true" inert>
            <div className="nc-fade absolute inset-0 bg-navy/15 lg:hidden" />
            <div className="nc-push absolute inset-0 overflow-hidden bg-gold-50">
            <div ref={bars} />
            {ghost.kind === 'product' ? (
                <div className="mx-auto max-w-[1440px] px-4 pt-3 sm:px-6 lg:px-10 lg:pt-6">
                    <Bar className="mb-3.5 h-[18px] w-44 lg:mb-6" />
                    <div className="grid items-start gap-6 lg:grid-cols-12 lg:gap-12 xl:gap-16">
                        <div className="lg:col-span-7">
                            <div className="aspect-square overflow-hidden rounded-[24px] bg-sand/50 ring-1 ring-line/60 lg:rounded-[28px]">
                                <img src={card.image} alt="" className="h-full w-full object-cover" />
                            </div>
                            {card.many && <div className="mt-3 grid grid-cols-5 gap-2 sm:grid-cols-6 lg:mt-4 lg:gap-3">{[0, 1, 2, 3].map((i) => <Bar key={i} className="aspect-square !rounded-[14px]" />)}</div>}
                        </div>
                        <div className="lg:col-span-5">
                            <Bar className="mb-3 mt-1.5 h-3.5 w-24" />
                            {card.name ? <p className="display text-[1.65rem] text-navy sm:text-[2.1rem] lg:text-[2.35rem]">{card.name}</p> : <Bar className="h-8 w-4/5" />}
                            <div className="mt-5 rounded-[20px] border border-line/80 bg-cream px-5 py-4">
                                {card.price ? <p className="font-head text-[1.95rem] font-bold leading-none tracking-[-0.035em] text-navy">{card.price}</p> : <Bar className="h-8 w-32" />}
                            </div>
                            <div className="mt-6 flex gap-2.5"><Bar className="h-14 w-[124px] !rounded-2xl" /><Bar className="h-14 flex-1 !rounded-2xl" /></div>
                            <Bar className="mt-2.5 h-14 w-full !rounded-2xl" />
                        </div>
                    </div>
                </div>
            ) : (
                <div className="mx-auto max-w-[1440px] px-4 pt-8 sm:px-6 lg:px-10">
                    <Bar className="h-9 w-52" />
                    <Bar className="mt-3 h-4 w-72 max-w-full" />
                    <div className="mt-7 flex gap-3 overflow-hidden">{[0, 1, 2, 3, 4, 5].map((i) => <Bar key={i} className="h-24 w-28 shrink-0 !rounded-2xl" />)}</div>
                    <div className="mt-8 grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 lg:grid-cols-4">
                        {[0, 1, 2, 3, 4, 5, 6, 7].map((i) => (
                            <div key={i}><Bar className="aspect-[4/5] !rounded-[18px]" /><Bar className="mt-3 h-4 w-4/5" /><Bar className="mt-2 h-4 w-16" /></div>
                        ))}
                    </div>
                </div>
            )}
            </div>
        </div>
    );
}
