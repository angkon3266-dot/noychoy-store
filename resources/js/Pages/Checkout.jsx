import { lazy, Suspense, useEffect } from 'react';
import { router, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import CheckoutForm from '../Shared/CheckoutForm';
import usePhone from '../Shared/usePhone';

// The bag that tips its pieces out at the top (Shared/Mascot/Celebrate).
const Pour = lazy(() => import('../Shared/Mascot').then((m) => ({ default: m.Pour })));

const RELOAD_ONLY = ['items', 'summary', 'coupon', 'freeShipping', 'gift', 'loyalty', 'cart', 'ladder', 'flash', 'errors', 'spin', 'wallet', 'exitOffer'];

// The checkout on its own page: links, reminders and the cart page land here.
// Buy now and the bag open the same form as a pop-up instead (QuickCheckout).
export default function Checkout(props) {
    const { props: page } = usePage();
    const phone = usePhone();
    // The girl beside the cart answers a shopper who comes back from here
    // without ordering (Shared/Mascot/Stage: "co"); the thank-you page clears it.
    useEffect(() => { try { sessionStorage.setItem('nc_m_co', '1'); } catch (e) { /* private mode */ } }, []);

    const host = {
        errors: page.errors,
        itemCount: page.cart?.count,
        reload: (cb) => router.reload({ only: RELOAD_ONLY, preserveScroll: true, ...cb }),
        submit: (url, data, cb) => router.post(url, data, {
            // Hold scroll only when we stay on this page; a placed order
            // redirects to the confirmation, which must open at the top.
            preserveScroll: (p) => Object.keys(p.props.errors || {}).length > 0,
            // The form keeps what she typed when the order is refused.
            preserveState: 'errors',
            ...cb,
        }),
        // The server answers with back() → this page re-renders with the new
        // totals and a flash message.
        removeCoupon: (url, cb) => router.delete(url, { preserveScroll: true, ...cb }),
    };

    return (
        <div className="nc-ui mx-auto max-w-xl px-4 pt-5 pb-6 sm:py-10">
            <h1 className="display text-3xl sm:text-4xl mb-3">Checkout</h1>
            {/* Its room is kept from the start, so the form does not jump when it arrives. */}
            {phone && page.chrome?.mascot?.party && props.items?.length > 0 && (
                <div className="mb-4 min-h-[64px]">
                    <Suspense fallback={null}><Pour items={props.items} girl={!!page.chrome?.mascot?.girl} /></Suspense>
                </div>
            )}
            <CheckoutForm {...props} host={host} />
        </div>
    );
}

Checkout.layout = (page) => <Layout focused>{page}</Layout>;
