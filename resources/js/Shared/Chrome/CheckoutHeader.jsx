import { usePage } from '@inertiajs/react';
import Icon from '../Icons';
import SmartLink from '../SmartLink';

// The checkout's header (owner, 2026-12-25): the shop's name, so she knows
// where she is, and the way back to her cart. Not sticky — with a phone's
// keyboard open there is no height to spare.
export default function CheckoutHeader() {
    const { props } = usePage();
    const { logo = {}, urls = {}, storeName } = props.chrome || {};
    const brand = (storeName || '').replace(/\.[a-z]{2,6}(\.[a-z]{2})?$/i, '');

    return (
        <header className="border-b border-[#ded5c5] bg-[#fcfaf6]">
            <div className="relative mx-auto flex h-14 max-w-xl items-center px-4">
                <SmartLink href={urls.cart || '/cart'} className="-ml-2 inline-flex min-h-11 items-center gap-1 px-2 text-sm text-[#17283d]">
                    <Icon name="chevronDown" className="h-4 w-4 rotate-90" />
                    Cart
                </SmartLink>
                <SmartLink href={urls.home || '/'} className="absolute left-1/2 flex min-h-11 -translate-x-1/2 items-center gap-1.5" aria-label={`${storeName} — home`}>
                    {logo.center
                        ? <img src={logo.center} alt="" height={logo.centerH} decoding="async" className="logo-center w-auto" />
                        : (
                            <>
                                {logo.mobile && <img src={logo.mobile} alt="" height={24} decoding="async" className="h-6 w-auto" />}
                                <span className="font-display text-[23px] leading-[30px] tracking-[-0.04em] text-[#17283d] whitespace-nowrap">{brand}</span>
                            </>
                        )}
                </SmartLink>
            </div>
        </header>
    );
}
