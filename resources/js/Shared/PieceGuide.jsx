import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { usePage } from '@inertiajs/react';
import Icon from './Icons';
import { trapTab } from './focusTrap';
import { useOverlay } from './overlay';

/**
 * The details card beside the buy button, and the "what is it?" explainers
 * behind it.
 *
 * History: on 2026-12-01 the owner asked for "an option to see more which
 * will show what is Rhodium finish, CZ stones and why they are superior", and
 * the product's Details became a row of tap-to-explain tiles under the gallery
 * ("Know your piece"). On 2026-12-14 the moissanite pieces got a compact card
 * in the buy box, the owner liked it ("do this for all the product listed in
 * the store and for future products too"), and the tiles went. So the card is
 * where the Details live now, and a row whose material has a note (config/jewelry_guide.php) is a
 * button that opens the same explainer the tiles did: what it is, why
 * jewellers use it, how hard the stone is beside diamond and glass, how to
 * look after it.
 *
 * The explainers come in Bangla too (owner, 2026-12-01), one tap away inside
 * the sheet; English is the default since 2026-12-04.
 *
 * Payloads: `card` from App\Support\Storefront\PieceCard, `guide` (notes +
 * hardness scale) from App\Support\Storefront\PieceGuide.
 */
const TEXT = {
    bn: {
        what: 'এটা কী?',
        why: 'আমরা কেন ব্যবহার করি',
        hard: 'কতটা শক্ত?',
        hardNote: 'শক্তির মাপ, ১০-এর মধ্যে। পাথর যত শক্ত, তত কম দাগ পড়ে, আর তত বেশি দিন উজ্জ্বল থাকে।',
        care: 'যত্ন নেবেন যেভাবে',
        also: 'এই গয়নায় আরও আছে',
        done: 'বুঝেছি',
        close: 'বন্ধ করুন',
    },
    en: {
        what: 'What is it?',
        why: 'Why we use it',
        hard: 'How hard is it?',
        hardNote: 'Hardness out of 10. A harder stone resists scratches, so it stays bright for longer.',
        care: 'Looking after it',
        also: 'Also in this piece',
        done: 'Got it',
        close: 'Close',
    },
};

const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
const digits = (n, lang) => (lang === 'bn' ? String(n).replace(/\d/g, (d) => BN_DIGITS[d]) : String(n));

/** Bangla where there is some, English where there is not. */
export const pick = (lang, bn, en) => (lang === 'bn' && bn ? bn : en);

// The tiles shown before "All details" is tapped: two rows of two (owner, 27
// Dec 2026: "product detail will only show two row"). A certificate is a row
// of its own.
const CELLS = 4;
const cells = (row) => (row.key === 'certificate' ? 2 : 1);
const firstTwoRows = (items) => {
    let used = 0;
    return items.filter((row) => { used += cells(row); return used <= CELLS; });
};

// A picture for each kind of detail, from its label.
const TILE_ICONS = [
    [/stone|gem|pearl|cz|zirconia|carat|clarity|colou?r|cut/i, 'diamond'],
    [/metal|material|base/i, 'medal'],
    [/finish|plat|polish/i, 'sparkle'],
    [/certif|warranty|authentic/i, 'shieldCheck'],
    [/box|pack|gift/i, 'gift'],
    [/occasion|wear|style/i, 'heart'],
];
const tileIcon = (label) => (TILE_ICONS.find(([re]) => re.test(label)) || [null, 'tag'])[1];

/**
 * The card: tiles of icon, label and value, two across (27 Dec 2026; a plain
 * two-column list before). A value with a note is underlined and opens the
 * explainer. `card.about` (a moissanite card) puts "What is it?" beside the
 * heading, for the stone the whole card is about. Four show at first, so the
 * price stays near the top of a phone; the rest are one tap away.
 */
export default function PieceCard({ card, guide, lang = 'en', setLang }) {
    const [open, setOpen] = useState(null);   // the row whose notes are showing
    const [all, setAll] = useState(false);
    const close = useCallback(() => setOpen(null), []);

    if (!card?.items?.length) return null;
    const notes = guide?.notes || {};
    const explains = (row) => (row?.notes || []).some((k) => notes[k]);
    const first = firstTwoRows(card.items);
    const more = card.items.length - first.length;
    const shown = all ? card.items : first;

    return (
        <div className="mt-5">
            {(card.about || card.heading !== 'Product details') && (
                <div className="mb-2.5 flex items-center justify-between gap-3">
                    <p className="text-[12px] font-semibold uppercase tracking-[0.08em] text-soft">{card.heading}</p>
                    {explains(card.about) && (
                        <button type="button" onClick={() => setOpen(card.about)} aria-haspopup="dialog" className="shrink-0 text-[12.5px] font-medium text-navy underline decoration-line underline-offset-4 hover:decoration-navy">
                            What is it?
                        </button>
                    )}
                </div>
            )}
            <dl className="grid grid-cols-2 gap-2.5">
                {shown.map((row) => (
                    /* A <dl> may hold only groups of <dt> and <dd>: the icon
                       sits inside the <dt>, pinned to the tile's left, so the
                       tile looks as it did and reads as a list. */
                    <div key={row.key} className={`relative flex min-h-[56px] min-w-0 flex-col justify-center rounded-[14px] border border-line/70 bg-white py-2.5 pl-[54px] pr-2.5 ${row.key === 'certificate' ? 'col-span-2' : ''}`}>
                            <dt className="text-[11.5px] leading-tight text-soft">
                                <span aria-hidden="true" className="absolute left-2.5 top-1/2 grid h-[34px] w-[34px] -translate-y-1/2 place-items-center rounded-[10px] bg-peach text-ember"><Icon name={tileIcon(row.label)} className="h-[18px] w-[18px]" strokeWidth={1.7} /></span>
                                {row.label}
                            </dt>
                            <dd className="mt-0.5 text-[13px] font-semibold leading-snug text-navy [overflow-wrap:anywhere]">
                                {explains(row) ? (
                                    <button
                                        type="button"
                                        onClick={() => setOpen(row)}
                                        aria-haspopup="dialog"
                                        aria-label={`${row.label}: ${row.value}. What is it?`}
                                        className="text-left font-semibold underline decoration-navy/30 decoration-dotted underline-offset-[3px] hover:decoration-navy rounded-sm"
                                    >
                                        {row.value}
                                    </button>
                                ) : row.value}
                            </dd>
                    </div>
                ))}
            </dl>
            {more > 0 && (
                <button type="button" onClick={() => setAll(!all)} aria-expanded={all} className="mt-1 inline-flex min-h-10 items-center gap-1 text-[13px] font-medium text-ember">
                    {all ? 'Show fewer details' : `All ${card.items.length} details`}
                    <Icon name="chevronDown" className={`h-3.5 w-3.5 transition-transform duration-300 ${all ? 'rotate-180' : ''}`} strokeWidth={2.2} />
                </button>
            )}

            {open && (
                <NoteSheet
                    spec={open}
                    notes={open.notes.map((k) => notes[k]).filter(Boolean)}
                    scale={guide?.scale || []}
                    lang={lang}
                    setLang={setLang}
                    onClose={close}
                />
            )}
        </div>
    );
}

/** বাংলা | English — two small pills; the choice holds for the whole page. */
function LangSwitch({ lang, setLang }) {
    return (
        <div role="group" aria-label="Language" className="inline-flex shrink-0 rounded-full border border-ink-900/[0.1] bg-white p-0.5 text-[12px]">
            {[['bn', 'বাংলা'], ['en', 'English']].map(([key, label]) => (
                <button
                    key={key}
                    type="button"
                    lang={key}
                    onClick={() => setLang(key)}
                    aria-pressed={lang === key}
                    className={`min-h-7 rounded-full px-2.5 transition-colors ${lang === key ? 'bg-ink-900 text-white' : 'text-ink-800 hover:bg-ink-900/[0.05]'}`}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

/**
 * The explainer: a sheet from the bottom on a phone, a centred card on a
 * wider screen. Portalled to <body> so the sticky buy box and header never
 * sit on top of it.
 */
function NoteSheet({ spec, notes, scale, lang, setLang, onClose }) {
    const panel = useRef(null);
    const t = TEXT[lang] || TEXT.en;

    useEffect(() => {
        const prev = document.activeElement;
        panel.current?.focus();
        return () => {
            prev?.focus?.({ preventScroll: true });
        };
    }, []);
    useOverlay(true, onClose);
    const modern = usePage().props.chrome?.modernFont !== false;

    const bn = lang === 'bn';
    const small = bn ? 'text-[13px] text-ink-700/65' : 'text-[11px] uppercase tracking-[0.14em] text-ink-700/60';

    return createPortal(
        <div className={`fixed inset-0 z-[120] flex items-end sm:items-center justify-center sm:p-4 ${modern ? 'nc-ui' : ''}`} data-shop lang={lang}>
            <div className="absolute inset-0 bg-ink-900/50 backdrop-blur-[2px]" onClick={onClose} />
            <div
                ref={panel}
                tabIndex={-1}
                role="dialog"
                aria-modal="true"
                aria-labelledby="piece-note-title"
                onKeyDown={(e) => trapTab(e, panel.current)}
                className="pop-in relative w-full sm:max-w-lg max-h-[88dvh] overflow-y-auto overscroll-contain rounded-t-[28px] sm:rounded-[28px] bg-white px-5 sm:px-7 pt-5 pb-6 shadow-2xl outline-none"
            >
                <div className="flex items-center justify-between gap-3">
                    {setLang ? <LangSwitch lang={lang} setLang={setLang} /> : <span />}
                    <button type="button" onClick={onClose} aria-label={t.close} className="-mr-2 grid h-10 w-10 place-items-center rounded-full hover:bg-ink-900/[0.06]">
                        <Icon name="close" className="w-4 h-4" />
                    </button>
                </div>

                {notes.map((note, i) => {
                    const n = bn && note.bn ? { ...note, ...note.bn } : note;
                    return (
                        <article key={note.title} className={i > 0 ? 'mt-8 border-t border-ink-900/[0.08] pt-7' : 'mt-3'}>
                            <p className={`${small} leading-[1.5]`}>
                                {i === 0 ? `${pick(lang, spec.label_bn, spec.label)} · ${pick(lang, spec.value_bn, spec.value)}` : t.also}
                            </p>
                            <h3 id={i === 0 ? 'piece-note-title' : undefined} className={`display leading-[1.25] mt-1 ${bn ? 'text-[1.6rem]' : 'text-[1.9rem]'}`}>{n.title}</h3>
                            {n.kicker && <p className={`mt-1.5 text-[15px] text-ink-700/80 ${bn ? '' : 'italic'}`}>{n.kicker}</p>}
                            <p className="mt-3.5 text-[15px] leading-[1.75] text-ink-900/85">{n.summary}</p>

                            {n.points?.length > 0 && (
                                <>
                                    <h4 className={`mt-5 ${small}`}>{t.why}</h4>
                                    <ul className="mt-2 space-y-2">
                                        {n.points.map((point, k) => (
                                            <li key={k} className="flex gap-2.5 text-[14.5px] leading-[1.65] text-ink-900/85">
                                                <Icon name="check" className="mt-[5px] w-3.5 h-3.5 shrink-0 text-ink-900" strokeWidth={2.2} />
                                                <span>{point}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}

                            {note.hardness != null && <HardnessScale title={n.title} value={note.hardness} scale={scale} lang={lang} small={small} />}

                            {n.care && (
                                <div className="mt-5 rounded-2xl bg-mist-50 border border-ink-900/[0.06] px-4 py-3.5">
                                    <h4 className={small}>{t.care}</h4>
                                    <p className="mt-1 text-[14px] leading-[1.65] text-ink-900/85">{n.care}</p>
                                </div>
                            )}
                        </article>
                    );
                })}

                <button type="button" onClick={onClose} className="btn-dark w-full mt-6">{t.done}</button>
            </div>
        </div>,
        document.body,
    );
}

/** This stone on the Mohs scale, between diamond and glass. */
function HardnessScale({ title, value, scale, lang, small }) {
    const t = TEXT[lang] || TEXT.en;
    const rows = [
        ...scale.map((s) => ({ label: pick(lang, s.label_bn, s.label), value: s.value, own: false })),
        { label: title.replace(/\s*\(.*\)$/, ''), value, own: true },
    ].sort((a, b) => b.value - a.value);

    return (
        <figure className="mt-5">
            <figcaption className={small}>{t.hard}</figcaption>
            <div className="mt-2.5 space-y-2">
                {rows.map((row) => (
                    <div key={row.label} className={`grid items-center gap-2.5 text-[13px] ${lang === 'bn' ? 'grid-cols-[8.75rem_1fr_2.25rem]' : 'grid-cols-[7rem_1fr_2.25rem]'}`}>
                        <span className={row.own ? 'font-semibold text-ink-900' : 'text-ink-700/75'}>{row.label}</span>
                        <span className="h-2 rounded-full bg-ink-900/[0.07] overflow-hidden" aria-hidden="true">
                            <span className={`block h-full rounded-full ${row.own ? 'bg-ink-900' : 'bg-ink-900/30'}`} style={{ width: `${Math.min(100, row.value * 10)}%` }} />
                        </span>
                        <span className={`tabular-nums text-right ${row.own ? 'font-semibold text-ink-900' : 'text-ink-700/75'}`}>{digits(row.value, lang)}</span>
                    </div>
                ))}
            </div>
            <p className="mt-2 text-[12.5px] leading-snug text-ink-700/65">{t.hardNote}</p>
        </figure>
    );
}
