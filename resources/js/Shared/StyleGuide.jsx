import StyleArt, { hasStyleArt } from './StyleArt';

/**
 * "How to style it" — under the gallery, where the "Know your piece" tiles
 * were (owner, 2026-12-14: "Replace 'What it is made of' with how you can
 * style with it … which will show how it can be styled"). The Details the
 * tiles carried are the card beside the buy button now (Shared/PieceGuide.jsx).
 *
 *   - the piece's own design line, large, when it has one — always English
 *     (owner, 2026-12-01: "keep this part english everywhere");
 *   - four short notes: Wear it with, Pair it with, Colours, Where to wear it;
 *   - a picture on each (owner, 2026-12-14: "can add some visuals?"): a small
 *     drawing in the piece's own metal and stone colours (Shared/StyleArt.jsx),
 *     and on Colours the outfit colours the note names, as swatches.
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
                            <li key={tip.key} className="flex flex-col overflow-hidden rounded-[20px] bg-mist-50 border border-ink-900/[0.07]">
                                {/* The picture: phones get it beside the words, so four
                                    notes do not become four screens. */}
                                {(tip.swatches?.length > 0 || hasStyleArt(tip)) && (
                                    <div className="mx-3 mt-3 sm:mx-3.5 sm:mt-3.5 rounded-2xl bg-white border border-ink-900/[0.05] h-[132px] sm:h-[150px] grid place-items-center overflow-hidden">
                                        {tip.swatches?.length > 0
                                            ? <Swatches swatches={tip.swatches} />
                                            : <StyleArt tip={tip} metal={style.metal} stones={style.stones} />}
                                    </div>
                                )}
                                <div className="p-4 sm:p-5">
                                    <p className="text-[11px] uppercase tracking-[0.14em] text-ink-700/70">{tip.title}</p>
                                    <p className="mt-2 text-[14.5px] leading-[1.65] text-ink-900/85">{tip.text}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

/** The outfit colours the Colours note names, as round fabric swatches. */
function Swatches({ swatches }) {
    return (
        <ul className="flex flex-wrap items-start justify-center gap-x-3 gap-y-2.5 px-3" aria-label="Outfit colours that suit it">
            {swatches.map((sw) => (
                <li key={sw.name} className="flex w-[46px] flex-col items-center gap-1.5">
                    <span className="h-9 w-9 rounded-full border border-ink-900/15 shadow-[inset_0_-6px_10px_-6px_rgb(0_0_0/0.25)]" style={{ backgroundColor: sw.hex }} />
                    <span className="text-[10.5px] leading-tight text-ink-700/80 text-center">{sw.name}</span>
                </li>
            ))}
        </ul>
    );
}
