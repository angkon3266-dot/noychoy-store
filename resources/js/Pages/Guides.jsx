import Layout from '../Shared/Chrome/Layout';
import SmartLink from '../Shared/SmartLink';

// /guides — every buying guide, written in Admin → Guides.
export default function Guides({ title, intro, guides = [] }) {
    return (
        <div className="mx-auto max-w-5xl px-4 sm:px-6 py-12 lg:py-16">
            <h1 className="display text-4xl sm:text-6xl">{title}</h1>
            <p className="mt-4 max-w-2xl text-[15px] leading-relaxed text-ink-700/75">{intro}</p>
            <ul className="mt-10 border-t border-ink-900/[0.08]">
                {guides.map((g) => (
                    <li key={g.url} className="border-b border-ink-900/[0.08]">
                        <SmartLink href={g.url} className="group block py-6">
                            <h2 className="font-serif text-xl sm:text-2xl text-ink-900 group-hover:underline underline-offset-4">{g.title}</h2>
                            {g.summary && <p className="mt-2 max-w-3xl text-[15px] leading-relaxed text-ink-700/75">{g.summary}</p>}
                        </SmartLink>
                    </li>
                ))}
            </ul>
        </div>
    );
}

Guides.layout = (page) => <Layout>{page}</Layout>;
