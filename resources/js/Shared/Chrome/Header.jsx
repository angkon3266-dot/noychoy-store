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
import { t } from '../i18n';

// The storefront header (redesigned 2026-10-24).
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
    const [openMenu, setOpenMenu] = useState(null);

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 12);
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

    const logoAlignClass = logo.align === 'center'
        ? 'absolute left-1/2 -translate-x-1/2 lg:static lg:translate-x-0'
        : (logo.align === 'right' ? 'ml-auto lg:ml-0' : '');

    // No display utility in here: each use says grid / hidden sm:grid itself,
    // so two display classes never compete on one element.
    const iconBtn = 'relative place-items-center items-center justify-center w-10 h-10 rounded-full text-ink-900 hover:bg-ink-900/[0.06] transition-colors duration-300';
    const items = menu.items || [];
    const active = openMenu !== null ? items[openMenu] : null;
    const visuals = useMenuVisuals(chrome.menuVisualsUrl, openMenu !== null);

    return (
        <header className="sticky top-0 z-40" onMouseLeave={() => menu.trigger === 'hover' && setOpenMenu(null)}>
            {/* Inside the sticky header, so it floats with it (owner, 2026-09-19). */}
            <PinnedMessage config={chrome.pinned} />
            <div className={`relative transition-[background-color,box-shadow] duration-500 ${scrolled || active || searchOpen ? 'glass shadow-[0_1px_0_rgb(0_0_0/0.06),0_12px_30px_-24px_rgb(0_0_0/0.25)]' : 'bg-gold-50 shadow-[0_1px_0_rgb(0_0_0/0.05)]'}`}>
                <div className="mx-auto max-w-[1440px] px-4 lg:px-10">
                    <div className={`relative flex items-center gap-2 lg:gap-6 transition-[height] duration-500 ${scrolled ? 'h-14 lg:h-16' : 'h-16 lg:h-[76px]'}`}>
                        {/* Mobile menu toggle — custom icon with guaranteed SVG fallback */}
                        <button
                            onClick={nav.toggle}
                            className="lg:hidden -ml-2 grid place-items-center w-10 h-10 text-ink-900"
                            aria-label="Menu"
                            aria-expanded={nav.open}
                        >
                            {menuIcon.url && imgOk ? (
                                <img
                                    src={menuIcon.url}
                                    alt="Menu"
                                    width={menuIcon.height}
                                    height={menuIcon.height}
                                    decoding="async"
                                    className="menu-ico object-contain transition-transform duration-300"
                                    style={{ transform: `rotate(${nav.open ? menuIcon.rotation : 0}deg)` }}
                                    onError={() => setImgOk(false)}
                                />
                            ) : (
                                <svg aria-hidden="true" viewBox="0 0 24 24" className="w-6 h-6" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round">
                                    <path d="M3.5 8h17" /><path d="M3.5 16h11" />
                                </svg>
                            )}
                        </button>

                        {/* Logo */}
                        <SmartLink href={urls.home || '/'} className={`shrink-0 ${logoAlignClass}`} aria-label={`${storeName} — home`}>
                            {logo.desktop || logo.mobile ? (
                                <>
                                    {logo.desktop && <img src={logo.desktop} alt={storeName} height={logo.hDesktop} decoding="async" fetchPriority="high" className={`logo-d w-auto hidden lg:block transition-transform duration-500 origin-left ${scrolled ? 'scale-[0.86]' : ''}`} />}
                                    {logo.mobile && <img src={logo.mobile} alt={storeName} height={logo.hMobile} decoding="async" fetchPriority="high" className="logo-m w-auto lg:hidden" />}
                                </>
                            ) : (
                                <span className="font-display text-[1.6rem] lg:text-[1.85rem] leading-none tracking-[-0.02em] text-ink-900">
                                    {storeName}
                                </span>
                            )}
                        </SmartLink>

                        {/* Phones and tablets: the centre of the bar. The admin's optional
                            centre image when one is set; otherwise the plain "NoyChoy.com"
                            wordmark (owner, 2026-11-29). The "৳88 saved" pill that sat
                            under it is gone for good (owner, 2026-12-01). */}
                        {logo.center ? (
                            <a href={logo.centerLink} className="lg:hidden absolute left-1/2 -translate-x-1/2">
                                <img src={logo.center} alt="" height={logo.centerH} decoding="async" className="logo-center w-auto" />
                            </a>
                        ) : (
                            <SmartLink href={urls.home || '/'} tabIndex={-1} aria-hidden="true" className="lg:hidden absolute left-1/2 -translate-x-1/2">
                                <Wordmark name={wordmarkName(urls.home, storeName)} />
                            </SmartLink>
                        )}

                        {/* Desktop nav */}
                        <nav className="hidden lg:flex flex-1 items-center justify-center gap-0.5 xl:gap-1.5" aria-label="Main">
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

                        <div className="flex items-center gap-0.5 ml-auto lg:ml-0">
                            <SpinMenuButton className="hidden lg:inline-flex items-center gap-2 mr-2 rounded-full bg-ink-900 px-4 h-9 text-[12px] font-medium tracking-[0.06em] uppercase text-white hover:bg-ink-800 transition-colors" />
                            {menu.cta && (
                                <a href={menu.cta.url} className="hidden lg:inline-flex items-center gap-2 mr-2 rounded-full border border-ink-900/15 px-4 h-9 text-[12px] font-medium tracking-[0.06em] uppercase text-ink-900 hover:bg-ink-900 hover:text-white hover:border-ink-900 transition-colors duration-300">
                                    <span className="w-1.5 h-1.5 rounded-full bg-gold-500" aria-hidden="true" />
                                    {menu.cta.label}
                                </a>
                            )}
                            {menu.showSearch && (
                                <button type="button" onClick={() => { setSearchOpen(!searchOpen); setOpenMenu(null); }} className={`${iconBtn} grid`} aria-label="Search" aria-expanded={searchOpen}>
                                    <Icon name={searchOpen ? 'close' : 'search'} className="w-[21px] h-[21px]" strokeWidth={1.5} />
                                </button>
                            )}
                            {props.customer ? (
                                <>
                                    <NotificationsBell />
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
                                        <span className="hidden lg:inline text-[12px] font-medium text-ink-900 whitespace-nowrap" lang={chrome.lang}>{t(chrome.lang, 'header.join', { pct: props.chrome.membership.pct })}</span>
                                    )}
                                </a>
                            )}
                            <button type="button" onClick={openDrawer} className={`${iconBtn} grid`} title="Cart" aria-label={count > 0 ? `Cart, ${count} item${count === 1 ? '' : 's'}` : 'Cart'}>
                                <Icon name="bag" className="w-[21px] h-[21px]" strokeWidth={1.5} />
                                {count > 0 && (
                                    <span aria-hidden="true" className="absolute top-0.5 right-0 min-w-[18px] h-[18px] px-1 rounded-full bg-ink-900 text-white text-[10px] font-semibold grid place-items-center ring-2 ring-white">{count}</span>
                                )}
                            </button>
                        </div>
                    </div>
                </div>

                {/* Desktop mega panel for the open menu item */}
                {active && <MegaPanel item={active} index={openMenu} visuals={visuals} onClose={() => setOpenMenu(null)} />}

                {/* Search overlay */}
                {menu.showSearch && searchOpen && (
                    <div className="absolute inset-x-0 top-full pop-in">
                        <div className="bg-gold-50 border-t border-ink-900/5 shadow-[0_30px_60px_-30px_rgb(0_0_0/0.35)]">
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
            {(searchOpen || active) && (
                <button type="button" tabIndex={-1} aria-hidden="true" onClick={() => { setSearchOpen(false); setOpenMenu(null); }} onMouseEnter={() => menu.trigger === 'hover' && !searchOpen && setOpenMenu(null)} className="fixed inset-0 -z-10 bg-ink-900/20 backdrop-blur-[2px] cursor-default" />
            )}
        </header>
    );
}

/**
 * "Noychoy.com" — the site's own address, read from the home URL so it follows
 * the domain rather than being typed in. Falls back to the store name where
 * there is no real domain (localhost, an IP).
 */
function wordmarkName(home, storeName) {
    try {
        const host = new URL(home).hostname.replace(/^www\./, '');
        if (host.includes('.') && !/^[\d.]+$/.test(host)) {
            // The brand's own capitals when the domain is the store name:
            // "NoyChoy.com", not "Noychoy.com".
            const dot = host.indexOf('.');
            if (storeName && host.slice(0, dot).toLowerCase() === storeName.toLowerCase().replace(/\s+/g, '')) {
                return storeName.replace(/\s+/g, '') + host.slice(dot);
            }
            return host.charAt(0).toUpperCase() + host.slice(1);
        }
    } catch {
        // no usable URL — the store name below
    }
    return storeName;
}

// The wordmark: the name in the heading serif, solid ink, a touch of tracking,
// and nothing moving (owner, 2026-11-29 — the way premium jewellery houses set
// their name). The ".com" stays, a little smaller so the name leads. It used to
// carry a navy-and-orange gradient, a sweeping shine and a glint.
function Wordmark({ name, compact = false }) {
    const dot = name.indexOf('.');
    const base = dot > 0 ? name.slice(0, dot) : name;
    const tld = dot > 0 ? name.slice(dot) : '';

    return (
        <span className={`inline-flex items-baseline whitespace-nowrap font-display leading-none text-ink-900 tracking-[0.03em] ${compact ? 'text-[1.05rem]' : 'text-[1.3rem] sm:text-[1.45rem]'}`}>
            {base}
            {tld && <span className="text-[0.72em] tracking-[0.02em]">{tld}</span>}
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
// Letter-spaced small caps with a hairline gold underline that draws in from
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
    const base = `relative inline-flex items-center h-11 px-3.5 uppercase text-[11.5px] font-medium tracking-[0.16em] transition-colors duration-300
        after:content-[''] after:absolute after:left-3.5 after:right-3.5 after:bottom-2 after:h-px after:bg-gold-600 after:origin-center after:transition-transform after:duration-500 after:ease-[var(--ease-lux)]
        ${on ? 'text-ink-900 after:scale-x-100' : 'text-ink-700 hover:text-ink-900 after:scale-x-0 hover:after:scale-x-100'}`;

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
            <div className="bg-gold-50 border-t border-ink-900/5 shadow-[0_40px_80px_-40px_rgb(0_0_0/0.35)]">
                <div className="mx-auto max-w-[1440px] px-10 py-9 grid grid-cols-12 gap-8 xl:gap-10">
                    {/* Name, its links, shop all */}
                    <div className="col-span-3 flex flex-col">
                        <p className="eyebrow">Explore</p>
                        <p className="display text-[2.6rem] leading-[1.02] mt-3">{item.label}</p>
                        {type === 'mega' ? (
                            <div className="mt-6 space-y-5">
                                {(item.columns || []).map((col, i) => (
                                    <div key={i}>
                                        {col.heading && <p className="eyebrow mb-2">{col.heading}</p>}
                                        <ul className="space-y-1.5">
                                            {col.links.map((l, j) => (
                                                <li key={j}>
                                                    <SmartLink href={l.url} onClick={onClose} {...linkProps(l)} className="text-[14px] text-ink-700 hover:text-ink-900 transition-colors">{l.label}</SmartLink>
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
                                        <SmartLink href={l.url} onClick={onClose} {...linkProps(l)} className="group/l inline-flex items-baseline gap-2 text-[14px] text-ink-700 hover:text-ink-900 transition-colors">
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
