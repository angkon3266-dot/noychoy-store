import { Link, usePage } from '@inertiajs/react';
import Layout from '../../Shared/Chrome/Layout';
import AccountShell from '../../Shared/AccountShell';
import Pagination from '../../Shared/Pagination';
import SmartLink from '../../Shared/SmartLink';

export default function Orders({ orders, guestOrdersHidden = false }) {
    const { props } = usePage();
    const urls = props.chrome?.urls || {};

    return (
        <AccountShell wide>
            <h1 className={`display text-3xl sm:text-4xl ${guestOrdersHidden ? 'mb-2' : 'mb-6'}`}>My orders</h1>
            {/* Shown to every account whose number is not confirmed yet
                (Customer::visibleOrders), whether or not anything is waiting. */}
            {guestOrdersHidden && (
                <p className="text-sm text-ink-700/70 mb-6">Orders placed without signing in show here once your number is confirmed. Sign in before you order and they appear straight away.</p>
            )}

            {orders.data.length === 0 ? (
                <div className="card p-8 text-center text-ink-700/70">
                    No orders yet. <SmartLink href={urls.shop || '/shop'} className="text-gold-700 hover:underline">Start shopping</SmartLink>
                </div>
            ) : (
                <>
                    <div className="card overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-mist-50 text-left text-xs uppercase tracking-wide text-ink-700/70">
                                    <tr><th className="px-4 py-3">Order</th><th className="px-4 py-3">Date</th><th className="px-4 py-3">Total</th><th className="px-4 py-3">Status</th><th></th></tr>
                                </thead>
                                <tbody className="divide-y divide-ink-100">
                                    {orders.data.map((order) => (
                                        <tr key={order.number}>
                                            <td className="px-4 py-3 font-medium">{order.number}</td>
                                            <td className="px-4 py-3 text-ink-700/70">{order.date}</td>
                                            <td className="px-4 py-3">{order.totalText}</td>
                                            <td className="px-4 py-3"><span className="badge bg-mist-100 text-ink-900 capitalize">{order.status}</span></td>
                                            <td className="px-4 py-3 text-right"><Link href={order.url} className="text-gold-700 hover:underline">View</Link></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div className="mt-6"><Pagination links={orders.links} /></div>
                </>
            )}
        </AccountShell>
    );
}

Orders.layout = (page) => <Layout>{page}</Layout>;
