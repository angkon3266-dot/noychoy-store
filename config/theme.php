<?php

return [
    // One-click 4-colour brand palettes.
    // primary = buttons/links · accent = secondary highlights · background = page tone · text = ink/headings
    'palettes' => [
        'gold' => ['label' => 'Classic Gold', 'primary' => '#9a6c2e', 'accent' => '#b6863a', 'background' => '#fbf8f1', 'text' => '#161618'],
        'rose' => ['label' => 'Rose Gold', 'primary' => '#b76e79', 'accent' => '#cf9aa3', 'background' => '#fcf6f6', 'text' => '#2b2024'],
        'emerald' => ['label' => 'Emerald', 'primary' => '#0f766e', 'accent' => '#2dd4bf', 'background' => '#f2faf8', 'text' => '#14201e'],
        'royal' => ['label' => 'Royal Blue', 'primary' => '#1d4ed8', 'accent' => '#60a5fa', 'background' => '#f4f7fe', 'text' => '#0f1729'],
        'blush' => ['label' => 'Blush Pink', 'primary' => '#db2777', 'accent' => '#f9a8d4', 'background' => '#fdf5f9', 'text' => '#2a1620'],
        'plum' => ['label' => 'Plum', 'primary' => '#7e22ce', 'accent' => '#c084fc', 'background' => '#faf6fe', 'text' => '#1f1430'],
        'noir' => ['label' => 'Noir', 'primary' => '#1f2937', 'accent' => '#9ca3af', 'background' => '#f7f7f8', 'text' => '#0a0a0a'],
    ],

    // Built-in fonts, self-hosted by the Vite build (see vite.config.js) — no
    // request to any font CDN at runtime. "custom" (an uploaded file) is the
    // only other option; there is deliberately no live Google Fonts fetch.
    'fonts' => ['Playfair Display', 'Instrument Sans'],

    // Default appearance — overridable from Admin → Appearance (stored in settings table).
    'defaults' => [
        // ── Gift orders (checkout) ───────────────────────────────────────
        'gift_enabled' => true,
        'gift_title' => 'This is a gift',
        'gift_note' => 'We pack it gift-ready with no price slip in the box, and you can add a short message on a card.',
        'gift_message_label' => 'Message for the card (optional)',
        'gift_message_placeholder' => 'Happy anniversary, Nadia — every year with you shines brighter. Love, Rafi',
        'gift_message_help' => 'Printed on our gift card and tucked inside the box.',
        'gift_message_max' => 100,

        'logo' => null,                // desktop logo
        'logo_mobile' => null,         // mobile logo (used instead of the desktop logo on phones)
        'logo_align' => 'left',        // logo placement: left | center | right
        'header_center_image' => null, // optional image shown centered in the mobile header
        'header_center_link' => null,  // optional link for the center image
        'favicon' => null,
        'logo_height_desktop' => 40,   // px — logo height on desktop
        'logo_height_mobile' => 32,    // px — logo height on mobile (left-aligned)
        'header_center_height' => 32,  // px — center image height on mobile
        'menu_icon' => null,           // mobile menu toggle icon (e.g. the "M" mark)
        'menu_icon_rotation' => 45,    // degrees the icon rotates when the menu is open
        'menu_icon_height' => 28,      // px — menu toggle icon size on mobile
        'primary' => '#9a6c2e',     // buttons/links
        'card_photo_seconds' => 2,  // how long a card shows each of its two photos; 0 = no change
        'button_from' => '#f38b18', // Buy now, Cart and badges fade from this…
        'button_to' => '#fcfaf6',   // …to this (ButtonGradient)
        'button_style' => 'gradient', // gradient | solid: the first colour alone
        'button_ink' => null,       // the words on them; null = navy or white, whichever reads better
        'product_first_tab' => 'description', // or 'reviews', on a piece that has any
        'accent' => '#b6863a',      // secondary highlights
        'background' => '#fbf8f1',  // page background
        'text' => '#161618',        // ink / headings
        // Fonts: source = google | custom (uploaded file)
        'font_heading' => 'Playfair Display',
        'font_heading_src' => 'google',
        'font_heading_file' => null,
        'font_body' => 'Instrument Sans',
        'font_body_src' => 'google',
        'font_body_file' => null,
        'homepage_template' => 'storefront',

        // Announcement bar
        'announcement_enabled' => true,
        'announcement_bg' => '#161618',
        'announcement_color' => '#f5edda',
        'announcement_messages' => [
            'Free delivery on orders over {free_delivery}',
            'Cash on delivery available all over Bangladesh',
            'Handcrafted jewelry · Authentic quality guaranteed',
        ],
        'announcement_link' => null,
        'announcement_speed' => 6,   // seconds each message stays up
        'announcement_style' => 'gradient',  // gradient | colour (the two colours above)
        'announcement_button' => 'Shop now', // the pill beside the message; empty = none

        // The menu, product page, cart and checkout wear Inter / Plus Jakarta
        // Sans ('modern'), or the two fonts chosen above ('classic').
        'storefront_font' => 'modern',

        // The three promises under the product page's buy buttons (owner,
        // 27 Dec 2026, in his words). Empty = that line is not shown.
        'trust_on_product' => false,         // the three promises below, under Buy now on product pages
        'trust_quality' => 'Imported Authentic quality',
        'trust_returns' => '3 days return and exchange',
        'trust_cod' => 'Cash on delivery',

        // Pinned message — one line that floats with the sticky header
        // (App\Support\PinnedMessage). Off until the owner writes one.
        'pinned_enabled' => false,
        'pinned_text' => null,
        'pinned_link' => null,
        'pinned_link_label' => null,
        'pinned_bg' => '#b42318',
        'pinned_color' => '#ffffff',
        'pinned_until' => null,          // Y-m-d\TH:i in the shop's time, or null for no end
        'pinned_dismissible' => false,

        // Registered-customer offer bar (personalised greeting + offer)
        'cbar_enabled' => false,
        'cbar_text' => 'Welcome back, {name}! Here’s a little something for you 🎁',
        'cbar_code' => null,              // optional promo code (shown as copy-to-clipboard)
        'cbar_link' => null,             // optional CTA link
        'cbar_link_label' => 'Shop now',
        'cbar_bg' => '#161618',
        'cbar_color' => '#f5edda',

        // Conversion toggles
        'whatsapp_number' => null,            // e.g. 8801XXXXXXXXX
        // The Meta catalogue is connected to this WhatsApp number, so the
        // storefront may offer wa.me/c/<number> (App\Support\WhatsAppCatalog).
        'whatsapp_catalog' => false,
        'messenger_url' => null,              // e.g. https://m.me/yourpage
        'show_call_button' => true,           // floating "Call now" (uses store phone)
        'show_whatsapp_button' => true,
        'show_share_button' => true,
        'show_messenger_button' => false,
        // "Farhana in Dhaka purchased …" — real orders from the past week only
        // (App\Support\Storefront\RecentPurchases). Owner asked for it 2026-12-04.
        'show_purchase_pop' => true,
        'free_shipping_bar' => true,
        'show_recently_viewed' => true,
        'show_reviews' => true,
        'urgency_low_stock' => true,
        'low_stock_threshold' => 5,
        'sticky_buy_bar' => true,
        'heavy_bag' => true,                 // the cart's bag fills and sags with each piece, heaviest from five
        // The animated characters (resources/js/Shared/Mascot): the girl on
        // the edge of the shop, and the checkout's pouring bag with the
        // thank-you party.
        'mascot_girl' => true,
        'mascot_party' => true,
        // Her size on a phone, as a percentage: she already grows and shrinks
        // with the width of the screen, and this is on top of that.
        'mascot_size' => 100,
        // Her gift to a shopper with an empty bag who has stopped touching
        // the screen (Support/MascotGift): how much, after how many idle
        // minutes, good for how many hours.
        'mascot_gift' => true,
        'mascot_gift_amount' => 50,
        'mascot_gift_minutes' => 1,
        'mascot_gift_hours' => 24,
        // Her purse: the tip for a shopper who swings her, the fine for one
        // who pulls her down (out of her own gifts only), and the bag value
        // from which her gift, tip and free delivery all count together.
        'mascot_tip_amount' => 10,
        'mascot_fine_amount' => 2,
        'mascot_stack_min' => 1500,
        // What the owner has taught her to say: "words: line", one a line
        // (Support/MascotLines).
        'mascot_lines' => '',
        // The same as rows, since the evening of 27 Dec 2026: where each line
        // is said (a kind of page, one category, one product, or words) and
        // how many times a visit may hear it.
        'mascot_script' => [],
        // How much she talks about the page in front of the shopper: at all,
        // her own lines as well as the owner's, her small talk, seconds
        // before the first line on a page, seconds between two, and how many
        // a page and a visit may hear.
        'mascot_talk' => true,
        'mascot_talk_own' => true,
        'mascot_small_talk' => true,
        'mascot_talk_first' => 4,
        'mascot_talk_gap' => 18,
        'mascot_talk_page' => 2,
        'mascot_talk_visit' => 16,
        // Tapped, she hauls one of the shop's best sellers up from below on a rope.
        'mascot_best' => true,
        // Her picks: pieces the owner chose, shown one at a time in a small
        // pop-up beside her every mascot_pick_seconds (Support/MascotPicks).
        'mascot_picks' => [],
        'mascot_pick_seconds' => 40,
        // Free delivery from her (Support/MascotDelivery): to a shopper who
        // comes back from the checkout, and to one whose screen has stood
        // still for mascot_tour_seconds, whom she first takes to
        // mascot_tour_url (blank = the premium necklace category).
        'mascot_delivery' => true,
        // Days after an order used it before that browser is given it again (0 = every order).
        'mascot_delivery_days' => 30,
        'mascot_tour' => true,
        'mascot_tour_seconds' => 20,
        'mascot_tour_url' => '',
        'exit_intent' => false,
        'exit_intent_code' => null,

        // Navigation menu behaviour
        'menu_desktop_trigger' => 'hover',   // hover | click
        'menu_show_search' => true,          // show the search box in the header
        'float_bag' => true,                 // the bag floats once the page scrolls
        'float_loved' => true,               // so do loved items
        'float_menu' => true,                // and the menu button (phones, tablets)
        // The header's one filled button. Defaulted to something the store sells:
        // an empty label used to leave the header with no call to action at all,
        // and the admin placeholder used to suggest order tracking.
        'menu_cta_label' => 'Shop gifts',
        'menu_cta_link' => null,             // falls back to the shop route

        // Footer (editable in Appearance → Footer)
        'footer_brand' => null,              // footer heading text; defaults to store name
        'footer_about' => 'Handpicked jewelry, delivered across Bangladesh. Cash on delivery available.',
        // Social accounts (App\Support\SocialLinks lists them)
        'footer_facebook' => null,
        'footer_instagram' => null,
        'footer_tiktok' => null,
        'footer_youtube' => null,
        'footer_copyright' => null,          // defaults to "© YEAR Store. All rights reserved."

        // Product page conversion helpers
        'show_delivery_estimate' => true,
        // Nationwide / outside-Dhaka window. These keep their names: the
        // product page reads them when it has no zone to go on, and saved
        // theme rows in production already carry them.
        'delivery_days_min' => 2,
        'delivery_days_max' => 4,
        // Inside Dhaka is faster. Used once an order knows its zone.
        'delivery_days_inside_min' => 1,
        'delivery_days_inside_max' => 2,
        // Carbon day numbers the courier does not deliver on.
        // 5 = Friday, the Bangladeshi weekend day.
        'delivery_off_days' => [5],
        'show_pdp_whatsapp' => true,
        'show_frequently_bought' => true,

        // Printed thank-you card design (Appearance → Cards & print).
        // Sizes in mm unless noted; font scale is a % applied to the size-derived base.
        'card_font' => 'serif',
        'card_font_custom' => null,          // used when card_font = 'custom'
        'card_font_scale' => 100,
        'card_line_height' => 150,           // % of font size
        'card_letter_spacing' => 0,          // hundredths of an em
        'card_gap' => 4,                     // space between logo and message
        'card_padding' => 6,
        'card_align' => 'center',
        'card_valign' => 'center',
        'card_text_color' => '#161618',
        'card_bg' => '#ffffff',
        'card_border' => 'dashed',           // none | dashed | dotted | solid | double
        'card_border_color' => '#c9ad74',
        'card_border_width' => 1,            // in printed pixels
        'card_border_inset' => 2,            // mm gap between card edge and border
        'card_logo_height' => 18,            // % of card height
        'card_uppercase' => false,
        'card_show_logo' => true,

        // Trust strip (editable in Appearance → Trust badges). Each: icon, title, text.
        // `icon` is a name from App\Support\StorefrontIcons — these used to be
        // emoji, which read bazaar rather than boutique on a fine-jewelry site.
        // Bangla by the owner's call (2026-09-10): it converts better with this
        // audience. The 7-day badge came off to keep the list short; the refund
        // policy page still carries the 7-day window.
        'trust_badges' => [
            ['icon' => 'cash', 'title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য হাতে পেয়ে টাকা দিন'],
            ['icon' => 'truck', 'title' => 'সারা বাংলাদেশে দ্রুত ডেলিভারি', 'text' => ''],
            ['icon' => 'tag', 'title' => 'ন্যায্য দাম', 'text' => 'কোনো বাড়তি মার্কআপ নেই'],
            ['icon' => 'shieldCheck', 'title' => 'অথেনটিক কোয়ালিটি গ্যারান্টি', 'text' => 'প্রতিটি পিস হাতে চেক করে পাঠানো হয়'],
        ],

        // The product page's own list beside the buy button (Appearance →
        // Product page points), overridable per category and per product —
        // see App\Support\Storefront\PdpPoints. Owner's wording, 2026-09-16.
        // The return promise is the check-at-the-door one: open it in front
        // of the rider, hand it back for the delivery charge only.
        'pdp_points_heading' => 'কেন আমাদের থেকে কিনবেন?',
        'pdp_points' => [
            ['icon' => 'diamond', 'title' => 'আসল 3A ও 5A গ্রেডের কিউবিক জিরকোনিয়া', 'text' => 'বাজারের সস্তা প্লাস্টিক পাথর নয়'],
            ['icon' => 'tag', 'title' => 'গ্রেড অনুযায়ী ন্যায্য দাম', 'text' => 'সাথে সূক্ষ্ম, ইউনিক ডিজাইন'],
            ['icon' => 'shieldCheck', 'title' => 'পাথর খুলে পড়ার ভয় নেই', 'text' => 'প্রতিটি পাথর ক্লো সেটিং-এ যত্ন করে হাতে বসানো'],
            ['icon' => 'sparkle', 'title' => 'রং সহজে কালো হয় না', 'text' => 'যত্নে রাখলে দীর্ঘদিন উজ্জ্বল থাকে'],
            ['icon' => 'cash', 'title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'রাইডারের সামনে খুলে দেখুন, পছন্দ না হলে শুধু ডেলিভারি চার্জ দিয়ে ফেরত দিন'],
            ['icon' => 'trackBox', 'title' => 'ড্যামেজ হলে আমাদের খরচে নতুন পিস', 'text' => 'প্রতিটি পিস চেক করে পাঠানো হয়'],
            ['icon' => 'gift', 'title' => 'উপহারের জন্য প্রস্তুত', 'text' => 'সুন্দর বক্সে প্যাক করে পাঠানো হয়'],
            ['icon' => 'truck', 'title' => 'সারা বাংলাদেশে দ্রুত ডেলিভারি', 'text' => ''],
        ],

        // Product page: the folded "Care instructions" section under the
        // Details table (Appearance → Product page care instructions). Light
        // format, same as descriptions: "- " bullets, "## " headings, blank
        // lines for paragraphs. Removed in the 2026-09-10 de-clutter, back at
        // the owner's ask on 2026-09-22 — production kept its saved row, so
        // this wording is what the live store shows too. Blank hides it.
        'pdp_care_text' => "- Keep away from perfume, hairspray and water — put jewelry on last, take it off first.\n"
            ."- Wipe gently with the dry soft cloth after wearing to keep the plating bright.\n"
            ."- Store each piece separately in the pouch or box it arrived in, away from sunlight.\n"
            ."- Avoid wearing during exercise, swimming or sleeping.",
    ],

    // Homepage templates (brand-inspired presets). Each maps to a Blade view.
    'homepage_templates' => [
        'storefront' => ['name' => 'Storefront — Slider + carousels', 'inspiration' => 'Manfare / modern retail', 'view' => 'shop.templates.home.storefront'],
        'couture' => ['name' => 'Couture — Modern Luxury', 'inspiration' => 'Mejuri / Tiffany editorial', 'view' => 'shop.templates.home.couture'],
        // React, like Couture: same builder, same content, a magazine layout.
        'editorial' => ['name' => 'Editorial — Magazine', 'inspiration' => 'Vogue / SSENSE editorial', 'view' => 'shop.templates.home.couture'],
        // React too: the owner's own Figma design (2026-12-14).
        'signature' => ['name' => 'Signature — Navy & cream', 'inspiration' => 'NoyChoy homepage (Figma)', 'view' => 'shop.templates.home.couture'],
        'meridian' => ['name' => 'Meridian — Full storefront', 'inspiration' => 'Occasion-led gifting funnel', 'view' => 'shop.templates.home.meridian'],
        'aurelia' => ['name' => 'Aurelia — Classic Elegance', 'inspiration' => 'Tiffany & Co.', 'view' => 'shop.templates.home.aurelia'],
        'lumiere' => ['name' => 'Lumière — Editorial', 'inspiration' => 'Mejuri', 'view' => 'shop.templates.home.lumiere'],
        'maison' => ['name' => 'Maison — Luxe Dark', 'inspiration' => 'Cartier / Bvlgari', 'view' => 'shop.templates.home.maison'],
        'bloom' => ['name' => 'Bloom — Playful', 'inspiration' => 'Pandora', 'view' => 'shop.templates.home.bloom'],
        'heritage' => ['name' => 'Heritage — Traditional', 'inspiration' => 'Tanishq / Kalyan', 'view' => 'shop.templates.home.heritage'],
    ],

    // The product-page template picker is gone. There is one React product
    // page now, and CatalogController has rendered it unconditionally since the
    // migration — the setting was saved, validated and shown in two places
    // while changing precisely nothing, and the Blade templates it chose
    // between have been deleted.
];
