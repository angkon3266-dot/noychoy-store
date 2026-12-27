import { useEffect, useState } from 'react';

const QUERY = '(max-width: 767px)';

/**
 * Is this a phone-sized screen? The animated characters are for phones only
 * (owner, 27 Dec 2026: "I want the animation on mobile only, keep PC out of
 * it"); the same width the bottom bar they live on is shown at.
 */
export default function usePhone() {
    const [phone, setPhone] = useState(() => typeof window !== 'undefined' && !!window.matchMedia?.(QUERY).matches);
    useEffect(() => {
        const mq = window.matchMedia?.(QUERY);
        if (!mq) return undefined;
        const on = () => setPhone(mq.matches);
        on();
        mq.addEventListener?.('change', on);
        return () => mq.removeEventListener?.('change', on);
    }, []);
    return phone;
}
