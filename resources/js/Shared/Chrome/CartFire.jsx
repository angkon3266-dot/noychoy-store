import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';

/**
 * The cart catches fire as it fills (owner, 31 Dec 2026: "ekta item add korle
 * agun jora shuru hobe dhire dhire, item barte thakle agun barte thakbe, 5 ta
 * add korle full phase a jolte thakbe"). One piece lights a small flame, each
 * one more feeds it, and from five on it is in full blaze. Taking pieces out
 * lets it die down again.
 *
 * It stands behind a cart button, as the element before it in the same
 * `relative` box. Only transforms and opacity move, so the phone's compositor
 * draws it and the page's own thread stays free. Appearance → Conversion
 * features → "Fire on the cart" switches it off.
 */
const FULL = 5;
const SIZES = [0, 0.56, 0.68, 0.84, 1.0, 1.2];     // how big it burns with so many pieces

// Each flame: degrees from the top of the button, width and height at full
// size, the number of pieces that lights it, and the seconds of one flicker (three
// of them, all different, make one round of nc-lick: the fewer rounds, the
// less the page's own thread has to do).
const FLAMES = [
    [-72, 17, 25, 5, 0.83], [74, 17, 24, 5, 0.91],
    [-52, 20, 32, 4, 0.97], [54, 20, 31, 3, 0.79],
    [-32, 23, 39, 2, 0.88], [33, 22, 37, 2, 1.03],
    [-15, 24, 43, 4, 0.76], [17, 24, 44, 3, 0.94],
    [0, 27, 50, 1, 1.09],
];
// Sparks: sideways start and drift, pieces, seconds.
const SPARKS = [[-10, -13, 3, 2.3], [9, 11, 4, 2.7], [0, -5, 5, 3.1]];

export default function CartFire({ count, landed = 0, size = 50, className = '' }) {
    const on = usePage().props.chrome?.cartFire !== false;
    const heat = on ? Math.min(FULL, Math.max(0, count || 0)) : 0;
    // Drawn once there is something to burn, and lit a moment later, so that
    // it grows out of nothing instead of being there.
    const [level, setLevel] = useState(0);
    const [drawn, setDrawn] = useState(false);
    useEffect(() => {
        if (heat > 0) setDrawn(true);
        const t = setTimeout(() => setLevel(heat), 60);
        const gone = heat === 0 ? setTimeout(() => setDrawn(false), 1500) : 0;
        return () => { clearTimeout(t); clearTimeout(gone); };
    }, [heat]);

    // A piece falling in makes it leap.
    const fire = useRef(null);
    const before = useRef(landed);
    useEffect(() => {
        if (landed === before.current) return;
        before.current = landed;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        fire.current?.animate?.([{ transform: 'none' }, { transform: 'scale(1.22,1.45)', offset: 0.35 }, { transform: 'none' }], { duration: 900, delay: 90, easing: 'cubic-bezier(.3,0,.3,1)' });
    }, [landed]);

    if (!drawn) return null;
    const r = size * 0.34;
    const unit = size / 50;
    return (
        <span ref={fire} aria-hidden="true" data-level={level} className={`nc-blaze ${className}`} style={{ '--k': SIZES[level], '--heat': level / FULL }}>
            <u style={{ scale: `${unit}` }} />
            {FLAMES.map(([deg, w, h, from, s], i) => {
                const a = (deg * Math.PI) / 180;
                return (
                    <i
                        key={deg}
                        data-lit={level >= from ? '' : undefined}
                        style={{ width: w * unit, height: h * unit, left: Math.sin(a) * r - (w * unit) / 2, top: -Math.cos(a) * r - h * unit, rotate: `${deg * 0.42}deg` }}
                    >
                        <b style={{ animationDuration: `${s * 3}s`, animationDelay: `${-i * 0.37}s` }} />
                    </i>
                );
            })}
            {SPARKS.map(([x, drift, from, s], i) => level >= from && (
                <s key={x} style={{ left: x * unit, '--drift': `${drift * unit}px`, '--rise': `${-(size * 0.95 + i * 5)}px`, animationDuration: `${s}s`, animationDelay: `${i * 0.31}s` }} />
            ))}
        </span>
    );
}
