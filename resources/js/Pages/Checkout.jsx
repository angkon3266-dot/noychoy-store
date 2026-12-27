import { router, usePage } from '@inertiajs/react';
import Layout from '../Shared/Chrome/Layout';
import CheckoutForm from '../Shared/CheckoutForm';

const RELOAD_ONLY = ['items', 'summary', 'coupon', 'freeShipping', 'gift', 'loyalty', 'cart', 'ladder', 'flash', 'errors', 'spin', 'wallet', 'exitOffer'];

// The checkout on its own page: links, reminders and the cart page land here.
// Buy now and the bag open the same form as a pop-up instead (QuickCheckout).
export default function Checkout(props) {
    const { props: page } = usePage();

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
            <h1 className="display text-3xl sm:text-4xl mb-5">Checkout</h1>
            <CheckoutForm {...props} host={host} />
        </div>
    );
}

Checkout.layout = (page) => <Layout focused>{page}</Layout>;
