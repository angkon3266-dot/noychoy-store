import { useEffect, useLayoutEffect, useRef } from 'react';
import { useCart } from '../CartContext';
import { HEAVIEST } from './HeavyBag';

/**
 * A piece going into the cart (owner, 30 Dec 2026: "courier boy concept baad.
 * Keo add to cart korle oita dhopas kore nicher cart box e porbe"). Its photo
 * comes up over the cart button, hangs for a breath, and falls straight into
 * it with a thud: the button is squashed under it, the bar gives, dust flies.
 * Under a second to the thud, which is also when the number on the button
 * goes up and its ring plays (`onLand`).
 *
 * CartContext starts it, only once the server has taken the piece. The girl
 * (Mascot/Stage), when she is switched on, catches and throws it instead.
 */
export default function CartDrop() {
    const { thrown, setThrown, land } = useCart();
    if (!thrown) return null;
    return <Drop key={thrown.id} piece={thrown} onLand={land} onDone={() => setThrown((t) => (t?.id === thrown.id ? null : t))} />;
}

const SIZE = 92;        // the photo, px
const RISE = 240;       // coming up
const HANG = 110;       // the breath before it goes
const DUST = [[-62, -16], [-50, -36], [-34, -52], [-13, -60], [16, -62], [36, -50], [52, -34], [64, -14]];

/** The cart button on the screen: the bottom bar's on a phone, else the floating bag, else the header's. */
function cartButton() {
    return [...document.querySelectorAll('[data-cart-icon]')].filter((el) => {
        const r = el.getBoundingClientRect();
        return r.width > 0 && r.bottom > 0 && r.top < window.innerHeight;
    }).pop();
}

function Drop({ piece, onLand, onDone }) {
    const photo = useRef(null);
    const shadow = useRef(null);
    const dust = useRef(null);
    const note = useRef(null);
    const live = useRef({ onLand, onDone });
    live.current = { onLand, onDone };

    useLayoutEffect(() => {
        const timers = [];
        const running = [];
        const after = (ms, fn) => timers.push(setTimeout(fn, ms));
        const move = (el, frames, options) => {
            const a = el.animate(frames, { fill: 'both', ...options });
            running.push(a);
            return a;
        };
        const stop = () => {
            timers.forEach(clearTimeout);
            running.forEach((a) => { a.onfinish = null; a.cancel(); });
        };

        const button = cartButton();
        // The fuller the bag already is, the more the button and its bar give.
        const heft = Math.min(1, ((piece.before || 0) + 1) / HEAVIEST);
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches || !photo.current.animate;
        if (still || !button) {
            live.current.onLand();
            after(2200, () => live.current.onDone());
            return stop;
        }

        const box = button.getBoundingClientRect();
        const to = { x: box.left + box.width / 2, y: box.top + box.height / 2 };
        const at = (x, y, extra = '') => `translate3d(${x - SIZE / 2}px,${y - SIZE / 2}px,0)${extra}`;
        const end = Math.min(0.5, (box.width * 0.86) / SIZE);
        const below = to.y > window.innerHeight / 2;
        let fall;

        if (below) {
            // Straight down, faster all the way, as a heavy thing falls.
            // (A button by the edge of a wide screen: from just inside it.)
            const from = { x: Math.min(to.x, window.innerWidth - SIZE / 2 - 14), y: Math.max(SIZE, to.y - Math.min(430, window.innerHeight * 0.52)) };
            fall = Math.round(300 + (to.y - from.y) * 0.3);
            move(photo.current, [
                { opacity: 0, transform: at(from.x, from.y + 26, ' rotate(-10deg) scale(.5)') },
                { opacity: 1, transform: at(from.x, from.y - 10, ' rotate(-6deg) scale(1.06)'), offset: 0.7 },
                { opacity: 1, transform: at(from.x, from.y, ' rotate(-5deg) scale(1)') },
            ], { duration: RISE, easing: 'ease-out' });
            after(RISE + HANG, () => {
                move(photo.current, Array.from({ length: 13 }, (_, i) => {
                    const t = i / 12;
                    const size = 1 - (1 - end) * t ** 3;
                    // Drawn out a little by its own speed.
                    return { opacity: 1, transform: at(from.x + (to.x - from.x) * t, from.y + (to.y - from.y) * t * t, ` rotate(${-5 + 13 * t}deg) scale(${size * (1 - 0.1 * t)},${size * (1 + 0.14 * t)})`) };
                }), { duration: fall, easing: 'linear' });
                // Its shadow gathers on the button as it comes.
                move(shadow.current, [
                    { opacity: 0, transform: `translate3d(${to.x - 40}px,${box.top - 3}px,0) scale(1.7,1)` },
                    { opacity: 0.4, transform: `translate3d(${to.x - 40}px,${box.top - 3}px,0) scale(.6,1)` },
                ], { duration: fall, easing: 'ease-in' });
            });
        } else {
            // The header's cart: nothing to fall from up there, so it is
            // tossed up from under it and drops in.
            const from = { x: to.x - 90, y: to.y + 190 };
            const up = 0.68;
            const top = to.y - 14;
            fall = 560;
            move(photo.current, [
                { opacity: 0, transform: at(from.x, from.y + 26, ' rotate(-10deg) scale(.5)') },
                { opacity: 1, transform: at(from.x, from.y, ' rotate(-6deg) scale(1)') },
            ], { duration: RISE, easing: 'cubic-bezier(.22,1,.36,1)' });
            after(RISE + HANG, () => move(photo.current, Array.from({ length: 17 }, (_, i) => {
                const t = i / 16;
                const y = t < up ? from.y + (top - from.y) * (1 - (1 - t / up) ** 2) : top + (to.y - top) * ((t - up) / (1 - up)) ** 2;
                return { opacity: 1, transform: at(from.x + (to.x - from.x) * t, y, ` rotate(${-6 + 18 * t}deg) scale(${1 - (1 - end) * t})`) };
            }), { duration: fall, easing: 'linear' }));
        }

        // The thud.
        after(RISE + HANG + fall, () => {
            live.current.onLand();
            shadow.current.style.display = 'none';
            const size = end;
            move(photo.current, [
                { opacity: 1, transform: at(to.x, to.y, ` rotate(8deg) scale(${size})`) },
                { opacity: 1, transform: at(to.x, to.y + 9, ` rotate(4deg) scale(${size * 1.3},${size * 0.55})`), offset: 0.45 },
                { opacity: 0, transform: at(to.x, to.y + 12, ` rotate(0deg) scale(${size * 0.7},${size * 0.3})`) },
            ], { duration: 170, easing: 'ease-out' });
            move(button, [
                { transform: 'none' },
                { transform: `translateY(${6 + 5 * heft}px) scale(1.3,.66)`, offset: 0.16, easing: 'cubic-bezier(.3,0,.3,1)' },
                { transform: 'translateY(-9px) scale(.88,1.16)', offset: 0.42 },
                { transform: 'translateY(3px) scale(1.09,.93)', offset: 0.64 },
                { transform: 'translateY(-1px) scale(.98,1.02)', offset: 0.83 },
                { transform: 'none' },
            ], { duration: 620, easing: 'ease-out', fill: 'none' });
            // The bar it hangs on gives under the weight; never upwards, which
            // would show the page under it.
            const bar = below && button.closest('nav');
            if (bar) {
                move(bar, [
                    { transform: 'none' }, { transform: `translateY(${4 + 7 * heft}px)`, offset: 0.2 }, { transform: 'none', offset: 0.5 }, { transform: 'translateY(2px)', offset: 0.72 }, { transform: 'none' },
                ], { duration: 320 + 200 * heft, easing: 'ease-out', fill: 'none' });
            }
            [...dust.current.children].forEach((el, i) => {
                const [dx, dy] = DUST[i];
                const y = below ? box.top + 6 : box.bottom - 6;
                const start = `translate3d(${to.x + dx * 0.4}px,${y}px,0)`;
                move(el, [
                    { opacity: 0.95, transform: `${start} scale(.6)` },
                    { opacity: 0.9, transform: `translate3d(${to.x + dx}px,${y + (below ? dy : -dy)}px,0) scale(1)`, offset: 0.5 },
                    { opacity: 0, transform: `translate3d(${to.x + dx * 1.3}px,${y + (below ? dy * 0.55 : -dy * 1.4)}px,0) scale(.3)` },
                ], { duration: 520, easing: 'cubic-bezier(.15,.8,.4,1)' });
            });
        });
        after(RISE + HANG + fall + 1500, () => { move(note.current, [{ opacity: 1 }, { opacity: 0 }], { duration: 220 }).onfinish = () => live.current.onDone(); });

        return stop;
    }, []);

    // A tab left in the background stops its animations: never leave this up.
    useEffect(() => {
        const t = setTimeout(() => live.current.onDone(), 6000);
        return () => clearTimeout(t);
    }, []);

    return (
        <div className="pointer-events-none fixed inset-0 z-[85] overflow-hidden">
            {/* What was added, in words: under the header, clear of the fall. */}
            <div className="absolute inset-x-3 top-[calc(env(safe-area-inset-top)+4.75rem)] flex justify-center md:justify-end md:pr-3 lg:top-[5.5rem]">
                <p ref={note} role="status" className="nc-fade flex max-w-full items-center gap-2 rounded-full border border-line/70 bg-white/95 py-2 pl-3 pr-4 text-[13px] text-navy shadow-[0_16px_40px_-20px_rgb(23_40_61/0.6)]">
                    <svg aria-hidden="true" viewBox="0 0 20 20" className="h-[18px] w-[18px] shrink-0"><circle cx="10" cy="10" r="10" fill="var(--sun-from)" /><path d="M5.800 10.300l2.900 2.900 5.500-6" fill="none" stroke="#17283d" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" /></svg>
                    <span className="shrink-0 font-semibold">Added to your cart</span>
                    <span className="truncate text-soft">{piece.name}</span>
                </p>
            </div>
            <span ref={shadow} aria-hidden="true" className="absolute left-0 top-0 h-2.5 w-20 rounded-full bg-navy opacity-0 blur-[3px]" />
            <span ref={photo} aria-hidden="true" className="absolute left-0 top-0 block overflow-hidden rounded-[24px] bg-sand opacity-0 shadow-[0_18px_34px_-14px_rgb(23_40_61/0.65)] ring-[3px] ring-white will-change-transform" style={{ width: SIZE, height: SIZE }}>
                {piece.image && <img src={piece.image} alt="" className="h-full w-full object-cover" />}
            </span>
            <span ref={dust} aria-hidden="true">
                {DUST.map((d, i) => <i key={i} className="absolute -left-[5px] -top-[5px] block h-2.5 w-2.5 rounded-full opacity-0" style={{ background: i % 2 ? 'var(--sun-from)' : '#c9b99c' }} />)}
            </span>
        </div>
    );
}
