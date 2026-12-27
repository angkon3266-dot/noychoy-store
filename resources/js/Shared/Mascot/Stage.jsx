import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { usePage } from '@inertiajs/react';
import { useCart } from '../CartContext';
import { useMobileNav } from '../Chrome/MobileDrawer';
import { Boy, Girl, MOODS } from './Figures';
import './mascot.css';

/**
 * The girl on the edge of the shop (owner, 27 Dec 2026: "at the top right
 * side, add an animated girl figure who will start at right top edge with a
 * hat and saree looking at the customer waving … do a full character build").
 *
 * She comes at key moments only, and between them she is not on the page:
 *
 *   first page of a visit   waves from the top right in her hat and saree,
 *                           anchors the cloth to the top edge, slides down it
 *                           and lands in a gown, then sits on the bottom bar
 *   every so often          one trick: vanish at the top and reappear at the
 *                           bottom ("Magic!!"), sit on the bottom icons making
 *                           faces, lie down and cross underneath them, a walk
 *                           along the edge, a peek round the side
 *   a product page          after a pause, points at Buy now; later holds up
 *                           a mirror as if trying the piece on
 *   a piece lands in cart   claps beside the cart; a reward unlocked gets a
 *                           jump and confetti
 *   nobody touches a thing  yawns, sits and dozes off; any touch wakes her
 *   a cart left alone       peeks out with pleading eyes and points at it
 *   an order placed         dances inside the cart button
 *
 * She cannot be pressed and does not follow the page: the stage is fixed and
 * pointer-events: none throughout (owner: "she can't be pressed. she will move
 * freely regardless of where the page goes or if she is touched"). She keeps
 * off the checkout, stays out of the way of any open drawer or pop-up, and is
 * not drawn at all for a shopper who asked their phone for less motion.
 *
 * ?mascot=gallery shows every mood and pose on one page, for the owner.
 */

const SAY = {
    hi: ['Hi!', 'হাই!'],
    tada: ['Ta-da!', 'টা-ডা!'],
    magic: ['Magic!!', 'Magic!!'],
    buy: ['Love this one!', 'এটা দারুণ!'],
    pretty: ['So pretty!', 'কী সুন্দর!'],
    yay: ['Yay!', 'ইয়ে!'],
    reward: ['Reward unlocked!', 'রিওয়ার্ড আনলক!'],
    freeDelivery: ['Free delivery!', 'ফ্রি ডেলিভারি!'],
    forgot: ['Your cart misses you…', 'কার্টটা ভুলে যেও না…'],
    oops: ['Oh! Hello!', 'ওহ! হ্যালো!'],
    thanks: ['Thank you!', 'ধন্যবাদ!'],
};

class Stop extends Error {}

const rand = (a, b) => a + Math.random() * (b - a);
const pick = (list) => list[Math.floor(Math.random() * list.length)];
const visible = (el) => {
    if (!el) return null;
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight ? r : null;
};

/** What this visit has already seen, so a new page does not start the show again. */
const seen = {
    get: (k) => { try { return Number(sessionStorage.getItem(`nc_m_${k}`) || 0); } catch (e) { return 0; } },
    bump: (k) => { try { sessionStorage.setItem(`nc_m_${k}`, String(seen.get(k) + 1)); } catch (e) { /* private mode */ } },
    reset: (k) => { try { sessionStorage.removeItem(`nc_m_${k}`); } catch (e) { /* private mode */ } },
};

export default function Stage() {
    const { props, component, url } = usePage();
    const cart = useCart();
    const nav = useMobileNav();
    const lang = props.chrome?.lang === 'bn' ? 1 : 0;

    if (typeof window !== 'undefined' && /[?&]mascot=gallery/.test(window.location.search)) return <Gallery />;

    return <Director key="girl" component={component} url={url} cart={cart} menuOpen={nav.open} lang={lang} />;
}

function Director({ component, url, cart, menuOpen, lang }) {
    const stage = useRef(null);
    const actor = useRef(null);
    const [look, setLook] = useState({ pose: 'idle', face: 'happy', outfit: 'saree', flip: false, point: 58 });
    const [size, setSize] = useState(76);
    const [said, setSaid] = useState(null);       // { text, x, y }
    const [zzz, setZzz] = useState(null);         // { x, y }
    const [under, setUnder] = useState(null);     // the bottom bar's slot she crosses in, lying down
    const [inCart, setInCart] = useState(null);   // { x, y } over the cart button after an order

    // Everything the scenes read while they run, kept current without
    // restarting them.
    const live = useRef({});
    live.current = { component, cart, menuOpen, lang };
    const S = useRef({ pos: { x: 0, y: 0 }, token: null, rank: -1, anims: new Set(), bits: new Set(), touched: Date.now(), since: Date.now(), tricks: 0, last: '' }).current;

    // ── The stage's own tools ───────────────────────────────────────────
    const tools = useRef(null);
    if (!tools.current) {
        const tr = (p, extra = '') => `translate3d(${Math.round(p.x)}px,${Math.round(p.y)}px,0)${extra}`;
        const h = () => S.size * 1.25;
        const T = {
            w: () => S.size, h,
            /** The top of whatever is fixed along the bottom: her floor. */
            floor() {
                let top = window.innerHeight - 4;
                document.querySelectorAll('[data-mascot-floor]').forEach((el) => {
                    const r = visible(el);
                    if (r && r.top > window.innerHeight * 0.45 && getComputedStyle(el).opacity !== '0') top = Math.min(top, r.top);
                });
                return top;
            },
            standY: () => T.floor() - h() * 0.955,
            sitY: () => T.floor() - h() * 0.9,
            topY() {
                const r = visible(document.querySelector('header'));
                return Math.max(10, (r && r.bottom < 220 ? r.bottom : 0) + 8);
            },
            rightX: () => window.innerWidth - S.size - 6,
            /** A bottom-bar icon to sit above, or a spot near the right. */
            seatX() {
                const spots = [...document.querySelectorAll('nav[aria-label="Quick links"] > div > *')].map(visible).filter(Boolean);
                // Not the cart in the middle: that one is hers to point at.
                const r = spots.length >= 5 ? pick([spots[0], spots[1], spots[3], spots[4]]) : null;
                return r ? r.left + r.width / 2 - S.size / 2 : Math.max(8, window.innerWidth - S.size - rand(40, 220));
            },
            cartButton: () => [...document.querySelectorAll('[data-cart-icon]')].map(visible).filter(Boolean).pop() || null,
            /** A drawer, a pop-up or the menu is open, or the tab is not looked at. */
            busy() {
                const L = live.current;
                if (document.hidden || L.menuOpen || L.cart.drawer) return true;
                return [...document.querySelectorAll('[aria-modal="true"]')].some((el) => {
                    const r = el.getBoundingClientRect();
                    const cs = getComputedStyle(el);
                    return r.width > 0 && cs.visibility !== 'hidden' && cs.opacity !== '0' && cs.pointerEvents !== 'none';
                });
            },
            set: (next) => setLook((was) => ({ ...was, ...next })),
            place(x, y) { S.pos = { x, y }; actor.current.style.transform = tr(S.pos); },
            show(ms = 160) { return T.fade(1, ms); },
            hide(ms = 160) { return T.fade(0, ms); },
            fade(to, ms) {
                const el = actor.current;
                const from = Number(el.style.opacity || 0);
                el.style.opacity = to;
                return T.run(el.animate([{ opacity: from }, { opacity: to }], { duration: ms, easing: 'ease-out' }));
            },
            run(anim) {
                S.anims.add(anim);
                return new Promise((done) => {
                    const end = () => { S.anims.delete(anim); done(); };
                    anim.onfinish = end; anim.oncancel = end;
                });
            },
            /** Move her there. `lift` makes it a hop of that height. */
            async glide(x, y, ms, { easing = 'cubic-bezier(.4,0,.2,1)', lift = 0 } = {}) {
                const from = S.pos;
                const frames = lift
                    ? [{ transform: tr(from) }, { transform: tr({ x: (from.x + x) / 2, y: Math.min(from.y, y) - lift }), easing: 'cubic-bezier(.3,0,.7,1)' }, { transform: tr({ x, y }) }]
                    : [{ transform: tr(from) }, { transform: tr({ x, y }) }];
                S.pos = { x, y };
                actor.current.style.transform = tr(S.pos);
                await T.run(actor.current.animate(frames, { duration: ms, easing: lift ? 'cubic-bezier(.2,.6,.4,1)' : easing }));
            },
            /** A squash as she lands. */
            land: () => T.run(actor.current.animate(
                [{ transform: tr(S.pos, ' scale(1.14,.84)'), transformOrigin: '50% 100%' }, { transform: tr(S.pos, ' scale(.95,1.06)'), transformOrigin: '50% 100%' }, { transform: tr(S.pos), transformOrigin: '50% 100%' }],
                { duration: 300, easing: 'ease-out' },
            )),
            wait: (ms) => new Promise((done) => { S.release = done; S.timer = setTimeout(done, ms); }),
            say(key, ms = 1700) {
                const text = (SAY[key] || [key, key])[live.current.lang];
                setSaid({ text, x: S.pos.x + S.size / 2, y: S.pos.y });
                clearTimeout(S.sayTimer);
                S.sayTimer = setTimeout(() => setSaid(null), ms);
            },
            /** Something small added to the stage for a moment: a sparkle, a strip of cloth. */
            bit(className, style = {}) {
                const el = document.createElement('i');
                el.className = `nc-bit ${className}`;
                Object.assign(el.style, style);
                stage.current.appendChild(el);
                S.bits.add(el);
                return el;
            },
            drop(el) { S.bits.delete(el); el.remove(); },
            /** A burst of twinkles: how she appears and disappears. */
            poof(x = S.pos.x + S.size / 2, y = S.pos.y + h() / 2, n = 9, colours = ['#fbd77c', '#f38b18', '#fff', '#ffd1e0']) {
                for (let i = 0; i < n; i += 1) {
                    const a = (Math.PI * 2 * i) / n + rand(-0.3, 0.3);
                    const d = rand(22, 46);
                    const s = rand(7, 13);
                    const el = T.bit('', { width: `${s}px`, height: `${s}px`, background: colours[i % colours.length], clipPath: 'polygon(50% 0,61% 39%,100% 50%,61% 61%,50% 100%,39% 61%,0 50%,39% 39%)' });
                    T.run(el.animate(
                        [{ transform: `translate(${x - s / 2}px,${y - s / 2}px) scale(.2)`, opacity: 1 }, { transform: `translate(${x - s / 2 + Math.cos(a) * d}px,${y - s / 2 + Math.sin(a) * d}px) scale(1) rotate(${rand(-90, 90)}deg)`, opacity: 0 }],
                        { duration: rand(420, 640), easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
            confetti(x = S.pos.x + S.size / 2, y = S.pos.y + 10, n = 22) {
                const colours = ['#f38b18', '#fbd77c', '#17283d', '#e8425a', '#3fa7a0', '#fff'];
                for (let i = 0; i < n; i += 1) {
                    const dx = rand(-90, 90);
                    const up = rand(50, 130);
                    const el = T.bit('', { width: '6px', height: '10px', borderRadius: '2px', background: colours[i % colours.length] });
                    T.run(el.animate(
                        [
                            { transform: `translate(${x}px,${y}px) rotate(0)`, opacity: 1 },
                            { transform: `translate(${x + dx * 0.7}px,${y - up}px) rotate(${rand(-200, 200)}deg)`, opacity: 1, offset: 0.4, easing: 'cubic-bezier(.4,0,.9,.6)' },
                            { transform: `translate(${x + dx}px,${y + rand(40, 110)}px) rotate(${rand(-520, 520)}deg)`, opacity: 0 },
                        ],
                        { duration: rand(1100, 1700), easing: 'cubic-bezier(.1,.7,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
        };
        tools.current = T;
    }
    const T = tools.current;

    /**
     * Play one scene. A scene of the same or higher rank takes over from the
     * one running; a lesser one is dropped. Every `await` in a scene goes
     * through `go`, which stops it the moment it is cancelled.
     */
    const play = (name, rank, scene) => {
        if (!actor.current || (S.token && rank < S.rank)) return false;
        stop();
        const token = { off: false, name };
        S.token = token; S.rank = rank; S.last = name;
        const go = async (promise) => {
            const value = await promise;
            if (token.off) throw new Stop();
            return value;
        };
        const tidy = () => {
            clearTimeout(S.timer); clearTimeout(S.sayTimer);
            S.anims.forEach((a) => a.cancel()); S.anims.clear();
            S.bits.forEach((el) => el.remove()); S.bits.clear();
            setSaid(null); setZzz(null); setUnder(null);
        };
        (async () => {
            try {
                tidy();
                actor.current.style.opacity = 0;
                await scene(go, token);
                if (!token.off) await T.hide(200);
            } catch (e) {
                if (!(e instanceof Stop)) throw e;
            } finally {
                if (S.token === token) {
                    tidy();
                    if (actor.current) actor.current.style.opacity = 0;
                    S.token = null; S.rank = -1; S.since = Date.now();
                }
            }
        })();
        return true;
    };
    // Whatever the scene is waiting on is let go, so it ends at once and tidies up.
    const stop = () => {
        const token = S.token;
        if (!token) return;
        token.off = true;
        clearTimeout(S.timer);
        S.release?.();
        token.wake?.();
        S.anims.forEach((a) => a.cancel());
    };

    // ── The scenes ──────────────────────────────────────────────────────
    const scenes = {
        /** Hello from the top right, down the saree, into the gown. */
        intro: () => play('intro', 2, async (go) => {
            const y = T.topY();
            T.set({ outfit: 'saree', pose: 'walk', face: 'happy', flip: false });
            T.place(window.innerWidth + 8, y);
            await go(T.show(1));
            await go(T.glide(T.rightX(), y, 620, { easing: 'cubic-bezier(.2,.8,.3,1)' }));
            T.set({ pose: 'wave', face: 'joy' });
            T.say('hi', 1900);
            await go(T.wait(2300));
            T.set({ pose: 'idle', face: 'wink' });
            await go(T.wait(650));

            // The loose end of her saree goes up to the top edge and holds.
            const grip = { x: S.pos.x + S.size * 0.758 - 6.5, y: S.pos.y + T.h() * 0.41 };
            const cloth = T.bit('nc-cloth', { left: `${grip.x}px`, height: `${grip.y}px` });
            T.set({ pose: 'slide', face: 'wow' });
            await go(T.run(cloth.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 300, easing: 'cubic-bezier(.3,1.4,.5,1)' })));
            await go(T.wait(260));
            T.set({ face: 'joy' });
            const to = T.standY();
            const ms = Math.max(900, Math.min(1700, (to - S.pos.y) * 2.1));
            const down = cloth.animate([{ height: `${grip.y}px` }, { height: `${to + T.h() * 0.41}px` }], { duration: ms, easing: 'cubic-bezier(.45,0,.55,1)', fill: 'forwards' });
            T.run(down);
            await go(T.glide(S.pos.x, to, ms, { easing: 'cubic-bezier(.45,0,.55,1)' }));

            // She lets go, the cloth falls away, and she is in her gown.
            T.poof();
            T.set({ outfit: 'gown', pose: 'idle', face: 'joy' });
            T.run(cloth.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(60px) scaleX(.4)' }], { duration: 520, easing: 'ease-in', fill: 'forwards' })).then(() => T.drop(cloth));
            await go(T.land());
            T.set({ pose: 'twirl', face: 'proud' });
            T.say('tada', 1500);
            await go(T.wait(1800));
            await go(scenes.settle(go));
        }),

        /** Hop to a seat on the bottom bar, pull a few faces, wave and go. */
        settle: async (go, faces = ['cheeky', 'wow', 'wink', 'shy']) => {
            T.set({ pose: 'idle', face: 'happy' });
            await go(T.glide(T.seatX(), T.sitY(), 520, { lift: 46 }));
            T.set({ pose: 'sit' });
            await go(T.land());
            for (const face of faces) {
                T.set({ face });
                await go(T.wait(880));
            }
            T.set({ pose: 'wave', face: 'happy' });
            await go(T.wait(1100));
            T.set({ pose: 'sit' });
            await go(Promise.all([T.glide(S.pos.x, S.pos.y + 26, 320, { easing: 'ease-in' }), T.hide(300)]));
        },

        /** Gone from the top, back at the bottom: "Magic!!" */
        magic: () => play('magic', 1, async (go) => {
            T.set({ outfit: 'gown', pose: 'wave', face: 'cheeky', flip: false });
            T.place(T.rightX(), T.topY());
            T.poof();
            await go(T.show(140));
            await go(T.wait(1250));
            T.set({ pose: 'cheer', face: 'wink' });
            await go(T.wait(560));
            T.poof();
            await go(T.hide(120));
            await go(T.wait(520));
            T.place(T.seatX(), T.standY());
            T.poof();
            T.set({ pose: 'cheer', face: 'joy' });
            await go(T.show(140));
            T.say('magic', 1900);
            await go(T.wait(1700));
            T.set({ pose: 'twirl', face: 'proud' });
            await go(T.wait(950));
            T.poof();
        }),

        /** Sitting on the bottom icons, pulling faces. */
        faces: () => play('faces', 1, async (go) => {
            T.set({ outfit: 'gown', pose: 'sit', face: 'happy', flip: false });
            T.place(T.seatX(), T.sitY() + 28);
            await go(Promise.all([T.show(240), T.glide(S.pos.x, T.sitY(), 360, { easing: 'cubic-bezier(.3,1.5,.5,1)' })]));
            for (const face of ['cheeky', 'wow', 'love', 'wink', 'shy', 'joy']) {
                T.set({ face });
                await go(T.wait(820));
            }
            await go(Promise.all([T.glide(S.pos.x, S.pos.y + 26, 300, { easing: 'ease-in' }), T.hide(280)]));
        }),

        /** Down among the icons, and across underneath them lying down. */
        crawl: () => play('crawl', 1, async (go) => {
            const slot = document.querySelector('[data-mascot-under]');
            if (!visible(slot)) return;
            T.set({ outfit: 'gown', pose: 'sit', face: 'cheeky', flip: false });
            T.place(8, T.sitY() + 28);
            await go(Promise.all([T.show(220), T.glide(8, T.sitY(), 340, { easing: 'cubic-bezier(.3,1.5,.5,1)' })]));
            await go(T.wait(900));
            T.set({ face: 'wink' });
            await go(T.wait(500));
            // Down she goes.
            await go(Promise.all([T.glide(8, T.floor() - T.h() * 0.45, 360, { easing: 'ease-in' }), T.hide(320)]));
            setUnder(slot);
            await go(T.wait(4300));
            setUnder(null);
            // Up at the far end, pleased with herself.
            const x = window.innerWidth - S.size - 8;
            T.set({ pose: 'cheer', face: 'joy' });
            T.place(x, T.standY() + 30);
            T.poof(x + S.size / 2, T.floor() - 10, 6);
            await go(Promise.all([T.show(180), T.glide(x, T.standY(), 300, { easing: 'cubic-bezier(.3,1.5,.5,1)' })]));
            await go(T.wait(1300));
            T.set({ pose: 'wave', face: 'happy' });
            await go(T.wait(900));
            await go(Promise.all([T.glide(x, S.pos.y + 30, 300, { easing: 'ease-in' }), T.hide(280)]));
        }),

        /** A walk along the bottom edge and back. */
        walk: () => play('walk', 1, async (go) => {
            const y = T.standY();
            const stopAt = Math.max(12, window.innerWidth * rand(0.3, 0.5) - S.size / 2);
            T.set({ outfit: 'gown', pose: 'walk', face: 'happy', flip: true });
            T.place(window.innerWidth + 6, y);
            await go(T.show(1));
            await go(T.glide(stopAt, y, Math.max(900, (window.innerWidth - stopAt) * 6.5), { easing: 'linear' }));
            T.set({ pose: 'wave', face: 'joy', flip: false });
            await go(T.wait(1300));
            T.set({ pose: 'twirl', face: 'proud' });
            await go(T.wait(900));
            T.set({ pose: 'walk', face: 'happy', flip: false });
            await go(T.glide(window.innerWidth + 6, y, Math.max(900, (window.innerWidth - stopAt) * 6.5), { easing: 'linear' }));
        }),

        /** Half of her round the right-hand edge. */
        peek: () => play('peek', 1, async (go) => {
            const y = Math.max(T.topY() + 40, window.innerHeight * rand(0.3, 0.5));
            T.set({ outfit: 'gown', pose: 'idle', face: 'wow', flip: false });
            T.place(window.innerWidth + 4, y);
            await go(T.show(1));
            await go(T.glide(window.innerWidth - S.size * 0.56, y, 420, { easing: 'cubic-bezier(.3,1.4,.5,1)' }));
            await go(T.wait(800));
            T.set({ face: 'wink', pose: 'wave' });
            await go(T.wait(1300));
            T.set({ face: 'shy', pose: 'idle' });
            await go(T.glide(window.innerWidth + 4, y, 320, { easing: 'ease-in' }));
        }),

        /** On a product page: standing on the Buy now button, pointing at it. */
        nudge: () => {
            const button = [...document.querySelectorAll('[data-buy-cta], .nc-btn-buy')].filter((el) => !el.disabled && !el.closest('[aria-hidden="true"]')).map(visible).filter(Boolean)
                .find((r) => r.top - T.h() > T.topY() - 10 && r.bottom < window.innerHeight);
            if (!button) return false;
            return play('nudge', 2, async (go) => {
                const x = Math.min(button.right - S.size * 0.8, window.innerWidth - S.size - 4);
                const y = button.top - T.h() * 0.955;
                T.set({ outfit: 'gown', pose: 'cheer', face: 'joy', flip: false, point: 62 });
                T.place(x, y + 4);
                T.poof(x + S.size / 2, y + T.h() * 0.6, 7);
                await go(T.show(160));
                await go(T.wait(620));
                T.set({ pose: 'point-l', face: 'wink' });
                T.say('buy', 2300);
                await go(T.wait(1500));
                T.set({ face: 'love' });
                await go(T.wait(1200));
                T.set({ face: 'cheeky' });
                await go(T.wait(700));
                T.poof();
            });
        },

        /** Trying the piece on: a hand mirror and a sparkle. */
        mirror: () => play('mirror', 1, async (go) => {
            const y = T.standY();
            const x = T.rightX() - 6;
            T.set({ outfit: 'gown', pose: 'walk', face: 'happy', flip: true });
            T.place(window.innerWidth + 6, y);
            await go(T.show(1));
            await go(T.glide(x, y, 560, { easing: 'linear' }));
            T.set({ pose: 'mirror', face: 'love', flip: false });
            T.say('pretty', 2200);
            for (let i = 0; i < 3; i += 1) {
                T.poof(x + S.size * rand(0.2, 0.9), y + T.h() * rand(0.15, 0.5), 4, ['#fbd77c', '#fff']);
                await go(T.wait(900));
            }
            T.set({ pose: 'twirl', face: 'proud' });
            await go(T.wait(900));
            T.set({ pose: 'walk', face: 'happy' });
            await go(T.glide(window.innerWidth + 6, y, 560, { easing: 'linear' }));
        }),

        /** A piece has landed in the cart. `reward` when that unlocked something. */
        cheer: (reward) => play('cheer', 3, async (go) => {
            const c = T.cartButton();
            const low = !c || c.top > window.innerHeight / 2;
            // Beside the cart, on the side the delivery boy is not: he throws
            // from its right at the bottom, and from its left under the menu.
            const mid = c ? c.left + c.width / 2 : 0;
            const side = low
                ? (mid - S.size - 34 >= 6 ? mid - S.size - 34 : mid + 100)
                : mid - S.size - 104;
            const x = c ? Math.max(6, Math.min(window.innerWidth - S.size - 6, side)) : T.rightX();
            const y = low ? T.standY() : (c.bottom + 10);
            T.set({ outfit: 'gown', pose: reward ? 'cheer' : 'clap', face: 'joy', flip: false });
            T.place(x, y + (low ? 26 : -10));
            await go(Promise.all([T.show(160), T.glide(x, y, 280, { easing: 'cubic-bezier(.3,1.5,.5,1)' })]));
            if (reward) T.confetti();
            T.say(reward || 'yay', reward ? 2300 : 1300);
            await go(T.wait(reward ? 1500 : 1300));
            if (reward) {
                T.set({ pose: 'twirl', face: 'love' });
                T.confetti();
                await go(T.wait(1200));
            }
            T.set({ pose: 'idle', face: 'wink' });
            await go(T.wait(350));
            await go(Promise.all([T.glide(x, y + (low ? 26 : -10), 260, { easing: 'ease-in' }), T.hide(240)]));
        }),

        /** Nobody has touched anything: a yawn, then asleep on the bar. */
        doze: () => play('doze', 0, async (go, token) => {
            const x = T.seatX();
            T.set({ outfit: 'gown', pose: 'sit', face: 'sleepy', flip: false });
            T.place(x, T.sitY() + 28);
            await go(Promise.all([T.show(260), T.glide(x, T.sitY(), 420, { easing: 'ease-out' })]));
            T.set({ pose: 'yawn' });
            await go(T.wait(2100));
            T.set({ pose: 'sleep', face: 'asleep' });
            setZzz({ x: x + S.size * 0.72, y: S.pos.y + T.h() * 0.16 });
            token.asleep = true;
            // Until somebody moves: wake() below carries on from here.
            await go(new Promise((done) => { token.wake = done; }));
            setZzz(null);
            T.set({ pose: 'cheer', face: 'wow' });
            T.say('oops', 1300);
            await go(T.wait(700));
            T.set({ pose: 'wave', face: 'shy' });
            await go(T.wait(1200));
            await go(Promise.all([T.glide(x, S.pos.y + 26, 300, { easing: 'ease-in' }), T.hide(280)]));
        }),

        /** There are pieces in the cart and she thinks they are being left. */
        forgot: () => play('forgot', 2, async (go) => {
            const c = T.cartButton();
            if (!c) return;
            const low = c.top > window.innerHeight / 2;
            const left = c.left + c.width / 2 > window.innerWidth / 2;
            const x = Math.max(6, Math.min(window.innerWidth - S.size - 6, c.left + c.width / 2 + (left ? -S.size - 18 : 22)));
            const y = low ? T.standY() : c.bottom + 10;
            T.set({ outfit: 'gown', pose: 'idle', face: 'plead', flip: false, point: low ? 52 : 150 });
            T.place(x, y + (low ? 28 : -12));
            await go(Promise.all([T.show(260), T.glide(x, y, 420, { easing: 'ease-out' })]));
            await go(T.wait(500));
            T.set({ pose: left ? 'point-r' : 'point-l' });
            T.say('forgot', 2800);
            await go(T.wait(2600));
            T.set({ pose: 'idle', face: 'sad' });
            await go(T.wait(800));
            await go(Promise.all([T.glide(x, y + (low ? 28 : -12), 320, { easing: 'ease-in' }), T.hide(300)]));
        }),
    };

    // ── When she comes ──────────────────────────────────────────────────
    useLayoutEffect(() => {
        const fit = () => { S.size = window.innerWidth < 768 ? 76 : 98; setSize(S.size); };
        fit();
        window.addEventListener('resize', fit);
        return () => window.removeEventListener('resize', fit);
    }, []);

    // Any touch at all: she is being ignored, not pressed. It only resets
    // the clock she falls asleep by, and wakes her if she has.
    useEffect(() => {
        const touched = () => {
            S.touched = Date.now();
            if (S.token?.asleep && S.token.wake) { S.token.asleep = false; S.token.wake(); }
        };
        const opts = { passive: true, capture: true };
        ['scroll', 'pointerdown', 'pointermove', 'keydown', 'touchstart'].forEach((e) => window.addEventListener(e, touched, opts));
        return () => ['scroll', 'pointerdown', 'pointermove', 'keydown', 'touchstart'].forEach((e) => window.removeEventListener(e, touched, opts));
    }, []);

    // She steps aside for a drawer and for the delivery boy. A hello cut
    // short is one she still owes.
    const yieldStage = () => {
        if (!S.token || S.token.name === 'cheer') return;
        if (S.token.name === 'intro') seen.reset('intro');
        stop();
    };
    useEffect(() => { if (cart.thrown) yieldStage(); }, [cart.thrown]);

    // One heartbeat decides everything that is not a reaction: the hello, the
    // tricks, the nudge on a product, falling asleep, the cart left behind.
    useEffect(() => {
        const page = { at: Date.now(), nudged: false, mirrored: false, tricks: 0 };
        S.page = page;
        if (live.current.cart.count > 0 && !S.cartAt) S.cartAt = Date.now();
        // Scenes pinned to something on the last page go with it.
        if (['nudge', 'mirror', 'forgot'].includes(S.token?.name)) stop();
        setInCart(null);

        let party;
        if (component === 'Confirmation') {
            party = setTimeout(() => {
                const c = T.cartButton();
                if (c) setInCart({ x: c.left + c.width / 2, y: c.top + c.height * 0.62 });
            }, 900);
        }

        const tick = setInterval(() => {
            const L = live.current;
            const now = Date.now();
            // A drawer is open, or the delivery boy has the screen: she waits.
            if (T.busy() || L.cart.thrown) { yieldStage(); S.since = now; return; }
            if (S.token) return;
            const here = now - page.at;
            const quiet = now - S.touched;
            const rested = now - S.since;
            const phone = window.innerWidth < 768;

            // ?mascot=crawl (or any scene's name) plays that one, to look it over.
            const asked = /[?&]mascot=([a-z]+)/.exec(window.location.search)?.[1];
            if (asked && scenes[asked] && asked !== 'settle') {
                if (!page.asked && here > 1200) { page.asked = true; scenes[asked](asked === 'cheer' && /reward/.test(window.location.search) ? 'reward' : undefined); }
                return;
            }
            // The cart and the thank-you page have their own moment: nothing of hers there.
            if (L.component === 'Confirmation' || L.component === 'Cart') return;
            if (!seen.get('intro') && here > 1600) { seen.bump('intro'); scenes.intro(); return; }

            // Not once she has put it in the cart: that is no time to push.
            if (L.component === 'Product' && !page.nudged && !page.added && here > 9000 && quiet > 1800 && quiet < 30000 && seen.get('nudge') < 4) {
                page.nudged = true;
                if (scenes.nudge()) { seen.bump('nudge'); return; }
            }
            if (L.component === 'Product' && !page.mirrored && here > 24000 && rested > 9000 && quiet < 20000 && seen.get('mirror') < 2) {
                page.mirrored = true; seen.bump('mirror'); scenes.mirror(); return;
            }
            if (L.cart.count > 0 && seen.get('forgot') < 2 && rested > 12000 && now - (S.cartAt || now) > 75000 && quiet < 15000) {
                S.cartAt = now + 240000; seen.bump('forgot'); scenes.forgot(); return;
            }
            if (quiet > 45000 && rested > 20000 && seen.get('doze') < 3) { seen.bump('doze'); scenes.doze(); return; }
            if (rested > S.nextTrick && quiet < 25000 && page.tricks < 2 && seen.get('trick') < 9) {
                const all = phone ? ['magic', 'faces', 'crawl', 'walk', 'peek'] : ['magic', 'walk', 'peek', 'magic'];
                const name = pick(all.filter((n) => n !== S.lastTrick));
                S.lastTrick = name; S.nextTrick = rand(52000, 82000);
                page.tricks += 1; seen.bump('trick');
                scenes[name]();
            }
        }, 1000);

        return () => { clearInterval(tick); clearTimeout(party); };
    }, [url, component]);
    if (S.nextTrick === undefined) S.nextTrick = rand(38000, 60000);

    // A piece landed in the cart (the runner threw it in): she claps. If that
    // unlocked free delivery or a reward on the ladder, she celebrates it.
    const unlocked = (cart.gift?.tiers || []).filter((t) => t.unlocked).length;
    const was = useRef({ landed: cart.landed, unlocked, free: cart.freeShipping, count: cart.count });
    useEffect(() => {
        const before = was.current;
        was.current = { landed: cart.landed, unlocked, free: cart.freeShipping, count: cart.count };
        if (cart.count > before.count) { S.cartAt = Date.now(); if (S.page) S.page.added = true; }
        if (cart.count === 0) S.cartAt = null;
        if (cart.landed === before.landed || T.busy()) return;
        const reward = cart.freeShipping && !before.free ? 'freeDelivery' : unlocked > before.unlocked ? 'reward' : null;
        scenes.cheer(reward);
    }, [cart.landed, unlocked, cart.freeShipping, cart.count]);

    // Coming back to a tab with a cart in it, or the mouse heading for the
    // tab bar: the cart left behind.
    useEffect(() => {
        const maybe = () => {
            const L = live.current;
            if (L.cart.count > 0 && !S.token && !T.busy() && seen.get('forgot') < 2 && !['Cart', 'Confirmation'].includes(L.component)) {
                seen.bump('forgot'); S.cartAt = Date.now() + 240000; scenes.forgot();
            }
        };
        const back = () => { if (!document.hidden) setTimeout(maybe, 900); };
        const leaving = (e) => { if (e.clientY <= 0 && !e.relatedTarget) maybe(); };
        document.addEventListener('visibilitychange', back);
        document.documentElement.addEventListener('mouseleave', leaving);
        return () => { document.removeEventListener('visibilitychange', back); document.documentElement.removeEventListener('mouseleave', leaving); stop(); };
    }, []);

    // What she says sits above her head, kept on the screen.
    const bubble = useRef(null);
    useLayoutEffect(() => {
        const el = bubble.current;
        if (!el || !said) return;
        const w = el.offsetWidth;
        const x = Math.max(6, Math.min(window.innerWidth - w - 6, said.x - w / 2));
        const above = said.y - el.offsetHeight - 6 > 4;
        el.style.transform = `translate(${Math.round(x)}px,${Math.round(above ? said.y - el.offsetHeight - 6 : said.y + S.size * 1.25 + 8)}px)`;
        el.style.setProperty('--nc-tail', `${Math.max(12, Math.min(w - 12, said.x - x))}px`);
        if (above) el.removeAttribute('data-below'); else el.setAttribute('data-below', '');
    }, [said]);

    return (
        <>
            <div ref={stage} className="nc-stage" aria-hidden="true">
                <div ref={actor} className={`nc-actor ${look.flip ? 'nc-actor-flip' : ''}`} style={{ '--nc-size': `${size}px`, opacity: 0 }}>
                    <Girl pose={look.pose} face={look.face} outfit={look.outfit} style={{ '--nc-point': `${look.point}deg` }} />
                </div>
                {said && <div ref={bubble} key={said.text} className="nc-say" lang={lang ? 'bn' : 'en'}>{said.text}</div>}
                {zzz && <div className="nc-zzz" style={{ transform: `translate(${zzz.x}px,${zzz.y}px)` }}><i>Z</i><i>z</i><i>z</i></div>}
            </div>
            {under && createPortal(
                <div className="nc-crosser nc-actor-flip"><Girl pose="crawl" face="cheeky" outfit="gown" /></div>,
                under,
            )}
            {inCart && (
                <div className="nc-incart" aria-hidden="true" style={{ left: `${inCart.x - 22}px`, top: `${inCart.y - 55}px` }}>
                    <Girl pose="dance" face="joy" outfit="gown" />
                </div>
            )}
        </>
    );
}

/** ?mascot=gallery: every mood and every pose, to look her over. */
function Gallery() {
    const poses = ['idle', 'wave', 'walk', 'sit', 'sleep', 'yawn', 'slide', 'crawl', 'point-l', 'point-r', 'dance', 'twirl', 'cheer', 'clap', 'thanks', 'mirror'];
    const cell = { display: 'grid', justifyItems: 'center', gap: 4, padding: '10px 4px', font: '600 11px system-ui', color: '#17283d' };
    return (
        <div style={{ position: 'fixed', inset: 0, zIndex: 300, overflow: 'auto', background: '#fcfaf6', padding: 16 }}>
            <p style={{ font: '700 15px system-ui', color: '#17283d' }}>Her moods</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {MOODS.map((m, i) => <div key={m} style={cell}><div style={{ width: 84 }}><Girl face={m} outfit={i % 2 ? 'gown' : 'saree'} /></div>{m}</div>)}
            </div>
            <p style={{ font: '700 15px system-ui', color: '#17283d', marginTop: 12 }}>What she does</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {poses.map((p, i) => <div key={p} style={cell}><div style={{ width: 84, height: 105 }}><Girl pose={p} face={p === 'sleep' ? 'asleep' : p === 'yawn' ? 'sleepy' : 'happy'} outfit={i % 2 ? 'saree' : 'gown'} /></div>{p}</div>)}
            </div>
            <p style={{ font: '700 15px system-ui', color: '#17283d', marginTop: 12 }}>The delivery boy</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {['idle', 'run', 'catch', 'throw', 'cheer', 'dance'].map((p) => <div key={p} style={cell}><div style={{ width: 84, height: 105 }}><Boy pose={p} face={p === 'run' ? 'proud' : 'happy'} /></div>{p}</div>)}
            </div>
        </div>
    );
}
