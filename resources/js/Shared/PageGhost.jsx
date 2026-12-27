import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';

// The next page, at once (27 Dec 2026: "like an app"). A tap on a piece shows
// its picture, name and price in the product page's own places while the
// server answers; a tap on a listing shows the shape of its grid. It is only a
// stand-in: nothing is asked of the server ahead of the tap (that would count
// views nobody made), and it goes in the same paint the real page comes in.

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
            name: (card.querySelector('[data-card-name], h3')?.textContent || '').trim(),
            price: (card.querySelector('[data-card-price]')?.textContent || '').trim(),
        };
    }, true);
}

const Bar = ({ className }) => <div className={`nc-skel ${className}`} />;

export default function PageGhost() {
    const { url } = usePage();
    const [ghost, setGhost] = useState(null);
    const timer = useRef(null);
    const here = useRef(url);
    here.current = url;

    useEffect(() => {
        const start = router.on('start', (e) => {
            const v = e.detail.visit;
            const path = v.url?.pathname;
            clearTimeout(timer.current);
            setGhost(null);
            if (!path || v.method !== 'get' || v.prefetch || v.preserveState || v.only?.length || v.except?.length) return;
            if (path === window.location.pathname) return;
            const card = tapped && Date.now() - tapped.at < 1500 && new URL(tapped.href).pathname === path ? tapped : null;
            const kind = path.startsWith('/product/') ? 'product' : (LISTING.test(path) ? 'grid' : null);
            // A piece without its picture has nothing to show yet.
            if (!kind || (kind === 'product' && !card?.image)) return;
            const from = here.current;
            timer.current = setTimeout(() => {
                const header = document.querySelector('header.nc-vt-header') || document.querySelector('header');
                const search = header?.querySelector('[data-search-bar]');
                const top = Math.max(0, ...[header, search].map((el) => el?.getBoundingClientRect().bottom || 0));
                setGhost({ kind, card, from, top: Math.round(top) });
            }, kind === 'product' ? 60 : 140);
        });
        const finish = router.on('finish', () => { clearTimeout(timer.current); setGhost(null); });
        return () => { start(); finish(); clearTimeout(timer.current); };
    }, []);

    // The real page is here (same render), so the stand-in is gone with it.
    if (!ghost || ghost.from !== url) return null;
    const { card } = ghost;

    return (
        <div className="nc-fade fixed inset-x-0 bottom-0 z-[35] overflow-hidden bg-gold-50" style={{ top: ghost.top }} aria-hidden="true">
            {ghost.kind === 'product' ? (
                <div className="mx-auto max-w-[1440px] px-4 pt-3 sm:px-6 lg:px-10 lg:pt-6">
                    <Bar className="mb-3.5 h-4 w-44 lg:mb-6" />
                    <div className="grid items-start gap-6 lg:grid-cols-12 lg:gap-12 xl:gap-16">
                        <div className="lg:col-span-7">
                            <div className="aspect-square overflow-hidden rounded-[24px] bg-sand/50 ring-1 ring-line/60 lg:rounded-[28px]">
                                <img src={card.image} alt="" className="h-full w-full object-cover" />
                            </div>
                        </div>
                        <div className="lg:col-span-5">
                            <Bar className="mb-4 h-3.5 w-24" />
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
    );
}
