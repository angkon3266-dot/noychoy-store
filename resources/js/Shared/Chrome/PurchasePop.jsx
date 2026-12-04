import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import SmartLink from '../SmartLink';
import Icon from '../Icons';
import { t } from '../i18n';

// "Farhana in Dhaka purchased …" (owner, 2026-12-04, after paakhihome.com).
//
// Real orders only, from /recent-purchases (App\Support\Storefront\
// RecentPurchases): the past seven days, cancelled/returned/partial left out,
// a first name and inside / outside Dhaka — nothing else about the buyer. When
// the list runs out the pop-up stops; it never loops the same orders round
// to look busier than the store is.
//
// Timing (owner, 2026-12-04, after paakhihome.com): the first card 10 s into
// a visit, then a new one every 15 s, at most five per visit (a visit = this
// browser tab's session). Each card stays 6.5 s, and a thin bar along its foot
// drains over that time, so the shopper can see it is about to go; hovering
// or focusing the card pauses the bar and the card with it. Never on the money
// pages, never over an open dialog, never while the tab is hidden. The close
// button turns it off for the rest of the visit.

const FIRST_MS = 10000;
const EVERY_MS = 15000;
const SHOW_MS = 6500;
// Least time between one card leaving and the next arriving (matters only
// after a hover held a card past its turn).
const GAP_MS = 2500;
const MAX_PER_VISIT = 5;
const KEY = 'nc_pp';

// Pages where a stranger's purchase is a distraction or a worry.
const QUIET = ['Cart', 'Checkout', 'Confirmation', 'Track', 'Legal', 'ReviewInvite'];
const quietPage = (c) => !c || QUIET.includes(c) || c.startsWith('Account/') || c.startsWith('Auth/');

function readState() {
    try {
        return { shown: 0, idx: 0, off: false, ...JSON.parse(sessionStorage.getItem(KEY) || '{}') };
    } catch {
        return { shown: 0, idx: 0, off: false };
    }
}

function writeState(s) {
    try {
        sessionStorage.setItem(KEY, JSON.stringify(s));
    } catch {
        // private mode: it simply resets on the next load
    }
}

// A dialog the shopper is busy with: the bag, the menu, the spin wheel …
function overlayOpen() {
    if (document.body.style.overflow === 'hidden' || document.documentElement.style.overflow === 'hidden') return true;

    return [...document.querySelectorAll('[aria-modal="true"]')]
        .some((el) => !el.closest('[inert], [aria-hidden="true"]') && el.getClientRects().length > 0);
}

export default function PurchasePop() {
    const { props, component } = usePage();
    const url = props.chrome?.purchasePop?.url;
    // Always English, whatever the site language (owner, 2026-12-04).
    const lang = 'en';
    const [item, setItem] = useState(null);
    const [visible, setVisible] = useState(false);
    // Bumped per card so the countdown bar starts over from full.
    const [seq, setSeq] = useState(0);
    // Hovered or focused: the countdown (and so the card) waits.
    const [held, setHeld] = useState(false);
    const pageRef = useRef(component);
    const visibleRef = useRef(false);
    const hiddenAt = useRef(0);
    pageRef.current = component;
    visibleRef.current = visible;

    // Leaving for a quiet page takes the card with it.
    useEffect(() => {
        if (quietPage(component)) setVisible(false);
    }, [component]);

    useEffect(() => {
        if (!url) return undefined;
        const start = readState();
        if (start.off || start.shown >= MAX_PER_VISIT) return undefined;

        // Fetched now, not when the first card is due, so that card lands at
        // FIRST_MS rather than FIRST_MS plus a round trip.
        const loading = fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(async (res) => (res.ok ? ((await res.json()).items || []) : []))
            .catch(() => []);
        let items = null;
        let stopped = false;
        const timers = [];
        const later = (fn, ms) => timers.push(setTimeout(fn, ms));

        const tick = async () => {
            if (stopped) return;
            const s = readState();
            if (s.off || s.shown >= MAX_PER_VISIT) return;
            if (document.hidden || quietPage(pageRef.current) || overlayOpen()) {
                later(tick, 8000);
                return;
            }
            // The last card is still being read (its countdown is held), or
            // has only just gone: let it finish leaving before the next.
            if (visibleRef.current || Date.now() - hiddenAt.current < GAP_MS) {
                later(tick, 1500);
                return;
            }

            if (items === null) items = await loading;
            // Out of real orders: stop rather than repeat them.
            if (stopped || s.idx >= items.length) return;

            writeState({ ...s, shown: s.shown + 1, idx: s.idx + 1 });
            setItem(items[s.idx]);
            setSeq((n) => n + 1);
            setHeld(false);
            setVisible(true);
            // Hiding is the countdown bar's job (onAnimationEnd below), so a
            // held card and its bar can never disagree.
            later(tick, EVERY_MS);
        };

        later(tick, start.shown === 0 ? FIRST_MS : EVERY_MS);

        return () => {
            stopped = true;
            timers.forEach(clearTimeout);
        };
    }, [url]);

    if (!url || !item) return null;

    const dismiss = () => {
        writeState({ ...readState(), off: true });
        setVisible(false);
    };

    const name = item.name || t(lang, 'pop.someone');
    const where = t(lang, item.inside ? 'pop.dhaka' : 'pop.outside');
    const who = t(lang, item.inside ? 'pop.bought' : 'pop.bought.outside', { name, where });
    // Product pages lift the floating chrome above the sticky buy bar on phones.
    const lift = component === 'Product'
        ? 'bottom-[calc(9.5rem_+_env(safe-area-inset-bottom))]'
        : 'bottom-[calc(4.75rem_+_env(safe-area-inset-bottom))]';

    return (
        <div
            className={`fixed z-[45] left-2.5 right-[5rem] sm:right-auto sm:w-[370px] md:left-5 md:bottom-5 ${lift} transition-[opacity,transform] duration-500 ease-[var(--ease-lux)] motion-reduce:transition-opacity ${visible ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-4 pointer-events-none'}`}
            onMouseEnter={() => setHeld(true)}
            onMouseLeave={() => setHeld(false)}
            onFocus={() => setHeld(true)}
            onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) setHeld(false); }}
            inert={!visible}
            role="complementary"
            aria-label="Recent purchase"
            lang={lang}
        >
            <div className={`relative overflow-hidden rounded-2xl bg-white/95 backdrop-blur border border-ink-900/[0.07] shadow-[0_24px_60px_-28px_rgb(0_0_0/0.45)] ${held ? 'pp-held' : ''}`}>
                <SmartLink
                    href={item.url}
                    onClick={() => setVisible(false)}
                    className="group flex items-center gap-3 sm:gap-3.5 p-2 sm:p-2.5 pr-8 sm:pr-10"
                >
                    <span className="shrink-0 w-14 h-14 sm:w-[68px] sm:h-[68px] rounded-xl overflow-hidden bg-mist-100">
                        {item.image && (
                            <img src={item.image} alt="" width="68" height="68" loading="lazy" decoding="async" className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" />
                        )}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block text-[11.5px] sm:text-[12px] leading-tight text-ink-500 truncate">{who}</span>
                        <span className="mt-1 block text-[13.5px] sm:text-[14px] leading-snug font-medium text-ink-900 truncate group-hover:underline underline-offset-2 decoration-ink-900/30">{item.product}</span>
                        <span className="mt-1.5 flex items-center gap-1.5 sm:gap-2 text-[11px] sm:text-[11.5px] text-ink-500 whitespace-nowrap">
                            {/* No "3 hours ago" (owner, 2026-12-04): just that it is real. */}
                            <span className="inline-flex items-center gap-1 text-success-700 font-medium">
                                <span aria-hidden="true" className="grid place-items-center w-3.5 h-3.5 rounded-full bg-success-600 text-white">
                                    <Icon name="check" className="w-2.5 h-2.5" strokeWidth={3} />
                                </span>
                                {t(lang, 'pop.verified')}
                            </span>
                        </span>
                    </span>
                </SmartLink>
                <button
                    type="button"
                    onClick={dismiss}
                    aria-label={t(lang, 'pop.close')}
                    title={t(lang, 'pop.close')}
                    className="absolute top-1 right-1 sm:top-1.5 sm:right-1.5 grid place-items-center w-8 h-8 rounded-full text-ink-400 hover:text-ink-900 hover:bg-ink-900/[0.05] transition-colors"
                >
                    <Icon name="close" className="w-3.5 h-3.5" strokeWidth={2} />
                </button>
                {/* How long this card has left: drains from full to empty over
                    SHOW_MS, and its end is what hides the card. */}
                {visible && (
                    <span
                        key={seq}
                        aria-hidden="true"
                        className="pp-drain absolute inset-x-0 bottom-0 h-[3px] bg-gold-500/80"
                        style={{ '--pp-dur': `${SHOW_MS}ms` }}
                        onAnimationEnd={() => { hiddenAt.current = Date.now(); setVisible(false); }}
                    />
                )}
            </div>
        </div>
    );
}
