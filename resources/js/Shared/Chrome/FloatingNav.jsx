import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import Icon from '../Icons';
import { useCart } from '../CartContext';
import { HeartGlyph, useLoved } from '../Loved';
import { useMobileNav } from './MobileDrawer';

// The menu button, loved items and the bag as buttons that float in the corner
// her thumb rests in (owner, 27 Dec 2026: "make it floating sticky", then
// "menu and loved item hides auto when moved down in phone, keep them fix and
// floating"). They come in once the page scrolls and stay; the header keeps
// its own all along. Each has its switch in Admin → Menu → Floating buttons.
const OUT = 160;    // in from here down …
const BACK = 100;   // … and away from here up, where the header's are at hand

/** Which of the three are floating at this moment: { menu, loved, bag }. */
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
    return { menu: past && !!on.menu, loved: past && !!on.loved, bag: past && !!on.bag && component !== 'Cart' };
}

/** What a screen reader says for either bag button. */
export const bagLabel = (count) => (count > 0 ? `Cart, ${count} item${count === 1 ? '' : 's'}` : 'Cart, empty');

/** The number on a button; `key` makes it pop each time it changes. */
export function Count({ count, className = '' }) {
    if (!count) return null;
    return <span key={count} aria-hidden="true" className={`pop-in absolute grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10px] font-bold tabular-nums ring-2 ${className}`}>{count}</span>;
}

export default function FloatingNav({ menu, loved, bag, className = '' }) {
    const { count, openDrawer } = useCart();
    const nav = useMobileNav();
    const love = useLoved();
    const round = `pop-in relative grid h-11 w-11 place-items-center rounded-full shadow-lg transition duration-200 hover:scale-105 active:scale-95 md:h-14 md:w-14 ${className}`;
    const plain = 'border border-line bg-white text-navy';
    const badge = '-right-1 -top-1 bg-navy text-white ring-white';

    return (
        <>
            {menu && (
                <button type="button" onClick={nav.toggle} aria-label="Menu" aria-expanded={nav.open} className={`${round} ${plain} lg:hidden`}>
                    <MenuGlyph open={nav.open} />
                </button>
            )}
            {loved && (
                <button type="button" onClick={() => love.setOpen(true)} aria-haspopup="dialog" aria-label={`Loved items, ${love.count}`} title="Loved items" className={`${round} ${plain}`}>
                    <HeartGlyph on={love.count > 0} className="h-[21px] w-[21px]" />
                    <Count count={love.count} className={badge} />
                </button>
            )}
            {bag && (
                <button type="button" onClick={openDrawer} aria-haspopup="dialog" aria-label={bagLabel(count)} title="Cart" className={`${round} sun-grad`}>
                    <Icon name="bag" className="h-[21px] w-[21px]" strokeWidth={1.7} />
                    <Count count={count} className={badge} />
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
