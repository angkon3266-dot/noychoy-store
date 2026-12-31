import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import Icon from '../Icons';
import { useCart } from '../CartContext';
import { HeartGlyph, useLoved } from '../Loved';
import CartFire from './CartFire';
import { useMobileNav } from './MobileDrawer';

// The menu button, loved items and the bag as buttons that float in the corner
// her thumb rests in (owner, 27 Dec 2026: "make it floating sticky", then
// "menu and loved item hides auto when moved down in phone, keep them fix and
// floating"). They come in once the page scrolls and stay; the header keeps
// its own all along. Not on phones: the bottom bar holds all three there, and
// a second set covered the Buy now buttons (BottomNav, later the same day).
// Each has its switch in Admin → Menu → Floating buttons.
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
    const { count, shown, openDrawer, landed } = useCart();
    const nav = useMobileNav();
    const love = useLoved();
    const round = `pop-in relative hidden h-14 w-14 place-items-center rounded-full shadow-lg transition duration-200 hover:scale-105 active:scale-95 md:grid ${className}`;
    const plain = 'border border-line bg-white text-navy';
    const badge = '-right-1 -top-1 bg-navy text-white ring-white';

    return (
        <>
            {menu && (
                <button type="button" onClick={nav.toggle} aria-label="Menu" aria-expanded={nav.open} className={`${round} ${plain} lg:hidden`}>
                    <MenuGlyph />
                </button>
            )}
            {loved && (
                <button type="button" onClick={() => love.setOpen(true)} aria-haspopup="dialog" aria-label={`Loved items, ${love.count}`} title="Loved items" className={`${round} ${plain}`}>
                    <HeartGlyph on={love.count > 0} className="h-[21px] w-[21px]" />
                    <Count count={love.count} className={badge} />
                </button>
            )}
            {bag && (
                <span className="relative hidden md:block">
                    {/* Behind the loved button above it, too. */}
                    <CartFire count={shown} landed={landed} size={56} className="-z-10" />
                    <button type="button" onClick={openDrawer} aria-haspopup="dialog" aria-label={bagLabel(count)} title="Cart" data-cart-icon className={`${round} sun-grad`}>
                        <CartRing landed={landed} />
                        <Icon name="bag" className="h-[21px] w-[21px]" strokeWidth={1.7} />
                        <Count count={shown} className={badge} />
                    </button>
                </span>
            )}
        </>
    );
}

/** The ring that spreads from a cart button as a piece lands in it. */
export const CartRing = ({ landed }) => (landed > 0 ? <span key={landed} aria-hidden="true" className="nc-cart-ring" /> : null);

/** The menu's own mark, a long line over a short one (the owner asked for it back, 27 Dec 2026). */
export const MenuGlyph = ({ className = 'h-6 w-6', strokeWidth = 1.7 }) => (
    <svg aria-hidden="true" viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth={strokeWidth} strokeLinecap="round">
        <path d="M3.5 8h17" /><path d="M3.5 16h11" />
    </svg>
);
