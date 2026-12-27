import { usePage } from '@inertiajs/react';
import Icon, { WhatsApp } from '../Icons';
import { useCart } from '../CartContext';
import SmartLink from '../SmartLink';
import { useMobileNav } from './MobileDrawer';

// Mobile bottom navigation: Home · Menu · Cart · WhatsApp (owner, 27 Dec 2026;
// Discover and Sign in stood there before and are in the menu now). A shop
// with its WhatsApp button switched off keeps the account in the fourth place.
export default function BottomNav() {
    const { props } = usePage();
    const chrome = props.chrome || {};
    const urls = chrome.urls || {};
    const whatsapp = chrome.floats?.whatsapp;
    const { count, openDrawer } = useCart();
    const nav = useMobileNav();

    const item = 'flex flex-col items-center gap-1 pt-2 pb-1.5 text-[10.5px] font-medium tracking-[0.02em] text-navy';

    return (
        <>
            <div className="md:hidden" style={{ height: 'calc(3.5rem + env(safe-area-inset-bottom))' }} />
            <nav
                aria-label="Quick links"
                className="nc-vt-bottom md:hidden fixed bottom-0 inset-x-0 z-40 glass border-t border-line/70"
                style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
            >
                <div className="grid grid-cols-4">
                    <SmartLink href={urls.home || '/'} className={item}>
                        <Icon name="home" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        Home
                    </SmartLink>
                    <button type="button" onClick={nav.toggle} aria-expanded={nav.open} className={item}>
                        <Icon name="menu" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        Menu
                    </button>
                    <button type="button" onClick={openDrawer} className={`relative ${item}`}>
                        <span className="relative">
                            <Icon name="bag" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                            {count > 0 && (
                                <span className="absolute -top-1.5 -right-2 min-w-[18px] h-[18px] px-1 rounded-full bg-orange text-navy text-[10px] font-semibold tabular-nums grid place-items-center ring-2 ring-white">{count}</span>
                            )}
                        </span>
                        Cart
                    </button>
                    {whatsapp ? (
                        <a href={`https://wa.me/${whatsapp.replace(/\D/g, '')}`} target="_blank" rel="noopener" className={item}>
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
