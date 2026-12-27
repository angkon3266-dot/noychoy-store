import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { fetchJson } from './format';

// Which pieces she has loved (the server's `lovedIds`; the product page has a `loved` of its own), shared by the
// header's heart and its number, the hearts on the cards, the product page and
// the loved-items pop-up, so a tap on any of them shows on all of them at once.
const LovedContext = createContext({ ids: [], count: 0, has: () => false, toggle: () => {}, open: false, setOpen: () => {} });

export function LovedProvider({ children }) {
    const { props } = usePage();
    const [ids, setIds] = useState(props.lovedIds || []);
    const [open, setOpen] = useState(false);
    const busy = useRef(new Set());

    // The server's list wins after every page.
    const server = (props.lovedIds || []).join(',');
    useEffect(() => { if (props.lovedIds) setIds(props.lovedIds); }, [server]);

    const set = useCallback((id, on) => setIds((list) => (on ? [id, ...list.filter((i) => i !== id)] : list.filter((i) => i !== id))), []);

    /** Love or un-love a piece. Resolves to the server's answer, or null. */
    const toggle = useCallback(async (id, url, on) => {
        if (busy.current.has(id)) return null;
        busy.current.add(id);
        set(id, on);
        try {
            const res = await fetchJson(on ? url : `${url}${url.includes('?') ? '&' : '?'}remove=1`, { method: 'POST' });
            set(id, res.loved);
            return res;
        } catch (e) {
            set(id, !on);
            return null;
        } finally {
            busy.current.delete(id);
        }
    }, [set]);

    const value = useMemo(() => ({ ids, count: ids.length, has: (id) => ids.includes(id), toggle, open, setOpen }), [ids, toggle, open]);

    return <LovedContext.Provider value={value}>{children}</LovedContext.Provider>;
}

export const useLoved = () => useContext(LovedContext);

/** A piece's love address from its card: its own love_url, else /product/{slug}/love. */
export function loveUrl(card) {
    if (card.love_url) return card.love_url;
    try {
        return `${new URL(card.url, window.location.origin).pathname.replace(/\/$/, '')}/love`;
    } catch (e) {
        return null;
    }
}

export function HeartGlyph({ on, className = 'w-5 h-5' }) {
    return (
        <svg className={`${className} transition-transform duration-300 ${on ? 'scale-110 text-[#b4503a]' : ''}`} fill={on ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.7" viewBox="0 0 24 24" aria-hidden="true"><path strokeLinecap="round" strokeLinejoin="round" d="M21 8.25c0-2.485-2.02-4.5-4.5-4.5-1.74 0-3.25.99-4 2.44-.75-1.45-2.26-2.44-4-2.44A4.5 4.5 0 003 8.25c0 7.22 9 12 9 12s9-4.78 9-12z" /></svg>
    );
}
