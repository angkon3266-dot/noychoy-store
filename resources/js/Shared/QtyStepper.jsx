import { useState } from 'react';

const SIGN = { minus: 'M5 12h14', plus: 'M12 5v14M5 12h14' };

/**
 * − 2 + for one line of the order. The number rolls: up out of the way of a
 * bigger one, down for a smaller one (nc-roll in app.css). It stops at 1,
 * because Remove sits beside it and one tap too many on − should not take the
 * piece out of an order she is about to place; `max` is what is in stock, or
 * null when nothing limits it.
 */
export default function QtyStepper({ qty, max = null, name, disabled = false, onChange }) {
    const top = Math.min(99, max ?? 99);
    // What is on show and what it replaced, so the old number can leave as the
    // new one arrives.
    const [roll, setRoll] = useState({ now: qty, was: null });
    if (roll.now !== qty) setRoll({ now: qty, was: roll.now });
    const way = { '--d': roll.was !== null && roll.now < roll.was ? -1 : 1 };

    const btn = 'group grid h-10 w-10 shrink-0 place-items-center rounded-full text-navy transition-colors hover:bg-sand focus-visible:outline-2 focus-visible:outline-navy/50 disabled:pointer-events-none disabled:opacity-30';
    const sign = (which) => (
        <span className="grid h-7 w-7 place-items-center rounded-full transition-transform duration-150 group-active:scale-75">
            <svg aria-hidden="true" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2.2" viewBox="0 0 24 24"><path strokeLinecap="round" d={SIGN[which]} /></svg>
        </span>
    );

    return (
        <span className="inline-flex h-10 items-center rounded-full border border-line bg-white" role="group" aria-label={`Quantity of ${name}`}>
            {/* From above what is in stock, one tap comes straight down to it. */}
            <button type="button" className={btn} disabled={disabled || qty <= 1} onClick={() => onChange(Math.max(1, Math.min(qty - 1, top)))} aria-label={`One fewer ${name}`}>{sign('minus')}</button>
            <span className="relative grid h-6 w-7 place-items-center overflow-hidden text-[15px] font-semibold tabular-nums text-navy" style={way}>
                {roll.was !== null && <span key={`was-${roll.was}-${qty}`} aria-hidden="true" className="nc-roll-out absolute inset-0 grid place-items-center">{roll.was}</span>}
                <span key={`now-${qty}`} aria-hidden="true" className={roll.was !== null ? 'nc-roll-in' : ''}>{qty}</span>
                <span className="sr-only" aria-live="polite">{qty}</span>
            </span>
            <button type="button" className={btn} disabled={disabled || qty >= top} onClick={() => onChange(qty + 1)} aria-label={`One more ${name}`}>{sign('plus')}</button>
        </span>
    );
}
