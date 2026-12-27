import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import Icon from '../Icons';
import { useCart } from '../CartContext';
import { useMobileNav } from './MobileDrawer';

// The bag and the menu button that float (owner, 27 Dec 2026: "show a bag like
// earlier and make it floating sticky … same goes for menu"). At the top of a
// page both sit in the header; once she scrolls they leave it for the corner
// her thumb rests in, above WhatsApp, so there is only ever one of each. Each
// has its own switch in Admin → Menu; switched off, it stays in the header.
const OUT = 160;    // floats from here down …
const BACK = 100;   // … and is back in the header from here up

/** Which of the two are floating at this moment: { bag, menu }. */
export function useFloatingNav() {
    const { props, component } = usePage();
    const on = props.chrome?.floatNav || {};
    const [past, setPast] = useState(false);

    useEffect(() => {
        const onScroll = () => setPast((was) => window.scrollY > (was ? BACK : OUT));
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    // On the cart page the bag is the page itself.
    return { bag: past && !!on.bag && component !== 'Cart', menu: past && !!on.menu };
}

/** What a screen reader says for either bag button. */
export const bagLabel = (count) => (count > 0 ? `Cart, ${count} item${count === 1 ? '' : 's'}` : 'Cart, empty');

/** The number on the bag; `key` makes it pop each time it changes. */
export function BagCount({ count, className = '' }) {
    if (!count) return null;
    return <span key={count} aria-hidden="true" className={`pop-in absolute grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10px] font-bold tabular-nums ring-2 ${className}`}>{count}</span>;
}

export default function FloatingNav({ bag, menu, className = '' }) {
    const { count, openDrawer } = useCart();
    const nav = useMobileNav();
    const round = 'pop-in relative grid h-12 w-12 place-items-center rounded-full transition duration-200 hover:scale-105 active:scale-95 sm:h-14 sm:w-14';

    return (
        <>
            {menu && (
                <button type="button" onClick={nav.toggle} aria-label="Menu" aria-expanded={nav.open} className={`${round} border border-line bg-white text-navy shadow-lg lg:hidden ${className}`}>
                    <MenuGlyph open={nav.open} />
                </button>
            )}
            {bag && (
                <button type="button" onClick={openDrawer} aria-haspopup="dialog" aria-label={bagLabel(count)} title="Cart" className={`${round} sun-grad shadow-lg ${className}`}>
                    <Icon name="bag" className="h-[22px] w-[22px]" strokeWidth={1.7} />
                    <BagCount count={count} className="-right-1 -top-1 bg-navy text-white ring-white" />
                </button>
            )}
        </>
    );
}

export function MenuGlyph({ open }) {
    const bar = 'absolute left-0 h-[2px] w-[18px] rounded-full bg-current transition duration-[220ms] ease-[cubic-bezier(.22,1,.36,1)]';
    return (
        <span className="relative block h-[14px] w-[18px]" aria-hidden="true">
            <span className={`${bar} top-0 ${open ? 'translate-y-[6px] rotate-45' : ''}`} />
            <span className={`${bar} top-[6px] ${open ? 'scale-x-0 opacity-0' : ''}`} />
            <span className={`${bar} top-[12px] ${open ? '-translate-y-[6px] -rotate-45' : ''}`} />
        </span>
    );
}
