import { useCallback, useEffect, useLayoutEffect, useRef } from 'react';

// A textarea that grows with what is typed (owner, 2026-12-01: "the form in
// the checkout page should expand as I type"). `rows` stays the starting
// height; past `maxHeight` it stops growing and scrolls instead, so a pasted
// essay cannot push Place order off the screen.
export default function AutoTextarea({ value, rows = 2, maxHeight = 320, className = '', style, ...props }) {
    const ref = useRef(null);

    const fit = useCallback(() => {
        const el = ref.current;
        if (!el) return;
        el.style.height = 'auto';                       // back to `rows`, so it can shrink too
        const borders = el.offsetHeight - el.clientHeight;
        const want = el.scrollHeight + borders;
        el.style.height = `${Math.min(want, maxHeight)}px`;
        el.style.overflowY = want > maxHeight ? 'auto' : 'hidden';
    }, [maxHeight]);

    // Before paint, so a prefilled address opens at its full height.
    useLayoutEffect(fit, [value, fit]);

    // A turned phone or a resized window re-wraps the lines.
    useEffect(() => {
        window.addEventListener('resize', fit);
        return () => window.removeEventListener('resize', fit);
    }, [fit]);

    return (
        <textarea
            ref={ref}
            value={value}
            rows={rows}
            className={`${className} resize-none`}
            style={{ overflowY: 'hidden', ...style }}
            {...props}
        />
    );
}
