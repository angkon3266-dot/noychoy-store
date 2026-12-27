import { usePage } from '@inertiajs/react';
import Icon from '../Icons';
import { useCart } from '../CartContext';
import SmartLink from '../SmartLink';

// Mobile bottom navigation: Home · Discover · Cart · Profile.
export default function BottomNav() {
    const { props } = usePage();
    const urls = props.chrome?.urls || {};
    const { count, openDrawer } = useCart();

    const item = 'flex flex-col items-center gap-1 pt-2 pb-1.5 text-[10.5px] font-medium tracking-[0.02em]';

    return (
        <>
            <div className="md:hidden" style={{ height: 'calc(3.5rem + env(safe-area-inset-bottom))' }} />
            <nav
                aria-label="Quick links"
                className="nc-vt-bottom md:hidden fixed bottom-0 inset-x-0 z-40 glass border-t border-line/70"
                style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
            >
                <div className="grid grid-cols-4">
                    <SmartLink href={urls.home || '/'} className={`${item} text-navy`}>
                        <Icon name="home" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        Home
                    </SmartLink>
                    <SmartLink href={urls.discover} className={`${item} text-navy`}>
                        <Icon name="discover" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        Discover
                    </SmartLink>
                    <button type="button" onClick={openDrawer} className={`relative ${item} text-navy`}>
                        <span className="relative">
                            <Icon name="bag" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                            {count > 0 && (
                                <span className="absolute -top-1.5 -right-2 min-w-[18px] h-[18px] px-1 rounded-full bg-bronze text-white text-[10px] font-semibold tabular-nums grid place-items-center ring-2 ring-white">{count}</span>
                            )}
                        </span>
                        Cart
                    </button>
                    <SmartLink href={props.customer ? urls.account : urls.login} className={`${item} text-navy`}>
                        <Icon name="userFull" className="w-[22px] h-[22px]" strokeWidth={1.5} />
                        {props.customer ? 'Profile' : 'Sign in'}
                    </SmartLink>
                </div>
            </nav>
        </>
    );
}
