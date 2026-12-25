<?php

/*
|--------------------------------------------------------------------------
| SEO
|--------------------------------------------------------------------------
|
| Two of these keys (robots, sitemap_enabled) are also editable in Admin →
| System Config → SEO and are applied over the top of this file at boot by
| ConfigApplier. The rest are deployment-level facts about who the shop is
| and where it sells, which the structured-data builder reads.
|
| The country settings are not decoration. This is a Bangladeshi shop selling
| in BDT with cash on delivery, and every ranking signal we can honestly give
| Google about that — language, locale, currency, area served, shipping rates,
| return policy — is one less thing it has to guess.
|
*/

return [

    // 'index' | 'noindex'. Admin-overridable.
    'robots' => env('SEO_ROBOTS', 'index'),

    'sitemap_enabled' => env('SEO_SITEMAP_ENABLED', true),

    // ── Market targeting ────────────────────────────────────────────────────
    // en-BD, not en-GB: same English, but it tells Google which country's
    // results this belongs in. The shop ships nowhere else, so say so.
    'html_lang' => env('SEO_HTML_LANG', 'en-BD'),
    'og_locale' => env('SEO_OG_LOCALE', 'en_BD'),
    'country' => env('SEO_COUNTRY', 'BD'),
    'geo_region' => env('SEO_GEO_REGION', 'BD-C'),   // Dhaka division
    'geo_placename' => env('SEO_GEO_PLACENAME', 'Dhaka, Bangladesh'),

    // Appended to product / category titles that have no admin-written
    // meta title, as "<name> — <qualifier> | <store>". Empty by default: it
    // used to be "Price in Bangladesh" (shoppers do search "<thing> price in
    // bangladesh"), but the owner read "Earrings — Price in Bangladesh" at
    // the top of every page as a price-comparison site, not a brand
    // (2026-10-31). The price and "Bangladesh" still sit in every meta
    // description. Set SEO_TITLE_QUALIFIER in .env to bring a phrase back.
    'title_qualifier' => env('SEO_TITLE_QUALIFIER', ''),

    // Descriptions of the fixed pages; :store becomes the shop's name. Kept
    // general, so they stay true when the owner rewrites a page's text.
    'page_descriptions' => [
        'about' => 'Who :store is, how each piece of jewelry is chosen and checked, and what our cubic zirconia, moissanite and 925 silver really are.',
        'contact' => 'Contact :store on WhatsApp, Messenger or email with a question about a piece, a ring size, or an order on its way to you in Bangladesh.',
        'discover' => 'Browse :store by style and occasion: rings, earrings, necklaces, bracelets and gift ideas, with cash on delivery across Bangladesh.',
        'privacy' => 'What personal information :store collects when you order, how it is used and shared, and how to ask us to change or delete it.',
        'terms' => 'The terms for ordering from :store: prices in taka, cash on delivery, delivery times and product accuracy.',
        'refund' => 'How returns, exchanges and refunds work at :store, what condition a piece must be in, and what to do if it arrives damaged or wrong.',
    ],

    // A collection merged into another: once the first is switched off, its
    // address opens the second instead of an error page. Turned back on, it is
    // itself again. Old slug => new slug.
    'merged_collections' => [
        'pearl-edit' => 'the-pearl-edit',
    ],

    // ── Who the shop is (Organization / OnlineStore schema) ─────────────────
    'organization' => [
        // Street address is optional — a shop with no walk-in counter should
        // leave it null rather than invent one. Locality/country still help.
        'street' => env('SEO_ADDR_STREET'),
        'locality' => env('SEO_ADDR_LOCALITY', 'Dhaka'),
        'region' => env('SEO_ADDR_REGION', 'Dhaka'),
        'postal_code' => env('SEO_ADDR_POSTCODE'),
        'founding_date' => env('SEO_FOUNDING_DATE'),
        // Extra profiles beyond the Facebook/Instagram links already set in
        // Appearance → Footer. Comma-separated URLs.
        'same_as' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SEO_SAME_AS', ''))
        ))),
    ],

    // ── Return window, in days, for hasMerchantReturnPolicy ─────────────────
    // Printed beside the buy buttons and at checkout too (BuyPromise).
    // Matches the Refund Policy page as shipped ("3 days to change your
    // mind"; it was 7 until 2026-12-24). Keep the two in step — a schema figure that contradicts the
    // written policy is worse than no schema at all, and Google cross-checks.
    'return_days' => (int) env('SEO_RETURN_DAYS', 3),

    // Who pays return postage, as a schema.org ReturnFeesEnumeration member:
    // 'FreeReturn' | 'ReturnFeesCustomerResponsibility' | 'ReturnShippingFees'.
    // Left null deliberately: the shipped policy only accepts returns for
    // damaged/wrong items, and guessing here would put a claim on the shop's
    // behalf that its own policy page does not make. Set it once the owner
    // has decided, and the property starts being emitted.
    'return_fees' => env('SEO_RETURN_FEES'),
];
