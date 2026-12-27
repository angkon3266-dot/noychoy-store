import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import BuyPromise from '../Shared/BuyPromise';
import Pagination from '../Shared/Pagination';
import ShareButton from '../Shared/ShareButton';
import SmartLink from '../Shared/SmartLink';
import Icon from '../Shared/Icons';
import { useOverlay } from '../Shared/overlay';
import { trapTab } from '../Shared/focusTrap';
import { Link } from '@inertiajs/react';

// Shop / category / best-sellers grid. Filters and sort submit as GET query
// params — same URLs as before, so crawlers, ads and old links keep working.
//
// Filter/sort clicks ask for only the props that actually change, so the
// server skips rebuilding the shared `chrome` payload (menus, footer,
// notifications) on every checkbox.
const PARTIAL = {
    preserveState: true,
    preserveScroll: true,
    only: ['products', 'filters', 'pictures', 'sort', 'title', 'pageTitle', 'seoTitle'],
};
// Every query parameter a filter can set (collection[] is the Collection
// filter some category pages carry — App\Services\CollectionFilters).
const FILTER_KEYS = ['attr', 'cf', 'tags', 'colors', 'price_range', 'price_min', 'price_max', 'in_stock', 'on_sale', 'category', 'collection'];

export default function Catalog({ title, description = null, guides = [], products, filters, pictures = null, sort, canFeature = false, searchQuery, noResults = null }) {
    const { props, url } = usePage();
    const urls = props.chrome?.urls || {};
    const [showFilters, setShowFilters] = useState(false);
    const longCopy = !!description && !searchQuery && description.length > 120;

    // Ticks show at once; the server's answer then replaces them. Without
    // this the boxes were uncontrolled (defaultChecked) and a filter removed
    // from the chips row above the grid stayed ticked in the sidebar.
    const [optimistic, setOptimistic] = useState({});
    useEffect(() => setOptimistic({}), [filters]);
    const isChecked = (param, opt) => optimistic[`${param}\u0000${opt.value}`] ?? opt.checked;

    // Search event for Meta Pixel (matches the Blade @push('meta-events')).
    useEffect(() => {
        if (searchQuery && window.track) window.track('Search', { search_string: searchQuery });
    }, [searchQuery]);

    const query = useMemo(() => {
        const params = new URLSearchParams(window.location.search);
        return params;
    }, [url]);   // re-read after every navigation, including filter toggles

    // `colors` belongs here too: without it, picking a colour and nothing else
    // left no way back — "Clear all" never appeared.
    const hasActiveFilters = FILTER_KEYS
        .some((k) => [...query.keys()].some((key) => key === k || key.startsWith(k + '[')));

    /** Rebuild the querystring from the checked boxes and navigate. */
    const applyFilters = (param, value, checked) => {
        setOptimistic((o) => ({ ...o, [`${param}\u0000${value}`]: checked }));
        const params = new URLSearchParams(window.location.search);
        // Inertia writes arrays back as cf[Stone][0]=…&cf[Stone][1]=…, so
        // "cf[Stone][]" alone never found them: unticking a box (or removing a
        // chip) left the filter on, and a second tick only worked by accident.
        const base = param.endsWith('[]') ? param.slice(0, -2) : null;
        const indexed = base && new RegExp(`^${base.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\[\\d+\\]$`);
        const keys = [...new Set([...params.keys()].filter((k) => k === param || (indexed && indexed.test(k))))];
        const existing = keys.flatMap((k) => params.getAll(k));
        keys.forEach((k) => params.delete(k));
        const next = checked ? [...existing, value] : existing.filter((v) => v !== value);
        next.forEach((v) => params.append(param, v));
        params.delete('page');
        router.get(`${window.location.pathname}?${params.toString()}`, {}, PARTIAL);
    };

    /** A picture tapped: only that one, or none of them for "All". */
    const [picking, setPicking] = useState(null);
    useEffect(() => setPicking(null), [pictures]);
    const pick = (param, value) => {
        setPicking({ value });
        const params = new URLSearchParams(window.location.search);
        const name = param.slice(0, -2);
        [...params.keys()].filter((k) => k === param || (k.startsWith(`${name}[`) && /^\d+\]$/.test(k.slice(name.length + 1)))).forEach((k) => params.delete(k));
        if (value !== null) params.append(param, value);
        params.delete('page');
        const qs = params.toString();
        router.get(`${window.location.pathname}${qs ? `?${qs}` : ''}`, {}, { ...PARTIAL, onFinish: () => setPicking(null) });
    };

    const applySort = (value) => {
        const params = new URLSearchParams(window.location.search);
        params.set('sort', value);
        params.delete('page');
        router.get(`${window.location.pathname}?${params.toString()}`, {}, PARTIAL);
    };

    const clearUrl = searchQuery
        ? `${window.location.pathname}?q=${encodeURIComponent(searchQuery)}`
        : window.location.pathname;

    // How many filters are on, for the phone button's badge.
    const activeCount = FILTER_KEYS
        .reduce((n, k) => n + [...query.keys()].filter((key) => key === k || key.startsWith(k + '[')).length, 0);

    // The phone's filter sheet: Back and Escape close it, the page behind it
    // stays still. The button that opens it only exists below lg.
    const sheet = useRef(null);
    useOverlay(showFilters, () => setShowFilters(false));
    useEffect(() => { if (showFilters) sheet.current?.focus({ preventScroll: true }); }, [showFilters]);
    useEffect(() => {
        const mq = window.matchMedia('(min-width: 1024px)');
        const wide = () => mq.matches && setShowFilters(false);
        mq.addEventListener?.('change', wide);
        return () => mq.removeEventListener?.('change', wide);
    }, []);

    // Ticked options, in sidebar order, for the chips row.
    const applied = filters.flatMap((group) => group.options.filter((opt) => opt.checked).map((opt) => ({ group, opt })));

    const sortSelect = (
        <label className="relative inline-flex items-center">
            <span className="sr-only">Sort products</span>
            <select value={sort} onChange={(e) => applySort(e.target.value)} aria-label="Sort products" className="appearance-none rounded-[14px] border-[1.5px] border-line bg-white pl-4 pr-10 h-12 text-[14px] font-medium text-navy hover:border-navy focus:border-orange focus:outline-none focus:ring-4 focus:ring-sun/30 transition-colors cursor-pointer">
                {/* The owner's "Show these first" picks, then the page's own order. */}
                {canFeature && <option value="featured">Featured</option>}
                <option value="new">Newest</option>
                <option value="popular">Most popular</option>
                <option value="best_selling">Best selling</option>
                <option value="price_asc">Price: low to high</option>
                <option value="price_desc">Price: high to low</option>
                <option value="name">Name A–Z</option>
            </select>
            <Icon name="chevronDown" className="pointer-events-none absolute right-4 w-3.5 h-3.5 text-ink-900" strokeWidth={2} />
        </label>
    );

    return (
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10 pt-5 lg:pt-10 pb-10">
            <header>
                {searchQuery && <p className="mb-1.5 text-[12px] font-semibold uppercase tracking-[0.08em] text-ember">Search</p>}
                <div className="flex flex-wrap items-end justify-between gap-x-10 gap-y-3">
                    <div className="max-w-3xl">
                        <h1 className="display text-navy text-[2.1rem] sm:text-5xl lg:text-[3.6rem]">{title}</h1>
                        {description && !longCopy && <p className="text-soft mt-2.5 text-[15px] leading-relaxed max-w-2xl">{description}</p>}
                    </div>
                    {/* The floating share button sat on the prices (phone) and on the filter boxes (desktop), so it lives here instead. */}
                    {props.chrome?.floats?.share && <span><ShareButton compact label="Share this page" placement="down-right" /></span>}
                </div>
            </header>

            {pictures && <PictureRow pictures={pictures} picking={picking} onPick={pick} />}

            {/* Toolbar */}
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-4 lg:py-5">
                <p className="text-[14px] text-soft tabular-nums" aria-live="polite"><strong key={products.total} className="nc-tick inline-block font-semibold text-navy">{products.total}</strong> {products.total === 1 ? 'piece' : 'pieces'}</p>
                <div className="flex items-center gap-2.5">
                    <button
                        type="button"
                        onClick={() => setShowFilters(true)}
                        aria-haspopup="dialog"
                        className="lg:hidden inline-flex items-center gap-2 rounded-[14px] bg-navy text-white px-4 h-12 text-[14px] font-semibold"
                    >
                        <Icon name="funnel" className="w-4 h-4 shrink-0" strokeWidth={1.8} /> Refine
                        {activeCount > 0 && <span className="grid place-items-center min-w-5 h-5 px-1 rounded-full bg-white text-navy text-[11px] font-bold">{activeCount}</span>}
                    </button>
                    {sortSelect}
                </div>
            </div>

            {/* What is applied, each removable — mostly for phones, where the
                sidebar is a closed sheet and nothing else says the grid is narrowed. */}
            {applied.length > 0 && (
                <div className="flex flex-wrap items-center gap-2 pb-5 -mt-1">
                    {applied.map(({ group, opt }) => (
                        <button
                            key={`${group.param}|${opt.value}`}
                            type="button"
                            onClick={() => applyFilters(group.param, opt.value, false)}
                            className="inline-flex items-center gap-1.5 nc-tick rounded-full border border-line bg-cream pl-3.5 pr-2.5 h-10 text-[13px] font-medium text-navy hover:border-navy transition-colors"
                            aria-label={`Remove filter ${group.type === 'toggle' ? opt.label : `${group.label}: ${opt.label}`}`}
                        >
                            {group.type === 'toggle' ? opt.label : <><span className="text-ink-700/60">{group.label}:</span> {opt.label}</>}
                            <Icon name="close" className="w-3.5 h-3.5 text-ink-700/70" strokeWidth={2} />
                        </button>
                    ))}
                    <Link href={clearUrl} className="text-[12px] text-ink-700/70 hover:text-ink-900 lux-link lux-link-on ml-1">Clear all</Link>
                </div>
            )}

            <div className="lg:grid lg:grid-cols-[250px_1fr] lg:gap-12 xl:gap-16">
                {/* Filters: a sidebar on desktop, a bottom sheet on phones. */}
                {showFilters && (
                    <button type="button" tabIndex={-1} aria-hidden="true" onClick={() => setShowFilters(false)} className="nc-fade lg:hidden fixed inset-0 z-[55] bg-navy/45 backdrop-blur-[3px]" />
                )}
                <aside
                    ref={sheet}
                    tabIndex={-1}
                    aria-label="Product filters"
                    {...(showFilters ? { role: 'dialog', 'aria-modal': 'true', onKeyDown: (e) => trapTab(e, sheet.current) } : {})}
                    className={`${showFilters ? 'nc-sheet fixed flex' : 'hidden'} lg:block lg:static inset-x-0 bottom-0 z-[56] max-h-[88dvh] lg:max-h-none flex-col overflow-hidden lg:overflow-visible rounded-t-[26px] lg:rounded-none bg-white lg:bg-transparent shadow-[0_-30px_60px_-30px_rgb(0_0_0/0.4)] lg:shadow-none outline-none`}
                >
                    <div className="lg:hidden flex shrink-0 items-center justify-between border-b border-line/70 px-5 py-3">
                        <h2 className="text-[1.35rem] text-navy">Refine</h2>
                        <button type="button" onClick={() => setShowFilters(false)} aria-label="Close filters" className="grid h-11 w-11 place-items-center rounded-full border border-line text-navy"><Icon name="close" className="h-4 w-4" strokeWidth={1.8} /></button>
                    </div>
                    <div className="flex-1 overflow-y-auto overscroll-contain px-5 lg:px-0 lg:sticky lg:top-28 lg:max-h-[calc(100vh-8rem)] no-scrollbar pb-4 lg:pb-6">
                        <div className="hidden lg:flex items-center justify-between mb-2">
                            <h2 className="text-[1.15rem] text-navy">Refine</h2>
                            {hasActiveFilters && (
                                <Link href={clearUrl} className="text-[13px] text-soft hover:text-navy underline underline-offset-4 decoration-line">Clear all</Link>
                            )}
                        </div>

                        {filters.length ? filters.map((group, gi) => (group.type === 'toggle' ? (
                            /* One tick box ("In stock only", "On offer") needs no heading. */
                            <div key={group.key || group.label} className="border-b border-ink-900/[0.08] py-3">
                                {group.options.map((opt) => (
                                    <FilterOption key={opt.value} group={group} opt={opt} checked={isChecked(group.param, opt)} onToggle={applyFilters} />
                                ))}
                            </div>
                        ) : (
                            <details key={group.key || group.label} open={gi < 4 || group.options.some((o) => o.checked)} className="group/f border-b border-ink-900/[0.08] py-4">
                                <summary className="flex items-center justify-between cursor-pointer list-none text-[14px] font-semibold text-navy min-h-8">
                                    {group.label}
                                    <Icon name="chevronDown" className="w-3.5 h-3.5 text-ink-700/70 transition-transform duration-300 group-open/f:rotate-180" strokeWidth={2} />
                                </summary>
                                <div className="mt-3 space-y-0.5 max-h-64 overflow-y-auto pr-1">
                                    {group.options.map((opt) => (
                                        <FilterOption key={opt.value} group={group} opt={opt} checked={isChecked(group.param, opt)} onToggle={applyFilters} />
                                    ))}
                                </div>
                            </details>
                        ))) : (
                            <p className="text-sm text-ink-700/70 py-4">No filters configured.</p>
                        )}

                    </div>
                    <div className="lg:hidden flex shrink-0 gap-2.5 border-t border-line/70 bg-cream px-5 pt-3 pb-[max(0.9rem,env(safe-area-inset-bottom))]">
                        {hasActiveFilters && <Link href={clearUrl} preserveScroll onClick={() => setShowFilters(false)} className="nc-btn nc-btn-light !min-h-12">Clear all</Link>}
                        <button type="button" onClick={() => setShowFilters(false)} className="nc-btn flex-1 !min-h-12">
                            Show {products.total} {products.total === 1 ? 'piece' : 'pieces'}
                        </button>
                    </div>
                </aside>

                {/* Products */}
                <div className="min-w-0">
                    {products.data.length === 0 ? (
                        /* A search that found nothing used to end the visit:
                           one generic line and a button back to the top. Now it
                           climbs down three rungs — the same words spelled the
                           way we spell them, then any one of the words, then
                           simply what sells. */
                        <div className="rounded-[28px] bg-mist-50 p-8 sm:p-12">
                            {noResults ? (
                                <>
                                    <div className="text-center">
                                        <p className="font-display text-2xl sm:text-3xl text-ink-900">
                                            Nothing matched &ldquo;{noResults.term}&rdquo;
                                        </p>
                                        {noResults.didYouMean && (
                                            <p className="mt-3 text-ink-700/75">
                                                Did you mean{' '}
                                                <Link href={noResults.didYouMeanUrl} className="text-ink-900 font-medium lux-link lux-link-on">
                                                    {noResults.didYouMean}
                                                </Link>?
                                            </p>
                                        )}
                                    </div>

                                    {noResults.nearest.length > 0 && (
                                        <div className="mt-12">
                                            <h2 className="font-display text-2xl mb-6">Closest we have</h2>
                                            <div className="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-10">
                                                {noResults.nearest.map((p) => <ProductCard key={p.id} product={p} />)}
                                            </div>
                                        </div>
                                    )}

                                    {noResults.popular.length > 0 && (
                                        <div className="mt-12">
                                            <h2 className="font-display text-2xl mb-6">People are buying</h2>
                                            <div className="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-10">
                                                {noResults.popular.map((p) => <ProductCard key={p.id} product={p} />)}
                                            </div>
                                        </div>
                                    )}

                                    <div className="mt-12 text-center">
                                        <Link href={urls.shop || '/shop'} className="btn-outline">Browse all jewelry</Link>
                                    </div>
                                </>
                            ) : (
                                <div className="text-center py-6">
                                    <p className="font-display text-2xl text-ink-900">No pieces match these filters</p>
                                    <p className="mt-2 text-sm text-ink-700/70">Try removing one, or start again from everything.</p>
                                    <div className="mt-6 flex flex-wrap justify-center gap-2">
                                        {hasActiveFilters && <Link href={clearUrl} className="btn-primary">Clear filters</Link>}
                                        <Link href={urls.shop || '/shop'} className="btn-outline">Browse all jewelry</Link>
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Said once above the grid, for every Add and Buy
                                now in it: under each card it would wrap to two
                                lines on a phone, twenty times over. */}
                            <BuyPromise className="mb-5 text-[13px] leading-5 text-ink-800" />
                            <div className={`grid grid-cols-2 md:grid-cols-3 gap-x-3 sm:gap-x-5 gap-y-10 lg:gap-y-14 transition-opacity duration-200 ${picking || Object.keys(optimistic).length ? 'opacity-50' : ''}`}>
                                {products.data.map((p, i) => <ProductCard key={p.id} product={p} priority={i < 2 && products.current_page === 1} />)}
                            </div>
                            <div className="mt-14">
                                <Pagination links={products.links} />
                            </div>
                        </>
                    )}
                </div>
            </div>

            {/* A longer introduction waits under the pieces: up top it pushed
                them off a phone's first screen (owner, 2026-12-25). */}
            {longCopy && <About title={title} text={description} />}

            {guides.length > 0 && (
                <section className="mt-14 border-t border-ink-900/[0.08] pt-8">
                    <h2 className="font-serif text-xl text-navy">Before you choose</h2>
                    <ul className="mt-4 grid gap-x-10 gap-y-3 sm:grid-cols-2">
                        {guides.map((g) => (
                            <li key={g.url}><SmartLink href={g.url} className="text-[15px] underline underline-offset-4 hover:text-ink-900">{g.title}</SmartLink></li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}

/**
 * What this page splits into, as pictures (App\Services\PictureFilters). A
 * tile that is one of the page's filters narrows the grid in place, tap it
 * again or "All" to see everything; one that is a page of its own is a link.
 * A category with nothing under it has no row.
 */
function PictureRow({ pictures, picking, onPick }) {
    const row = useRef(null);
    const { all, tiles, param } = pictures;
    const chosen = (tile) => (picking ? picking.value === (tile ? tile.value : null) : (tile ? tile.active : all.active));

    // The chosen tile in view when the page opens on one.
    useEffect(() => {
        const box = row.current;
        const el = box?.querySelector('[data-on]');
        if (box && el) box.scrollLeft = Math.max(0, el.offsetLeft - (box.clientWidth - el.offsetWidth) / 2);
    }, []);

    const Tile = ({ tile, i }) => {
        const on = chosen(tile);
        const label = tile ? tile.label : 'All';
        const count = tile ? tile.count : all.count;
        const url = tile ? tile.url : all.url;
        const empty = !!tile && !url && count === 0 && !on;
        const body = (
            <>
                <span className={`block overflow-hidden rounded-[20px] transition duration-300 ${on ? 'shadow-[0_0_0_2px_#fcfaf6,0_0_0_4px_#f38b18,0_18px_30px_-20px_rgb(23_40_61/0.7)]' : 'group-hover/t:-translate-y-1 group-hover/t:shadow-[0_18px_28px_-20px_rgb(23_40_61/0.6)]'}`}>
                    {tile?.image
                        ? <img src={tile.image} alt="" loading={i < 6 ? 'eager' : 'lazy'} decoding="async" width="112" height="112" className="aspect-square w-full bg-sand/60 object-cover" />
                        : <span className={`grid aspect-square w-full place-items-center ${tile ? 'bg-sand text-ember' : 'sun-grad'}`}><Icon name="diamond" className="h-7 w-7" strokeWidth={1.3} /></span>}
                </span>
                <span className={`mt-2.5 block text-[13px] font-semibold leading-tight line-clamp-2 ${on ? 'text-ember' : 'text-navy'}`}>{label}</span>
                {count !== null && <span className="mt-0.5 block text-[12px] tabular-nums text-soft">{count}<span className="sr-only"> pieces</span></span>}
                <span aria-hidden="true" className={`mx-auto mt-2 block h-0.5 w-full origin-left rounded bg-orange transition-transform duration-300 ${on ? 'scale-x-100' : 'scale-x-0'}`} />
            </>
        );
        const props = {
            className: `nc-in group/t block w-[88px] shrink-0 text-center sm:w-[112px] ${empty ? 'opacity-40' : ''}`,
            style: { '--i': Math.min(i, 8) },
            ...(on ? { 'data-on': '' } : {}),
        };

        return url
            ? <Link href={url} {...props} aria-current={on ? 'page' : undefined}>{body}</Link>
            : <button type="button" {...props} disabled={empty} aria-pressed={on} onClick={() => onPick(param, tile && !on ? tile.value : null)}>{body}</button>;
    };

    return (
        <div ref={row} role="group" aria-label="Browse by picture" className="relative -mx-4 mt-5 flex gap-3 overflow-x-auto overscroll-x-contain border-b border-line/70 px-4 pt-1.5 no-scrollbar sm:-mx-6 sm:gap-4 sm:px-6 lg:mx-0 lg:mt-8 lg:px-1">
            {Tile({ tile: null, i: 0 })}
            {tiles.map((tile, i) => <Fragment key={tile.value}>{Tile({ tile, i: i + 1 })}</Fragment>)}
        </div>
    );
}

/** The category's own words, three lines of them until asked for the rest. */
function About({ title, text }) {
    const [open, setOpen] = useState(false);

    return (
        <section className="mt-14 border-t border-ink-900/[0.08] pt-8">
            <h2 className="font-serif text-xl text-navy">About {title}</h2>
            <p id="about-copy" className={`mt-4 max-w-3xl whitespace-pre-line text-[15px] leading-relaxed text-ink-700/75 ${open ? '' : 'line-clamp-3'}`}>{text}</p>
            <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls="about-copy" className="mt-1 py-2 text-[14px] font-medium text-ink-900 underline underline-offset-4">
                {open ? 'Show less' : 'Read more'}
            </button>
        </section>
    );
}

/**
 * One tick box in the sidebar. `count` (when the page sends it) is how many
 * pieces it would show alongside the other filters already picked; an option
 * that would show none is greyed out rather than hidden, so the list does not
 * jump about as filters are ticked.
 */
function FilterOption({ group, opt, checked, onToggle }) {
    const hasCount = typeof opt.count === 'number';
    const empty = hasCount && opt.count === 0 && !checked;

    return (
        <label className={`flex items-center gap-3 text-[14px] py-2 ${empty ? 'text-ink-700/40 cursor-default' : 'text-ink-800 cursor-pointer hover:text-ink-900'}`}>
            <input
                type="checkbox"
                checked={checked}
                disabled={empty}
                onChange={(e) => onToggle(group.param, opt.value, e.target.checked)}
                className="peer sr-only"
            />
            <span className="grid place-items-center w-5 h-5 shrink-0 rounded-[6px] border border-navy/30 text-transparent transition-colors peer-checked:bg-orange peer-checked:border-orange peer-checked:text-navy peer-focus-visible:ring-4 peer-focus-visible:ring-ink-900/10" aria-hidden="true">
                <Icon name="check" className="w-3 h-3" strokeWidth={2.5} />
            </span>
            {group.is_color && (
                opt.hex === 'multi' ? (
                    <span className="w-4 h-4 rounded-full ring-1 ring-ink-900/10" style={{ background: 'conic-gradient(red,orange,yellow,green,blue,violet,red)' }} />
                ) : opt.hex ? (
                    <span className="w-4 h-4 rounded-full ring-1 ring-ink-900/10" style={{ background: opt.hex }} />
                ) : null
            )}
            <span className="min-w-0">{opt.label}</span>
            {hasCount && <span className="ml-auto pl-2 text-[12px] text-ink-700/50 tabular-nums">{opt.count}</span>}
        </label>
    );
}

Catalog.layout = (page) => <Layout>{page}</Layout>;
