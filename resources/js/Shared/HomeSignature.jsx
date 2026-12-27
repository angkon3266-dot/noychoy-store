import { useEffect, useState } from 'react';
import SmartLink from './SmartLink';
import SecondPhoto from './SecondPhoto';
import { HomeBlock } from './HomeBlocks';
import AutoVideo from './AutoVideo';

// The "Signature" homepage design (owner, 2026-12-14: "I need to redesign the
// noychoy.com homepage - here's an idea in figma"). Built from the owner's
// Figma file "NoyChoy homepage" (Desktop 1440 / Mobile 390 frames): a navy
// campaign hero with three shopping shortcuts under it, category tiles, best
// sellers, a collection spotlight, a gift guide and customer reviews.
//
// Same payload, builder and section order as Couture and Editorial. It draws
// only the sections the Figma has, plus the two per-visitor rows (Picked for
// you, Recently viewed — they hide until there is a real signal) and the
// owner's own builder blocks; the other built-in bands belong to the other
// designs. The four Figma sections are numbered 01–04 in the order they
// appear, so moving them in the builder keeps the numbers in sequence.
//
// The Figma's colours are fixed here rather than taken from the theme: the
// theme's gold-* follows the admin brand colour, which is orange on
// production.

const NAVY = 'text-[#17283d]';
const wrap = 'mx-auto w-full max-w-[1440px] px-5 sm:px-8 lg:px-[72px]';
const pad = (n) => String(n).padStart(2, '0');

function Arrow({ className = 'w-[17px] h-[17px]' }) {
    return (
        <svg aria-hidden="true" className={`${className} shrink-0`} fill="none" stroke="currentColor" strokeWidth="1.5" viewBox="0 0 24 24">
            <path strokeLinecap="round" strokeLinejoin="round" d="M4 12h15m0 0l-5.5-5.5M19 12l-5.5 5.5" />
        </svg>
    );
}

function Eyebrow({ num, children, className = 'text-ember' }) {
    if (!children) return null;
    return (
        <p className={`font-sans text-[11px] font-semibold uppercase leading-4 tracking-[0.18em] whitespace-pre-wrap ${className}`}>
            {num ? `${pad(num)}  /  ` : ''}{children}
        </p>
    );
}

function TextLink({ href, children, className = '' }) {
    if (!href || !children) return null;
    return (
        <SmartLink href={href} className={`group/tl inline-flex items-center gap-2 font-sans text-[14px] font-semibold leading-[19px] ${NAVY} ${className}`}>
            <span className="underline-offset-4 group-hover/tl:underline">{children}</span>
            <Arrow className="w-4 h-4 transition-transform duration-300 group-hover/tl:translate-x-0.5" />
        </SmartLink>
    );
}

function Heading({ num, eyebrow, title, link, linkLabel, center = false }) {
    return (
        <div className={center ? 'text-center' : 'flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between lg:gap-6'}>
            <div className="flex flex-col gap-1.5">
                <Eyebrow num={num}>{eyebrow}</Eyebrow>
                <h2 className={`font-display font-normal text-[34px] leading-[43px] tracking-[-0.03em] lg:text-[45px] lg:leading-[57px] ${NAVY}`}>{title}</h2>
            </div>
            {!center && <TextLink href={link} className="lg:mb-2">{linkLabel}</TextLink>}
        </div>
    );
}

/* ── Hero: navy campaign panel + photo, shortcuts underneath ─────────────── */
function Photo({ slide, first }) {
    if (slide.image) {
        return (
            <img
                src={slide.image}
                {...(slide.image900 ? { srcSet: `${slide.image450 ? `${slide.image450} 450w, ` : ''}${slide.image900} 900w, ${slide.image} 1600w`, sizes: '(min-width: 1024px) 50vw, 100vw' } : {})}
                alt={slide.alt || ''}
                decoding="async"
                {...(first ? { fetchPriority: 'high' } : { loading: 'lazy' })}
                className="absolute inset-0 h-full w-full object-cover"
            />
        );
    }
    return <AutoVideo enabled sound={false} src={slide.video.src} loop playsInline className="absolute inset-0 h-full w-full object-cover" />;
}

export function SgHero({ hero, shortcuts = [] }) {
    const slides = (hero.slides || []).filter((s) => s.image || s.video?.type === 'file');
    const [i, setI] = useState(0);
    const [paused, setPaused] = useState(false);
    // Only the slide on screen and the next one are fetched.
    const [mounted, setMounted] = useState(() => new Set([0, 1]));
    const many = slides.length > 1;

    useEffect(() => {
        setMounted((prev) => (prev.has(i) && prev.has((i + 1) % slides.length) ? prev : new Set(prev).add(i).add((i + 1) % slides.length)));
        if (!many || paused || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;
        const timer = setTimeout(() => setI((k) => (k + 1) % slides.length), (slides[i]?.seconds || 6.5) * 1000);
        return () => clearTimeout(timer);
    }, [i, paused, many, slides.length]);

    return (
        <section className="bg-[#fcfaf6]" aria-label="Featured">
            <div className={`${wrap} pt-3 lg:pt-6`}>
                <div className="flex flex-col bg-[#17283d] lg:grid lg:min-h-[572px] lg:grid-cols-[588fr_708fr]">
                    <div className="flex flex-col justify-center gap-4 px-6 pt-[31px] pb-[34px] lg:gap-[22px] lg:pt-14 lg:pb-14 lg:pl-16 lg:pr-[60px]">
                        <Eyebrow className="text-glow">{hero.eyebrow}</Eyebrow>
                        <h1
                            className="max-w-[464px] font-display font-normal text-[#fcfaf6] text-[52px] leading-[54px] tracking-[-0.045em] sm:text-[64px] sm:leading-[68px] lg:text-[85px] lg:leading-[90px] lg:pb-2.5 [&_span]:block [&_span]:italic [&_span]:!text-glow"
                            dangerouslySetInnerHTML={{ __html: hero.headingHtml }}
                        />
                        {hero.subtitle && <p className="max-w-[464px] font-sans text-[15px] leading-[24px] text-[#fcfaf6]/90 lg:text-[17px] lg:leading-[27px]">{hero.subtitle}</p>}
                        {hero.ctaText && (
                            <div className="mt-1 flex flex-wrap gap-2.5 sm:gap-3">
                                <SmartLink href={hero.ctaLink} className="inline-flex items-center gap-2.5 sm:gap-4 bg-orange px-[18px] sm:px-[22px] py-[15px] font-sans text-[14px] font-semibold leading-[19px] text-[#17283d] transition-colors hover:bg-[#f7a23b]">
                                    {hero.ctaText} <Arrow />
                                </SmartLink>
                                {hero.secondaryText && (
                                    <SmartLink href={hero.secondaryLink} className="inline-flex items-center border border-[#fcfaf6]/45 px-[17px] sm:px-[21px] py-[14px] font-sans text-[14px] font-semibold leading-[19px] text-[#fcfaf6] transition-colors hover:border-[#fcfaf6] hover:bg-[#fcfaf6]/10">
                                        {hero.secondaryText}
                                    </SmartLink>
                                )}
                            </div>
                        )}
                        {/* The offer, not only the mood (owner, 2026-12-24): what
                            it starts at. The cash-on-delivery and delivery
                            charge line came off the homepage on 27 Dec 2026. */}
                        <div className="font-sans text-[13px] leading-[21px] text-[#fcfaf6]/90">
                            <p>{hero.fromText ? `From ${hero.fromText}, delivered across Bangladesh` : 'Delivered across Bangladesh'}</p>
                        </div>
                    </div>

                    {slides.length > 0 && (
                        <div
                            className="relative h-[312px] overflow-hidden sm:h-[420px] lg:h-auto"
                            onMouseEnter={() => setPaused(true)}
                            onMouseLeave={() => setPaused(false)}
                            onFocus={() => setPaused(true)}
                            onBlur={() => setPaused(false)}
                        >
                            {slides.map((s, k) => {
                                const active = k === i;
                                const cls = `absolute inset-0 transition-opacity duration-[1200ms] ease-out ${active ? 'opacity-100' : 'opacity-0 pointer-events-none'}`;
                                if (!mounted.has(k)) return <div key={k} className={cls} aria-hidden="true" />;
                                const photo = <Photo slide={s} first={k === 0} />;
                                return s.link ? (
                                    <SmartLink key={k} href={s.link} className={cls} aria-hidden={!active} tabIndex={active ? undefined : -1} aria-label={s.alt || hero.ctaText || 'Shop'}>{photo}</SmartLink>
                                ) : (
                                    <div key={k} className={cls} aria-hidden={!active}>{photo}</div>
                                );
                            })}
                            {many && (
                                <div className="absolute bottom-4 right-4 flex gap-1.5">
                                    {slides.map((_, k) => (
                                        <button
                                            key={k}
                                            type="button"
                                            onClick={() => setI(k)}
                                            aria-label={`Show picture ${k + 1} of ${slides.length}`}
                                            aria-current={k === i ? 'true' : undefined}
                                            className="grid h-6 w-6 place-items-center"
                                        >
                                            <span className={`block h-[3px] rounded-full transition-all duration-500 ${k === i ? 'w-5 bg-[#fcfaf6]' : 'w-2.5 bg-[#fcfaf6]/50'}`} />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </div>

                {shortcuts.length > 0 && (
                    <nav aria-label="Shopping shortcuts" className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-[15px] lg:py-[19px]">
                        {shortcuts.map((s, k) => {
                            const label = (
                                <>
                                    <span className="hidden lg:inline whitespace-pre">{pad(k + 1)}  /  </span>
                                    <span className="underline-offset-4 group-hover/sc:underline">{s.label}</span>
                                    <Arrow className="w-4 h-4" />
                                </>
                            );
                            const cls = `group/sc inline-flex items-center gap-2 font-sans text-[14px] font-semibold leading-[19px] ${NAVY}`;
                            return s.href.startsWith('#')
                                ? <a key={s.label} href={s.href} className={cls}>{label}</a>
                                : <SmartLink key={s.label} href={s.href} className={cls}>{label}</SmartLink>;
                        })}
                    </nav>
                )}
                <div className="h-px bg-[#ded5c5]" />
            </div>
        </section>
    );
}

/* ── Shop by category: sand tiles, name + arrow under the photo ───────────── */
export function SgCategories({ section, num }) {
    const items = (section.items || []).slice(0, 8);
    const n = items.length;
    const lg = n <= 4 ? `lg:grid-cols-${n}` : n % 4 === 0 ? 'lg:grid-cols-4' : n % 3 === 0 ? 'lg:grid-cols-3' : n === 5 ? 'lg:grid-cols-5' : 'lg:grid-cols-4';

    return (
        <section className="bg-[#fcfaf6] pt-[41px] pb-[42px] lg:pt-16 lg:pb-[68px]">
            <div className={`${wrap} flex flex-col gap-[22px] lg:gap-7`}>
                <Heading num={num} eyebrow={section.eyebrow} title={section.title} link={section.link || '/shop'} linkLabel={section.linkLabel || 'View all'} />
                {/* lg:grid-cols-1 lg:grid-cols-2 lg:grid-cols-3 lg:grid-cols-4 lg:grid-cols-5 — listed so Tailwind keeps them. */}
                <div className={`grid grid-cols-2 gap-3 lg:gap-5 ${lg}`}>
                    {items.map((cat) => (
                        <SmartLink key={cat.url} href={cat.url} className="group flex flex-col bg-[#f2eadf]">
                            <div className="relative aspect-[309/225] overflow-hidden bg-[#ebe1d3]">
                                {cat.image && (
                                    <img
                                        src={cat.image}
                                        {...(cat.srcset ? { srcSet: cat.srcset, sizes: '(min-width: 1024px) 22vw, 46vw' } : {})}
                                        alt={cat.name || ''} loading="lazy" decoding="async"
                                        className="absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.05]"
                                    />
                                )}
                            </div>
                            <div className={`flex items-center justify-between gap-2 px-3 py-3 lg:p-[15px] ${NAVY}`}>
                                <h3 className="font-display font-normal text-[16px] leading-[22px] lg:text-[22px] lg:leading-[30px]">{cat.name}</h3>
                                <Arrow className="w-4 h-4 transition-transform duration-300 group-hover:translate-x-1" />
                            </div>
                        </SmartLink>
                    ))}
                </div>
            </div>
        </section>
    );
}

/* ── Product rows: best sellers (and the per-visitor rows) ────────────────── */
function SgCard({ p }) {
    const member = p.member?.price_text;
    const price = member || p.price_text;
    const was = member ? p.price_text : (p.on_sale ? p.compare_text : null);
    const flag = p.preorder ? 'Pre-order' : (!p.available ? 'Sold out' : (p.on_sale && p.discount_percent ? `−${p.discount_percent}%` : null));

    return (
        <SmartLink href={p.url} className="group flex flex-col bg-[#fcfaf6]">
            <div className="relative aspect-[309/282] overflow-hidden bg-[#ebe1d3]">
                {p.thumb && (
                    <img
                        src={p.thumb450 || p.thumb}
                        {...(p.srcset ? { srcSet: p.srcset, sizes: '(min-width: 1024px) 22vw, 46vw' } : {})}
                        alt={p.name} loading="lazy" decoding="async"
                        className="absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.04]"
                    />
                )}
                {p.hover && (
                    <SecondPhoto
                        src={p.hover}
                        srcSet={p.hover_srcset}
                        sizes="(min-width: 1024px) 22vw, 46vw"
                        className="transition duration-[550ms] ease-out group-hover:scale-[1.04] group-hover:opacity-100"
                        stillClass="hidden lg:block"
                    />
                )}
                {flag && (
                    <span className="absolute left-2.5 top-2.5 bg-[#17283d] px-2 py-1 font-sans text-[11px] font-semibold leading-none tracking-[0.04em] text-[#fcfaf6]">{flag}</span>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 px-3 pt-3 pb-4 lg:px-[15px] lg:pt-[14px] lg:pb-[17px]">
                <h3 className={`font-sans text-[14px] font-semibold leading-[19px] lg:text-[16px] lg:leading-[21px] line-clamp-2 ${NAVY}`}>{p.name}</h3>
                <p className="mt-auto flex flex-wrap items-baseline gap-x-2 font-sans text-[15px] leading-5 text-ember">
                    <span>{p.has_variants ? 'From ' : ''}{price}</span>
                    {was && <s className="text-[13px] text-[#55554f]/75">{was}</s>}
                </p>
            </div>
        </SmartLink>
    );
}

export function SgProducts({ section, num, tint = true, id }) {
    const cards = (section.cards || []).slice(0, 4);
    return (
        <section id={id} className={`scroll-mt-24 ${tint ? 'bg-[#f2eadf]' : 'bg-[#fcfaf6]'} pt-10 pb-11 lg:pt-[61px] lg:pb-[66px]`}>
            <div className={`${wrap} flex flex-col gap-6 lg:gap-[30px]`}>
                <Heading num={num} eyebrow={section.eyebrow} title={section.title} link={section.link} linkLabel={section.linkLabel || 'View all'} />
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
                    {cards.map((p) => <SgCard key={p.id ?? p.url} p={p} />)}
                </div>
            </div>
        </section>
    );
}

/* ── Collection spotlight: photo left, words right on sand ────────────────── */
export function SgSpotlight({ spot, num }) {
    const image = spot.image;
    return (
        <section id="sg-collection" className="scroll-mt-24 bg-[#fcfaf6] pt-[38px] lg:pt-[72px]">
            <div className={wrap}>
                <div className="flex flex-col bg-[#f2eadf] lg:grid lg:grid-cols-[646fr_650fr]">
                    <SmartLink href={spot.ctaLink} tabIndex={-1} aria-hidden="true" className="relative block h-[260px] overflow-hidden sm:h-[380px] lg:h-auto lg:min-h-[460px]">
                        {image ? (
                            <img
                                src={image}
                                {...((spot.image450 || spot.image900) ? { srcSet: [spot.image450 && `${spot.image450} 450w`, spot.image900 && `${spot.image900} 900w`, `${image} 1600w`].filter(Boolean).join(', '), sizes: '(min-width: 1024px) 45vw, 100vw' } : {})}
                                alt="" loading="lazy" decoding="async"
                                className="absolute inset-0 h-full w-full object-cover transition-transform duration-[1200ms] ease-out hover:scale-[1.03]"
                            />
                        ) : spot.video ? (
                            <AutoVideo enabled sound={false} src={spot.video.src} loop playsInline className="absolute inset-0 h-full w-full object-cover" />
                        ) : null}
                    </SmartLink>
                    <div className="flex flex-col justify-center gap-[13px] px-6 pt-[27px] pb-[33px] lg:gap-[17px] lg:px-16 lg:py-12">
                        <Eyebrow num={num}>{spot.eyebrow}</Eyebrow>
                        <h2
                            className={`font-display font-normal text-[37px] leading-[45px] tracking-[-0.04em] lg:text-[60px] lg:leading-[72px] [&_em]:italic ${NAVY}`}
                            dangerouslySetInnerHTML={{ __html: spot.headingHtml }}
                        />
                        {spot.text && <p className="max-w-[522px] font-sans text-[15px] leading-6 text-[#55554f] lg:text-[16px] lg:leading-[25px]">{spot.text}</p>}
                        {spot.fromLabel && <p className="font-sans text-[15px] leading-5 text-ember">{spot.fromLabel}</p>}
                        <div>
                            <SmartLink href={spot.ctaLink} className="mt-1 inline-flex items-center gap-4 bg-[#17283d] px-5 py-[14px] font-sans text-[14px] font-semibold leading-[19px] text-[#fcfaf6] transition-colors hover:bg-[#223852]">
                                {spot.ctaText} <Arrow />
                            </SmartLink>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

/* ── Gift guide: words + occasion links left, photo right ─────────────────── */
export function SgGifting({ section, num }) {
    const items = (section.items || []).filter((o) => o.label);
    const image = section.image;
    return (
        <section id="sg-gifts" className="scroll-mt-24 bg-[#fcfaf6] pt-[38px] pb-[42px] lg:pt-12 lg:pb-[72px]">
            <div className={wrap}>
                <div className={`flex flex-col bg-[#f4eee6] ${image ? 'lg:grid lg:grid-cols-[650fr_646fr]' : ''}`}>
                    <div className="flex flex-col justify-center gap-[14px] px-6 pt-7 pb-[30px] lg:gap-[17px] lg:px-16 lg:py-12">
                        <Eyebrow num={num}>{section.eyebrow}</Eyebrow>
                        <h2 className={`max-w-[522px] font-display font-normal text-[37px] leading-[44px] tracking-[-0.035em] lg:text-[54px] lg:leading-[60px] ${NAVY}`}>{section.title}</h2>
                        {section.subtitle && <p className="max-w-[522px] font-sans text-[15px] leading-6 text-[#55554f] lg:text-[16px] lg:leading-[25px]">{section.subtitle}</p>}
                        {items.length > 0 && (
                            <div className="max-w-[522px] border-t border-[#ded5c5] pt-[11px]">
                                <ul className="grid grid-cols-2 gap-x-3 gap-y-[11px]">
                                    {items.map((o) => (
                                        <li key={o.label}>
                                            <TextLink href={o.link || '/shop'}>{o.label}</TextLink>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                    {image && (
                        <div className="relative h-[230px] overflow-hidden sm:h-[340px] lg:h-auto lg:min-h-[436px]">
                            <img
                                src={image}
                                {...(section.imageSrcset ? { srcSet: section.imageSrcset, sizes: '(min-width: 1024px) 45vw, 100vw' } : {})}
                                alt="" loading="lazy" decoding="async"
                                className="absolute inset-0 h-full w-full object-cover"
                            />
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

/* ── Reviews: quote cards on sand ─────────────────────────────────────────── */
// Up to six since 2026-12-24 (two before), each with the piece it is about. A
// swipe row on phones, three across on a desktop.
export function SgReviews({ reviews, section = {} }) {
    const list = (reviews || []).slice(0, 6);
    return (
        <section className="bg-[#f2eadf] pt-[39px] pb-11 lg:pt-[54px] lg:pb-[63px]">
            <div className={`${wrap} flex flex-col gap-[22px] lg:gap-[30px]`}>
                <div className="flex flex-col items-center gap-[7px] text-center">
                    <Eyebrow>{section.eyebrow || 'Customer love'}</Eyebrow>
                    <h2 className={`font-display font-normal text-[34px] leading-[43px] tracking-[-0.025em] lg:text-[44px] lg:leading-[56px] ${NAVY}`}>{section.title || 'What customers are saying'}</h2>
                </div>
                <div
                    className={`no-scrollbar -mx-5 flex snap-x snap-mandatory scroll-pl-5 gap-3 overflow-x-auto px-5 sm:-mx-8 sm:scroll-pl-8 sm:px-8 md:mx-0 md:grid md:grid-cols-2 md:overflow-visible md:px-0 lg:gap-5 ${list.length > 2 ? 'lg:grid-cols-3' : ''}`}
                    tabIndex={list.length > 1 ? 0 : undefined}
                    role="group"
                    aria-label="Customer reviews"
                >
                    {list.map((r, k) => (
                        <figure key={k} className={`flex shrink-0 snap-start flex-col gap-[9px] bg-[#fcfaf6] p-[19px] md:w-auto lg:gap-3 lg:px-[29px] lg:pt-[25px] lg:pb-[27px] ${list.length > 1 ? 'w-[82%]' : 'w-full'}`}>
                            <p className="font-sans text-[14px] leading-5 tracking-[0.2em] text-ember" aria-label={`${r.rating} out of 5 stars`}>{'★'.repeat(Math.max(1, Math.min(5, r.rating || 5)))}</p>
                            <blockquote className={`font-display text-[21px] leading-[29px] lg:text-[25px] lg:leading-[35px] line-clamp-4 ${NAVY}`}>“{r.quote}”</blockquote>
                            <figcaption className="mt-auto flex items-center gap-3 pt-2 font-sans">
                                {r.image && (
                                    <img src={r.image} alt="" loading="lazy" decoding="async" width="56" height="70" className="h-[70px] w-14 shrink-0 bg-[#f2eadf] object-cover" />
                                )}
                                <span className="flex min-w-0 flex-col gap-[3px]">
                                    <span className={`text-[13px] font-semibold leading-[18px] ${NAVY}`}>{r.author}</span>
                                    {r.product && (
                                        <SmartLink href={r.product.url} className="text-[12px] leading-4 text-[#55554f] hover:underline">{r.product.name}</SmartLink>
                                    )}
                                </span>
                            </figcaption>
                        </figure>
                    ))}
                </div>
            </div>
        </section>
    );
}

/* ── The page ─────────────────────────────────────────────────────────────── */
const NUMBERED = ['categories', 'best', 'new', 'spotlight', 'occasions'];

export default function SignatureHome({ props, keys, blockById }) {
    const { hero, occasions, bestSellers, newArrivals, categoriesSection, reviews, reviewsSection, pickedForYou, recentlyViewed, spotlight } = props;

    // Which sections actually have something to show.
    const visible = {
        categories: !!(categoriesSection?.show && categoriesSection.items?.length),
        best: !!(bestSellers?.show && bestSellers.cards?.length),
        new: !!(newArrivals?.show && newArrivals.cards?.length),
        spotlight: !!(spotlight?.show && (spotlight.image || spotlight.video)),
        occasions: !!(occasions?.show && occasions.items?.some((o) => o.label)),
        reviews: reviewsSection?.show !== false && reviews?.length > 0,
        picked: !!(pickedForYou?.show && pickedForYou.cards?.length),
        recent: !!(recentlyViewed?.show && recentlyViewed.cards?.length),
    };

    const numbers = {};
    keys.filter((k) => NUMBERED.includes(k) && visible[k]).forEach((k, n) => { numbers[k] = n + 1; });

    // The links under the hero: best sellers, new arrivals, the spotlit
    // collection and the gift guide — each only when it has somewhere to go.
    const shortcuts = [
        visible.best || bestSellers?.link ? { label: 'Best sellers', href: bestSellers?.link || '/best-sellers' } : null,
        visible.new ? { label: 'New arrivals', href: '#sg-new' } : null,
        visible.spotlight ? { label: 'Collections', href: '#sg-collection' } : null,
        visible.occasions ? { label: 'Gifts', href: '#sg-gifts' } : null,
    ].filter(Boolean);

    const sections = {
        categories: () => <SgCategories section={categoriesSection} num={numbers.categories} />,
        best: () => <SgProducts section={bestSellers} num={numbers.best} />,
        // Cream, so it doesn't run into the sand best-sellers band above it.
        new: () => <SgProducts id="sg-new" section={newArrivals} num={numbers.new} tint={false} />,
        spotlight: () => <SgSpotlight spot={spotlight} num={numbers.spotlight} />,
        occasions: () => <SgGifting section={occasions} num={numbers.occasions} />,
        reviews: () => <SgReviews reviews={reviews} section={reviewsSection} />,
        picked: () => <SgProducts section={pickedForYou} tint={false} />,
        recent: () => <SgProducts section={recentlyViewed} tint={false} />,
    };

    return (
        <div className="bg-[#fcfaf6]">
            <div data-home-section="hero"><SgHero hero={hero} shortcuts={shortcuts} /></div>
            {keys.map((key) => {
                if (key.startsWith('block:')) {
                    const block = blockById[key.slice(6)];
                    return block ? <div key={key} data-home-section={key}><HomeBlock block={block} /></div> : null;
                }
                if (!visible[key] || !sections[key]) return null;
                return <div key={key} data-home-section={key}>{sections[key]()}</div>;
            })}
        </div>
    );
}
