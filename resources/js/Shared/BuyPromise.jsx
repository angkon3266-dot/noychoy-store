import { usePage } from '@inertiajs/react';

// "Cash on delivery · ৳80 delivery · 3-day returns" (owner, 2026-12-24): said
// beside every buy button and under the homepage hero. The words and the
// charge come from App\Support\BuyPromise, so they follow Admin → Settings.
//
// `amount` is what is being bought here: from the free-delivery threshold up,
// the line says so instead of quoting a charge the cart will not make.
// `delivery={false}` where the charge is already a row of its own (the bag, the
// cart), so it is never told twice.
export default function BuyPromise({ amount = 0, delivery = true, className = '' }) {
    const { props } = usePage();
    const p = props.chrome?.promise;
    if (!p) return null;

    const free = p.freeFrom && Number(amount) >= p.freeFrom;
    const parts = [p.cod, delivery ? (free ? p.free : p.delivery) : null, p.returns].filter(Boolean);

    return (
        <p className={className} lang={props.chrome?.lang}>
            {parts.map((part, i) => (
                // The dot travels with the words before it, so a line that
                // wraps never starts with one.
                <span key={part} className="whitespace-nowrap">
                    {part}{i < parts.length - 1 && <span aria-hidden="true" className="mx-1.5 opacity-50">·</span>}
                    {i < parts.length - 1 && <span className="sr-only">, </span>}
                </span>
            )).reduce((all, el, i) => (i ? [...all, ' ', el] : [el]), [])}
        </p>
    );
}
