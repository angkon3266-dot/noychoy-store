import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { fetchJson, newEventId } from './format';

// React port of the Alpine `cart` store: badge count, mini-cart drawer,
// optimistic add with toast. Talks to the same JSON endpoints
// (CartController@mini / @add / @remove) with the same payload contract.
const CartContext = createContext(null);

export function CartProvider({ children }) {
    const { props } = usePage();
    const [count, setCount] = useState(props.cart?.count ?? 0);
    // Total taken off the cart (ladder, offers, coupon, points) — the phone
    // header wears it as a badge. Seeded by the server so it is never blank on
    // a fresh page, refreshed with every cart payload.
    const [savedText, setSavedText] = useState(props.cart?.saved_text || '');
    const [items, setItems] = useState([]);
    const [subtotalText, setSubtotalText] = useState('');
    // What the bag comes to with delivery in it: { delivery, text, outsideExtra }.
    const [total, setTotal] = useState(null);
    const [discountLines, setDiscountLines] = useState([]);
    const [hints, setHints] = useState([]);
    const [gift, setGift] = useState(null);
    const [couponNotice, setCouponNotice] = useState(null);
    const [freeShipping, setFreeShipping] = useState(false);
    // For the girl (Mascot/Stage): whether the bag is big enough for her to
    // make delivery free by herself, and what her gift is worth on this bag.
    // Unknown until the bag has been read once.
    const [bigBag, setBigBag] = useState(null);
    const [herGift, setHerGift] = useState(undefined);
    const [deliverySavedText, setDeliverySavedText] = useState('');
    const [pairs, setPairs] = useState([]);
    const [drawer, setDrawer] = useState(false);
    const [toast, setToast] = useState(null);
    // The piece on its way into the cart (CartDrop), and how many have landed
    // there: the cart buttons ring each time that number grows.
    const [thrown, setThrown] = useState(null);
    const [landed, setLanded] = useState(0);
    const land = useCallback(() => {
        setLanded((n) => n + 1);
        setThrown((t) => (t ? { ...t, down: true } : t));
    }, []);
    // The number the cart buttons wear: it goes up as the piece lands, not
    // while it is still in the air.
    const shown = thrown && !thrown.down ? thrown.before ?? count : count;
    const countRef = useRef(count);
    countRef.current = count;
    const drawerRef = useRef(false);
    drawerRef.current = drawer;
    const busyRef = useRef(false);
    const toastTimer = useRef(null);
    // What opened the mini-cart. It lives here, not in MiniCart, because the
    // drawer has two triggers (the header button and the bottom nav) and both
    // funnel through openDrawer.
    const cartTrigger = useRef(null);

    // Server-rendered count wins after every Inertia navigation/redirect.
    useEffect(() => {
        if (props.cart?.count !== undefined) setCount(props.cart.count);
        if (props.cart?.saved_text !== undefined) setSavedText(props.cart.saved_text || '');
        // Every page's own copy, not only a number that differs from the last
    // page's: an order placed from the pop-up goes 0 → (1, here) → 0.
    }, [props.cart]);

    // Same for the ladder: the strip in the header must never be blank on a
    // fresh page, and the server's snapshot is authoritative after a redirect.
    useEffect(() => {
        if (props.ladder !== undefined) setGift(props.ladder);
    }, [props.ladder]);

    const apply = useCallback((data) => {
        setCount(data.count);
        setSavedText(data.saved > 0 ? (data.saved_text || '') : '');
        setItems(data.items || []);
        setSubtotalText(data.subtotal_text || '');
        setTotal(data.total_text ? { delivery: data.delivery_text, text: data.total_text, outsideExtra: data.outside_extra_text || null } : null);
        setDiscountLines(data.discount_lines || []);
        setHints(data.hints || []);
        setGift(data.gift || null);
        setCouponNotice(data.coupon_notice || null);
        setFreeShipping(!!data.free_shipping);
        if (data.big_bag !== undefined) setBigBag(!!data.big_bag);
        if (data.her_gift !== undefined) setHerGift(data.her_gift);
        setDeliverySavedText(data.delivery_saved_text || '');
        setPairs(data.pairs || []);
    }, []);

    const showToast = useCallback((msg) => {
        setToast(msg);
        clearTimeout(toastTimer.current);
        toastTimer.current = setTimeout(() => setToast(null), 3000);
    }, []);

    const refresh = useCallback(async () => {
        try {
            apply(await fetchJson(usePageSafeUrl(props, 'cartMini') || '/cart/mini'));
        } catch (e) { /* keep the last known state */ }
    }, [apply, props]);

    /** POST an add-to-cart endpoint with fields; mirrors Alpine $store.cart.add. */
    // Every add goes through here, so this is where AddToCart belongs.
    // It used to live only on the product page, which meant adds from the shop
    // grid, the home carousels, the related strip and the cart suggestions —
    // on a mobile browsing site, most of them — were invisible to both the
    // Pixel and CAPI, and Meta was optimising delivery on a partial signal.
    //
    // `track` carries what the browser event needs; the server fills in the
    // rest from the product. The Pixel fires only once the server has taken
    // the add, under the id the server's own AddToCart went out with
    // (2026-12-07): fired first, a double tap or a refused add reached Meta as
    // a browser AddToCart with a fresh id and no server twin, so Meta counted
    // two adds where the cart had one.
    const add = useCallback(async (action, fields = {}, track = null) => {
        if (busyRef.current) return false;      // rapid double-taps add once
        busyRef.current = true;
        try {
            const sent = { ...fields };
            if (!sent.event_id) sent.event_id = newEventId('AddToCart');

            const body = new FormData();
            Object.entries(sent).forEach(([k, v]) => body.append(k, v ?? ''));
            const data = await fetchJson(action, { method: 'POST', body });
            const before = countRef.current;
            apply(data);

            if (window.track && track) {
                window.track('AddToCart', {
                    content_ids: [track.contentId],
                    content_name: track.name,
                    content_type: 'product',
                    value: track.value,
                    currency: 'BDT',
                }, { eventID: sent.event_id });
            }
            // In the open cart she sees the piece arrive in the list itself.
            if (drawerRef.current) showToast((data.added || 'Item') + ' added to cart ✓');
            else setThrown({ id: sent.event_id, name: data.added || 'Your piece', image: data.added_image || null, before });
            return true;
        } catch (e) {
            showToast('Could not add to cart — please try again.');
            return false;
        } finally {
            setTimeout(() => { busyRef.current = false; }, 800);
        }
    }, [apply, showToast]);

    /**
     * Add a whole set in one request — the shared wishlist's "Add all" (Nov
     * 2026). `items` is [{ id, variantId?, price, name, contentId }]; a piece
     * that comes in sizes needs its variantId or the server skips it. One
     * AddToCart for the set, as "Frequently bought together" sends, so a
     * single decision is not counted once per piece.
     */
    const addSet = useCallback(async (items) => {
        if (busyRef.current || !items?.length) return false;
        busyRef.current = true;
        try {
            const eventId = newEventId('AddToCart');

            const body = new FormData();
            items.forEach((i) => {
                body.append('product_ids[]', i.id);
                if (i.variantId) body.append(`variants[${i.id}]`, i.variantId);
            });
            body.append('event_id', eventId);
            const data = await fetchJson(usePageSafeUrl(props, 'cartAddMany') || '/cart/add-many', { method: 'POST', body });
            apply(data);

            // After the server took the set, as add() does.
            if (window.track) {
                window.track('AddToCart', {
                    content_ids: items.map((i) => i.contentId || `prod-${i.id}`),
                    content_type: 'product',
                    value: items.reduce((s, i) => s + (Number(i.price) || 0), 0),
                    currency: 'BDT',
                    num_items: items.length,
                }, { eventID: eventId });
            }
            showToast(`${data.added || 'Pieces'} added to cart ✓`);
            cartTrigger.current = document.activeElement;
            setDrawer(true);
            return true;
        } catch (e) {
            showToast('Could not add these — please choose a size where asked.');
            return false;
        } finally {
            setTimeout(() => { busyRef.current = false; }, 800);
        }
    }, [apply, showToast, props]);

    /**
     * Changes made in the drawer go to the server one after another. Each one
     * reads the session's cart, changes it and writes it back, and nothing
     * holds the session between them: "+" on one line and "+" on the next,
     * sent side by side, each wrote back the cart it had read and one of the
     * two taps was lost. A failed change does not stop the ones behind it.
     */
    const cartQueue = useRef(Promise.resolve());
    const inTurn = useCallback((work) => {
        const run = cartQueue.current.then(work, work);
        cartQueue.current = run.catch(() => {});
        return run;
    }, []);

    const remove = useCallback(async (key) => {
        try {
            apply(await inTurn(() => fetchJson('/cart/remove', {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ key }),
            })));
        } catch (e) {
            refresh();
        }
    }, [apply, refresh, inTurn]);

    /**
     * Change a line's quantity from the drawer (owner, 2026-12-14: "when I
     * press cart I need to be able to add, delete, adjust qty there too").
     * Zero removes the line, as on the cart page. One change at a time per
     * line: the server answers with the whole cart, so a second tap sent
     * before the first came back would be worked out from a stale quantity.
     */
    const qtyBusy = useRef(new Set());
    const setQty = useCallback(async (key, qty) => {
        if (qtyBusy.current.has(key)) return;
        qtyBusy.current.add(key);
        // Show it at once; the server's answer replaces it a moment later.
        setItems((list) => (qty <= 0 ? list.filter((i) => i.key !== key) : list.map((i) => (i.key === key ? { ...i, qty, pending: true } : i))));
        try {
            apply(await inTurn(() => fetchJson('/cart/update', {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ key, qty: Math.max(0, Math.min(99, qty)) }),
            })));
        } catch (e) {
            showToast('Could not update the bag — please try again.');
            refresh();
        } finally {
            qtyBusy.current.delete(key);
        }
    }, [apply, refresh, showToast, inTurn]);

    const openDrawer = useCallback(() => {
        cartTrigger.current = document.activeElement;
        refresh();
        setDrawer(true);
    }, [refresh]);

    return (
        <CartContext.Provider value={{
            count, shown, savedText, items, subtotalText, total, discountLines, hints, gift, couponNotice, freeShipping, bigBag, herGift, deliverySavedText, pairs,
            drawer, setDrawer, openDrawer, cartTrigger, toast, showToast, thrown, setThrown, landed, land, add, addSet, remove, setQty, refresh,
        }}>
            {children}
        </CartContext.Provider>
    );
}

function usePageSafeUrl(props, key) {
    return props.chrome?.urls?.[key];
}

export function useCart() {
    return useContext(CartContext);
}
