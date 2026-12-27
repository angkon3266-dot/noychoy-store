import { useEffect, useLayoutEffect, useRef } from 'react';
import { useCart } from '../CartContext';

/**
 * A piece going into the cart (owner, 27 Dec 2026: "a small window at the top
 * right will show an animation that something just thrown in a bag and that
 * will travel to the cart icon and will start the cart animation").
 *
 * The photo drops into a bag in a small card, the bag flies to the cart button
 * she can see, and landing there sets off that button's ring (`landed`).
 * CartContext starts it, only once the server has taken the piece.
 */
export default function BagThrow() {
    const { thrown, setThrown, land } = useCart();
    if (!thrown) return null;
    return <Throw key={thrown.id} piece={thrown} onLand={land} onDone={() => setThrown((t) => (t?.id === thrown.id ? null : t))} />;
}

/** The cart button on the screen: the bottom bar's on a phone, else the floating bag, else the header's. */
function cartButton() {
    return [...document.querySelectorAll('[data-cart-icon]')].filter((el) => {
        const r = el.getBoundingClientRect();
        return r.width > 0 && r.bottom > 0 && r.top < window.innerHeight;
    }).pop();
}

function Throw({ piece, onLand, onDone }) {
    const card = useRef(null);
    const bag = useRef(null);
    const photo = useRef(null);
    const sack = useRef(null);
    const live = useRef({ onLand, onDone });
    live.current = { onLand, onDone };

    useLayoutEffect(() => {
        const timers = [];
        const after = (ms, fn) => timers.push(setTimeout(fn, ms));
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !bag.current.animate) {
            live.current.onLand();
            after(2200, () => live.current.onDone());
            return () => timers.forEach(clearTimeout);
        }

        const move = (el, frames, options) => el.animate(frames, { fill: 'both', ...options });
        const running = [
            move(card.current, [{ opacity: 0, transform: 'translate3d(28px,0,0) scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.22,1,.36,1)' }),
            // Up out of nowhere, over the rim, and down behind the front of the bag.
            move(photo.current, [
                { opacity: 0, transform: 'translate3d(-46px,-34px,0) rotate(-24deg) scale(.7)', offset: 0 },
                { opacity: 1, transform: 'translate3d(-22px,-52px,0) rotate(-10deg) scale(1)', offset: 0.35, easing: 'cubic-bezier(.5,0,.8,.5)' },
                { opacity: 1, transform: 'translate3d(0,-26px,0) rotate(4deg) scale(.86)', offset: 0.65, easing: 'cubic-bezier(.4,0,1,1)' },
                { opacity: 1, transform: 'translate3d(0,14px,0) rotate(8deg) scale(.5)', offset: 1 },
            ], { duration: 880, delay: 180, easing: 'cubic-bezier(.2,.7,.3,1)' }),
            // The bag takes the weight.
            move(sack.current, [
                { transform: 'none' }, { transform: 'scale(1.14,.86)', offset: 0.3 }, { transform: 'scale(.94,1.08)', offset: 0.62 }, { transform: 'none' },
            ], { duration: 380, delay: 1010, easing: 'ease-out' }),
        ];

        after(1560, () => {
            const from = bag.current.getBoundingClientRect();
            const to = cartButton()?.getBoundingClientRect();
            running.push(move(card.current, [{ opacity: 1 }, { opacity: 0 }], { duration: 260, easing: 'ease-out' }));
            if (!to) {
                live.current.onLand();
                running.push(move(bag.current, [{ opacity: 1 }, { opacity: 0 }], { duration: 200 }));
                after(280, () => live.current.onDone());
                return;
            }
            // A curve, not a straight line: out to the side, then into the button.
            const dx = to.left + to.width / 2 - from.left - from.width / 2;
            const dy = to.top + to.height / 2 - from.top - from.height / 2;
            const bend = { x: dx * 0.12, y: dy * 0.62 - 30 };
            const frames = Array.from({ length: 13 }, (_, i) => {
                const t = i / 12;
                const x = 2 * (1 - t) * t * bend.x + t * t * dx;
                const y = 2 * (1 - t) * t * bend.y + t * t * dy;
                return { opacity: t > 0.92 ? 0.4 : 1, transform: `translate3d(${x}px,${y}px,0) scale(${1 - 0.62 * t}) rotate(${Math.sin(t * Math.PI) * -12}deg)` };
            });
            const flight = move(bag.current, frames, { duration: 700, easing: 'cubic-bezier(.45,.05,.35,1)' });
            running.push(flight);
            flight.onfinish = () => { live.current.onLand(); live.current.onDone(); };
        });

        return () => {
            timers.forEach(clearTimeout);
            running.forEach((a) => { a.onfinish = null; a.cancel(); });
        };
    }, []);

    // A tab left in the background stops its animations: never leave this up.
    useEffect(() => {
        const t = setTimeout(() => live.current.onDone(), 6000);
        return () => clearTimeout(t);
    }, []);

    return (
        <div className="pointer-events-none fixed right-3 top-[calc(env(safe-area-inset-top)+4.75rem)] z-[85] w-[min(18.5rem,calc(100vw-1.5rem))] md:right-6 lg:top-[5.5rem]">
            <div ref={card} role="status" className="flex min-h-[92px] items-center rounded-[22px] border border-line/70 bg-white/95 py-3 pl-[100px] pr-4 shadow-[0_24px_60px_-24px_rgb(23_40_61/0.5)] backdrop-blur">
                <div className="min-w-0">
                    <p className="text-[14px] font-semibold text-navy">Added to your cart</p>
                    <p className="mt-0.5 truncate text-[12.5px] text-soft">{piece.name}</p>
                </div>
            </div>
            <div ref={bag} aria-hidden="true" className="absolute left-4 top-1/2 -mt-[34px] h-[68px] w-[68px] will-change-transform">
                <div ref={sack} className="absolute inset-0 origin-bottom">
                    <svg viewBox="0 0 68 68" className="absolute inset-0 h-full w-full">
                        <path d="M22 27v-7a12 12 0 0 1 24 0v7" fill="none" stroke="var(--sun-from)" strokeWidth="3" strokeLinecap="round" />
                        <path d="M12 26h44l-2 8H14z" fill="#0e1b2b" />
                    </svg>
                    <span ref={photo} className="absolute left-[14px] top-[14px] block h-10 w-10 overflow-hidden rounded-xl bg-sand shadow-md ring-2 ring-white">
                        {piece.image && <img src={piece.image} alt="" className="h-full w-full object-cover" />}
                    </span>
                    <svg viewBox="0 0 68 68" className="absolute inset-0 h-full w-full">
                        <path d="M11 28h46l3 29a6 6 0 0 1-6 6.500H14A6 6 0 0 1 8 57z" fill="#17283d" />
                        <path d="M11 28h46l.5 4.500h-47z" fill="#22364f" />
                        <path d="M28 44l4.500 4.500 8-9" fill="none" stroke="var(--sun-from)" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                </div>
            </div>
        </div>
    );
}
