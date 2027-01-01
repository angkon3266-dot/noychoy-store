import { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';
import Icon from '../Icons';

/**
 * The bag on a cart button, heavier with every piece in it (owner, 31 Dec 2026:
 * "emon kono animation kor jeno bujha jay vitorer bag er ojon bere jacche aste
 * aste"). Empty, it is the plain outline. Each piece fills it a little more:
 * it sags on its handle, its sides bulge and its bottom rounds, until from
 * five pieces on it is stuffed, with stones showing over the rim. As a piece
 * lands the bag is pulled down on its handle and bobs, further and slower the
 * more it holds, and at rest it swings now and then like something with weight.
 *
 * The shape is worked out only while it is changing (about a second and a half
 * after a piece comes or goes); the swing is one transform, in app.css.
 * Appearance → Conversion features → "The cart's bag gets heavier" switches it
 * off, and then this is the plain bag icon.
 */
export const HEAVIEST = 5;

const n = (v) => Math.round(v * 100) / 100;

/** The drawing at a fullness of 0–1, pulled down by `pull` (48 × 48, hung from the top middle). */
function shape(full, pull) {
    const f = Math.max(0, Math.min(1.06, full));
    const top = 17.5 + 2.2 * f + pull * 0.75;               // the rim
    const low = 36.5 + 5 * f + pull;                        // the bottom corners
    const rim = 8.6 + 2.6 * f - pull * 0.05;                // half widths: rim, belly, bottom
    const belly = 10.2 + 8.6 * f - pull * 0.16;
    const base = 9.4 + 5 * f - pull * 0.1;
    const sag = 0.4 + 3 * f + pull * 0.12;                  // how far the bottom hangs through
    const mid = top + (low - top) * 0.66;
    const grip = 5.2 + 0.9 * f - pull * 0.12;               // the handle, drawn long and narrow
    return {
        body: `M${n(24 - rim)} ${n(top)}H${n(24 + rim)}C${n(24 + rim + 1.4)} ${n(top + 5)} ${n(24 + belly)} ${n(mid - 5)} ${n(24 + belly)} ${n(mid)}C${n(24 + belly)} ${n(low - 1)} ${n(24 + base + 1.5)} ${n(low)} ${n(24 + base - 1)} ${n(low)}Q24 ${n(low + sag)} ${n(24 - base + 1)} ${n(low)}C${n(24 - base - 1.5)} ${n(low)} ${n(24 - belly)} ${n(low - 1)} ${n(24 - belly)} ${n(mid)}C${n(24 - belly)} ${n(mid - 5)} ${n(24 - rim - 1.4)} ${n(top + 5)} ${n(24 - rim)} ${n(top)}Z`,
        grip: `M${n(24 - grip)} ${n(top + 3.4)}V${n(12.4 - 1.2 * f)}a${n(grip)} ${n(grip)} 0 0 1 ${n(grip * 2)} 0V${n(top + 3.4)}`,
        // What is in it, from the bottom up.
        fill: n(low + sag - (low + sag - top - 1) * Math.min(1, f * 0.94)),
        // The stones come up over the rim as it runs out of room.
        stones: n(top + 6 - 7.4 * Math.max(0, Math.min(1, (f - 0.4) / 0.6))),
        peek: f > 0.36 ? 1 : 0,
        seam: `M${n(24 - rim + 0.6)} ${n(top + 4.6)}H${n(24 + rim - 0.6)}`,
    };
}

export default function HeavyBag({ count, landed = 0, className = 'h-[42px] w-[42px]', plain = 'h-[23px] w-[23px]', strokeWidth = 1.6 }) {
    const on = usePage().props.chrome?.heavyBag !== false;
    const load = Math.min(HEAVIEST, Math.max(0, count || 0)) / HEAVIEST;
    const svg = useRef(null);
    const now = useRef({ full: load, pull: 0, speed: 0, frame: 0 });
    const goal = useRef(load);
    const clip = useRef(`nc-bag-${Math.random().toString(36).slice(2, 8)}`).current;

    const draw = () => {
        if (!svg.current) return;
        const s = shape(now.current.full, now.current.pull);
        svg.current.querySelectorAll('[data-body]').forEach((el) => el.setAttribute('d', s.body));
        svg.current.querySelector('[data-seam]').setAttribute('d', s.seam);
        svg.current.querySelector('[data-grip]').setAttribute('d', s.grip);
        svg.current.querySelector('[data-fill]').setAttribute('y', s.fill);
        svg.current.querySelector('[data-stones]').setAttribute('transform', `translate(0 ${s.stones})`);
        svg.current.querySelector('[data-stones]').setAttribute('opacity', s.peek);
    };

    const run = () => {
        const b = now.current;
        if (b.frame) return;
        let last = 0;
        const step = (t) => {
            const dt = last ? Math.min(0.032, (t - last) / 1000) : 0.016;
            last = t;
            b.full += (goal.current - b.full) * (1 - Math.exp(-dt * 3.4));
            // A weight on a spring: the fuller, the slower it bobs.
            const w = 17 - 6.5 * goal.current;
            b.speed += (-w * w * b.pull - 2 * 0.24 * w * b.speed) * dt;
            b.pull += b.speed * dt;
            const done = Math.abs(goal.current - b.full) < 0.004 && Math.abs(b.pull) < 0.05 && Math.abs(b.speed) < 0.6;
            if (done) { b.full = goal.current; b.pull = 0; b.speed = 0; }
            draw();
            b.frame = done ? 0 : requestAnimationFrame(step);
        };
        b.frame = requestAnimationFrame(step);
    };

    const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    useEffect(() => {
        goal.current = load;
        if (calm()) { now.current.full = load; draw(); } else if (Math.abs(now.current.full - load) > 0.001) run();
    }, [load, on]);

    // A piece has landed in it.
    const before = useRef(landed);
    useEffect(() => {
        if (landed === before.current) return;
        before.current = landed;
        if (!on || calm()) return;
        now.current.speed += 95 + 45 * goal.current;
        run();
    }, [landed]);

    useEffect(() => () => { cancelAnimationFrame(now.current.frame); now.current.frame = 0; }, []);

    if (!on) return <span key={landed} className={landed ? 'nc-orb-bump' : 'grid'}><Icon name="bag" className={plain} strokeWidth={strokeWidth} /></span>;

    const first = shape(now.current.full, now.current.pull);
    return (
        <svg
            ref={svg} viewBox="0 0 48 48" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round"
            className={`nc-bag shrink-0 overflow-visible ${className}`}
            style={{ '--tilt': `${load ? 2.5 + 4 * load : 0}deg`, animationDuration: `${4.5 + 2.5 * load}s` }}
        >
            <clipPath id={clip}><path data-body d={first.body} /></clipPath>
            <path data-grip d={first.grip} />
            <g data-stones opacity={first.peek} transform={`translate(0 ${first.stones})`} strokeWidth="1.3">
                <circle cx="16.6" cy="2" r="3.6" fill="#fff" />
                <circle cx="31.4" cy="2" r="3.6" fill="#fff" />
                <path d="M20.500 -3.400h7l2.500 3-6 7.400-6-7.400z" fill="#ffd27a" />
            </g>
            <path data-body d={first.body} fill="#fff" stroke="none" />
            <rect data-fill x="0" y={first.fill} width="48" height="60" fill="currentColor" stroke="none" clipPath={`url(#${clip})`} />
            <path data-body d={first.body} />
            <path data-seam d={first.seam} stroke="var(--sun-from)" strokeWidth="1.3" strokeDasharray="1.6 2.6" />
        </svg>
    );
}
