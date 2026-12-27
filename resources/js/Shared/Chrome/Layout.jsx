import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CartProvider, useCart } from '../CartContext';
import AnnouncementBar from './AnnouncementBar';
import Header from './Header';
import CheckoutHeader from './CheckoutHeader';
import MobileDrawer, { MobileNavProvider } from './MobileDrawer';
import MemberBar from './MemberBar';
import MiniCart from './MiniCart';
import Footer from './Footer';
import FloatingStack from './FloatingStack';
import BottomNav from './BottomNav';
import BagThrow from './BagThrow';
import usePhone from '../usePhone';
import PushPrompt from './PushPrompt';
import PurchasePop from './PurchasePop';
import { SpinHost } from '../SpinWheel';
import { QuickPickHost } from '../QuickPick';
import { initReveal } from '../reveal';
import { LovedProvider } from '../Loved';
import LovedItems from '../LovedItems';
import QuickCheckoutHost from '../QuickCheckout';
import PageGhost from '../PageGhost';
import SidePop from '../SidePop';

// The girl on the edge of the shop and the boy who runs a piece to the cart
// (Shared/Mascot): one chunk, fetched once the page is idle, so neither costs
// the first paint anything.
const loadMascot = () => import('../Mascot');
const MascotStage = lazy(() => loadMascot().then((m) => ({ default: m.Stage })));
const CartRunner = lazy(() => loadMascot().then((m) => ({ default: m.Runner })));

// TextSizes::COMPONENT_PAGES, for <main data-fs-page>.
const PAGE_GROUPS = {
    Home: 'home', Catalog: 'shop', Discover: 'shop', Wishlist: 'shop', Product: 'product',
    Cart: 'cart', Checkout: 'checkout', Confirmation: 'thanks',
};

// Persistent layout: assigned via `Page.layout = (page) => <Layout>{page}</Layout>`
// so header/drawer/mini-cart state and scroll behaviour survive navigations.
//
// `focused` is the checkout (owner, 2026-12-25: "completely simple and
// distraction free"): the name and a way back to the cart, the page, and the
// copyright line. No menu, search, bars, floating buttons or bottom bar.
export default function Layout({ children, focused = false }) {
    return (
        <CartProvider>
            <LovedProvider>
                <MobileNavProvider>
                    <Chrome focused={focused}>{children}</Chrome>
                </MobileNavProvider>
            </LovedProvider>
        </CartProvider>
    );
}

function Chrome({ children, focused }) {
    const { props, url, component } = usePage();
    const { toast: said, drawer, thrown, setThrown, land } = useCart();

    // Appearance → "Animated characters". Phones only (owner, 27 Dec 2026),
    // never for a shopper whose phone asks for less motion, and not until
    // the page has had a moment to settle.
    const mascot = props.chrome?.mascot || {};
    const phone = usePhone();
    const [loaded, setLoaded] = useState(false);
    const lively = loaded && phone;
    const setLively = setLoaded;
    useEffect(() => {
        if (!phone || (!mascot.girl && !mascot.runner)) return undefined;
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;
        // After the page itself has loaded, and then in a quiet moment: her
        // script and her first drawing used to start while the photos and the
        // tracking scripts were still arriving, on the phone's one busy thread.
        let idle = 0;
        let off = false;
        const start = () => { if (!off) loadMascot().then(() => { if (!off) setLively(true); }, () => {}); };
        const wait = () => {
            if (off) return;
            idle = window.requestIdleCallback ? window.requestIdleCallback(start, { timeout: 3000 }) : setTimeout(start, 1500);
        };
        if (document.readyState === 'complete') wait();
        else window.addEventListener('load', wait, { once: true });
        return () => {
            off = true;
            window.removeEventListener('load', wait);
            if (idle) (window.requestIdleCallback ? window.cancelIdleCallback(idle) : clearTimeout(idle));
        };
    }, [phone, mascot.girl, mascot.runner]);
    // The bag says it itself, and the note would lie on its checkout button.
    const toast = drawer ? null : said;

    // Premium scroll-reveal, re-armed on every page navigation. Never on the
    // checkout (2026-12-24): the form is there to be used, not faded in.
    useEffect(() => {
        if (focused) return undefined;
        // Not before Back has put her where she was on the page.
        const t = setTimeout(initReveal, 150);
        return () => clearTimeout(t);
    }, [url, focused]);

    // The Blade head renders the title on first load; SPA visits must keep it
    // in sync themselves.
    //
    // `seoTitle` is what the server put in <title> — the search-facing string,
    // which for a product is "Hoop Earrings — Price in Bangladesh" rather than
    // the bare heading. Preferring it here matters twice over: it keeps SPA
    // titles identical to server ones, and it stops this effect from quietly
    // overwriting the server's title with the weaker one on first mount, where
    // a rendering crawler would have read the replacement.
    useEffect(() => {
        const store = props.chrome?.storeName;
        const title = props.seoTitle || props.pageTitle;
        if (!title || !store) return;

        // Named with or without its ".com", as Meta::title() on the server.
        const brand = store.replace(/\.[a-z]{2,6}(\.[a-z]{2})?$/i, '');
        document.title = title.toLowerCase().includes(brand.toLowerCase())
            ? title
            : `${title} | ${store}`;
    }, [props.seoTitle, props.pageTitle, props.chrome?.storeName]);

    // A normal page load moves focus to the top of the document and a screen
    // reader announces the new title. An SPA navigation does neither unless we
    // do it: without this, keyboard focus stays on the link that was clicked
    // (which no longer exists) and nothing is announced.
    const mainRef = useRef(null);
    const [announcement, setAnnouncement] = useState('');
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        mainRef.current?.focus({ preventScroll: true });
        setAnnouncement(`${props.pageTitle || 'Page'} loaded`);
    }, [url]);

    // Anything mid-flight should say so, for anyone who cannot see the
    // progress bar.
    useEffect(() => router.on('start', () => setAnnouncement('Loading…')), []);

    // Inter and Plus Jakarta Sans for the menu, the pop-ups and every page but
    // the homepage, which keeps its own Playfair design (27 Dec 2026).
    // Appearance → "Menu and product page font" switches it off.
    const ui = props.chrome?.modernFont === false ? '' : 'nc-ui';

    // Online store → Text size: which group of pages this is (its own text
    // size, and its own font if the owner chose one). TextSizes::PAGES.
    const group = PAGE_GROUPS[component] || 'other';
    const fonts = props.chrome?.pageFonts;
    const pageUi = fonts ? (fonts[group] ? 'nc-ui' : '') : (component === 'Home' ? '' : ui);

    return (
        <div className="min-h-screen flex flex-col bg-gold-50 text-ink-800">
            {/* First tab stop on every page: keyboard users should not have to
                walk the whole menu to reach the products. */}
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:absolute focus:z-[200] focus:top-3 focus:left-3 focus:rounded-lg focus:bg-ink-900 focus:px-4 focus:py-2.5 focus:text-sm focus:text-white focus:shadow-lg"
            >
                Skip to content
            </a>

            {/* Route changes announced to screen readers. */}
            <div aria-live="polite" aria-atomic="true" className="sr-only">{announcement}</div>

            {focused ? <CheckoutHeader /> : (
                // No box of its own: the header is sticky against the page.
                // PageGhost copies what stands in it.
                <div data-site-top data-fs-page="chrome" className={`contents ${ui}`}>
                    <AnnouncementBar config={props.chrome?.announcement} />
                    <Header />
                    <MobileDrawer />
                    <MemberBar config={props.chrome?.memberBar} />
                    <MiniCart />
                    <LovedItems />
                </div>
            )}
            <FlashBanners flash={props.flash} />
            {!focused && <PushPrompt />}

            <main id="main" ref={mainRef} tabIndex={-1} data-fs-page={group} className={`flex-1 outline-none ${pageUi}`}>{children}</main>

            <Footer minimal={focused} />
            {!focused && (
                <div data-fs-page="chrome" className={`contents ${ui}`}>
                    <PageGhost />
                    <FloatingStack />
                    <PurchasePop />
                    <SidePop config={props.chrome?.sidePop} />
                    <BottomNav />
                    {/* The girl catches the piece and throws it into the cart
                        herself (Mascot/Stage). With her switched off the boy
                        runs it there; the plain bag does it when neither is
                        on, or loaded yet. */}
                    {lively && mascot.girl ? null : lively && mascot.runner
                        ? thrown && (
                            <Suspense fallback={null}>
                                <CartRunner key={thrown.id} piece={thrown} onLand={land} onDone={() => setThrown((t) => (t?.id === thrown.id ? null : t))} />
                            </Suspense>
                        )
                        : <BagThrow />}
                    {lively && mascot.girl && <Suspense fallback={null}><MascotStage /></Suspense>}
                    <QuickPickHost />
                    <QuickCheckoutHost />
                </div>
            )}
            {/* Everywhere: the checkout's own wheel card opens it. */}
            <SpinHost />

            {/* Toast */}
            <div
                aria-live="polite"
                className={`fixed ${focused ? 'bottom-6' : 'bottom-20 md:bottom-6'} left-1/2 -translate-x-1/2 z-[70] rounded-2xl bg-navy text-white px-5 py-3 text-[14px] font-medium text-center w-max max-w-[calc(100vw-2rem)] shadow-lg transition-all duration-300 ${toast ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-2 pointer-events-none'}`}
            >
                {toast}
            </div>
        </div>
    );
}

function FlashBanners({ flash }) {
    const seen = useRef(null);
    if (!flash?.success && !flash?.error) return null;

    return (
        <div className="mx-auto max-w-7xl px-4 mt-4 w-full" ref={seen}>
            {flash.success && (
                <div className="rounded-md bg-success-50 border border-success-200 text-success-800 px-4 py-3 text-sm">{flash.success}</div>
            )}
            {flash.error && (
                <div className="rounded-md bg-danger-50 border border-danger-200 text-danger-800 px-4 py-3 text-sm">{flash.error}</div>
            )}
        </div>
    );
}
