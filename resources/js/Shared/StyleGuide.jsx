import Icon from './Icons';

/**
 * "How to style it" — under the gallery, where the "Know your piece" tiles
 * were (owner, 2026-12-14: "Replace 'What it is made of' with how you can
 * style with it … which will show how it can be styled"). The Details the
 * tiles carried are the card beside the buy button now (Shared/PieceGuide.jsx).
 *
 *   - the piece's own design line, large, when it has one — always English
 *     (owner, 2026-12-01: "keep this part english everywhere");
 *   - four short notes: Wear it with, Pair it with, Colours, Where to wear it.
 *
 * The notes are worked out on the server from the piece's name, colours and
 * Details (App\Support\Storefront\StyleGuide, wording in
 * config/style_guide.php), so every product has them without anyone writing
 * them. `#style-it` is where the buy box's "Style tips" button lands.
 */
export default function StyleGuide({ style, story }) {
    const tips = style?.tips || [];
    if (!tips.length && !story) return null;

    // One heading level under the design line, the section's own without it.
    const Heading = story ? 'h3' : 'h2';

    return (
        <section className="mt-14 sm:mt-20" aria-label={story?.heading || style?.heading}>
            {story && (
                <div className="max-w-3xl">
                    <p className="eyebrow">Know your piece</p>
                    <h2 lang="en" className="display text-[2rem] sm:text-[2.6rem] leading-[1.15] mt-2">{story.heading || 'The design'}</h2>
                    {story.body && <p lang="en" className="mt-3 text-base leading-[1.75] text-ink-900/75 whitespace-pre-line">{story.body}</p>}
                </div>
            )}

            {tips.length > 0 && (
                <div id="style-it" className={`scroll-mt-24 ${story ? 'mt-9 sm:mt-12' : ''}`}>
                    {!story && <p className="eyebrow">Style notes</p>}
                    <Heading
                        id="style-title"
                        tabIndex={-1}
                        className={`outline-none display ${story ? 'text-[1.6rem] sm:text-[2rem] leading-[1.2]' : 'text-[2rem] sm:text-[2.6rem] leading-[1.15] mt-2'}`}
                    >
                        {style.heading}
                    </Heading>

                    <ul className="mt-5 sm:mt-7 grid gap-2.5 sm:gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                        {tips.map((tip) => (
                            <li key={tip.key} className="rounded-[20px] bg-mist-50 border border-ink-900/[0.07] p-4 sm:p-5">
                                <div className="flex items-center gap-3">
                                    <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-ink-900 text-white">
                                        <Icon name={tip.icon} className="w-[18px] h-[18px]" />
                                    </span>
                                    <p className="text-[11px] uppercase tracking-[0.14em] text-ink-700/70">{tip.title}</p>
                                </div>
                                <p className="mt-3 text-[14.5px] leading-[1.65] text-ink-900/85">{tip.text}</p>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
