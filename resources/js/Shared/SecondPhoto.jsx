import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';

// A product card's second photo, laid over the first. Cards on the screen
// change between the two by themselves (owner, 27 Dec 2026: "the thumbnail
// image will auto change from first to second image … It will only show the
// ones that's on the visible screen"); a mouse over the card still brings the
// second one up at once, through the card's own group-hover classes.
//
// The photo is only downloaded once its card is on the screen and the page
// itself has finished loading, so it never competes with the first photos. A
// shopper who asked for less motion or less data, or is on 2G, keeps the first
// photo still. How long each photo stays is the owner's: Admin → Appearance →
// Branding → Changing product photos (`chrome.photoSeconds`, 0 = never).
//
// One clock for every card. A card changes on every other beat, its neighbour
// on the ones between, so a beat is half the time a photo stays.
const SETTLE = 1200;    // the longest a card waits on the screen before its first change

const cards = new Map(); // element → { place(ratio, now), beat(now) }
let observer = null;
let clock = null;
let beats = 0;
let turn = 0;

function watch(el, card, stay) {
    observer ||= new IntersectionObserver((entries) => {
        entries.forEach((e) => cards.get(e.target)?.place(e.isIntersecting ? e.intersectionRatio : 0, performance.now()));
    }, { threshold: [0, 0.6] });
    cards.set(el, card);
    observer.observe(el);
    clock ||= setInterval(() => {
        if (document.hidden) return;
        beats += 1;
        const now = performance.now();
        cards.forEach((c) => c.beat(now));
    }, stay / 2);

    return () => {
        observer.unobserve(el);
        cards.delete(el);
        if (!cards.size) { clearInterval(clock); clock = null; }
    };
}

function staysStill(stay) {
    const c = navigator.connection;
    return !(stay > 0)
        || !('IntersectionObserver' in window)
        || window.matchMedia('(prefers-reduced-motion: reduce)').matches
        || !!(c && (c.saveData || /2g$/.test(c.effectiveType || '')));
}

export default function SecondPhoto({ src, srcSet, sizes, className = '', shownClass = 'opacity-100', stillClass = 'hidden md:block' }) {
    const stay = (usePage().props.chrome?.photoSeconds ?? 2) * 1000;
    const box = useRef(null);
    const img = useRef(null);
    const [still, setStill] = useState(false);
    const [near, setNear] = useState(false);
    const [shown, setShown] = useState(false);

    useEffect(() => {
        if (staysStill(stay)) { setStill(true); return undefined; }

        let since = 0;   // when the card came onto the screen; 0 while it is off
        let phase = 0;
        let stop = null;
        const start = () => {
            stop = watch(box.current, {
                place(ratio, now) {
                    if (ratio > 0) setNear(true);
                    if (ratio >= 0.6) {
                        if (!since) { since = now; phase = turn % 2; turn += 1; }
                    } else if (since) {
                        since = 0;
                        setShown(false);
                    }
                },
                beat(now) {
                    if (!since || now - since < Math.min(SETTLE, stay * 0.6) || beats % 2 !== phase) return;
                    // Never to a photo that has not arrived: it would be a blank.
                    if (img.current?.complete && img.current.naturalWidth) setShown((on) => !on);
                },
            }, stay);
        };
        if (document.readyState === 'complete') start();
        else window.addEventListener('load', start, { once: true });

        return () => { window.removeEventListener('load', start); stop?.(); };
    }, [src, stay]);

    // data-rec-block: the session recording would otherwise store every change.
    // pointer-events-none: a tap belongs to the first photo, or the recording
    // would lose it with the blocked element.
    return (
        <span ref={box} aria-hidden="true" data-rec-block className="pointer-events-none absolute inset-0 block">
            {(near || still) && (
                <img
                    ref={img}
                    src={src}
                    srcSet={srcSet || undefined}
                    sizes={srcSet ? sizes : undefined}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    fetchPriority="low"
                    width="450"
                    height="563"
                    className={`absolute inset-0 h-full w-full object-cover ${className} ${shown ? shownClass : 'opacity-0'} ${still ? stillClass : ''}`}
                />
            )}
        </span>
    );
}
