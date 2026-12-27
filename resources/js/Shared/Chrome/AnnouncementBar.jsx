import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import SmartLink from '../SmartLink';

// The bar above the header (Appearance → Announcement bar). One message at a
// time that can be read, changing with a fade, and a white button (27 Dec 2026,
// after the owner's reference); it used to be a scrolling ticker.
export default function AnnouncementBar({ config }) {
    const { props } = usePage();
    const [show, setShow] = useState(true);
    const [at, setAt] = useState(0);
    const [held, setHeld] = useState(false);
    const messages = config?.messages || [];
    const many = messages.length > 1;

    useEffect(() => {
        if (!many || held || !show) return undefined;
        const t = setInterval(() => {
            if (document.visibilityState === 'visible') setAt((i) => i + 1);
        }, (config.seconds || 6) * 1000);
        return () => clearInterval(t);
    }, [many, held, show, config?.seconds]);

    if (!config || !messages.length || !show) return null;

    const gradient = config.style !== 'colour';
    const current = at % messages.length;
    const href = config.link || props.chrome?.urls?.shop || '/shop';

    return (
        <div
            className={`nc-ui ${gradient ? 'brand-grad text-white' : ''}`}
            style={gradient ? undefined : { background: config.bg, color: config.color }}
            onMouseEnter={() => setHeld(true)} onMouseLeave={() => setHeld(false)}
            onFocus={() => setHeld(true)} onBlur={() => setHeld(false)}
        >
            <div className="mx-auto flex max-w-[1440px] items-center justify-between gap-3 py-2 pl-3.5 pr-1.5 sm:justify-center sm:px-10">
                {/* All of them share one cell, so the bar is as tall as the
                    longest from the start and never jumps as they change. */}
                <div className="grid min-w-0 text-left text-[12px] font-medium leading-[1.4] sm:text-center sm:text-[13px]">
                    {messages.map((m, i) => (
                        <p key={i} aria-hidden={i !== current} className={`col-start-1 row-start-1 self-center text-balance transition-[opacity,transform] duration-500 ease-[var(--ease-lux)] ${i === current ? 'opacity-100' : 'pointer-events-none translate-y-1.5 opacity-0'}`}>{m}</p>
                    ))}
                </div>
                <div className="flex shrink-0 items-center">
                    {config.button && (
                        <SmartLink href={href} className="relative whitespace-nowrap rounded-full bg-white px-3.5 py-1.5 text-[12px] font-semibold leading-4 text-navy transition hover:-translate-y-px hover:bg-cream after:absolute after:-inset-y-2 after:inset-x-0 after:content-['']">{config.button}</SmartLink>
                    )}
                    <button type="button" onClick={() => setShow(false)} aria-label="Close this message" className="grid h-9 w-8 place-items-center text-lg leading-none opacity-70 transition-opacity hover:opacity-100">×</button>
                </div>
            </div>
        </div>
    );
}
