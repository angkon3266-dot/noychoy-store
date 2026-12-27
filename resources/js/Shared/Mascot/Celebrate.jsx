import { useEffect, useMemo, useState } from 'react';
import { Boy, Girl } from './Figures';
import './mascot.css';

const still = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/**
 * The thank-you page (owner, 27 Dec 2026: "the thank you page will have an
 * animated figure thanking and dancing and celebrating … the idea is to give
 * the customer a premium feel"). The girl puts her hands together, then
 * dances, then jumps; the delivery boy who carried the piece dances beside
 * her, and confetti goes up once as the page opens. It sits in the page, above
 * the words, and cannot be pressed.
 */
export function Party({ girl = true }) {
    const [act, setAct] = useState(0);
    useEffect(() => {
        if (still()) return undefined;
        // thanks → dance → jump → dance, then round again, a little slower.
        const beats = [2400, 3600, 1500, 3200];
        let i = 0;
        let timer;
        const next = () => { i = (i + 1) % beats.length; setAct(i); timer = setTimeout(next, beats[i]); };
        timer = setTimeout(next, beats[0]);
        return () => clearTimeout(timer);
    }, []);

    const her = [['thanks', 'shy'], ['dance', 'joy'], ['cheer', 'love'], ['twirl', 'proud']][act];
    const him = [['cheer', 'joy'], ['dance', 'happy'], ['cheer', 'joy'], ['dance', 'proud']][act];

    return (
        <div className="nc-party" aria-hidden="true">
            <Confetti />
            {girl && <Girl pose={her[0]} face={her[1]} outfit="gown" />}
            <Boy pose={him[0]} face={him[1]} />
        </div>
    );
}

/** One burst, out from the middle and down. */
export function Confetti({ count = 34 }) {
    const bits = useMemo(() => Array.from({ length: count }, (_, i) => {
        const a = Math.PI * (0.08 + 0.84 * Math.random());       // up and out, never straight down
        const d = 70 + Math.random() * 150;
        return {
            x: `${Math.round(Math.cos(a) * d * (i % 2 ? 1 : -1))}px`,
            y: `${Math.round(-Math.sin(a) * d * 0.8)}px`,
            r: `${Math.round(-400 + Math.random() * 800)}deg`,
            t: `${(1.5 + Math.random() * 0.9).toFixed(2)}s`,
            d: `${(Math.random() * 0.35).toFixed(2)}s`,
            c: ['#f38b18', '#fbd77c', '#17283d', '#e8425a', '#3fa7a0', '#f9ae2e'][i % 6],
        };
    }), [count]);

    return (
        <span className="nc-confetti">
            {bits.map((b, i) => <i key={i} style={{ '--x': b.x, '--y': b.y, '--r': b.r, '--t': b.t, '--d': b.d, background: b.c, borderRadius: i % 3 ? 2 : 99 }} />)}
        </span>
    );
}

/**
 * The top of the checkout (owner, 27 Dec 2026: "when someone proceeds to
 * checkout, the cart bag will open and pour it and then the items will come,
 * shown one after another … clean and premium"). The bag tips over and the
 * pieces she is buying come out of it into a row, one after another, each
 * with how many. The girl has a little dance beside them, then stands by.
 * Photos only: the one order summary stays where it is, above Place order.
 */
export function Pour({ items = [], girl = true }) {
    // Wait a beat, so the page is there before anything moves.
    const [go, setGo] = useState(false);
    const [mood, setMood] = useState(['idle', 'happy']);
    useEffect(() => {
        const timers = [setTimeout(() => setGo(true), 180)];
        if (!still()) {
            const landed = 700 + items.length * 130;
            timers.push(setTimeout(() => setMood(['clap', 'joy']), landed));
            timers.push(setTimeout(() => setMood(['dance', 'joy']), landed + 900));
            timers.push(setTimeout(() => setMood(['idle', 'happy']), landed + 4200));
        }
        return () => timers.forEach(clearTimeout);
    }, []);

    if (!items.length) return null;

    return (
        <div className="nc-pour" data-go={go ? '' : undefined} aria-hidden="true">
            <span className="nc-pour-bag">
                <svg viewBox="0 0 46 46" className="h-full w-full">
                    <path d="M15 17v-4.500a8 8 0 0 1 16 0V17" fill="none" stroke="var(--sun-from, #f38b18)" strokeWidth="2.400" strokeLinecap="round" />
                    <path d="M7.500 17h31l2.200 20.500a4.500 4.500 0 0 1 -4.500 5H9.800a4.500 4.500 0 0 1 -4.500 -5Z" fill="#17283d" />
                    <path d="M7.500 17h31l.4 3.400h-31.800Z" fill="#22364f" />
                    <path d="M18.500 30l3.300 3.300 6 -6.800" fill="none" stroke="var(--sun-from, #f38b18)" strokeWidth="2.400" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
            </span>
            <span className="nc-pour-row">
                {items.map((item, i) => (
                    <span key={item.key ?? i} className="nc-pour-item" style={{ '--i': i }}>
                        {item.image && <img src={item.image} alt="" width="48" height="48" decoding="async" />}
                        {item.qty > 1 && <b>{item.qty}</b>}
                    </span>
                ))}
            </span>
            {girl && <span className="nc-pour-girl"><Girl pose={mood[0]} face={mood[1]} outfit="gown" /></span>}
        </div>
    );
}
