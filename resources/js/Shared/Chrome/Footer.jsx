import { usePage } from '@inertiajs/react';
import Icon, { IconOrGlyph, Messenger, WhatsApp } from '../Icons';
import SmartLink from '../SmartLink';
import { t } from '../i18n';

// The storefront footer, cut to the owner's Figma (2026-12-14): a flat navy
// band, the name in the heading serif with the store line under it, three
// columns of links under small gold labels (Shop / Help / Follow) and a quiet
// legal row. It used to be a rounded dark card with a glow, social icon
// circles and the name set huge across the foot.
//
// `minimal` strips the footer back to the copyright line. Checkout uses it:
// once someone is filling in their address, a full site menu under the form is
// nothing but a set of ways to leave before the order is placed.
export default function Footer({ minimal = false }) {
    const page = usePage();
    const { props } = page;
    const chrome = props.chrome || {};
    const footer = chrome.footer || {};
    const urls = chrome.urls || {};
    const lang = chrome.lang || 'en';
    // The English / বাংলা switch is gone from the footer (owner, 2026-10-24):
    // it translated a handful of labels and read as doing nothing.

    if (minimal) {
        return (
            <footer className="mt-16 border-t border-ink-900/[0.07]">
                <div className="mx-auto max-w-[1440px] px-4 py-6 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs text-ink-700/70">
                    <span className="inline-flex items-center gap-1.5"><Icon name="shieldCheck" className="w-4 h-4" strokeWidth={1.5} /> Secure checkout · Cash on delivery</span>
                    <span>{footer.copyright}</span>
                </div>
            </footer>
        );
    }

    // The Signature homepage ends on its reviews band, which the footer meets
    // edge to edge, as in the Figma; every other page keeps a gap.
    const flush = page.component === 'Home' && props.template === 'signature';
    const heading = 'font-sans text-[11px] font-semibold uppercase leading-4 tracking-[0.18em] text-[#d9ba82]';
    const link = 'font-sans text-[14px] leading-[19px] text-[#fcfaf6] hover:text-[#d9ba82] transition-colors';
    const contactLink = `${link} inline-flex items-center gap-2`;
    // "NoyChoy", as in the header: the name without its ".com".
    const brand = (footer.brand || chrome.storeName || '').replace(/\.[a-z]{2,6}(\.[a-z]{2})?$/i, '');

    return (
        <footer className={`${flush ? '' : 'mt-16 lg:mt-24'} bg-[#17283d] text-[#fcfaf6]`}>
            {footer.showTrust && footer.trustBadges?.length > 0 && (
                <div className="border-b border-[#536173]">
                    <div className="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-[72px] grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-[#536173]">
                        {footer.trustBadges.map((b, i) => (
                            <div key={i} className="flex items-center gap-3.5 py-5 sm:px-6 first:sm:pl-0">
                                <IconOrGlyph value={b.icon} fallback="check" className="w-5 h-5 shrink-0 text-[#d9ba82]" />
                                <div>
                                    <div className="text-[14px] font-semibold">{b.title}</div>
                                    {b.text && <div className="text-[12px] text-[#ddd5c7] mt-0.5">{b.text}</div>}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            <div className="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-[72px] pt-[35px] pb-[25px] lg:pt-[50px] lg:pb-7 flex flex-col gap-[22px] lg:gap-[30px]">
                <div className="flex flex-col gap-[26px] lg:flex-row lg:justify-between lg:gap-[50px]">
                    <div className="flex flex-col gap-2 lg:w-[340px] lg:shrink-0">
                        <p className="font-display text-[32px] leading-10 tracking-[-0.03em]">{brand}</p>
                        {footer.about && <p className="max-w-[240px] font-sans text-[14px] leading-[22px] text-[#ddd5c7]">{footer.about}</p>}
                    </div>

                    <div className="grid grid-cols-3 gap-x-[17px] gap-y-8 lg:flex lg:gap-[46px] lg:justify-end">
                        <div className="flex flex-col gap-[9px]">
                            <h2 className={heading}>Shop</h2>
                            <ul className="flex flex-col gap-[9px]">
                                {urls.shop && <li><SmartLink href={urls.shop} className={link}>All jewelry</SmartLink></li>}
                                {urls.bestSellers && <li><SmartLink href={urls.bestSellers} className={link}>Best sellers</SmartLink></li>}
                                {urls.shop && <li><SmartLink href={`${urls.shop}?sort=new`} className={link}>New arrivals</SmartLink></li>}
                                {(footer.categories || []).map((cat) => (
                                    <li key={cat.url}><SmartLink href={cat.url} className={link}>{cat.name}</SmartLink></li>
                                ))}
                                {urls.wishlist && <li><SmartLink href={urls.wishlist} className={link}>Wishlist</SmartLink></li>}
                            </ul>
                        </div>
                        <div className="flex flex-col gap-[9px]">
                            <h2 className={heading}>Help</h2>
                            <ul className="flex flex-col gap-[9px]">
                                <li><a href={urls.contact} className={link}>Contact</a></li>
                                <li><a href={urls.track} className={link}>Track order</a></li>
                                <li><a href={urls.refund} className={link}>Refund policy</a></li>
                                {urls.guides && <li><SmartLink href={urls.guides} className={link}>Buying guides</SmartLink></li>}
                                <li><a href={urls.about} className={link}>About us</a></li>
                                {footer.whatsapp && (
                                    <li>
                                        <a href={`https://wa.me/${footer.whatsapp.replace(/\D/g, '')}`} target="_blank" rel="noopener" className={contactLink}>
                                            <WhatsApp className="w-4 h-4 shrink-0" />WhatsApp
                                        </a>
                                    </li>
                                )}
                                {footer.whatsappCatalog && (
                                    <li>
                                        <a href={footer.whatsappCatalog} target="_blank" rel="noopener" className={contactLink}>
                                            <WhatsApp className="w-4 h-4 shrink-0" />Catalogue on WhatsApp
                                        </a>
                                    </li>
                                )}
                                {footer.messenger && (
                                    <li>
                                        <a href={footer.messenger} target="_blank" rel="noopener" className={contactLink}>
                                            <Messenger className="w-4 h-4 shrink-0" />Messenger
                                        </a>
                                    </li>
                                )}
                                {footer.email && (
                                    <li><a href={`mailto:${footer.email}`} className={`${link} break-all`}>{footer.email}</a></li>
                                )}
                                {!props.customer && (
                                    <li>
                                        <a href={chrome.membership?.pct ? urls.register : urls.login} className={link} lang={lang}>
                                            {chrome.membership?.pct ? t(lang, 'footer.join', { pct: chrome.membership.pct }) : 'Login / Register'}
                                        </a>
                                    </li>
                                )}
                                {props.customer && <li><a href={urls.account} className={link} lang={lang}>{t(lang, 'footer.account')}</a></li>}
                            </ul>
                        </div>
                        {footer.socials?.length > 0 && (
                            <div className="flex flex-col gap-[9px]">
                                <h2 className={heading}>Follow</h2>
                                <ul className="flex flex-col gap-[9px]">
                                    {footer.socials.map(({ platform, label, url }) => (
                                        <li key={platform}><a href={url} target="_blank" rel="noopener" className={link}>{label}</a></li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                </div>

                <div className="h-px bg-[#536173]" aria-hidden="true" />

                <div className="flex flex-col gap-2 font-sans text-[12px] leading-4 text-[#ddd5c7] lg:flex-row lg:items-center lg:justify-between lg:gap-5">
                    <span>{footer.copyright}</span>
                    <span className="flex flex-wrap items-center gap-x-3">
                        <a href={urls.privacy} className="hover:text-[#fcfaf6]">Privacy policy</a>
                        <span aria-hidden="true">·</span>
                        <a href={urls.terms} className="hover:text-[#fcfaf6]">Terms and conditions</a>
                    </span>
                    <span className="whitespace-pre">Bangladesh  /  BDT</span>
                </div>
            </div>
        </footer>
    );
}
