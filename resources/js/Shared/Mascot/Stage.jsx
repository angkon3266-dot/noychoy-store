import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { router, usePage } from '@inertiajs/react';
import { useCart } from '../CartContext';
import { useMobileNav } from '../Chrome/MobileDrawer';
import { fetchJson } from '../format';
import { Boy, Girl, MOODS } from './Figures';
import './mascot.css';

/**
 * The girl on the edge of the shop (owner, 27 Dec 2026: "an animated girl
 * figure who will start at right top … do a full character build"; later the
 * same day: "start from the Shop all area … she travels through the edge
 * only, not within the main window, she can travel to the bottom menu items
 * too … don't make her disappear"; 28 Dec: "don't keep her at the cart: she
 * stays at the middle of the right-hand edge, hanging from above and
 * swinging, and when something is added to the cart she catches it and
 * throws it down at the cart").
 *
 * Phones only. She has a home, half-way down the right-hand edge, hanging by
 * one hand from a fine gold chain that comes down from above, and she is
 * always there unless she is on her way somewhere:
 *
 *   first page of a visit   pops up at the Shop all button in her hat and
 *                           saree, waves, hangs the cloth from the top edge,
 *                           slides down it to the middle into a gown, and the
 *                           cloth falls away to leave her on her chain
 *   every other page        comes down on the chain from above
 *   at rest                 swings, kicks her legs, glances about, hums,
 *                           thinks, watches the page go by as it is scrolled
 *   every so often          one outing: rides the chain down to the bottom
 *                           bar to sit on an icon pulling faces, crawl under
 *                           the icons or stroll the bar; rides up to Shop
 *                           all; or a bit of magic. Then back up the chain
 *   a product page          looks up and points at it; later holds up a mirror
 *   a piece is added        it flies to her, she catches it in her free hand
 *                           and hurls it down into the cart button, then
 *                           cheers; a reward unlocked gets confetti
 *   nobody touches a thing  yawns and dozes off on her chain; any touch wakes her
 *   a cart left alone       pleading eyes, and a finger at the cart
 *   a long look, empty bag  her gift: a coin worth ৳50 (Support/MascotGift),
 *                           tossed to the cart, where it circles until the
 *                           first piece goes in and it comes off by itself
 *   an order placed         rides down, jumps into the cart button and dances there
 *   a screen left still     (20 s) asks why, leads the way to the premium
 *                           necklaces, and makes delivery free there
 *   back from the checkout  every time: sets the cart button alight, fireworks
 *                           fill the screen, and delivery is free
 *                           (Support/MascotDelivery). If it was free already
 *                           she shows it all the same
 *
 * She talks like a friend who works in the shop: Banglish, short, teasing,
 * and about what the shopper is actually doing.
 *
 * Where she may be: the header, the right-hand edge of the screen (on her
 * chain), and the bottom bar (in it, on it, under its icons). Never out over
 * the page itself.
 *
 * She cannot be pressed and does not follow the page: the stage is fixed and
 * pointer-events: none throughout. Drawers and pop-ups open over her. She is
 * not drawn at all for a shopper who asked their phone for less motion.
 *
 * ?mascot=gallery shows every mood and pose on one page, for the owner;
 * ?mascot=<scene> plays one scene.
 */

// What she says: [the shop in English (Banglish, as the shop's shoppers write
// it), the shop in Bangla]. Several of a kind means she picks one.
const SAY = {
    hi: [['Hi! Ami achi kintu!', 'Hello hello!', 'Ei je, eshe gecho!'], ['হাই! আমি আছি কিন্তু!', 'এই যে, এসে গেছ!']],
    tada: [['Ta-da!'], ['টা-ডা!']],
    magic: [['Magic!!', 'Jadu!'], ['ম্যাজিক!!', 'জাদু!']],
    buy: [['Eta kintu darun!', 'Eta tomake manabe!', 'Ami hole etai nitam!', 'Love this one!'], ['এটা কিন্তু দারুণ!', 'এটা তোমাকে মানাবে!', 'আমি হলে এটাই নিতাম!']],
    pretty: [['Ish, ki shundor!', 'Amakeo manacche, na?'], ['ইশ, কী সুন্দর!', 'আমাকেও মানাচ্ছে, না?']],
    yay: [['Yay! Darun choice!', 'Wah, ki pochondo!', 'Eita best chilo!'], ['ইয়ে! দারুণ চয়েস!', 'বাহ, কী পছন্দ!']],
    reward: [['Reward unlock hoye gelo!'], ['রিওয়ার্ড আনলক হয়ে গেল!']],
    freeDelivery: [['Delivery free hoye gelo!'], ['ডেলিভারি ফ্রি হয়ে গেল!']],
    forgot: [['Cart ta kintu opekkha korche…', 'Cart ta bhule jeo na, please…'], ['কার্টটা কিন্তু অপেক্ষা করছে…', 'কার্টটা ভুলে যেও না, প্লিজ…']],
    oops: [['Oh! Ghumiye porechilam!', 'Ei! Ami jege achi!'], ['ওহ! ঘুমিয়ে পড়েছিলাম!', 'এই! আমি জেগে আছি!']],
    shopAll: [['Shob kichu ekhane!', 'Ekhane tip dao, shob pabe!'], ['সব কিছু এখানে!']],
    // The owner's own words for these three.
    gift: [['Ei nao {amt} gift, tao kichu kino!'], ['এই নাও {amt} গিফট, তাও কিছু কিনো!']],
    stopped: [['Ki holo, theme gele keno? Darao, premium kichu necklace dekhai!'], ['কী হলো, থেমে গেলে কেন? দাঁড়াও, প্রিমিয়াম কিছু নেকলেস দেখাই!']],
    stoppedStay: [['Ki holo, theme gele keno? Darao, ekta jadu dekhai!'], ['কী হলো, থেমে গেলে কেন? দাঁড়াও, একটা জাদু দেখাই!']],
    come: [['Esho esho!', 'Cholo!'], ['এসো এসো!', 'চলো!']],
    look: [['Dekho dekho, shob premium!', 'Egulo dekhecho? Darun na?'], ['দেখো দেখো, সব প্রিমিয়াম!']],
    back: [['Arey, fire ele je?', 'Ki holo, order korle na?'], ['আরে, ফিরে এলে যে?', 'কী হলো, অর্ডার করলে না?']],
    trick: [['Darao, ekta jadu dekhai…', 'Accha thamo, ekta kichu kori…'], ['দাঁড়াও, একটা জাদু দেখাই…']],
    freeDone: [['Delivery free kore dilam! Ebar order ta kore felo!', 'Nao, delivery charge maaf! Ebar niye nao!'], ['ডেলিভারি ফ্রি করে দিলাম! এবার অর্ডারটা করে ফেলো!']],
    freeKept: [['Delivery kintu free kore rekhechi! Order ta kore felo!', 'Bhule gele? Delivery ekhono free!'], ['ডেলিভারি কিন্তু ফ্রি করে রেখেছি! অর্ডারটা করে ফেলো!']],
    caught: [['Dhorechi!', 'Catch!', 'Eita amar haate!'], ['ধরেছি!', 'ক্যাচ!']],
    bannerTitle: [['Free delivery'], ['ফ্রি ডেলিভারি']],
    bannerSub: [['Delivery free kore dilam!'], ['ডেলিভারি ফ্রি করে দিলাম!']],
    tagFree: [['Free delivery'], ['ফ্রি ডেলিভারি']],
    giftWaiting: [['Tomar {amt} kintu ekhanei ache!', 'Dekho, {amt} rekhe dilam tomar jonno!'], ['তোমার {amt} কিন্তু এখানেই আছে!']],
    giftUsed: [['{amt} kome gelo, dekhecho?', '{amt} off, done!'], ['{amt} কমে গেল, দেখেছ?']],
    // Small talk, by where the shopper is.
    chatHome: [['Aj ki khujcho? Ami achi!', 'Notun gulo dekhecho?'], ['আজ কী খুঁজছ? আমি আছি!']],
    chatList: [['Kon ta nibe bolo to?', 'Ami hole shob nitam!', 'Aro niche aro ache!'], ['কোনটা নেবে বলো তো?', 'আমি হলে সব নিতাম!']],
    chatProduct: [['Chobi gulo shob dekhecho?', 'Eta kintu taratari shesh hoy!'], ['ছবিগুলো সব দেখেছ?']],
    chatCart: [['Choice ta kintu shundor!', 'Ar ekta nile kemon hoy?'], ['চয়েসটা কিন্তু সুন্দর!']],
    chatNight: [['Eto raat e shopping? Ami o jege achi!'], ['এত রাতে শপিং? আমিও জেগে আছি!']],
};

const BASE = 51;               // her width in px on a 390px phone; she is 1.25 times as tall
/** She grows and shrinks with the screen, then by the owner's percentage (Appearance). */
const sizeFor = (percent = 100) => Math.round(BASE * Math.max(0.9, Math.min(1.45, window.innerWidth / 390)) * (Math.max(50, Math.min(200, Number(percent) || 100)) / 100));
const FEET = 0.955;            // how far down her box her feet are
const GRIP_X = 0.757;          // where in her box the hand that holds the chain is
const GRIP_Y = 0.415;
const EDGE = 16;               // px from the right-hand edge to the chain
// On the chain she has one free hand: what each standing pose becomes there.
const HANG = {
    idle: 'hang', lean: 'hang', sit: 'hang', 'lean-tap': 'hang-kick', 'lean-think': 'hang-think', 'lean-hum': 'hang-hum', 'lean-sleep': 'hang-sleep',
    wave: 'hang-wave', thanks: 'hang-wave', cheer: 'hang-cheer', clap: 'hang-cheer', dance: 'hang-cheer', twirl: 'hang-kick',
    'point-l': 'hang-point', 'point-r': 'hang-point', give: 'hang-give', toss: 'hang-toss', mirror: 'hang-mirror', yawn: 'hang-yawn',
    catch: 'hang-catch', throw: 'hang-throw', walk: 'hang-ride', slide: 'hang-ride', climb: 'hang-ride',
};
const WALK = 62;               // px a second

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

    return <Director key="girl" component={component} url={url} cart={cart} menuOpen={nav.open} lang={lang} gift={props.chrome?.mascot || {}} />;
}

function Director({ component, url, cart, menuOpen, lang, gift }) {
    const stage = useRef(null);
    const actor = useRef(null);
    const swing = useRef(null);
    const cardEl = useRef(null);
    const photoEl = useRef(null);
    const [look, setLook] = useState({ pose: 'hang', face: 'happy', outfit: 'gown', flip: false, point: 58 });
    const [card, setCard] = useState(null);       // { id, name, image, out }: the piece just added
    const [said, setSaid] = useState(null);       // { text, x, y }
    const [zzz, setZzz] = useState(null);         // { x, y }
    const [under, setUnder] = useState(null);     // crossing the bottom bar behind its icons
    const [inCart, setInCart] = useState(null);   // { x, y } over the cart button after an order
    const [orbAt, setOrbAt] = useState(null);     // the cart button: where her coin circles
    const [given, setGiven] = useState(null);     // the gift, from the moment she hands it over
    const [freed, setFreed] = useState(false);    // delivery, from the moment she makes it free
    const [fire, setFire] = useState(false);      // the cart button alight
    const [flash, setFlash] = useState(false);    // the screen dimmed for the fireworks
    const [banner, setBanner] = useState(null);   // { title, sub } across the middle of it
    const [size, setSize] = useState(() => sizeFor(gift.size));

    // The server is the truth about the gift on every new page.
    useEffect(() => { setGiven(null); setFreed(false); }, [url]);
    const held = gift.held || given;
    const delivered = !!gift.delivery?.held || freed;

    // Everything the scenes read while they run, kept current without
    // restarting them.
    const live = useRef({});
    live.current = { component, cart, menuOpen, lang, gift, held, delivered };
    const S = useRef({ size, pos: { x: 0, y: 0 }, hidden: true, hang: true, flip: false, token: null, rank: -1, anims: new Set(), bits: new Set(), touched: Date.now(), since: Date.now(), nextIdle: 0, last: '' }).current;

    // ── The stage's own tools ───────────────────────────────────────────
    const tr = (p, extra = '') => `translate3d(${Math.round(p.x)}px,${Math.round(p.y)}px,0)${extra}`;
    const line = (key, amt = '') => pick((SAY[key] || [[key], [key]])[live.current.lang] || SAY[key][0]).replace('{amt}', amt);
    const tools = useRef(null);
    if (!tools.current) {
        const h = () => S.size * 1.25;
        const T = {
            w: () => S.size, h,
            bar: () => visible(document.querySelector('nav[aria-label="Quick links"]')),
            orb: () => visible(document.querySelector('nav[aria-label="Quick links"] [data-cart-icon]')),
            /** Standing in the bottom bar, feet on its floor. */
            baseY() { const b = T.bar(); return b ? b.top + Math.min(56, b.height) - h() * FEET - 1 : null; },
            /** Sitting on the bottom bar's top edge. */
            ledgeY() { const b = T.bar(); return b ? b.top - h() * 0.9 : null; },
            /** Where she is when the chain is in her hand: just in from the right-hand edge. */
            hangX: () => Math.round(window.innerWidth - EDGE - S.size * GRIP_X),
            /** Home: on her chain, half-way down the right-hand edge. Only on a page with the bottom bar. */
            home() {
                if (!T.orb()) return null;
                return { x: T.hangX(), y: Math.round(window.innerHeight * 0.44 - h() / 2) };
            },
            atHome() { const p = T.home(); return !!p && S.hang && Math.abs(S.pos.x - p.x) < 2 && Math.abs(S.pos.y - p.y) < 2; },
            /** Standing in the bar beside the cart button. */
            byCart() {
                const o = T.orb();
                const y = T.baseY();
                return o && y !== null ? { x: Math.round(o.left - S.size * 0.78), y: Math.round(y) } : null;
            },
            /** Her free hand, raised: where a piece is caught, and where what she throws starts. */
            hand: () => ({ x: S.pos.x + S.size * 0.24, y: S.pos.y + h() * 0.41 }),
            /** Where a piece she has caught is held: out beside her head, not over her face. */
            held: () => ({ x: S.pos.x - S.size * 0.08, y: S.pos.y + h() * 0.26 }),
            /** How far round her free arm goes to point at the cart button from where she is. */
            cartPoint() {
                const o = T.orb();
                if (!o) return 30;
                const dx = o.left + o.width / 2 - (S.pos.x + S.size * 0.4);
                const dy = o.top + o.height / 2 - (S.pos.y + h() * 0.5);
                return Math.round(Math.max(8, Math.min(170, (Math.atan2(-dx, dy) * 180) / Math.PI)));
            },
            /** In the header: on the Shop all button, or (`beside`) next to it. */
            top(beside = false) {
                const head = visible(document.querySelector('header'));
                if (!head || head.bottom > 260) return null;
                const pill = visible(document.querySelector('[data-mascot-top]'));
                const x = pill ? (beside ? pill.left - S.size * 0.8 : pill.right - S.size * 0.66) : window.innerWidth;
                return { x: Math.round(Math.max(2, Math.min(window.innerWidth - S.size + 3, x))), y: Math.round(head.bottom - h() * FEET - 1) };
            },
            /** The middle of a bottom-bar icon that is not the cart. */
            seatX() {
                const spots = [...document.querySelectorAll('nav[aria-label="Quick links"] > div > *')].map(visible).filter(Boolean);
                const r = spots.length >= 5 ? pick([spots[0], spots[1], spots[3], spots[4]]) : null;
                return r ? r.left + r.width / 2 - S.size / 2 : 8;
            },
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
            /** On the chain every pose is its one-handed version, and she faces the page. */
            set(given) {
                const next = { ...given };
                if (S.hang) {
                    if (next.pose !== undefined) {
                        if (next.pose === 'point-r') next.point = T.cartPoint();
                        next.pose = HANG[next.pose] || (next.pose.startsWith('hang') ? next.pose : 'hang');
                    }
                    if (next.flip !== undefined) next.flip = false;
                }
                if (next.flip !== undefined) S.flip = next.flip;
                setLook((was) => ({ ...was, ...next }));
            },
            /** A tug on the chain: something landed in her hand, or left it. */
            jolt(deg = 3, ms = 900) {
                const el = swing.current;
                if (!el || !S.hang) return;
                T.run(el.animate(
                    [{ translate: '0 0', rotate: '0deg' }, { translate: '0 4px', rotate: `${deg}deg`, offset: 0.2 }, { translate: '0 0', rotate: `${-deg * 0.5}deg`, offset: 0.6 }, { translate: '0 0', rotate: '0deg' }],
                    { duration: ms, easing: 'ease-out' },
                ));
            },
            /** Where her eyes go: right and down are positive, whichever way she faces. */
            gaze(x = 0, y = 0) {
                const el = actor.current;
                if (!el) return;
                el.style.setProperty('--gx', String(S.flip ? -x : x));
                el.style.setProperty('--gy', String(y));
            },
            place(x, y) { S.pos = { x, y }; actor.current.style.transform = tr(S.pos); },
            show(ms = 160) { S.hidden = false; return T.fade(1, ms); },
            hide(ms = 160) { S.hidden = true; return T.fade(0, ms); },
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
            /** Gathering herself before a jump, and the squash as she lands. */
            crouch: () => T.run(actor.current.animate(
                [{ transform: tr(S.pos), transformOrigin: '50% 100%' }, { transform: tr(S.pos, ' scale(1.1,.86)'), transformOrigin: '50% 100%' }, { transform: tr(S.pos), transformOrigin: '50% 100%' }],
                { duration: 220, easing: 'ease-in-out' },
            )),
            land: () => T.run(actor.current.animate(
                [{ transform: tr(S.pos, ' scale(1.14,.84)'), transformOrigin: '50% 100%' }, { transform: tr(S.pos, ' scale(.95,1.06)'), transformOrigin: '50% 100%' }, { transform: tr(S.pos), transformOrigin: '50% 100%' }],
                { duration: 300, easing: 'ease-out' },
            )),
            wait: (ms) => new Promise((done) => { S.release = done; S.timer = setTimeout(done, ms); }),
            say(key, ms = 1700, amt = '') {
                const text = line(key, amt);
                setSaid({ text, x: S.pos.x + S.size / 2, y: S.pos.y });
                clearTimeout(S.sayTimer);
                S.sayTimer = setTimeout(() => setSaid(null), ms);
            },
            /** Something small added to the stage for a moment: a sparkle, a strip of cloth. */
            bit(className, style = {}, text = '') {
                const el = document.createElement('i');
                el.className = `nc-bit ${className}`;
                Object.assign(el.style, style);
                if (text) el.textContent = text;
                stage.current.appendChild(el);
                S.bits.add(el);
                return el;
            },
            drop(el) { S.bits.delete(el); el.remove(); },
            /** A burst of twinkles. */
            poof(x = S.pos.x + S.size / 2, y = S.pos.y + h() / 2, n = 8, colours = ['#fbd77c', '#f38b18', '#fff', '#ffd1e0']) {
                for (let i = 0; i < n; i += 1) {
                    const a = (Math.PI * 2 * i) / n + rand(-0.3, 0.3);
                    const d = rand(16, 34);
                    const s = rand(6, 11);
                    const el = T.bit('', { width: `${s}px`, height: `${s}px`, background: colours[i % colours.length], clipPath: 'polygon(50% 0,61% 39%,100% 50%,61% 61%,50% 100%,39% 61%,0 50%,39% 39%)' });
                    T.run(el.animate(
                        [{ transform: `translate(${x - s / 2}px,${y - s / 2}px) scale(.2)`, opacity: 1 }, { transform: `translate(${x - s / 2 + Math.cos(a) * d}px,${y - s / 2 + Math.sin(a) * d}px) scale(1) rotate(${rand(-90, 90)}deg)`, opacity: 0 }],
                        { duration: rand(420, 640), easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
            confetti(x = S.pos.x + S.size / 2, y = S.pos.y + 8, n = 18) {
                const colours = ['#f38b18', '#fbd77c', '#17283d', '#e8425a', '#3fa7a0', '#fff'];
                for (let i = 0; i < n; i += 1) {
                    const dx = rand(-70, 70);
                    const up = rand(40, 100);
                    const el = T.bit('', { width: '5px', height: '9px', borderRadius: '2px', background: colours[i % colours.length] });
                    T.run(el.animate(
                        [
                            { transform: `translate(${x}px,${y}px) rotate(0)`, opacity: 1 },
                            { transform: `translate(${x + dx * 0.7}px,${y - up}px) rotate(${rand(-200, 200)}deg)`, opacity: 1, offset: 0.4, easing: 'cubic-bezier(.4,0,.9,.6)' },
                            { transform: `translate(${x + dx}px,${y + rand(30, 60)}px) rotate(${rand(-520, 520)}deg)`, opacity: 0 },
                        ],
                        { duration: rand(1000, 1500), easing: 'cubic-bezier(.1,.7,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
            /** One firework: a rocket up from the cart button, then its burst. */
            rocket(to, delay = 0, colours = ['#ffd23e', '#ff8a1e', '#ff5a7a', '#7fe0d0', '#fff']) {
                const o = T.orb();
                const from = o ? { x: o.left + o.width / 2, y: o.top + 4 } : { x: window.innerWidth / 2, y: window.innerHeight };
                const el = T.bit('nc-rocket', { opacity: 0 });
                const ms = rand(460, 620);
                const tilt = (Math.atan2(to.x - from.x, from.y - to.y) * 180) / Math.PI;
                T.run(el.animate(
                    [{ transform: `translate(${from.x}px,${from.y}px) rotate(${tilt}deg)`, opacity: 1 }, { transform: `translate(${to.x}px,${to.y}px) rotate(${tilt}deg)`, opacity: 1, offset: 0.92 }, { transform: `translate(${to.x}px,${to.y}px) rotate(${tilt}deg)`, opacity: 0 }],
                    { duration: ms, delay, easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'forwards' },
                )).then(() => T.drop(el));
                const colour = pick(colours);
                const count = 26;
                for (let i = 0; i < count; i += 1) {
                    const a = (Math.PI * 2 * i) / count + rand(-0.12, 0.12);
                    const d = i % 2 ? rand(70, 132) : rand(34, 78);
                    const p = T.bit('nc-spark', { color: i % 4 === 0 ? '#fff' : colour, opacity: 0 });
                    T.run(p.animate(
                        [
                            { transform: `translate(${to.x}px,${to.y}px) scale(.3)`, opacity: 1 },
                            { transform: `translate(${to.x + Math.cos(a) * d}px,${to.y + Math.sin(a) * d}px) scale(1)`, opacity: 1, offset: 0.45, easing: 'cubic-bezier(.4,0,.9,.6)' },
                            { transform: `translate(${to.x + Math.cos(a) * d * 1.12}px,${to.y + Math.sin(a) * d * 1.12 + rand(26, 52)}px) scale(.35)`, opacity: 0 },
                        ],
                        { duration: rand(950, 1350), delay: delay + ms - 30, easing: 'cubic-bezier(.1,.8,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(p));
                }
            },
            /** The blast: a ring of light thrown out from the cart button. */
            blast() {
                const o = T.orb();
                if (!o) return;
                const x = o.left + o.width / 2;
                const y = o.top + o.height / 2;
                for (let i = 0; i < 2; i += 1) {
                    const el = T.bit('nc-ring', { opacity: 0 });
                    T.run(el.animate(
                        [{ transform: `translate(${x - 20}px,${y - 20}px) scale(.4)`, opacity: 0.95 }, { transform: `translate(${x - 20}px,${y - 20}px) scale(${i ? 30 : 22})`, opacity: 0 }],
                        { duration: 900, delay: i * 180, easing: 'cubic-bezier(.1,.7,.3,1)', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
            /** A sky full of them. */
            fireworks(count = 6) {
                const w = window.innerWidth;
                const h = window.innerHeight;
                for (let i = 0; i < count; i += 1) {
                    T.rocket({ x: w * (0.14 + (0.72 * ((i * 0.37 + rand(0, 0.25)) % 1))), y: h * (0.12 + 0.58 * ((i * 0.53 + rand(0, 0.2)) % 1)) }, i * rand(150, 240));
                }
            },
            /** Notes drifting up from her as she hums. */
            notes(n = 3) {
                for (let i = 0; i < n; i += 1) {
                    const x = S.pos.x + S.size * rand(0.5, 0.9);
                    const y = S.pos.y + h() * 0.1;
                    const el = T.bit('nc-note', { opacity: 0 }, pick(['♪', '♫']));
                    T.run(el.animate(
                        [{ transform: `translate(${x}px,${y}px) scale(.6)`, opacity: 0 }, { opacity: 1, offset: 0.25 }, { transform: `translate(${x + rand(4, 16)}px,${y - rand(20, 30)}px) scale(1) rotate(${rand(-20, 20)}deg)`, opacity: 0 }],
                        { duration: 1300, delay: i * 520, easing: 'ease-out', fill: 'forwards' },
                    )).then(() => T.drop(el));
                }
            },
            /** The length of her saree, hung from the top edge down to her raised hand. */
            cloth() {
                const grip = { x: S.pos.x + S.size * 0.757 - 4.5, y: S.pos.y + h() * 0.415 };
                const el = T.bit('nc-cloth', { left: `${grip.x}px`, height: `${Math.max(0, grip.y)}px` });
                return { el, grip };
            },
        };
        tools.current = T;
    }
    const T = tools.current;

    // Whatever the scene is waiting on is let go, so it ends at once. She
    // stays exactly where she was: the next scene starts from there.
    const stop = () => {
        const token = S.token;
        if (!token) return;
        token.off = true;
        clearTimeout(S.timer);
        S.release?.();
        token.wake?.();
        const el = actor.current;
        if (el && S.anims.size) {
            const m = new DOMMatrixReadOnly(getComputedStyle(el).transform);
            S.pos = { x: m.m41, y: m.m42 };
            el.style.transform = tr(S.pos);
        }
        S.anims.forEach((a) => a.cancel());
    };

    /** Along the bar (or the header) on foot. */
    const walkTo = async (go, x, speed = WALK) => {
        const dx = x - S.pos.x;
        if (Math.abs(dx) < 2) return;
        T.set({ pose: 'walk', flip: dx < 0 });
        await go(T.glide(x, S.pos.y, Math.max(240, (Math.abs(dx) / speed) * 1000), { easing: 'cubic-bezier(.3,.1,.7,.9)' }));
    };

    /** Up or down her chain. */
    const ride = async (go, y, speed = 300) => {
        const dy = Math.abs(y - S.pos.y);
        if (dy < 2) return;
        T.set({ pose: 'hang-ride' });
        T.gaze(0, y > S.pos.y ? 1.8 : -1.8);
        await go(T.glide(S.pos.x, y, Math.max(320, (dy / speed) * 1000), { easing: 'cubic-bezier(.45,0,.4,1)' }));
        T.gaze(0, 0);
    };

    /** Along the chain to a floor (the bottom bar's, or the header's), and off it onto her feet. */
    const alight = async (go, y, speed = 300) => {
        if (!S.hang || y === null || y === undefined) return;
        await ride(go, y, speed);
        S.hang = false;
        T.set({ pose: 'idle', outfit: 'gown' });
        await go(T.land());
    };

    /**
     * Home: to the right-hand end on foot, the chain into her hand, and up
     * (or down) it to the middle of the edge. From a ledge she hops down first.
     */
    const goHome = async (go, speed = WALK) => {
        const home = T.home();
        if (!home) return;
        if (!S.hang) {
            const base = T.baseY();
            if (base !== null && S.pos.y > window.innerHeight * 0.6 && Math.abs(S.pos.y - base) > 3) {
                T.set({ pose: 'idle', outfit: 'gown' });
                await go(T.glide(S.pos.x, base, Math.max(260, Math.min(700, Math.abs(S.pos.y - base) * 3)), { lift: S.pos.y < base ? 10 : 0 }));
                await go(T.land());
            }
            await walkTo(go, home.x, speed);
            S.hang = true;
            T.set({ pose: 'hang-ride', outfit: 'gown', flip: false });
            await go(T.wait(160));
        } else if (Math.abs(S.pos.x - home.x) > 2) {
            T.place(home.x, S.pos.y);
        }
        await ride(go, home.y, speed > WALK ? 420 : 300);
        T.gaze(0, 0);
        T.set({ pose: 'hang', face: 'happy', flip: false, outfit: 'gown', point: 58 });
    };

    /** Down from above on her chain, into her place. */
    const appear = async (go) => {
        const home = T.home();
        if (!home) return;
        S.hang = true;
        T.set({ pose: 'hang-ride', face: 'joy', flip: false, outfit: 'gown' });
        T.gaze(0, 1.6);
        T.place(home.x, -T.h() - 14);
        await go(Promise.all([T.show(140), T.glide(home.x, home.y, 780, { easing: 'cubic-bezier(.3,1.22,.5,1)' })]));
        T.gaze(0, 0);
        T.set({ pose: 'hang', face: 'happy' });
    };

    /**
     * Play one scene. A scene of the same or higher rank takes over from the
     * one running; a lesser one is dropped. Every `await` in a scene goes
     * through `go`, which stops it the moment it is cancelled. A scene ends
     * with her going home, unless it is `stay`.
     */
    const play = (name, rank, scene, { stay = false, raw = false } = {}) => {
        if (!actor.current || !T.home() || (S.token && rank < S.rank)) return false;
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
            setFire(false); setFlash(false); setBanner(null);
        };
        (async () => {
            try {
                tidy();
                if (S.hidden && !raw) await appear(go);
                await scene(go, token);
                if (!token.off && !stay && !S.hidden) await goHome(go);
            } catch (e) {
                if (!(e instanceof Stop)) throw e;
            } finally {
                if (S.token === token) {
                    tidy();
                    S.token = null; S.rank = -1;
                    // A glance or a tapping foot is not an outing: only those count as "just did something".
                    if (name !== 'idle') S.since = Date.now();
                    S.nextIdle = Date.now() + rand(2600, 5200);
                }
            }
        })();
        return true;
    };

    /**
     * Delivery made free, and shown: the cart button catches fire, the screen
     * dims, fireworks go up from the flames and the words stand across the
     * middle. False when there was nothing to give and nothing to show.
     *
     * `again` (back from the checkout) shows it even when delivery is free
     * already, from her or from the shop: the shopper left the checkout and
     * should be told. Without it, a shopper she had already given it to on
     * the still-screen tour came back from the checkout to nothing at all.
     */
    const freeDelivery = async (go, again = false) => {
        const L = live.current;
        const offer = L.gift.delivery?.offer;
        const has = L.delivered || S.freed || (again && L.cart.freeShipping && L.cart.count > 0);
        if (has && !again) return false;
        if (!has) {
            if (!offer) return false;
            const res = await go(fetchJson(offer.url, { method: 'POST' }).catch(() => null));
            if (!res?.ok) return false;
            S.freed = true;
        }

        // A spark thrown down to the cart.
        const o = T.orb();
        T.gaze(-2, 2);
        T.set({ pose: 'toss', face: 'cheeky', flip: false });
        if (o) {
            const a = T.hand();
            const b = { x: o.left + o.width / 2 - 3, y: o.top + o.height * 0.3 };
            const spark = T.bit('nc-spark', { color: '#ffb02e' });
            await go(T.run(spark.animate(
                [{ transform: `translate(${a.x}px,${a.y}px) scale(1)` }, { transform: `translate(${(a.x + b.x) / 2 - 20}px,${Math.min(a.y, b.y) + (b.y - a.y) * 0.3}px) scale(1.7)`, easing: 'cubic-bezier(.5,0,.9,.6)' }, { transform: `translate(${b.x}px,${b.y}px) scale(1)` }],
                { duration: Math.max(420, Math.min(760, Math.hypot(b.x - a.x, b.y - a.y) * 1.5)), easing: 'cubic-bezier(.3,0,.6,1)', fill: 'forwards' },
            )));
            T.drop(spark);
        }
        setFire(true);
        T.set({ pose: 'cheer', face: 'wow' });
        await go(T.wait(1400));
        setFlash(true);
        T.blast();
        T.fireworks(8);
        await go(T.wait(650));
        setBanner({ title: line('bannerTitle'), sub: line('bannerSub') });
        T.set({ pose: 'dance', face: 'joy' });
        await go(T.wait(1000));
        T.fireworks(8);
        await go(T.wait(1500));
        T.fireworks(7);
        await go(T.wait(1700));
        setFire(false); setFlash(false); setBanner(null);
        setFreed(true);
        // The bag and the checkout now charge nothing for delivery: show it.
        try { live.current.cart.refresh?.(); } catch (e) { /* the next page shows it */ }
        T.gaze(0, 0);
        T.set({ pose: 'clap', face: 'joy' });
        T.say(has ? 'freeKept' : 'freeDone', 3000);
        await go(T.wait(2800));
        return true;
    };

    // ── The scenes ──────────────────────────────────────────────────────
    const scenes = {
        appear: () => play('appear', 0, async () => {}, { stay: true }),
        home: () => play('home', 0, async (go) => { await goHome(go, 90); }, { stay: true }),

        /** Hello from the Shop all button, down the saree to the middle of the edge, and onto her chain. */
        intro: () => play('intro', 2, async (go) => {
            const top = T.top();
            if (!top) { await appear(go); return; }
            S.hang = false;
            T.set({ outfit: 'saree', pose: 'idle', face: 'joy', flip: false });
            T.gaze(0, 1);
            T.place(top.x, top.y + 18);
            T.poof(top.x + S.size / 2, top.y + T.h() * 0.6, 7);
            await go(Promise.all([T.show(200), T.glide(top.x, top.y, 420, { easing: 'cubic-bezier(.3,1.6,.5,1)' })]));
            T.set({ pose: 'wave' });
            T.say('hi', 1900);
            await go(T.wait(2200));
            T.set({ pose: 'idle', face: 'wink' });
            await go(T.wait(600));
            T.set({ face: 'happy' });
            await walkTo(go, T.hangX());

            // The loose end of her saree goes up to the top edge and holds.
            T.set({ pose: 'slide', face: 'wow', flip: false });
            await go(T.wait(200));
            const { el: cloth, grip } = T.cloth();
            await go(T.run(cloth.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 300, easing: 'cubic-bezier(.3,1.4,.5,1)' })));
            await go(T.wait(240));
            T.set({ face: 'joy' });
            const to = T.home().y;
            const ms = Math.max(900, Math.min(1700, (to - S.pos.y) * 2.6));
            T.run(cloth.animate([{ height: `${grip.y}px` }, { height: `${to + T.h() * GRIP_Y}px` }], { duration: ms, easing: 'cubic-bezier(.45,0,.55,1)', fill: 'forwards' }));
            await go(T.glide(S.pos.x, to, ms, { easing: 'cubic-bezier(.45,0,.55,1)' }));

            // The cloth falls away: she is in her gown, and it is a gold chain in her hand.
            T.poof();
            S.hang = true;
            T.set({ outfit: 'gown', pose: 'cheer', face: 'joy' });
            T.gaze(0, 0);
            T.jolt(4);
            T.run(cloth.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(50px) scaleX(.4)' }], { duration: 520, easing: 'ease-in', fill: 'forwards' })).then(() => T.drop(cloth));
            T.say('tada', 1500);
            await go(T.wait(1300));
            T.set({ pose: 'wave', face: 'proud' });
            await go(T.wait(900));
        }, { raw: true }),

        /** The small things she does while she waits. */
        idle: () => play('idle', 0, async (go) => {
            const acts = ['glance', 'glance', 'tap', 'think', 'hum', 'smile', 'smile', 'wave'];
            // A word now and then, about where the shopper is. Not many: a friend, not a salesman.
            if (seen.get('chat') < 5 && Date.now() - S.touched < 12000 && Date.now() - (S.chatAt || 0) > 40000) acts.push('chat', 'chat');
            const act = pick(acts.filter((a) => a !== S.lastIdle));
            S.lastIdle = act;
            if (act === 'chat') {
                const L = live.current;
                const hour = new Date().getHours();
                const key = hour < 5 && !S.saidNight ? 'chatNight' : L.cart.count > 0 ? 'chatCart' : L.component === 'Product' ? 'chatProduct' : L.component === 'Home' ? 'chatHome' : 'chatList';
                if (key === 'chatNight') S.saidNight = true;
                S.chatAt = Date.now(); seen.bump('chat');
                T.set({ pose: pick(['wave', 'lean-think', 'lean']), face: pick(['joy', 'cheeky', 'wink']) });
                T.say(key, 2600);
                await go(T.wait(2700));
                T.gaze(0, 0);
                T.set({ pose: 'lean', face: 'happy' });
                return;
            }
            if (act === 'glance') {
                const [x, y] = pick([[-2.2, 0], [2.2, 0], [0, -2.2], [1.6, -1.6], [-1.6, -1.6]]);
                T.gaze(x, y);
                await go(T.wait(rand(1100, 2100)));
            } else if (act === 'tap') {
                T.set({ pose: 'lean-tap', face: 'curious' });
                T.gaze(0, -1.8);
                await go(T.wait(rand(1700, 2500)));
            } else if (act === 'think') {
                T.set({ pose: 'lean-think', face: 'curious' });
                T.gaze(-1.4, -2);
                await go(T.wait(rand(1900, 2700)));
            } else if (act === 'hum') {
                T.set({ pose: 'lean-hum', face: 'shy' });
                T.notes(3);
                await go(T.wait(2500));
            } else if (act === 'smile') {
                T.set({ face: pick(['wink', 'cheeky', 'shy', 'joy', 'proud']) });
                await go(T.wait(rand(900, 1400)));
            } else {
                T.set({ pose: 'wave', face: 'joy' });
                await go(T.wait(1500));
            }
            T.gaze(0, 0);
            T.set({ pose: 'lean', face: 'happy' });
        }, { stay: true }),

        /** Gone from her chain, up at Shop all, back again: "Magic!!" */
        magic: () => play('magic', 1, async (go) => {
            const top = T.top();
            const home = T.home();
            if (!top) return;
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'cheer', face: 'cheeky' });
            await go(T.wait(600));
            T.poof();
            await go(T.hide(120));
            await go(T.wait(380));
            S.hang = false;
            T.set({ pose: 'wave', face: 'wink', flip: false });
            T.place(top.x, top.y);
            T.poof();
            await go(T.show(140));
            await go(T.wait(1500));
            T.poof();
            await go(T.hide(120));
            await go(T.wait(380));
            S.hang = true;
            T.set({ pose: 'cheer', face: 'joy' });
            T.place(home.x, home.y);
            T.poof();
            await go(T.show(140));
            T.say('magic', 1900);
            await go(T.wait(1500));
            T.set({ pose: 'twirl', face: 'proud' });
            await go(T.wait(950));
        }),

        /** Up onto one of the bottom icons, pulling faces. */
        faces: () => play('faces', 1, async (go) => {
            await alight(go, T.baseY());
            await walkTo(go, T.seatX());
            T.set({ pose: 'idle', face: 'cheeky', flip: false });
            await go(T.crouch());
            await go(T.glide(S.pos.x, T.ledgeY(), 420, { lift: 16 }));
            T.set({ pose: 'sit' });
            await go(T.land());
            for (const face of ['cheeky', 'wow', 'love', 'wink', 'shy', 'joy']) {
                T.set({ face });
                T.gaze(pick([-1.5, 0, 1.5]), pick([-1.5, 0]));
                await go(T.wait(840));
            }
            T.gaze(0, 0);
            T.set({ pose: 'wave', face: 'happy' });
            await go(T.wait(1200));
        }),

        /** Down among the icons, across behind them lying down, up at the far end. */
        crawl: () => play('crawl', 1, async (go) => {
            const slot = document.querySelector('[data-mascot-under]');
            if (!visible(slot)) return;
            await alight(go, T.baseY());
            const from = S.pos.x;
            const right = from < window.innerWidth / 2;
            const to = right ? window.innerWidth - S.size - 6 : 6;
            T.set({ pose: 'idle', face: 'cheeky', flip: !right });
            await go(T.wait(500));
            T.set({ face: 'wink' });
            await go(T.wait(420));
            // Down she goes.
            await go(Promise.all([T.glide(from, S.pos.y + 26, 320, { easing: 'ease-in' }), T.hide(280)]));
            const ms = Math.max(1800, Math.abs(to - from) * 14);
            setUnder({ slot, from, to, ms, flip: right });
            await go(T.wait(ms));
            setUnder(null);
            // Up at the far end, pleased with herself.
            T.set({ pose: 'cheer', face: 'joy', flip: false });
            T.place(to, T.baseY() + 26);
            await go(Promise.all([T.show(180), T.glide(to, T.baseY(), 320, { easing: 'cubic-bezier(.3,1.5,.5,1)' })]));
            await go(T.wait(1100));
        }),

        /** Down the chain, a walk to the far end of the bar, and back. */
        stroll: () => play('stroll', 1, async (go) => {
            await alight(go, T.baseY());
            const far = S.pos.x < window.innerWidth / 2 ? window.innerWidth - S.size - 4 : 4;
            await walkTo(go, far);
            T.set({ pose: 'idle', face: 'curious', flip: false });
            T.gaze(far < 50 ? 2 : -2, -2);
            await go(T.wait(900));
            T.gaze(far < 50 ? -1 : 1, -1);
            await go(T.wait(700));
            T.gaze(0, 0);
            T.set({ pose: 'wave', face: 'joy' });
            await go(T.wait(1300));
        }),

        /** Up her chain to the Shop all button, to say what is in it, and back down. */
        climb: () => play('climb', 1, async (go) => {
            const top = T.top(true);
            if (!top) return;
            if (!S.hang) await goHome(go, 110);
            T.set({ face: 'proud' });
            await alight(go, top.y);
            T.set({ face: 'joy' });
            await walkTo(go, top.x);
            T.set({ pose: 'point-r', face: 'wink', flip: false, point: 96 });
            T.say('shopAll', 2400);
            await go(T.wait(2300));
            T.set({ pose: 'wave', face: 'joy', point: 58 });
            await go(T.wait(1000));
        }),

        /** On a product page: she looks up at it and points. */
        nudge: () => play('nudge', 2, async (go) => {
            if (!T.atHome()) await goHome(go, 110);
            T.gaze(0, -2.4);
            T.set({ pose: 'lean-think', face: 'curious' });
            await go(T.wait(700));
            T.set({ pose: 'point-l', face: 'love', point: 150 });
            T.say('buy', 2300);
            await go(T.wait(1700));
            T.gaze(0, 0);
            T.set({ face: 'wink' });
            await go(T.wait(1000));
            T.set({ face: 'cheeky' });
            await go(T.wait(700));
        }),

        /** Trying the piece on: a hand mirror and a sparkle. */
        mirror: () => play('mirror', 1, async (go) => {
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'mirror', face: 'love', flip: false });
            T.gaze(-1.8, -0.4);
            T.say('pretty', 2200);
            for (let i = 0; i < 3; i += 1) {
                T.poof(S.pos.x + S.size * rand(0.05, 0.6), S.pos.y + T.h() * rand(0.1, 0.4), 4, ['#fbd77c', '#fff']);
                await go(T.wait(900));
            }
            T.gaze(0, 0);
            T.set({ pose: 'twirl', face: 'proud' });
            await go(T.wait(900));
        }),

        /**
         * A piece was added to the cart (owner, 28 Dec 2026: "she catches it
         * and throws it down at the cart"). A card at the top right says what
         * it was; its photo flies to her free hand, the chain takes the
         * weight, and she hurls it down into the cart button. Landing there
         * rings the button (`finish`) and starts her cheer. She does it from
         * wherever she is: nobody waits for her to walk home first.
         */
        catch: (piece, finish) => play('catch', 3, async (go) => {
            setCard({ ...piece, out: false });
            T.set({ pose: 'catch', face: 'wow', flip: false });
            T.gaze(-2, -2);
            // The card and the photo are drawn by now.
            await go(T.wait(300));
            const photo = photoEl.current;
            const box = cardEl.current?.getBoundingClientRect();
            if (!photo || !box) { finish(); return; }
            const at = (p, extra = '') => `translate3d(${Math.round(p.x - 17)}px,${Math.round(p.y - 17)}px,0)${extra}`;
            const from = { x: box.left + 44, y: box.top + box.height / 2 };
            let hand = T.held();
            await go(T.run(photo.animate(
                [
                    { opacity: 1, transform: at(from, ' scale(1.5)') },
                    { opacity: 1, transform: at({ x: (from.x + hand.x) / 2, y: Math.min(from.y, hand.y) - 34 }, ' rotate(-140deg) scale(1.25)'), easing: 'cubic-bezier(.4,0,.9,.6)' },
                    { opacity: 1, transform: at(hand, ' rotate(-360deg) scale(.82)') },
                ],
                { duration: 520, easing: 'cubic-bezier(.2,.7,.4,1)', fill: 'forwards' },
            )));

            // Caught.
            T.jolt(3.5);
            T.gaze(-1, 1);
            T.set({ face: 'joy' });
            T.poof(hand.x, hand.y, 5, ['#fbd77c', '#fff', '#ffd1e0']);
            T.say('caught', 900);
            await go(T.wait(420));

            // And down it goes.
            const o = T.orb();
            if (!o) { finish(); return; }
            T.gaze(-2, 2.4);
            T.set({ pose: 'throw', face: 'cheeky' });
            await go(T.wait(120));
            T.jolt(-4, 1100);
            hand = T.held();
            const to = { x: o.left + o.width / 2, y: o.top + o.height / 2 };
            const far = Math.hypot(to.x - hand.x, to.y - hand.y);
            const down = to.y - hand.y > 120;
            const mid = down
                ? { x: hand.x + (to.x - hand.x) * 0.38 - 22, y: hand.y + (to.y - hand.y) * 0.34 }
                : { x: (hand.x + to.x) / 2, y: Math.min(hand.y, to.y) - 46 };
            await go(T.run(photo.animate(
                [
                    { opacity: 1, transform: at(hand, ' rotate(0) scale(.82)') },
                    { opacity: 1, transform: at(mid, ' rotate(200deg) scale(.8)'), offset: 0.42 },
                    { opacity: 1, transform: at(to, ' rotate(560deg) scale(.5)'), offset: 0.96 },
                    { opacity: 0, transform: at(to, ' rotate(580deg) scale(.3)') },
                ],
                { duration: Math.max(380, Math.min(620, far * 1.25)), easing: down ? 'cubic-bezier(.5,0,.85,.7)' : 'cubic-bezier(.4,.1,.6,1)', fill: 'forwards' },
            )));
            T.poof(to.x, to.y, 8);
            // The cart button rings, and her cheer takes over from here.
            finish();
            await go(T.wait(500));
            T.gaze(0, 0);
            T.set({ pose: 'idle', face: 'happy' });
        }, { stay: true }),

        /** A piece has landed in the cart. `reward` when that unlocked something. */
        cheer: (reward, amt) => play('cheer', 3, async (go) => {
            if (!T.atHome()) await goHome(go, 150);
            T.gaze(0, 0);
            T.set({ pose: reward ? 'cheer' : 'clap', face: 'joy', flip: false });
            if (reward) T.confetti();
            T.say(reward || 'yay', reward ? 2300 : 1300, amt);
            await go(T.wait(reward ? 1500 : 1300));
            if (reward) {
                T.set({ pose: 'twirl', face: 'love' });
                T.confetti();
                await go(T.wait(1100));
            }
            T.set({ pose: 'idle', face: 'wink' });
            await go(T.wait(350));
        }),

        /** Nobody has touched anything: a yawn, then asleep on her chain. */
        doze: () => play('doze', 0, async (go, token) => {
            if (!T.atHome()) await goHome(go);
            T.set({ pose: 'yawn', face: 'sleepy', flip: false });
            await go(T.wait(2100));
            T.set({ pose: 'lean-sleep', face: 'asleep' });
            setZzz({ x: S.pos.x + S.size * 0.2, y: S.pos.y + T.h() * 0.08 });
            token.asleep = true;
            // Until somebody moves: the touch handler below carries on from here.
            await go(new Promise((done) => { token.wake = done; }));
            setZzz(null);
            T.set({ pose: 'cheer', face: 'wow' });
            T.say('oops', 1300);
            await go(T.wait(700));
            T.set({ pose: 'wave', face: 'shy' });
            await go(T.wait(1100));
        }),

        /** There are pieces in the cart and she thinks they are being left. */
        forgot: () => play('forgot', 2, async (go) => {
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'idle', face: 'plead', flip: false });
            await go(T.wait(500));
            T.set({ pose: 'point-r', point: 84 });
            T.say('forgot', 2800);
            await go(T.wait(2600));
            T.set({ pose: 'idle', face: 'sad', point: 58 });
            await go(T.wait(800));
        }),

        /** Her gift: a coin for a shopper who has looked a long while and picked nothing. */
        gift: () => play('gift', 2, async (go) => {
            const offer = live.current.gift.offer;
            if (!offer) return;
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'lean-think', face: 'curious', flip: false });
            T.gaze(0, -2.2);
            await go(T.wait(900));
            T.gaze(0, 0);
            T.set({ pose: 'idle', face: 'wow' });
            const res = await go(fetchJson(offer.url, { method: 'POST' }).catch(() => null));
            if (!res?.ok) {
                T.set({ face: 'shy' });
                await go(T.wait(600));
                return;
            }
            T.poof(T.hand().x, T.hand().y - 6, 6, ['#fbd77c', '#fff2b6', '#f2b632']);
            T.set({ pose: 'give', face: 'giving' });
            T.say('gift', 4200, res.held.text);
            await go(T.wait(2700));
            T.set({ face: 'cheeky' });
            await go(T.wait(1300));

            // Tossed down to the cart, where it stays.
            const o = T.orb();
            T.gaze(-2, 2);
            T.set({ pose: 'toss', face: 'joy' });
            if (o) {
                const a = { x: T.hand().x - 9, y: T.hand().y - 9 };
                const b = { x: o.left + o.width / 2 - 9, y: o.top + o.height / 2 - 9 };
                const coin = T.bit('nc-coin-fly');
                await go(T.run(coin.animate(
                    [
                        { transform: `translate(${a.x}px,${a.y}px) scale(1)` },
                        { transform: `translate(${(a.x + b.x) / 2 - 16}px,${Math.min(a.y, b.y) - 30}px) scale(1.15) rotate(260deg)`, easing: 'cubic-bezier(.4,0,.9,.6)' },
                        { transform: `translate(${b.x}px,${b.y}px) scale(.9) rotate(540deg)` },
                    ],
                    { duration: Math.max(620, Math.min(900, Math.hypot(b.x - a.x, b.y - a.y) * 1.8)), easing: 'cubic-bezier(.2,.6,.4,1)', fill: 'forwards' },
                )));
                T.drop(coin);
                T.poof(b.x + 9, b.y + 9, 7, ['#fbd77c', '#fff2b6', '#f2b632']);
            }
            setGiven(res.held);
            T.gaze(0, 0);
            T.set({ pose: 'clap', face: 'joy' });
            await go(T.wait(1300));
        }),

        /** The coin is still circling an empty cart: a reminder that it is there. */
        giftWaiting: () => play('giftWaiting', 1, async (go) => {
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'point-r', face: 'wink', flip: false, point: 100 });
            T.say('giftWaiting', 2600, live.current.held?.text || '');
            await go(T.wait(2500));
            T.set({ pose: 'idle', face: 'joy', point: 58 });
            await go(T.wait(500));
        }),

        /**
         * The screen has stood still: she asks why, and leads the way to the
         * premium necklaces, where delivery becomes free. On a product page,
         * or already there, she stays and does it on the spot: nobody is
         * pulled away from a piece they are looking at.
         */
        tour: () => play('tour', 2, async (go) => {
            const L = live.current;
            const tour = L.gift.delivery?.tour;
            const there = tour ? new URL(tour.url, window.location.origin) : null;
            const stay = !there || there.pathname === window.location.pathname || L.component === 'Product';
            if (!T.atHome()) await goHome(go, 110);
            T.set({ pose: 'lean-think', face: 'curious', flip: false });
            T.gaze(0, -2.2);
            await go(T.wait(700));
            T.gaze(0, 0);
            T.set({ pose: 'wave', face: 'wow' });
            T.say(stay ? 'stoppedStay' : 'stopped', 4200);
            await go(T.wait(2600));
            T.set({ pose: 'idle', face: 'cheeky' });
            await go(T.wait(1500));
            if (stay) { await freeDelivery(go); return; }
            T.set({ pose: 'cheer', face: 'joy' });
            T.say('come', 1200);
            await go(T.wait(900));
            seen.bump('tourgo');
            router.visit(there.pathname + there.search);
            // The page changes under her; the new one carries on from "arrived".
            await go(T.wait(6000));
        }),

        /** On the page she led the shopper to. */
        arrived: () => play('arrived', 2, async (go) => {
            if (!T.atHome()) await goHome(go, 150);
            T.gaze(0, -2.4);
            T.set({ pose: 'point-l', face: 'joy', flip: false, point: 150 });
            T.say('look', 2400);
            await go(T.wait(2300));
            T.set({ point: 58 });
            await freeDelivery(go);
        }),

        /**
         * Back from the checkout without ordering: the cart alight, and free
         * delivery. Every time, and also when delivery was free already.
         */
        fire: () => play('fire', 3, async (go) => {
            if (!T.atHome()) await goHome(go, 150);
            T.gaze(-1.5, 1.5);
            T.set({ pose: 'wave', face: 'wow', flip: false });
            T.say('back', 1900);
            await go(T.wait(1900));
            T.gaze(0, 0);
            T.set({ pose: 'lean-think', face: 'cheeky' });
            T.say('trick', 1600);
            await go(T.wait(1600));
            if (await freeDelivery(go, true)) return;
            // Nothing left to give: she can only ask.
            T.set({ pose: 'point-r', face: 'plead', point: 84 });
            T.say('forgot', 2800);
            await go(T.wait(2600));
            T.set({ pose: 'idle', face: 'sad', point: 58 });
            await go(T.wait(700));
        }),

        /** An order is placed: into the cart button she goes, and dances. */
        intoCart: () => play('intoCart', 3, async (go) => {
            const o = T.orb();
            if (!o) return;
            // Off the header first, if that is where the order found her.
            if (!S.hang && S.pos.y < window.innerHeight * 0.6) await goHome(go, 150);
            T.set({ pose: 'cheer', face: 'joy', flip: false });
            await go(T.wait(800));
            await alight(go, T.baseY(), 460);
            const by = T.byCart();
            if (by) await walkTo(go, by.x, 170);
            T.set({ pose: 'cheer', face: 'joy', flip: false });
            await go(T.wait(500));
            await go(T.crouch());
            await go(Promise.all([
                T.glide(o.left + o.width / 2 - S.size / 2, o.top - T.h() * 0.2, 420, { lift: 30 }),
                T.wait(300).then(() => T.hide(140)),
            ]));
            setInCart({ x: o.left + o.width / 2, y: o.top + o.height * 0.62 });
            await go(T.wait(6500));
            setInCart(null);
            await appear(go);
        }, { stay: true }),
    };

    // ── When she does what ──────────────────────────────────────────────
    // Any touch at all: she is being ignored, not pressed. It resets the
    // clock she falls asleep by, wakes her if she has, and when the page is
    // scrolled her eyes follow it for a moment.
    useEffect(() => {
        let lastY = window.scrollY;
        let eyes;
        const touched = (e) => {
            const away = Date.now() - S.touched;
            S.touched = Date.now();
            if (S.token?.asleep && S.token.wake) { S.token.asleep = false; S.token.wake(); }
            // Her gift went to a screen nobody was holding: say so now that somebody is.
            if (S.giftUnseen && S.token?.name === 'gift') S.giftUnseen = false;
            if (S.giftUnseen && !S.token && !S.hidden && away > 8000) { S.giftUnseen = false; scenes.giftWaiting(); }
            if (e.type !== 'scroll' || S.token || S.hidden) return;
            const y = window.scrollY;
            if (Math.abs(y - lastY) < 24) return;
            T.gaze(0, y > lastY ? -2.2 : 1.6);
            lastY = y;
            clearTimeout(eyes);
            eyes = setTimeout(() => { if (!S.token) T.gaze(0, 0); }, 700);
        };
        const opts = { passive: true, capture: true };
        const events = ['scroll', 'pointerdown', 'pointermove', 'keydown', 'touchstart'];
        events.forEach((e) => window.addEventListener(e, touched, opts));
        // Time spent in another app is not a shopper standing still.
        const seenAgain = () => { if (!document.hidden) S.touched = Date.now(); };
        document.addEventListener('visibilitychange', seenAgain);
        // The pop-up checkout opening counts as going to the checkout.
        const toCheckout = () => { if (!seen.get('co')) seen.bump('co'); };
        window.addEventListener('quick-checkout:open', toCheckout);
        return () => {
            clearTimeout(eyes);
            events.forEach((e) => window.removeEventListener(e, touched, opts));
            document.removeEventListener('visibilitychange', seenAgain);
            window.removeEventListener('quick-checkout:open', toCheckout);
        };
    }, []);

    // The screen changed size (a phone's address bar folding away, a turn of
    // the phone): at home she simply stays at home.
    useEffect(() => {
        const fit = () => {
            // The sheet is exactly one screen tall, so a place on it is a place on the screen.
            stage.current?.style.setProperty('--nc-vh', `${window.innerHeight}px`);
            const next = sizeFor(live.current.gift.size);
            if (next !== S.size) { S.size = next; setSize(next); }
            const home = T.home();
            if (home && S.hang && !S.token && !S.hidden) T.place(home.x, home.y);
        };
        fit();
        window.addEventListener('resize', fit);
        window.visualViewport?.addEventListener('resize', fit);
        return () => { window.removeEventListener('resize', fit); window.visualViewport?.removeEventListener('resize', fit); };
    }, [gift.size]);

    // One heartbeat decides everything that is not a reaction.
    useEffect(() => {
        const page = { at: Date.now(), nudged: false, mirrored: false, tricks: 0 };
        S.page = page;
        if (live.current.cart.count > 0 && !S.cartAt) S.cartAt = Date.now();
        setInCart(null);
        // The page changed under the scene that changed it.
        if (S.token?.name === 'tour') stop();

        const tick = setInterval(() => {
            const L = live.current;
            const now = Date.now();
            // Been to the checkout: remembered until an order, or until she has answered it.
            if (L.component === 'Checkout' && !seen.get('co')) seen.bump('co');
            if (L.component === 'Confirmation') seen.reset('co');
            const home = T.home();
            // A page with no bottom bar (the checkout): she is not on it.
            if (!home) {
                if (!S.hidden) { stop(); actor.current.style.opacity = 0; S.hidden = true; }
                setOrbAt(null);
                return;
            }
            const o = T.orb();
            setOrbAt((was) => {
                const next = { x: Math.round(o.left + o.width / 2), y: Math.round(o.top + o.height / 2), r: Math.round(o.width / 2 + 6) };
                return was && was.x === next.x && was.y === next.y && was.r === next.r ? was : next;
            });
            // A piece is in the air: that scene has her.
            if (L.cart.thrown) { S.since = now; return; }
            if (S.token) return;
            const here = now - page.at;
            const quiet = now - S.touched;
            const rested = now - S.since;
            const busy = T.busy();

            // ?mascot=crawl (or any scene's name) plays that one, to look it over.
            const asked = /[?&]mascot=([a-zA-Z]+)/.exec(window.location.search)?.[1];
            if (asked && scenes[asked] && !['appear', 'home'].includes(asked)) {
                if (!page.asked && here > 1200 && asked === 'catch') { page.asked = true; L.cart.setThrown({ id: `look-${now}`, name: 'Rose heart earrings', image: document.querySelector('main img')?.currentSrc || null }); }
                else if (!page.asked && here > 1200) { page.asked = true; scenes[asked](asked === 'cheer' && /reward/.test(window.location.search) ? 'reward' : undefined); }
                else if (S.hidden && page.asked && here > 3000) scenes.appear();
                return;
            }
            if (L.component === 'Confirmation') {
                if (!page.partied && here > 900) { page.partied = true; scenes.intoCart(); }
                return;
            }
            if (S.hidden) {
                if (busy) return;
                if (!seen.get('intro') && T.top()) { if (here > 1400) { seen.bump('intro'); scenes.intro(); } return; }
                if (here > 400) scenes.appear();
                return;
            }
            if (!T.atHome()) {
                // The bar moved a little under her (the address bar): stay put on it.
                if (S.hang && Math.abs(S.pos.x - home.x) < 40 && Math.abs(S.pos.y - home.y) < 140) T.place(home.x, home.y); else scenes.home();
                return;
            }
            if (busy) { S.since = now; return; }

            const shopping = !['Cart', 'Checkout'].includes(L.component);
            // She led the shopper here: carry on where she left off.
            if (seen.get('tourgo')) { if (here > 900) { seen.reset('tourgo'); scenes.arrived(); } return; }
            // Back from the checkout, and no order: the cart alight. Every
            // time: it used to be once a visit, and a second look found nothing.
            if (seen.get('co') && here > 1200) { seen.reset('co'); scenes.fire(); return; }
            const field = document.activeElement;
            const typing = !!field && ['INPUT', 'TEXTAREA', 'SELECT'].includes(field.tagName);
            const watching = [...document.querySelectorAll('video')].some((v) => !v.paused && !v.muted && !v.ended);
            // A still screen: she asks why, and leads the way.
            const tour = L.gift.delivery?.tour;
            if (tour && !seen.get('tour') && shopping && !typing && !watching && quiet > tour.after * 1000 && rested > 5000 && here > 5000) {
                seen.bump('tour'); scenes.tour(); return;
            }
            // Her gift: the screen untouched for a while, and nothing in the bag.
            if (L.gift.offer && !L.held && !S.gifted && shopping && !typing && L.cart.count === 0 && quiet > L.gift.offer.after * 1000 && rested > 4000 && here > 3000) {
                S.gifted = true; S.giftUnseen = true; scenes.gift(); return;
            }
            // Not once she has put it in the cart: that is no time to push.
            if (L.component === 'Product' && !page.nudged && !page.added && here > 9000 && quiet > 1500 && quiet < 30000 && seen.get('nudge') < 4) {
                page.nudged = true; seen.bump('nudge'); scenes.nudge(); return;
            }
            if (L.component === 'Product' && !page.mirrored && here > 24000 && rested > 9000 && quiet < 20000 && seen.get('mirror') < 2) {
                page.mirrored = true; seen.bump('mirror'); scenes.mirror(); return;
            }
            if (L.cart.count > 0 && shopping && seen.get('forgot') < 2 && rested > 12000 && now - (S.cartAt || now) > 75000 && quiet < 15000) {
                S.cartAt = now + 240000; seen.bump('forgot'); scenes.forgot(); return;
            }
            if (L.held && L.cart.count === 0 && shopping && rested > 45000 && quiet < 15000 && seen.get('giftWaiting') < 2) {
                seen.bump('giftWaiting'); scenes.giftWaiting(); return;
            }
            if (quiet > 100000 && rested > 20000 && seen.get('doze') < 3) { seen.bump('doze'); scenes.doze(); return; }
            if (rested > S.nextTrick && quiet < 25000 && page.tricks < 2 && seen.get('trick') < 12) {
                const name = pick(['faces', 'crawl', 'stroll', 'climb', 'magic', 'faces', 'stroll'].filter((n) => n !== S.lastTrick));
                S.lastTrick = name; S.nextTrick = rand(48000, 78000);
                page.tricks += 1; seen.bump('trick');
                scenes[name]();
                return;
            }
            if (now > S.nextIdle && quiet < 40000) scenes.idle();
        }, 1000);

        return () => clearInterval(tick);
    }, [url, component]);
    if (S.nextTrick === undefined) S.nextTrick = rand(34000, 54000);
    useEffect(() => () => stop(), []);

    // A piece was added: it is hers to catch and throw. On a page she is not
    // on (no bottom bar) the cart button simply rings and a note says so.
    // `finish` is safe to call twice, and is called by itself if the scene
    // was cut short, so a piece is never left in the air.
    const thrownId = cart.thrown?.id;
    useEffect(() => {
        const piece = live.current.cart.thrown;
        if (!piece) return undefined;
        let done = false;
        const finish = () => {
            if (done) return;
            done = true;
            const c = live.current.cart;
            c.land();
            c.setThrown((t) => (t?.id === piece.id ? null : t));
            setCard((was) => (was?.id === piece.id ? { ...was, out: true } : was));
            setTimeout(() => setCard((was) => (was?.id === piece.id ? null : was)), 1500);
        };
        if (!scenes.catch(piece, finish)) {
            live.current.cart.showToast?.(`${piece.name} added to cart ✓`);
            finish();
            return undefined;
        }
        const late = setTimeout(finish, 6000);
        return () => { clearTimeout(late); finish(); };
    }, [thrownId]);

    // A piece landed in the cart (she threw it in): she cheers. If that
    // unlocked free delivery or a reward on the ladder she celebrates it, and
    // the first piece after her gift takes the gift off.
    const unlocked = (cart.gift?.tiers || []).filter((t) => t.unlocked).length;
    const was = useRef({ landed: cart.landed, unlocked, free: cart.freeShipping, count: cart.count });
    useEffect(() => {
        const before = was.current;
        was.current = { landed: cart.landed, unlocked, free: cart.freeShipping, count: cart.count };
        if (cart.count > before.count) {
            S.cartAt = Date.now();
            if (S.page) S.page.added = true;
            // The count moves before the piece lands: remember that this is the one her gift came off.
            if (before.count === 0 && live.current.held) S.giftUsed = live.current.held.text;
        }
        if (cart.count === 0) S.cartAt = null;
        if (cart.landed === before.landed || S.hidden || T.busy()) return;
        const giftUsed = S.giftUsed;
        S.giftUsed = null;
        const reward = giftUsed ? 'giftUsed' : cart.freeShipping && !before.free ? 'freeDelivery' : unlocked > before.unlocked ? 'reward' : null;
        scenes.cheer(reward, giftUsed || '');
    }, [cart.landed, unlocked, cart.freeShipping, cart.count]);

    // Coming back to a tab with a cart in it: the cart left behind.
    useEffect(() => {
        const back = () => {
            if (document.hidden) return;
            setTimeout(() => {
                const L = live.current;
                if (L.cart.count > 0 && !S.token && !S.hidden && !T.busy() && seen.get('forgot') < 2 && !['Cart', 'Checkout', 'Confirmation'].includes(L.component)) {
                    seen.bump('forgot'); S.cartAt = Date.now() + 240000; scenes.forgot();
                }
            }, 900);
        };
        document.addEventListener('visibilitychange', back);
        return () => document.removeEventListener('visibilitychange', back);
    }, []);

    // What she says sits above her head, kept on the screen.
    const bubble = useRef(null);
    useLayoutEffect(() => {
        const el = bubble.current;
        if (!el || !said) return;
        const w = el.offsetWidth;
        const x = Math.max(6, Math.min(window.innerWidth - w - 6, said.x - w / 2));
        const above = said.y - el.offsetHeight - 6 > 4;
        el.style.translate = `${Math.round(x)}px ${Math.round(above ? said.y - el.offsetHeight - 6 : said.y + S.size * 1.25 + 8)}px`;
        el.style.transformOrigin = `${Math.round(Math.max(12, Math.min(w - 12, said.x - x)))}px ${above ? "100%" : "0%"}`;
        el.style.setProperty('--nc-tail', `${Math.max(12, Math.min(w - 12, said.x - x))}px`);
        if (above) el.removeAttribute('data-below'); else el.setAttribute('data-below', '');
    }, [said]);

    return (
        <>
            <div className="nc-stage" aria-hidden="true">
            <div ref={stage} className="nc-stage-sheet">
                {flash && <div className="nc-flash" />}
                <div ref={actor} className={`nc-actor ${look.flip ? 'nc-actor-flip' : ''} ${look.pose.startsWith('hang') ? 'nc-actor-hang' : ''}`} style={{ '--nc-size': `${size}px`, opacity: 0 }}>
                    {/* Her chain comes down from above to the ring in her
                        hand, and the three of them swing as one. */}
                    <div ref={swing} className="nc-swing">
                        <i className="nc-chain" /><i className="nc-grip" />
                        <Girl pose={look.pose} face={look.face} outfit={look.outfit} style={{ '--nc-point': `${look.point}deg` }} />
                    </div>
                </div>
                {/* Her gift, at the cart: circling while the bag is empty, a
                    tag once it has come off what is in it. */}
                {(held || delivered || fire) && orbAt && (
                    <div className="nc-gift" style={{ transform: `translate(${orbAt.x}px,${orbAt.y}px)`, '--nc-r': `${orbAt.r}px` }}>
                        {fire && (
                            <span className="nc-fire">
                                {[[0, -8, 26, '.4s', '2px'], [-13, -4, 18, '.34s', '-2px'], [12, -5, 20, '.46s', '1px'], [-22, 2, 13, '.3s', '-1px'], [21, 1, 14, '.38s', '2px'], [-5, -20, 12, '.28s', '1px']].map(([x, y, sz, d, sway], k) => (
                                    <i key={k} style={{ '--x': `${x}px`, '--y': `${y}px`, '--s': `${sz}px`, '--d': d, '--sway': sway }} />
                                ))}
                            </span>
                        )}
                        {held && (cart.count > 0
                            ? <b className="nc-gift-tag">−{held.text}</b>
                            : <span className="nc-gift-orbit"><i className="nc-gift-coin">৳</i></span>)}
                        {delivered && !fire && <b className="nc-tag-free" lang={lang ? 'bn' : 'en'}>{line('tagFree')}</b>}
                    </div>
                )}
                {banner && <div className="nc-banner" lang={lang ? 'bn' : 'en'}><b>{banner.title}</b><span>{banner.sub}</span></div>}
                {said && <div ref={bubble} key={said.text} className="nc-say" lang={lang ? 'bn' : 'en'}>{said.text}</div>}
                {zzz && <div className="nc-zzz" style={{ transform: `translate(${zzz.x}px,${zzz.y}px)` }}><i>Z</i><i>z</i><i>z</i></div>}
                {inCart && (
                    <div className="nc-incart" style={{ '--nc-w': `${Math.round(size * 0.76)}px`, left: `${inCart.x - size * 0.38}px`, top: `${inCart.y - size * 0.95}px` }}>
                        <Girl pose="dance" face="joy" outfit="gown" />
                    </div>
                )}
            </div>
            </div>
            {/* The piece just added: what it was, and the photo she catches.
                Above the drawers, as the delivery boy's card was. */}
            {card && (
                <div key={card.id} className="nc-runcard inset-0" aria-hidden="false">
                    <div className="absolute right-3 top-[calc(env(safe-area-inset-top)+4.75rem)] w-[min(18.5rem,calc(100vw-1.5rem))]">
                        <div ref={cardEl} role="status" className={`nc-card ${card.out ? 'nc-card-out' : ''} relative flex min-h-[76px] items-center rounded-[22px] border border-line/70 bg-white/95 py-3 pl-[84px] pr-4 shadow-[0_24px_60px_-24px_rgb(23_40_61/0.5)] backdrop-blur`}>
                            <span className="nc-card-thumb" aria-hidden="true">{card.image && <img src={card.image} alt="" />}</span>
                            <div className="min-w-0">
                                <p className="text-[14px] font-semibold text-navy">Added to your cart</p>
                                <p className="mt-0.5 truncate text-[12.5px] text-soft">{card.name}</p>
                            </div>
                        </div>
                    </div>
                    <span ref={photoEl} aria-hidden="true" className="nc-photo" style={{ width: 34, height: 34, opacity: 0 }}>
                        {card.image && <img src={card.image} alt="" />}
                    </span>
                </div>
            )}
            {under && createPortal(
                <div className={`nc-crosser ${under.flip ? 'nc-actor-flip' : ''}`} style={{ '--nc-w': `${Math.round(size * 0.8)}px`, '--nc-from': `${under.from}px`, '--nc-to': `${under.to}px`, '--nc-cross': `${under.ms}ms` }}>
                    <Girl pose="crawl" face="cheeky" outfit="gown" />
                </div>,
                under.slot,
            )}
        </>
    );
}

/** ?mascot=gallery: every mood and every pose, to look her over. */
function Gallery() {
    const poses = ['hang', 'hang-wave', 'hang-kick', 'hang-think', 'hang-hum', 'hang-sleep', 'hang-cheer', 'hang-point', 'hang-give', 'hang-mirror', 'hang-catch', 'hang-throw', 'hang-ride', 'idle', 'lean', 'lean-tap', 'lean-think', 'lean-hum', 'lean-sleep', 'wave', 'walk', 'sit', 'sleep', 'yawn', 'slide', 'climb', 'crawl', 'point-l', 'point-r', 'dance', 'twirl', 'cheer', 'clap', 'thanks', 'mirror', 'give', 'toss'];
    const cell = { display: 'grid', justifyItems: 'center', gap: 4, padding: '10px 4px', font: '600 11px system-ui', color: '#17283d' };
    return (
        <div style={{ position: 'fixed', inset: 0, zIndex: 300, overflow: 'auto', background: '#fcfaf6', padding: 16 }}>
            <p style={{ font: '700 15px system-ui', color: '#17283d' }}>Her moods</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {MOODS.map((m, i) => <div key={m} style={cell}><div style={{ width: 84 }}><Girl face={m} outfit={i % 2 ? 'gown' : 'saree'} /></div>{m}</div>)}
            </div>
            <p style={{ font: '700 15px system-ui', color: '#17283d', marginTop: 12 }}>What she does</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {poses.map((p, i) => <div key={p} style={cell}><div style={{ width: 84, height: 105 }}><Girl pose={p} face={/sleep/.test(p) ? 'asleep' : p === 'yawn' ? 'sleepy' : 'happy'} outfit={i % 3 === 2 ? 'saree' : 'gown'} /></div>{p}</div>)}
            </div>
            <p style={{ font: '700 15px system-ui', color: '#17283d', marginTop: 12 }}>The delivery boy</p>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(92px, 1fr))' }}>
                {['idle', 'run', 'catch', 'throw', 'cheer', 'dance'].map((p) => <div key={p} style={cell}><div style={{ width: 84, height: 105 }}><Boy pose={p} face={p === 'run' ? 'proud' : 'happy'} /></div>{p}</div>)}
            </div>
        </div>
    );
}
