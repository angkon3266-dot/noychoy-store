import { usePage } from '@inertiajs/react';
import Icon, { WhatsApp } from '../Icons';
import { useCart } from '../CartContext';
import { HeartGlyph, useLoved } from '../Loved';
import SmartLink from '../SmartLink';
import CartFire from './CartFire';
import { CartRing, Count, MenuGlyph, bagLabel } from './FloatingNav';
import { useMobileNav } from './MobileDrawer';

// Mobile bottom navigation: Home · Menu · (Cart) · Loved · WhatsApp (owner,
// 27 Dec 2026: "move the loved icon at the bottom menu. Make cart at the
// middle with a round outline"). The cart glows, a light running round it,
// while there is something in it. A shop with its WhatsApp button switched off
// keeps the account in the last place.
export default function BottomNav() {
    const { props, component } = usePage();
    const chrome = props.chrome || {};
    const urls = chrome.urls || {};
    const whatsapp = chrome.floats?.whatsapp;
    // On a product the message already names it.
    const chat = (component === 'Product' && props.ui?.whatsapp?.url) || (whatsapp && `https://wa.me/${whatsapp.replace(/\D/g, '')}`);
    const { count, shown, openDrawer, landed } = useCart();
    const loved = useLoved();
    const nav = useMobileNav();

    const item = 'flex flex-col items-center justify-end gap-1 pb-1.5 text-[10.5px] font-medium tracking-[0.02em] text-navy';

    return (
        <>
            <div className="md:hidden" style={{ height: 'calc(3.5rem + env(safe-area-inset-bottom))' }} />
            <nav
                aria-label="Quick links"
                data-mascot-floor
                className="nc-vt-bottom md:hidden fixed bottom-0 inset-x-0 z-40 glass border-t border-line/70"
                style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
            >
                {/* Behind the icons: where the mascot girl crosses lying down (Mascot/Stage). */}
                <div data-mascot-under aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden" />
                <div className="relative grid h-14 grid-cols-5">
                    <SmartLink href={urls.home || '/'} className={item}>
                        <Icon name="home" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        Home
                    </SmartLink>
                    <button type="button" onClick={nav.toggle} aria-expanded={nav.open} className={item}>
                        <MenuGlyph className="h-[22px] w-[22px]" strokeWidth={1.6} />
                        Menu
                    </button>
                    <button type="button" onClick={openDrawer} aria-haspopup="dialog" aria-label={bagLabel(count)} className={item}>
                        <span className="relative -mt-5">
                            <CartFire count={shown} landed={landed} />
                            <span data-cart-icon className={`nc-orb ${shown > 0 ? 'nc-orb-on' : ''}`}>
                                <CartRing landed={landed} />
                                <span key={landed} className={landed ? 'nc-orb-bump' : ''}><Icon name="bag" className="h-[23px] w-[23px]" strokeWidth={1.6} /></span>
                                <Count count={shown} className="-right-1.5 -top-0.5 z-[2] bg-navy text-white ring-white" />
                            </span>
                        </span>
                        Cart
                    </button>
                    <button type="button" onClick={() => loved.setOpen(true)} aria-haspopup="dialog" aria-label={`Loved items, ${loved.count}`} className={item}>
                        <span className="relative">
                            <HeartGlyph on={loved.count > 0} className="h-[22px] w-[22px]" />
                            <Count count={loved.count} className="-right-2.5 -top-1.5 bg-orange text-navy ring-white" />
                        </span>
                        Loved
                    </button>
                    {chat && whatsapp ? (
                        <a href={chat} target="_blank" rel="noopener" className={item}>
                            <WhatsApp className="w-[22px] h-[22px] text-[#1da851]" />
                            WhatsApp
                        </a>
                    ) : (
                        <SmartLink href={props.customer ? urls.account : urls.login} className={item}>
                            <Icon name="userFull" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                            {props.customer ? 'Profile' : 'Sign in'}
                        </SmartLink>
                    )}
                </div>
            </nav>
        </>
    );
}
