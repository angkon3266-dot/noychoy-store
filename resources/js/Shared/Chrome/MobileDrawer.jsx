import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { SpinMenuButton } from '../SpinWheel';
import { usePage } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import Icon, { SOCIAL_ICONS } from '../Icons';
import SmartLink from '../SmartLink';
import { trapTab } from '../focusTrap';
import { useOverlay } from '../overlay';
import { HeartGlyph, useLoved } from '../Loved';
import Wordmark from './Wordmark';

// Off-canvas mobile nav. Open state lives in a module-level store shared with
// the Header via context — the React equivalent of Alpine's $store.mobileNav.
const MobileNavContext = createContext({ open: false, toggle: () => {}, close: () => {} });

export function MobileNavProvider({ children }) {
    const [open, setOpen] = useState(false);

    const close = useCallback(() => {
        setOpen(false);
    }, []);

    const show = useCallback(() => {
        setOpen(true);
    }, []);

    const toggle = useCallback(() => (open ? close() : show()), [open, close, show]);

    // Back closes the menu, not the page; the page is held still behind it.
    useOverlay(open, close);

    // Close on navigation.
    useEffect(() => router.on('navigate', () => close()), [close]);

    return (
        <MobileNavContext.Provider value={{ open, toggle, close }}>
            {children}
        </MobileNavContext.Provider>
    );
}

export function useMobileNav() {
    return useContext(MobileNavContext);
}

export default function MobileDrawer() {
    const { props } = usePage();
    const chrome = props.chrome || {};
    const { logo = {}, menu = {}, urls = {}, footer = {}, storeName } = chrome;
    const { open, close } = useMobileNav();
    const panelRef = useRef(null);
    const touchX = useRef(null);
    const restoreRef = useRef(null);

    useEffect(() => {
        if (open) {
            // Remember what opened us, so Escape puts the keyboard back where
            // it was rather than at the top of the document.
            restoreRef.current = document.activeElement;
            panelRef.current?.focus();
        } else if (restoreRef.current) {
            restoreRef.current.focus?.();
            restoreRef.current = null;
        }
    }, [open]);

    const loved = useLoved();

    const acctLinks = [
        [props.customer ? urls.account : urls.login, props.customer ? 'My account' : 'Sign in / Register', 'userFull'],
        [urls.accountOrders, 'My orders', 'bag'],
        [urls.track, 'Track order', 'trackBox'],
        [urls.discover, 'Discover', 'discover'],
        [urls.contact, 'Contact us', 'mail'],
    ];

    return (
        // `inert` takes the whole closed drawer out of the tab order, the
        // pointer and the accessibility tree in one attribute — previously a
        // keyboard user tabbed straight into an off-screen menu. aria-hidden is
        // the fallback for engines without inert. role="dialog" moved onto the
        // panel below: on this element it claimed a modal was open on every
        // page of the site.
        <div
            className={`lg:hidden fixed inset-0 z-[100] ${open ? '' : 'pointer-events-none'}`}
            inert={!open}
            aria-hidden={!open}
        >
            {/* Dim overlay */}
            <div
                className={`absolute inset-0 bg-navy/45 backdrop-blur-[4px] transition-opacity duration-300 ${open ? 'opacity-100' : 'opacity-0'}`}
                onClick={close}
            />

            {/* Panel (27 Dec 2026, after the owner's reference): plain rows with
                an arrow, each sliding a little as it is touched. */}
            <aside
                ref={panelRef}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-label="Menu"
                onKeyDown={(e) => trapTab(e, panelRef.current)}
                className={`absolute top-0 left-0 h-[100dvh] w-[86vw] max-w-[350px] bg-white flex flex-col outline-none will-change-transform ${open ? 'translate-x-0 shadow-[30px_0_80px_-30px_rgb(0_0_0/0.45)]' : '-translate-x-full shadow-none'}`}
                style={{ transition: 'transform .36s cubic-bezier(.22,1,.36,1)' }}
                onTouchStart={(e) => { touchX.current = e.changedTouches[0].clientX; }}
                onTouchMove={(e) => {
                    if (touchX.current !== null && e.changedTouches[0].clientX - touchX.current < -60) {
                        close();
                        touchX.current = null;
                    }
                }}
                onTouchEnd={() => { touchX.current = null; }}
            >
                <div className="flex h-16 shrink-0 items-center justify-between border-b border-line/70 pl-5 pr-3">
                    <span className="flex items-center gap-2">
                        {logo.mobile && <img src={logo.mobile} alt="" height={24} decoding="async" className="h-6 w-auto" />}
                        <Wordmark name={storeName} className="text-[23px] text-navy" />
                    </span>
                    <button type="button" onClick={close} aria-label="Close menu" className="grid h-11 w-11 place-items-center rounded-full border border-line text-navy transition active:rotate-90">
                        <Icon name="close" className="w-4 h-4" strokeWidth={2} />
                    </button>
                </div>

                <nav aria-label="Main" className="flex-1 overflow-y-auto overscroll-contain px-3 py-3">
                    <SmartLink href={urls.home || '/'} onClick={close} className={ROW}><Tile name="home" /><span className="flex-1">Home</span><Arrow /></SmartLink>
                    {(menu.items || []).map((item, i) => (
                        <MobileItem key={i} item={item} onNavigate={close} />
                    ))}
                    <button type="button" onClick={() => { close(); loved.setOpen(true); }} className={`${ROW} w-full text-left`}>
                        <span className={TILE}><HeartGlyph on={loved.count > 0} className="h-[18px] w-[18px]" /></span>
                        <span className="flex-1">Loved items</span>
                        <span className="text-[13px] font-medium tabular-nums text-soft">{loved.count}</span>
                    </button>
                    <SpinMenuButton onClick={close} className="sun-grad mt-3 flex w-full items-center gap-3 rounded-2xl px-4 py-3.5 text-left font-head text-[16px] font-bold" />
                    {menu.cta && (
                        <SmartLink href={menu.cta.url} onClick={close} className="nc-btn nc-btn-buy w-full mt-3">{menu.cta.label}</SmartLink>
                    )}

                    <p className="mt-5 px-3 pb-1 font-head text-[11px] font-bold uppercase tracking-[0.08em] text-soft">Your account</p>
                    {acctLinks.map(([href, label, icon]) => (
                        <SmartLink key={label} href={href} onClick={close} className="flex min-h-11 items-center gap-3 rounded-xl px-3 text-[14px] font-medium text-navy transition-[background-color,padding] duration-200 active:bg-sand/70 active:pl-4">
                            <span className="grid w-9 place-items-center"><Icon name={icon} className="w-[18px] h-[18px] text-ember" strokeWidth={1.6} /></span>
                            {label}
                        </SmartLink>
                    ))}
                </nav>

                {/* Footer with social icons */}
                <div className="shrink-0 border-t border-line/70 bg-cream px-5 py-3 flex items-center justify-between" style={{ paddingBottom: 'calc(0.75rem + env(safe-area-inset-bottom))' }}>
                    <span className="text-xs text-soft">{storeName}</span>
                    <div className="flex items-center gap-2">
                        {(footer.socials || []).map(({ platform, label, url }) => {
                            const Glyph = SOCIAL_ICONS[platform];

                            return Glyph && (
                                <a key={platform} href={url} target="_blank" rel="noopener" aria-label={label} className="w-10 h-10 grid place-items-center rounded-full border border-line bg-white text-navy">
                                    <Glyph className="w-4.5 h-4.5" />
                                </a>
                            );
                        })}
                    </div>
                </div>
            </aside>
        </div>
    );
}

const ROW = 'flex min-h-[52px] items-center gap-3 rounded-xl px-3 font-head text-[16px] font-semibold tracking-[-0.01em] text-navy transition-[background-color,padding] duration-200 hover:bg-sand/60 hover:pl-4 active:bg-sand active:pl-4';

// Each entry's own icon on an orange tint (owner, 27 Dec 2026). Which one: the
// admin's pick, or App\Support\MenuIcon's from the words.
const TILE = 'grid h-9 w-9 shrink-0 place-items-center rounded-[11px] bg-peach text-ember';
const Tile = ({ name }) => <span className={TILE}><Icon name={name || 'sparkle'} className="h-[19px] w-[19px]" strokeWidth={1.7} /></span>;

const Arrow = () => (
    <svg aria-hidden="true" className="h-4 w-4 shrink-0 text-soft/70" fill="none" stroke="currentColor" strokeWidth="1.8" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14m-6-6 6 6-6 6" /></svg>
);

function MobileItem({ item, onNavigate }) {
    const [sub, setSub] = useState(false);
    const type = item.type || (item.columns?.length ? 'mega' : (item.children?.length ? 'dropdown' : 'link'));
    const badge = item.badge ? <span className="badge bg-gold-600 text-white text-[9px]">{item.badge}</span> : null;

    if (type === 'link') {
        return (
            <SmartLink href={item.url} {...(item.new_tab ? { target: '_blank', rel: 'noopener' } : {})} onClick={onNavigate} className={ROW}>
                <Tile name={item.glyph} /><span className="flex flex-1 items-center gap-2">{item.label}{badge}</span><Arrow />
            </SmartLink>
        );
    }

    return (
        <div>
            {/* Tapping a parent expands its submenu; the category page itself is
                reached via the "View all …" link at the bottom of the panel. */}
            <button type="button" onClick={() => setSub(!sub)} aria-expanded={sub} aria-label={`Toggle ${item.label}`} className={`${ROW} w-full text-left ${sub ? 'bg-sand/60 pl-4' : ''}`}>
                <Tile name={item.glyph} />
                <span className="flex flex-1 items-center gap-2">{item.label}{badge}</span>
                <Icon name="chevronDown" className={`h-4 w-4 shrink-0 text-soft transition-transform duration-300 ${sub ? 'rotate-180' : ''}`} strokeWidth={2} />
            </button>
            <div className={`grid transition-[grid-template-rows] duration-300 ease-[cubic-bezier(.22,1,.36,1)] ${sub ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`} inert={!sub}>
                <div className="overflow-hidden">
                    <div className="mb-2 ml-[30px] mt-1 border-l-2 border-orange/40 pl-3">
                        {type === 'mega' ? (item.columns || []).map((col, i) => (
                            <div key={i} className="contents">
                                {col.heading && <p className="px-3 pt-3 eyebrow">{col.heading}</p>}
                                {col.links.map((l, j) => (
                                    <SmartLink key={j} href={l.url} {...(l.new_tab ? { target: '_blank', rel: 'noopener' } : {})} onClick={onNavigate} className="flex min-h-11 items-center rounded-lg px-3 text-[14.5px] font-medium text-soft transition-[background-color,padding,color] duration-200 active:bg-sand/70 active:pl-4 active:text-navy">{l.label}</SmartLink>
                                ))}
                            </div>
                        )) : (item.children || []).map((child, i) => (
                            <SmartLink key={i} href={child.url} {...(child.new_tab ? { target: '_blank', rel: 'noopener' } : {})} onClick={onNavigate} className="flex min-h-11 items-center rounded-lg px-3 text-[14.5px] font-medium text-soft transition-[background-color,padding,color] duration-200 active:bg-sand/70 active:pl-4 active:text-navy">{child.label}</SmartLink>
                        ))}
                        {item.url && (
                            <SmartLink href={item.url} {...(item.new_tab ? { target: '_blank', rel: 'noopener' } : {})} onClick={onNavigate} className="flex min-h-11 items-center px-3 text-[13.5px] font-semibold text-ember">View all {item.label} →</SmartLink>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
