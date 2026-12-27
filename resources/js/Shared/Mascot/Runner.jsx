import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Boy } from './Figures';
import './mascot.css';

/**
 * A piece on its way into the cart (owner, 27 Dec 2026: "once something is
 * added, it will be thrown at the backpack of a guy and that guy will run
 * through the edge of the screen and throw it at the cart at the bottom").
 *
 * A card at the top right says what was added. The photo drops into the
 * delivery boy's backpack, he runs to the edge of the screen, down it, along
 * the bottom to the cart button she can see, and throws the piece in. Landing
 * there sets off that button's ring (`onLand`), which is also what the girl
 * claps for. About four seconds, and nothing in it can be pressed.
 *
 * CartContext starts it, only once the server has taken the piece.
 */

/** The cart button on the screen: the bottom bar's on a phone, else the floating bag, else the header's. */
function cartButton() {
    return [...document.querySelectorAll('[data-cart-icon]')].filter((el) => {
        const r = el.getBoundingClientRect();
        return r.width > 0 && r.bottom > 0 && r.top < window.innerHeight;
    }).pop();
}

/** The top of whatever is fixed along the bottom: where he runs. */
function floor() {
    let top = window.innerHeight - 4;
    document.querySelectorAll('[data-mascot-floor]').forEach((el) => {
        const r = el.getBoundingClientRect();
        if (r.width > 0 && r.top > window.innerHeight * 0.45 && r.top < window.innerHeight && getComputedStyle(el).opacity !== '0') top = Math.min(top, r.top);
    });
    return top;
}

export default function Runner({ piece, onLand, onDone }) {
    const card = useRef(null);
    const boy = useRef(null);
    const photo = useRef(null);
    const [pose, setPose] = useState('idle');
    const [face, setFace] = useState('happy');
    const live = useRef({ onLand, onDone });
    live.current = { onLand, onDone };

    useLayoutEffect(() => {
        const timers = [];
        const running = [];
        let off = false;
        const wait = (ms) => new Promise((done) => timers.push(setTimeout(done, ms)));
        const move = (el, frames, options) => {
            const a = el.animate(frames, { fill: 'both', ...options });
            running.push(a);
            return new Promise((done) => { a.onfinish = done; a.oncancel = done; });
        };

        const W = 58;                 // the boy, in px
        const H = W * 1.25;
        const at = (x, y, extra = '') => `translate3d(${Math.round(x)}px,${Math.round(y)}px,0)${extra}`;

        (async () => {
            const box = card.current.getBoundingClientRect();
            // He stands on the card's left end.
            let x = box.left + 14;
            let y = box.top + box.height / 2 - H / 2 - 2;
            boy.current.style.transform = at(x, y);
            // His backpack's open top, measured from his own corner.
            const pack = { x: W * 0.66 - 15, y: H * 0.5 - 15 };

            move(card.current, [{ opacity: 0, transform: 'translate3d(28px,0,0) scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.22,1,.36,1)' });
            move(boy.current, [{ opacity: 0, transform: at(x + 26, y) }, { opacity: 1, transform: at(x, y) }], { duration: 280, easing: 'cubic-bezier(.22,1,.36,1)' });

            // The piece: up out of nowhere, over his shoulder, into the pack.
            setPose('catch');
            await move(photo.current, [
                { opacity: 0, transform: at(x + pack.x - 70, y + pack.y - 26, ' rotate(-30deg) scale(.6)'), offset: 0 },
                { opacity: 1, transform: at(x + pack.x - 34, y + pack.y - 58, ' rotate(-12deg) scale(1)'), offset: 0.4, easing: 'cubic-bezier(.5,0,.8,.5)' },
                { opacity: 1, transform: at(x + pack.x, y + pack.y - 26, ' rotate(6deg) scale(.8)'), offset: 0.72, easing: 'cubic-bezier(.4,0,1,1)' },
                { opacity: 0, transform: at(x + pack.x, y + pack.y + 4, ' rotate(10deg) scale(.4)'), offset: 1 },
            ], { duration: 720, delay: 200, easing: 'cubic-bezier(.2,.7,.3,1)' });
            if (off) return;
            setFace('joy');
            await wait(520);
            if (off) return;

            const target = cartButton()?.getBoundingClientRect();
            move(card.current, [{ opacity: 1 }, { opacity: 0 }], { duration: 300, easing: 'ease-out' });
            if (!target) {
                live.current.onLand();
                await move(boy.current, [{ opacity: 1 }, { opacity: 0 }], { duration: 220 });
                live.current.onDone();
                return;
            }

            setPose('run');
            setFace('proud');
            const tx = target.left + target.width / 2;
            const ty = target.top + target.height / 2;
            // Quick enough not to hold her up, slow enough to be watched: about
            // two seconds of running on a phone, never more than 2.6 on a wide screen.
            const far = (window.innerWidth - x) + Math.abs(ty - y) + Math.abs(window.innerWidth - tx);
            const speed = Math.max(0.6, far / 2600);      // px per ms
            const leg = async (nx, ny, extra = '', fromExtra = extra) => {
                const ms = Math.max(140, Math.hypot(nx - x, ny - y) / speed);
                await move(boy.current, [{ transform: at(x, y, fromExtra) }, { transform: at(nx, ny, extra) }], { duration: ms, easing: 'linear' });
                x = nx; y = ny;
            };

            let stand;
            if (ty > window.innerHeight / 2) {
                // To the right-hand edge, down it with his feet on the wall,
                // and along the bottom to the cart.
                const wall = window.innerWidth - W * 0.5 - H * 0.5 + 3;
                const ground = floor() - H * 0.955;
                stand = { x: Math.min(window.innerWidth - W - 4, Math.max(4, tx + (tx < window.innerWidth - 120 ? 34 : -W - 34))), y: ground };
                await leg(window.innerWidth - W - 2, y, ' scaleX(-1)');
                if (off) return;
                await move(boy.current, [{ transform: at(x, y, ' scaleX(-1)') }, { transform: at(wall, y + 14, ' rotate(-90deg)') }], { duration: 150, easing: 'ease-in' });
                x = wall; y += 14;
                await leg(wall, ground - 6, ' rotate(-90deg)');
                if (off) return;
                await move(boy.current, [{ transform: at(x, y, ' rotate(-90deg)') }, { transform: at(window.innerWidth - W - 2, ground) }], { duration: 150, easing: 'ease-out' });
                x = window.innerWidth - W - 2; y = ground;
                await leg(stand.x, ground);
            } else {
                // The header's cart: along under the menu to it.
                stand = { x: Math.min(window.innerWidth - W - 4, Math.max(4, tx - W - 30)), y: Math.max(target.bottom + 6, y) };
                const flip = stand.x > x ? ' scaleX(-1)' : '';
                if (Math.abs(stand.x - x) > 40) await leg(stand.x, stand.y, flip);
            }
            if (off) return;

            // The throw: from his hand, in an arc, into the cart.
            setPose('throw');
            const hand = { x: x + W * 0.3 - 15, y: y + H * 0.36 - 15 };
            const dx = tx - 15 - hand.x;
            const dy = ty - 15 - hand.y;
            const frames = Array.from({ length: 11 }, (_, i) => {
                const t = i / 10;
                const px = hand.x + dx * t;
                const py = hand.y + dy * t - Math.sin(t * Math.PI) * (46 + Math.abs(dx) * 0.18);
                return { opacity: t > 0.93 ? 0.3 : 1, transform: at(px, py, ` rotate(${t * 300}deg) scale(${1 - 0.5 * t})`) };
            });
            await move(photo.current, frames, { duration: 460, easing: 'cubic-bezier(.4,.1,.6,1)' });
            if (off) return;
            live.current.onLand();
            setPose('cheer');
            setFace('joy');
            await wait(620);
            if (off) return;
            await move(boy.current, [{ opacity: 1, transform: at(x, y) }, { opacity: 0, transform: at(x, y + 18) }], { duration: 240, easing: 'ease-in' });
            live.current.onDone();
        })();

        return () => {
            off = true;
            timers.forEach(clearTimeout);
            running.forEach((a) => { a.onfinish = null; a.oncancel = null; a.cancel(); });
        };
    }, []);

    // A tab left in the background stops its animations: never leave this up.
    useEffect(() => {
        const t = setTimeout(() => { live.current.onLand(); live.current.onDone(); }, 9000);
        return () => clearTimeout(t);
    }, []);

    return (
        <div className="nc-runcard inset-0" aria-hidden="false">
            <div className="absolute right-3 top-[calc(env(safe-area-inset-top)+4.75rem)] w-[min(18.5rem,calc(100vw-1.5rem))] md:right-6 lg:top-[5.5rem]">
                <div ref={card} role="status" className="flex min-h-[92px] items-center rounded-[22px] border border-line/70 bg-white/95 py-3 pl-[88px] pr-4 opacity-0 shadow-[0_24px_60px_-24px_rgb(23_40_61/0.5)] backdrop-blur">
                    <div className="min-w-0">
                        <p className="text-[14px] font-semibold text-navy">Added to your cart</p>
                        <p className="mt-0.5 truncate text-[12.5px] text-soft">{piece.name}</p>
                    </div>
                </div>
            </div>
            <div ref={boy} aria-hidden="true" className="absolute left-0 top-0 opacity-0 will-change-transform" style={{ width: 58 }}>
                <Boy pose={pose} face={face} />
            </div>
            <span ref={photo} aria-hidden="true" className="nc-photo opacity-0" style={{ width: 30, height: 30 }}>
                {piece.image && <img src={piece.image} alt="" />}
            </span>
        </div>
    );
}
