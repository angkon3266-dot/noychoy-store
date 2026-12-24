import Layout from '../Shared/Chrome/Layout';
import ProductCard from '../Shared/ProductCard';
import SmartLink from '../Shared/SmartLink';

// One buying guide. The body is admin-authored HTML — the same trust boundary
// as the legal pages.
export default function Guide({ title, summary, updated, body, guidesUrl, shop, others = [] }) {
    return (
        <div className="px-4 sm:px-6 py-10 lg:py-14">
            <article className="mx-auto max-w-3xl">
                {guidesUrl && (
                    <p className="text-[13px]">
                        <SmartLink href={guidesUrl} className="text-ink-700/70 underline underline-offset-4 hover:text-ink-900">All guides</SmartLink>
                    </p>
                )}
                <h1 className="display mt-4 text-4xl sm:text-5xl">{title}</h1>
                {summary && <p className="mt-5 text-lg leading-relaxed text-ink-900">{summary}</p>}
                <p className="mt-3 text-[13px] text-ink-700/70">Updated {updated}</p>
                <div className="rich-text mt-8" dangerouslySetInnerHTML={{ __html: body }} />
            </article>

            {shop && (
                <section className="mx-auto mt-14 max-w-6xl">
                    <div className="flex items-end justify-between gap-4">
                        <h2 className="font-serif text-2xl sm:text-3xl text-ink-900">Shop {shop.name}</h2>
                        <SmartLink href={shop.url} className="shrink-0 text-[14px] underline underline-offset-4">See all</SmartLink>
                    </div>
                    <div className="mt-6 grid grid-cols-2 lg:grid-cols-4 gap-x-4 gap-y-8">
                        {shop.products.map((p) => <ProductCard key={p.id} product={p} />)}
                    </div>
                </section>
            )}

            {others.length > 0 && (
                <section className="mx-auto mt-14 max-w-3xl">
                    <h2 className="font-serif text-2xl text-ink-900">More guides</h2>
                    <ul className="mt-4 space-y-3">
                        {others.map((g) => (
                            <li key={g.url}><SmartLink href={g.url} className="text-[15px] underline underline-offset-4 hover:text-ink-900">{g.title}</SmartLink></li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}

Guide.layout = (page) => <Layout>{page}</Layout>;
