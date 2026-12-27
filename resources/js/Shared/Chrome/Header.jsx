import { useEffect, useState } from 'react';
import { SpinMenuButton } from '../SpinWheel';
import { router, usePage } from '@inertiajs/react';
import SmartLink from '../SmartLink';
import Icon from '../Icons';
import SearchBox from './SearchBox';
import NotificationsBell from './NotificationsBell';
import PinnedMessage from './PinnedMessage';
import { useCart } from '../CartContext';
import { useMobileNav } from './MobileDrawer';
import { HeartGlyph, useLoved } from '../Loved';
import { t } from '../i18n';

// The storefront header (redesigned 2026-10-24; restyled 27 Dec 2026 after the
// owner's reference: his gradient on a labelled Cart button with its count, the
// loved-items number beside it, a round menu button that turns into a cross,
// and on phones a search field that is simply there. It folds away as she
// scrolls down and is back the moment she scrolls up).
//
// Glass bar that tightens once the page scrolls; the desktop menu opens full-
// width panels instead of small dropdowns; search is a full-width overlay with
// a large input rather than a cramped box in the bar. Every admin setting the
// old header read (logo sizes + alignment, menu icon, menu items/trigger, CTA,
// search toggle, the centre image) still drives it.
export default function Header() {
    const { props, url } = usePage();
    const chrome = props.chrome || {};
    const { logo = {}, menuIcon = {}, menu = {}, urls = {}, storeName } = chrome;
    const { count, openDrawer } = useCart();
    const nav = useMobileNav();
    const [searchOpen, setSearchOpen] = useState(false);
    const [imgOk, setImgOk] = useState(true);
    const [scrolled, setScrolled] = useState(false);
    const [tucked, setTucked] = useState(false);
    const loved = useLoved();
    const [openMenu, setOpenMenu] = useState(null);

    useEffect(() => {
        let last = window.scrollY;
        const onScroll = () => {
            const y = window.scrollY;
            setScrolled(y > 12);
            // A few pixels either way is a thumb settling, not a direction.
            if (y < 80) setTucked(false);
            else if (Math.abs(y - last) > 8) setTucked(y > last);
            if (Math.abs(y - last) > 8) last = y;
        };
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    // Panels and search close on every navigation and on Escape.
    useEffect(() => router.on('navigate', () => { setOpenMenu(null); setSearchOpen(false); }), []);
    useEffect(() => {
        if (!searchOpen && openMenu === null) return undefined;
        const esc = (e) => { if (e.key === 'Escape') { setSearchOpen(false); setOpenMenu(null); } };
        window.addEventListener('keydown', esc);
        return () => window.removeEventListener('keydown', esc);
    }, [searchOpen, openMenu]);

    // The Figma wordmark is the name alone: "NoyChoy", not "NoyChoy.com".
    const brand = (storeName || '').replace(/\.[a-z]{2,6}(\.[a-z]{2})?$/i, '');

    // No display utility in here: each use says grid / hidden sm:grid itself,
    // so two display classes never compete on one element.
    const iconBtn = 'relative place-items-center items-center justify-center w-10 h-10 rounded-full text-[#17283d] hover:bg-[#17283d]/[0.06] transition-colors duration-300';
    const items = menu.items || [];
    const active = openMenu !== null ? items[openMenu] : null;
    const visuals = useMenuVisuals(chrome.menuVisualsUrl, openMenu !== null);

    return (
        <>
        <header className="nc-vt-header sticky top-0 z-40" onMouseLeave={() => menu.trigger === 'hover' && setOpenMenu(null)}>
            {/* Inside the sticky header, so it floats with it (owner, 2026-09-19). */}
            <PinnedMessage config={chrome.pinned} />
            {/* The Figma header (2026-12-14): a cream bar with a hairline
                divider inside the page margins, navy type. */}
            <div className={`relative z-[1] border-b bg-cream/95 backdrop-blur-lg transition-[box-shadow,border-color] duration-300 ${menu.showSearch && !tucked ? 'border-line/70 max-lg:border-transparent' : 'border-line/70'} ${scrolled || active || searchOpen ? 'shadow-[0_12px_30px_-24px_rgb(23_40_61/0.35)]' : ''}`}>
                <div className="mx-auto max-w-[1440px] px-4 sm:px-8 lg:px-10 min-[1440px]:px-[72px]">
                    <div className="relative flex h-16 items-center gap-2 lg:h-[72px] lg:gap-4">
                        {/* Logo: the uploaded mark beside the name. It leads the
                            bar at every width; on phones the admin's centre
                            picture, when there is one, stands in for it. */}
                        <SmartLink href={urls.home || '/'} className="shrink-0 hidden lg:flex items-center gap-2" aria-label={`${storeName} — home`}>
                            {logo.desktop && <img src={logo.desktop} alt="" height={30} decoding="async" fetchPriority="high" className="h-[30px] w-auto" />}
                            <span className="font-display text-[26px] leading-[38px] text-navy whitespace-nowrap">{brand}</span>
                        </SmartLink>
                        {logo.center ? (
                            <SmartLink href={logo.centerLink} className="lg:hidden flex min-h-11 min-w-0 items-center" aria-label={`${storeName} — home`}>
                                <img src={logo.center} alt="" height={logo.centerH} decoding="async" className="logo-center w-auto max-w-full object-contain object-left" />
                            </SmartLink>
                        ) : (
                            <SmartLink href={urls.home || '/'} className="lg:hidden flex min-h-11 min-w-0 items-center gap-1.5" aria-label={`${storeName} — home`}>
                                {logo.mobile && <img src={logo.mobile} alt="" height={24} decoding="async" fetchPriority="high" className="h-6 w-auto shrink-0" />}
                                <span className="truncate font-display text-[22px] leading-[30px] text-navy">{brand}</span>
                            </SmartLink>
                        )}

                        {/* Desktop nav */}
                        <nav className="hidden lg:flex flex-1 items-center justify-center gap-0 xl:gap-1" aria-label="Main">
                            {items.map((item, i) => (
                                <DesktopItem
                                    key={i}
                                    item={item}
                                    open={openMenu === i}
                                    current={isCurrent(item.url, url)}
                                    onOpen={() => setOpenMenu(i)}
                                    onCloseAll={() => setOpenMenu(null)}
                                    onToggle={() => setOpenMenu(openMenu === i ? null : i)}
                                    hover={menu.trigger === 'hover'}
                                />
                            ))}
                        </nav>

                        <div className="flex shrink-0 items-center gap-1 sm:gap-1.5 ml-auto lg:ml-0">
                            <SpinMenuButton className="hidden xl:inline-flex items-center gap-2 mr-2 rounded-full bg-navy px-4 h-9 text-[13px] font-semibold text-[#fcfaf6] hover:bg-[#223852] transition-colors" />
                            {menu.cta && (
                                <a href={menu.cta.url} className="hidden xl:inline-flex items-center gap-2 mr-2 rounded-full border border-navy/20 px-4 h-9 text-[13px] font-semibold text-[#17283d] hover:bg-[#17283d] hover:text-[#fcfaf6] hover:border-[#17283d] transition-colors duration-300">
                                    <span className="w-1.5 h-1.5 rounded-full bg-[#d9ba82]" aria-hidden="true" />
                                    {menu.cta.label}
                                </a>
                            )}
                            <SmartLink href={urls.track} className="hidden min-[1440px]:inline mr-1 px-1 text-[13px] font-medium text-soft transition-colors hover:text-navy whitespace-nowrap">Track order</SmartLink>
                            {menu.showSearch && (
                                <button type="button" onClick={() => { setSearchOpen(!searchOpen); setOpenMenu(null); }} className={`${iconBtn} hidden lg:inline-flex 2xl:w-44 2xl:justify-start 2xl:gap-2 2xl:bg-sand/70 2xl:px-4`} aria-label="Search" aria-expanded={searchOpen}>
                                    <Icon name={searchOpen ? 'close' : 'search'} className="w-5 h-5 2xl:w-4 2xl:h-4" strokeWidth={1.7} />
                                    <span className="hidden 2xl:inline text-[13px] text-soft">Search jewelry</span>
                                </button>
                            )}
                            {props.customer ? (
                                <>
                                    <span className="max-[389px]:hidden"><NotificationsBell /></span>
                                    <a href={urls.account} className={`${iconBtn} hidden sm:grid`} title="My account" aria-label="My account">
                                        <Icon name="user" className="w-[21px] h-[21px]" strokeWidth={1.5} />
                                    </a>
                                </>
                            ) : (
                                /* The bare icon said nothing about what joining is worth;
                                   the label puts the member price on every page. */
                                <a href={props.chrome?.membership?.pct ? urls.register : urls.login} className={`${iconBtn} hidden sm:inline-flex sm:w-auto sm:px-2.5 gap-1.5`} title={props.chrome?.membership?.pct ? `Join free — members save ${props.chrome.membership.pct}%` : 'Login'} aria-label="Sign in or join">
                                    <Icon name="user" className="w-[21px] h-[21px]" strokeWidth={1.5} />
                                    {props.chrome?.membership?.pct && (
                                        <span className="hidden min-[1440px]:inline text-[13px] text-soft whitespace-nowrap" lang={chrome.lang}>{t(chrome.lang, 'header.join', { pct: props.chrome.membership.pct })}</span>
                                    )}
                                </a>
                            )}
                            <button type="button" onClick={() => loved.setOpen(true)} aria-haspopup="dialog" className="inline-flex h-11 items-center gap-1 rounded-full px-1.5 text-[13px] font-medium text-navy transition-colors hover:text-bronze sm:px-2.5" aria-label={`Loved items, ${loved.count}`}>
                                <HeartGlyph on={loved.count > 0} className="h-[21px] w-[21px]" />
                                <span className="tabular-nums" aria-hidden="true">({loved.count})</span>
                            </button>
                            {/* `key`: the number pops each time it changes. */}
                            <button type="button" onClick={openDrawer} aria-haspopup="dialog" className="brand-grad inline-flex h-10 items-center gap-2 rounded-full px-4 text-[13px] font-semibold text-white shadow-[0_10px_22px_-12px_rgb(23_40_61/0.8)] transition duration-200 hover:-translate-y-px hover:shadow-[0_14px_26px_-12px_rgb(23_40_61/0.9)] active:scale-95 sm:px-[18px]" aria-label={count > 0 ? `Cart, ${count} item${count === 1 ? '' : 's'}` : 'Cart, empty'}>
                                Cart <span key={count} className="pop-in tabular-nums" aria-hidden="true">{count}</span>
                            </button>
                            {/* The menu button; the admin's own icon when one is set. */}
                            <button
                                type="button"
                                onClick={nav.toggle}
                                className={`lg:hidden grid h-11 w-11 shrink-0 place-items-center rounded-full border transition-colors duration-200 ${nav.open ? 'border-navy bg-navy text-white' : 'border-line bg-white text-navy'}`}
                                aria-label={nav.open ? 'Close menu' : 'Menu'}
                                aria-expanded={nav.open}
                            >
                                {menuIcon.url && imgOk ? (
                                    <img
                                        src={menuIcon.url}
                                        alt=""
                                        width={menuIcon.height}
                                        height={menuIcon.height}
                                        decoding="async"
                                        className={`menu-ico max-h-7 max-w-7 object-contain transition-transform duration-300 ${nav.open ? 'invert' : ''}`}
                                        style={{ transform: `rotate(${nav.open ? menuIcon.rotation : 0}deg)` }}
                                        onError={() => setImgOk(false)}
                                    />
                                ) : <MenuGlyph open={nav.open} />}
                            </button>
                        </div>
                    </div>
                </div>

                {/* Desktop mega panel for the open menu item */}
                {active && <MegaPanel item={active} index={openMenu} visuals={visuals} onClose={() => setOpenMenu(null)} />}

                {/* Search overlay */}
                {menu.showSearch && searchOpen && (
                    <div className="absolute inset-x-0 top-full pop-in">
                        <div className="bg-[#fcfaf6] border-t border-[#ded5c5] shadow-[0_30px_60px_-30px_rgb(0_0_0/0.35)]">
                            <div className="mx-auto max-w-3xl px-4 lg:px-0 py-6 md:py-10">
                                <SearchBox lux autoFocus onNavigate={() => setSearchOpen(false)} />
                                <div className="mt-5 flex flex-wrap items-center gap-2">
                                    <span className="eyebrow mr-1">Popular</span>
                                    {items.slice(0, 5).map((item, i) => (
                                        <SmartLink key={i} href={item.url} onClick={() => setSearchOpen(false)} className="rounded-full border border-ink-900/10 bg-white px-3.5 py-1.5 text-[13px] text-ink-800 hover:border-ink-900 transition-colors">
                                            {item.label}
                                        </SmartLink>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
            {/* Phones: the search field itself, not an icon for it. It hangs
                under the bar and slides behind it on the way down the page. */}
            {menu.showSearch && (
                <div
                    data-search-bar
                    inert={tucked}
                    className={`absolute inset-x-0 top-full border-b border-line/70 bg-cream/95 px-4 pb-3 backdrop-blur-lg transition duration-300 ease-[var(--ease-lux)] sm:px-8 lg:hidden ${tucked ? '-translate-y-full opacity-0' : ''}`}
                >
                    <button type="button" onClick={() => { setSearchOpen(true); setOpenMenu(null); }} className="flex h-11 w-full items-center justify-between rounded-full bg-sand/80 pl-5 pr-4 text-left text-[15px] text-soft">
                        <span className="truncate">Search earrings, rings, necklaces…</span>
                        <Icon name="search" className="h-[18px] w-[18px] shrink-0 text-navy" strokeWidth={1.8} />
                    </button>
                </div>
            )}
            {(searchOpen || active) && (
                <button type="button" tabIndex={-1} aria-hidden="true" onClick={() => { setSearchOpen(false); setOpenMenu(null); }} onMouseEnter={() => menu.trigger === 'hover' && !searchOpen && setOpenMenu(null)} className="fixed inset-0 -z-10 bg-ink-900/20 backdrop-blur-[2px] cursor-default" />
            )}
        </header>
        {/* The search field's place at the top of the page. The header itself
            must keep one height: when it folded the field away, the page got
            shorter, the browser moved the scroll to make up for it, and that
            read as a scroll the other way, so it opened and shut on its own
            (owner, 27 Dec 2026: "the screen flickers near the search area"). */}
        {menu.showSearch && <div aria-hidden="true" className="h-14 bg-cream lg:hidden" />}
        </>
    );
}

/** Three lines that fold into a cross. */
function MenuGlyph({ open }) {
    const bar = 'absolute left-0 h-[2px] w-[18px] rounded-full bg-current transition duration-[220ms] ease-[cubic-bezier(.22,1,.36,1)]';
    return (
        <span className="relative block h-[14px] w-[18px]" aria-hidden="true">
            <span className={`${bar} top-0 ${open ? 'translate-y-[6px] rotate-45' : ''}`} />
            <span className={`${bar} top-[6px] ${open ? 'scale-x-0 opacity-0' : ''}`} />
            <span className={`${bar} top-[12px] ${open ? '-translate-y-[6px] -rotate-45' : ''}`} />
        </span>
    );
}

function isCurrent(href, url) {
    if (!href) return false;
    try {
        const path = new URL(href, window.location.origin).pathname;
        return path !== '/' && url.split('?')[0] === path;
    } catch {
        return false;
    }
}

// ── Desktop menu (elevated 2026-12-04) ──────────────────────────────────────
//
// (Restyled to the Figma 2026-12-14; was letter-spaced small caps.) A hairline underline that draws in from
// the centre, instead of the grey pill. Items with sub-links open an image
// mega-panel: a picture tile per sub-collection and the most-loved piece
// beside them. The pictures come from /menu/visuals (MenuVisuals), fetched
// once when the browser is idle on a desktop-width screen, or on the first
// hover if that comes sooner — the panel opens at once with its words and
// the pictures fade in.

let visualsCache = null;
let visualsPromise = null;

function loadMenuVisuals(url) {
    if (!url) return Promise.resolve(null);
    if (!visualsPromise) {
        visualsPromise = fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                visualsCache = data;
                // Warm the pictures so a panel never opens onto empty frames.
                const srcs = [
                    ...Object.values(data?.tiles || {}).map((t) => t.image),
                    ...Object.values(data?.featured || {}).map((c) => c.thumb450 || c.thumb),
                ];
                srcs.filter(Boolean).forEach((src) => { const img = new Image(); img.decoding = 'async'; img.src = src; });
                return data;
            })
            .catch(() => { visualsPromise = null; return null; });
    }
    return visualsPromise;
}

function useMenuVisuals(url, wanted) {
    const [data, setData] = useState(visualsCache);

    // Idle prefetch, desktop only: phones never open these panels.
    useEffect(() => {
        if (!url || visualsCache || !window.matchMedia('(min-width: 1024px)').matches) return undefined;
        const idle = window.requestIdleCallback || ((fn) => setTimeout(fn, 2500));
        const cancel = window.cancelIdleCallback || clearTimeout;
        const id = idle(() => loadMenuVisuals(url).then(setData), { timeout: 4000 });
        return () => cancel(id);
    }, [url]);

    // A hover that beats the idle callback.
    useEffect(() => {
        if (wanted && url && !data) loadMenuVisuals(url).then(setData);
    }, [wanted, url, data]);

    return data;
}

const itemType = (item) => item.type || (item.columns?.length ? 'mega' : (item.children?.length ? 'dropdown' : 'link'));

function DesktopItem({ item, open, current, onOpen, onCloseAll, onToggle, hover }) {
    const type = itemType(item);
    const badge = item.badge ? <span className="ml-1.5 rounded-full bg-gold-500 text-white text-[9px] leading-none px-1.5 py-[3px] tracking-[0.06em] normal-case">{item.badge}</span> : null;
    const linkProps = item.new_tab ? { target: '_blank', rel: 'noopener' } : {};
    const on = open || current;
    // The underline draws from the centre; it stays drawn on the open item
    // and on the page you are on.
    const base = `relative inline-flex items-center whitespace-nowrap h-11 px-2 min-[1180px]:px-2.5 xl:px-3.5 text-[14px] leading-5 font-medium tracking-[-0.005em] text-navy hover:text-bronze transition-colors duration-200
        after:content-[''] after:absolute after:left-2.5 after:right-2.5 xl:after:left-3.5 xl:after:right-3.5 after:bottom-1.5 after:h-0.5 after:rounded-full after:bg-bronze after:origin-center after:transition-transform after:duration-500 after:ease-[var(--ease-lux)]
        ${on ? 'after:scale-x-100' : 'after:scale-x-0 hover:after:scale-x-100'}`;

    if (type === 'link') {
        return (
            <SmartLink href={item.url} {...linkProps} className={base} {...(hover ? { onMouseEnter: onCloseAll } : {})}>
                {item.label}{badge}
            </SmartLink>
        );
    }

    return (
        <div className="flex items-center" {...(hover ? { onMouseEnter: onOpen } : {})}>
            {item.url ? (
                <SmartLink href={item.url} {...linkProps} className={`${base} pr-1`}>{item.label}{badge}</SmartLink>
            ) : (
                <span className={`${base} pr-1`}>{item.label}{badge}</span>
            )}
            <button type="button" onClick={onToggle} aria-label={`Toggle ${item.label} menu`} aria-expanded={open} className="-ml-0.5 grid place-items-center w-5 h-5 rounded-full text-ink-500 hover:text-ink-900">
                <Icon name="chevronDown" className={`w-2.5 h-2.5 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} strokeWidth={2.2} />
            </button>
        </div>
    );
}

function PieceCount({ n }) {
    if (!n) return null;
    return <>{n} {n === 1 ? 'piece' : 'pieces'}</>;
}

// Full-width panel under the bar: the name and its links on the left, a
// picture tile per sub-link in the middle, the most-loved piece on the right.
function MegaPanel({ item, index, visuals, onClose }) {
    const type = itemType(item);
    const links = type === 'mega'
        ? (item.columns || []).flatMap((c) => c.links || [])
        : (item.children || []);
    // The "All earrings" link is the "Shop all" line already.
    const tileLinks = links.filter((l) => l.url && l.url !== '#' && l.url !== item.url).slice(0, 4);
    const featured = visuals?.featured?.[index] || null;
    const tile = (url) => visuals?.tiles?.[url] || null;
    const linkProps = (l) => (l.new_tab ? { target: '_blank', rel: 'noopener' } : {});

    return (
        <div className="hidden lg:block absolute inset-x-0 top-full pop-in">
            <div className="bg-white border-t border-line shadow-[0_40px_80px_-40px_rgb(0_0_0/0.35)]">
                <div className="mx-auto max-w-[1440px] px-10 py-9 grid grid-cols-12 gap-8 xl:gap-10">
                    {/* Name, its links, shop all */}
                    <div className="col-span-3 flex flex-col">
                        <p className="eyebrow">Explore</p>
                        <p className="display text-[2rem] mt-3">{item.label}</p>
                        {type === 'mega' ? (
                            <div className="mt-6 space-y-5">
                                {(item.columns || []).map((col, i) => (
                                    <div key={i}>
                                        {col.heading && <p className="eyebrow mb-2">{col.heading}</p>}
                                        <ul className="space-y-1.5">
                                            {col.links.map((l, j) => (
                                                <li key={j}>
                                                    <SmartLink href={l.url} onClick={onClose} {...linkProps(l)} className="inline-block text-[14px] text-soft transition duration-200 hover:translate-x-[3px] hover:text-bronze">{l.label}</SmartLink>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <ul className="mt-6 space-y-1.5">
                                {links.map((l, i) => (
                                    <li key={i}>
                                        <SmartLink href={l.url} onClick={onClose} {...linkProps(l)} className="group/l inline-flex items-baseline gap-2 text-[14px] text-soft transition duration-200 hover:translate-x-[3px] hover:text-bronze">
                                            <span>{l.label}</span>
                                            {tile(l.url)?.count > 0 && <span className="text-[11px] text-ink-400 tabular-nums">{tile(l.url).count}</span>}
                                        </SmartLink>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {item.url && (
                            <SmartLink href={item.url} onClick={onClose} className="lux-arrow mt-auto pt-7 inline-flex items-center gap-2 text-[12px] font-medium tracking-[0.12em] uppercase text-ink-900">
                                <span className="lux-link lux-link-on">Shop all {item.label}</span>
                                <Icon name="chevronRight" className="w-3.5 h-3.5" strokeWidth={2} />
                            </SmartLink>
                        )}
                    </div>

                    {/* A picture per sub-collection */}
                    <div className={`${featured ? 'col-span-6' : 'col-span-9'} flex`}>
                        {tileLinks.length > 0 && (
                            <div className="flex-1 grid gap-4" style={{ gridTemplateColumns: `repeat(${Math.max(2, tileLinks.length)}, minmax(0,1fr))` }}>
                                {tileLinks.map((l, i) => {
                                    const v = tile(l.url);
                                    return (
                                        <SmartLink key={i} href={l.url} onClick={onClose} {...linkProps(l)} className="group/t relative block h-full min-h-[280px] rounded-2xl overflow-hidden bg-mist-100 isolate">
                                            {v?.image && (
                                                <img src={v.image} alt="" loading="lazy" decoding="async" className="absolute inset-0 w-full h-full object-cover transition-transform duration-[900ms] ease-[var(--ease-lux)] group-hover/t:scale-[1.06]" />
                                            )}
                                            <span aria-hidden="true" className={`absolute inset-0 ${v?.image ? 'bg-gradient-to-t from-black/60 via-black/5 to-transparent' : ''}`} />
                                            <span className={`absolute inset-x-0 bottom-0 p-4 ${v?.image ? 'text-white' : 'text-ink-900'}`}>
                                                <span className="block font-display text-[1.35rem] leading-tight">{l.label}</span>
                                                <span className="mt-1 flex items-center justify-between text-[11px] tracking-[0.12em] uppercase opacity-80">
                                                    <span><PieceCount n={v?.count} /></span>
                                                    <Icon name="chevronRight" className="w-3.5 h-3.5 -translate-x-1 opacity-0 transition duration-300 group-hover/t:translate-x-0 group-hover/t:opacity-100" strokeWidth={2} />
                                                </span>
                                            </span>
                                        </SmartLink>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* The most-loved piece */}
                    {featured && (
                        <div className="col-span-3">
                            <SmartLink href={featured.url} onClick={onClose} className="group/f block">
                                <p className="eyebrow">Most loved</p>
                                <span className="mt-3 block relative aspect-square rounded-2xl overflow-hidden bg-mist-100">
                                    {(featured.thumb450 || featured.thumb) && (
                                        <img src={featured.thumb450 || featured.thumb} alt="" loading="lazy" decoding="async" className="absolute inset-0 w-full h-full object-cover transition-transform duration-[900ms] ease-[var(--ease-lux)] group-hover/f:scale-[1.05]" />
                                    )}
                                    {featured.discount_percent ? (
                                        <span className="absolute top-3 left-3 rounded-full bg-white/90 px-2 py-0.5 text-[10.5px] font-semibold text-promo-700">−{featured.discount_percent}%</span>
                                    ) : null}
                                </span>
                                <span className="mt-3 block text-[14px] leading-snug text-ink-900 line-clamp-2 group-hover/f:underline underline-offset-2 decoration-ink-900/30">{featured.name}</span>
                                <span className="mt-1 flex items-baseline gap-2 text-[14px]">
                                    <span className={`font-semibold ${featured.on_sale ? 'text-promo-700' : 'text-ink-900'}`}>{featured.price_text}</span>
                                    {featured.compare_text && <span className="text-[12px] text-ink-400 line-through">{featured.compare_text}</span>}
                                    {featured.rating ? <span className="ml-auto text-[12px] text-ink-500">★ {featured.rating}</span> : null}
                                </span>
                            </SmartLink>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
