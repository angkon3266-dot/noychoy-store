import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import Icon from './Icons';
import { trapTab } from './focusTrap';

/**
 * "Know your piece" — the product page's Details, made worth reading (owner,
 * 2026-12-01: "an option to see more which will show what is Rhodium finish,
 * CZ stones and why they are superior. Also what makes this piece unique";
 * "the long, big dull descriptions nobody sees").
 *
 *   - the piece's own design line, large — what makes this one different;
 *   - every Details line (Stone, Finish, Metal, sizes…) as a tile;
 *   - a tile whose material has a note (config/jewelry_guide.php) is a button:
 *     it opens a short explainer — what it is, why jewellers use it, how hard
 *     the stone is beside diamond and glass, how to look after it.
 *
 * Payload from App\Support\Storefront\PieceGuide. The long description stays
 * on the page, folded, below.
 */
export default function PieceGuide({ guide }) {
    const [open, setOpen] = useState(null);   // the spec whose notes are showing
    const close = useCallback(() => setOpen(null), []);

    if (!guide || (!guide.story && !guide.specs?.length)) return null;
    const { story, specs = [], notes = {}, scale = [] } = guide;

    return (
        <section className="mt-14 sm:mt-20" aria-labelledby="piece-guide-title">
            <div className="max-w-3xl">
                <p className="eyebrow">Know your piece</p>
                <h2 id="piece-guide-title" className="display text-[2rem] sm:text-[2.6rem] leading-[1.1] mt-2">
                    {story?.heading || 'What it is made of'}
                </h2>
                {story?.body && <p className="mt-3 text-base leading-[1.75] text-ink-900/75 whitespace-pre-line">{story.body}</p>}
            </div>

            {specs.length > 0 && (
                <ul className="mt-6 sm:mt-8 grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3.5">
                    {specs.map((spec, i) => {
                        const explained = spec.notes?.length > 0;
                        const body = (
                            <>
                                <span className={`grid h-10 w-10 shrink-0 place-items-center rounded-full ${explained ? 'bg-ink-900 text-white' : 'bg-white text-ink-900 border border-ink-900/[0.08]'}`}>
                                    <KindGlyph kind={spec.kind} />
                                </span>
                                <span className="mt-3 block text-[11px] uppercase tracking-[0.14em] text-ink-700/60">{spec.label}</span>
                                <span className="mt-0.5 block text-[15px] font-medium leading-snug text-ink-900">{spec.value}</span>
                                {explained && (
                                    <span className="mt-2.5 inline-flex items-center gap-1 text-[12px] font-medium text-ink-900 underline decoration-ink-900/30 underline-offset-4">
                                        What is it?
                                        <Icon name="chevronRight" className="w-3 h-3" strokeWidth={2} />
                                    </span>
                                )}
                            </>
                        );

                        return (
                            <li key={i}>
                                {explained ? (
                                    <button
                                        type="button"
                                        onClick={() => setOpen(spec)}
                                        aria-haspopup="dialog"
                                        aria-label={`${spec.label}: ${spec.value}. What is it?`}
                                        className="flex h-full w-full flex-col items-start rounded-[20px] bg-mist-50 border border-ink-900/[0.07] p-4 text-left transition duration-300 hover:border-ink-900/25 hover:shadow-[0_14px_30px_-20px_rgb(0_0_0/0.35)] focus:outline-none focus-visible:ring-2 focus-visible:ring-ink-900"
                                    >
                                        {body}
                                    </button>
                                ) : (
                                    <div className="h-full rounded-[20px] bg-mist-50 border border-ink-900/[0.07] p-4">{body}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            {open && <NoteSheet spec={open} notes={open.notes.map((k) => notes[k]).filter(Boolean)} scale={scale} onClose={close} />}
        </section>
    );
}

/* One small picture per kind of detail, drawn to the icon set's 24px box. */
function KindGlyph({ kind }) {
    if (kind === 'stone') return <Icon name="diamond" className="w-[18px] h-[18px]" />;
    if (kind === 'finish') return <Icon name="sparkle" className="w-[18px] h-[18px]" />;
    const d = {
        // Two stacked bars: the metal under the finish.
        metal: 'M4.5 9.75l7.5-4.5 7.5 4.5-7.5 4.5-7.5-4.5zM4.5 14.25l7.5 4.5 7.5-4.5',
        // A cut stone seen from above.
        cut: 'M12 3l7.5 5.25v7.5L12 21l-7.5-5.25v-7.5L12 3zM12 3v18M4.5 8.25l15 7.5M19.5 8.25l-15 7.5',
        // A ruler.
        size: 'M3.75 15.75L15.75 3.75l4.5 4.5-12 12-4.5-4.5zM7.5 12l1.5 1.5M10.5 9l1.5 1.5M13.5 6l1.5 1.5',
        other: 'M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z',
    }[kind] || 'M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z';

    return (
        <svg className="w-[18px] h-[18px]" fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24" aria-hidden="true">
            <path strokeLinecap="round" strokeLinejoin="round" d={d} />
        </svg>
    );
}

/**
 * The explainer: a sheet from the bottom on a phone, a centred card on a
 * wider screen. Portalled to <body> so the sticky buy box and header never
 * sit on top of it.
 */
function NoteSheet({ spec, notes, scale, onClose }) {
    const panel = useRef(null);

    useEffect(() => {
        const prev = document.activeElement;
        panel.current?.focus();
        const onKey = (e) => { if (e.key === 'Escape') onClose(); };
        document.addEventListener('keydown', onKey);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = overflow;
            prev?.focus?.();
        };
    }, [onClose]);

    return createPortal(
        <div className="fixed inset-0 z-[120] flex items-end sm:items-center justify-center sm:p-4" data-shop>
            <div className="absolute inset-0 bg-ink-900/50 backdrop-blur-[2px]" onClick={onClose} />
            <div
                ref={panel}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby="piece-note-title"
                onKeyDown={(e) => trapTab(e, panel.current)}
                className="pop-in relative w-full sm:max-w-lg max-h-[88dvh] overflow-y-auto overscroll-contain rounded-t-[28px] sm:rounded-[28px] bg-white px-5 sm:px-7 pt-6 pb-6 shadow-2xl outline-none"
            >
                <button type="button" onClick={onClose} aria-label="Close" className="absolute right-3 top-3 grid h-10 w-10 place-items-center rounded-full hover:bg-ink-900/[0.06]">
                    <Icon name="close" className="w-4 h-4" />
                </button>

                {notes.map((note, i) => (
                    <article key={note.title} className={i > 0 ? 'mt-8 border-t border-ink-900/[0.08] pt-7' : ''}>
                        <p className="eyebrow pr-10 leading-[1.5]">{i === 0 ? `${spec.label} · ${spec.value}` : 'Also in this piece'}</p>
                        <h3 id={i === 0 ? 'piece-note-title' : undefined} className="display text-[1.9rem] leading-tight mt-1 pr-10">{note.title}</h3>
                        {note.kicker && <p className="mt-1 text-[15px] italic text-ink-700/80">{note.kicker}</p>}
                        <p className="mt-3.5 text-[15px] leading-[1.7] text-ink-900/85">{note.summary}</p>

                        {note.points?.length > 0 && (
                            <>
                                <h4 className="mt-5 text-[11px] uppercase tracking-[0.14em] text-ink-700/60">Why we use it</h4>
                                <ul className="mt-2 space-y-2">
                                    {note.points.map((point, k) => (
                                        <li key={k} className="flex gap-2.5 text-[14.5px] leading-[1.6] text-ink-900/85">
                                            <Icon name="check" className="mt-[5px] w-3.5 h-3.5 shrink-0 text-ink-900" strokeWidth={2.2} />
                                            <span>{point}</span>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}

                        {note.hardness != null && <HardnessScale title={note.title} value={note.hardness} scale={scale} />}

                        {note.care && (
                            <div className="mt-5 rounded-2xl bg-mist-50 border border-ink-900/[0.06] px-4 py-3.5">
                                <h4 className="text-[11px] uppercase tracking-[0.14em] text-ink-700/60">Looking after it</h4>
                                <p className="mt-1 text-[14px] leading-[1.6] text-ink-900/85">{note.care}</p>
                            </div>
                        )}
                    </article>
                ))}

                <button type="button" onClick={onClose} className="btn-dark w-full mt-6">Got it</button>
            </div>
        </div>,
        document.body,
    );
}

/** This stone on the Mohs scale, between diamond and glass. */
function HardnessScale({ title, value, scale }) {
    const rows = [...scale.map((s) => ({ ...s, own: false })), { label: title.replace(/\s*\(.*\)$/, ''), value, own: true }]
        .sort((a, b) => b.value - a.value);

    return (
        <figure className="mt-5">
            <figcaption className="text-[11px] uppercase tracking-[0.14em] text-ink-700/60">How hard is it?</figcaption>
            <div className="mt-2.5 space-y-2">
                {rows.map((row) => (
                    <div key={row.label} className="grid grid-cols-[6.5rem_1fr_2.25rem] items-center gap-2.5 text-[13px]">
                        <span className={row.own ? 'font-semibold text-ink-900' : 'text-ink-700/75'}>{row.label}</span>
                        <span className="h-2 rounded-full bg-ink-900/[0.07] overflow-hidden" aria-hidden="true">
                            <span className={`block h-full rounded-full ${row.own ? 'bg-ink-900' : 'bg-ink-900/30'}`} style={{ width: `${Math.min(100, row.value * 10)}%` }} />
                        </span>
                        <span className={`tabular-nums text-right ${row.own ? 'font-semibold text-ink-900' : 'text-ink-700/75'}`}>{row.value}</span>
                    </div>
                ))}
            </div>
            <p className="mt-2 text-[12px] leading-snug text-ink-700/65">Hardness out of 10. A harder stone resists scratches, so it stays bright for longer.</p>
        </figure>
    );
}
