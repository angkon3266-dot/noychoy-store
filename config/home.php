<?php

return [
    // Editable homepage content — overridable from Admin → Appearance → Homepage content
    // (stored in the settings table under the 'home_content' key).
    'defaults' => [
        // SEO. These were editable in Admin -> Appearance -> Homepage content
        // and then thrown away on save, because that form only persists keys
        // that exist here — so the homepage has been running on its hardcoded
        // fallback title no matter what the owner typed.
        // The default names the market on purpose. "Fine Jewelry" — which is
        // what seven homepage templates each hardcoded as their own fallback —
        // competes with the entire web; "in Bangladesh" competes with the
        // handful of shops that actually deliver here, which is the only race
        // this shop can win.
        'seo_title' => 'Fine Jewelry Online in Bangladesh',
        'seo_description' => null,              // falls back to hero_subtitle

        // Hero
        'hero_eyebrow' => null,                 // small text above heading (defaults to store name)
        'hero_heading' => 'Jewelry that tells your story',
        'hero_highlight' => 'your story',       // portion of the heading shown in the accent colour
        'hero_subtitle' => 'Handpicked pieces, delivered across Bangladesh with cash on delivery.',
        'hero_cta_text' => 'Shop the collection',
        'hero_cta_link' => null,                // defaults to the Shop page
        'hero_secondary_text' => 'Best sellers',
        'hero_secondary_link' => null,          // defaults to the Best sellers page
        'hero_image' => null,                   // optional background/feature image (upload)

        // Section titles
        'categories_title' => 'Browse Our Categories',
        'featured_title' => 'Featured',
        'best_selling_title' => 'Best Selling Products',
        'new_arrivals_title' => 'New Arrival Products',

        // Storefront section toggles (Manfare-style template)
        'show_feature_strip' => true,
        'show_categories' => true,

        // Collection edit (2026-12-04): a bento of picture tiles, one per
        // chosen collection, set up as "The Earring Edit" for the four earring
        // collections. Tiles 1–6 hold collection ids; all empty = those four
        // earring collections, found by their slugs. The line under each name
        // is the collection's own description.
        'show_collection_edit' => true,
        'collection_edit_eyebrow' => 'Earrings, by mood',
        'collection_edit_title' => 'The Earring Edit',
        'collection_edit_subtitle' => 'Pearl to party, desk to dawat — four ways to wear it.',
        'collection_edit_link_label' => 'All earrings',
        'collection_edit_link' => null,         // defaults to the Earrings category, else the shop
        'collection_edit_1' => null,
        'collection_edit_2' => null,
        'collection_edit_3' => null,
        'collection_edit_4' => null,
        'collection_edit_5' => null,
        'collection_edit_6' => null,
        'show_best_selling' => true,
        'show_new_arrivals' => true,
        'show_highlights' => true,
        'show_videos' => true,
        // Per-visitor rows (React home): what they looked at, and picks from
        // the gift finder / loves / co-purchase data. Self-hiding without a signal.
        'show_recently_viewed' => true,
        'recently_viewed_title' => 'Recently viewed',
        'show_picked_for_you' => true,
        'picked_for_you_title' => 'Picked for you',

        // Feature strip (4 reassurance items). Each: icon + title.
        // `icon` is a name from App\Support\StorefrontIcons; an emoji saved
        // before the picker existed still renders, it just looks like an emoji.
        // Bangla by the owner's call (2026-09-10), same reasoning as the trust
        // badges in config/theme.php: this audience converts better reading it
        // in Bangla. This strip sits high on the homepage, so it is the first
        // trust wording most shoppers see.
        'feature_strip' => [
            ['icon' => 'truck', 'title' => 'সারা দেশে দ্রুত ডেলিভারি'],
            ['icon' => 'check', 'title' => 'সহজ রিটার্ন পলিসি'],
            ['icon' => 'diamond', 'title' => 'প্রিমিয়াম কোয়ালিটি পণ্য'],
            ['icon' => 'chat', 'title' => '২৪/৭ অনলাইন সাপোর্ট'],
        ],

        // Short reassurance line under the hero headline. These used to be
        // hardcoded in Home.jsx, which is how "cash on delivery" ended up on
        // the homepage six times with no way to edit any of them.
        'hero_trust' => [
            'Cash on delivery',
        ],

        // Gift finder blurb (the band under the hero CTA).
        'gift_finder_text' => 'Pick a budget and we will show you everything that fits it — every piece arrives gift-ready, with a card message if you want one.',

        // The three gift promises beside the finder. icon = StorefrontIcons name.
        'gift_promises' => [
            ['icon' => 'gift', 'title' => 'Gift-ready packing', 'text' => 'No price slip in the box'],
            ['icon' => 'mail', 'title' => 'Personal card', 'text' => 'Add a message at checkout'],
            ['icon' => 'cash', 'title' => 'Cash on delivery', 'text' => 'Pay when it arrives'],
        ],

        // "How gifting works" — the four-step band. Off until the owner
        // switches it on in Admin → Appearance → Homepage content.
        'show_gifting_steps' => false,
        'gifting_steps' => [
            ['title' => 'Pick a piece', 'text' => 'Browse by occasion, budget or category.'],
            ['title' => 'Tick "This is a gift"', 'text' => 'At checkout — add a card message if you like.'],
            ['title' => 'We pack it gift-ready', 'text' => 'Hand-checked, no price slip in the box.'],
            ['title' => 'Pay on delivery', 'text' => 'Anywhere in Bangladesh, via Steadfast.'],
        ],

        // Hero slider — list of { image, link, alt }. Empty = fall back to hero_image / featured.
        'hero_slides' => [],

        // Highlighted categories (large editorial tiles) — list of category IDs.
        'highlight_category_ids' => [],

        // Homepage video sections — list of { title, url }. url = YouTube link or uploaded MP4 path.
        'videos' => [],

        // ── "Shop by occasion" (Meridian template) ──────────────────────────
        // Bangladesh-first, and gift-led on purpose. Eid-ul-Fitr and Pohela
        // Boishakh are the two peaks of the local calendar — industry figures
        // put roughly three quarters of fashion-market sales across those two
        // alone — and the rest are the year-round reasons someone buys jewelry
        // for another person. Each tile needs an image before it renders, and
        // the section hides entirely until at least one has one, so a fresh
        // install never shows a row of empty boxes.
        'show_occasions' => true,
        'occasions_title' => 'Shop by occasion',
        'occasions_subtitle' => 'Who is it for, and what are they celebrating?',
        'occasions_image' => null,              // Signature design's gift-guide photo; falls back to the first occasion's
        'occasions' => [
            ['label' => 'Eid Gifts', 'tagline' => 'The year’s biggest gifting season', 'link' => null, 'image' => null],
            ['label' => 'Pohela Boishakh', 'tagline' => 'Boishakhi red, white and gold', 'link' => null, 'image' => null],
            ['label' => 'Anniversary', 'tagline' => 'Mark the years together', 'link' => null, 'image' => null],
            ['label' => 'Birthday Gift', 'tagline' => 'Something she opens twice', 'link' => null, 'image' => null],
            ['label' => 'Date Night', 'tagline' => 'Delicate pieces for low light', 'link' => null, 'image' => null],
            ['label' => 'Gift for Her', 'tagline' => 'No occasion needed', 'link' => null, 'image' => null],
            ['label' => 'Holud & Wedding', 'tagline' => 'Bridal sets and statement pieces', 'link' => null, 'image' => null],
            ['label' => 'Everyday', 'tagline' => 'Light enough to forget you are wearing it', 'link' => null, 'image' => null],
        ],

        // "Shopping for someone?" — budget bands that link straight into the
        // shop's existing price filter. Amounts only; the labels are formatted
        // with the store's own currency so this travels to other installs.
        'show_gift_finder' => true,
        'gift_finder_title' => 'Shopping for someone?',
        'gift_budgets' => [
            ['min' => null, 'max' => 1000],
            ['min' => 1000, 'max' => 2500],
            ['min' => 2500, 'max' => null],
        ],

        // "Deals of the Day" — a carousel built from the live offers under
        // Admin → Offers. deals_ends_at is an optional deadline: while it is set
        // the section shows a countdown, and it hides itself once it passes.
        'show_deals' => true,
        'deals_title' => 'Deals of the Day',
        'deals_subtitle' => null,
        'deals_ends_at' => null,

        // "Our promise" editorial brand band (Couture template)
        'show_promise' => true,
        'promise_eyebrow' => 'Our promise',
        'promise_title' => 'Crafted to be treasured',
        // Its own copy, deliberately NOT the hero subtitle: the band used to
        // fall back to it and the homepage said the same sentence twice.
        'promise_text' => 'Every piece is checked by hand before it ships, delivered anywhere in Bangladesh by Steadfast, and paid for only when it reaches your door.',
        'promise_image' => null,                // falls back to the newest product photo

        // Trust badges (bottom strip)
        // The first one is empty since 27 Dec 2026 (it said "Cash on
        // Delivery"); a badge without a title is left out of the row.
        'badge1_title' => null,
        'badge1_text' => null,
        'badge2_title' => 'Nationwide Shipping',
        'badge2_text' => 'Delivered via Steadfast',
        'badge3_title' => 'Quality Assured',
        'badge3_text' => 'Handpicked pieces',

        // ── Homepage builder (2026-10-24) ───────────────────────────────────
        // Everything the React homepage prints, editable from Admin →
        // Appearance → Homepage. The words below are what the page said when
        // they were hardcoded, so an untouched store looks exactly the same.

        // Section order: tokens from 'sections' below, plus "block:<id>" for
        // each custom section. Empty = the order 'sections' is written in,
        // with custom sections at the end.
        'section_order' => [],

        // Hero
        'hero_finder_label' => 'Shopping for someone?',
        'hero_slide_seconds' => '6.5',          // how long an image slide stays up
        // What the hero band shows (owner, 2026-12-05): product cards (picture,
        // name, price, real rating) or the picture/video slides above.
        // hero_source: auto (best sellers) | tag | category | collection | products.
        'hero_mode' => 'products',
        'hero_source' => 'auto',
        'hero_limit' => '12',                   // at most 15
        'hero_tag' => null,
        'hero_collection_id' => null,
        'hero_category_id' => null,
        'hero_product_ids' => [],

        // Small labels above each section heading, and the "view all" links.
        'categories_eyebrow' => 'Explore',
        'categories_link_label' => 'View all',
        'categories_link' => null,              // defaults to the Shop page
        'picked_for_you_eyebrow' => 'Chosen for you',
        'occasions_eyebrow' => 'For every moment',
        'deals_eyebrow' => 'Today only',
        'show_membership' => true,
        'show_spin_wheel' => true,
        'recently_viewed_eyebrow' => 'Pick up where you left off',
        'gift_finder_eyebrow' => 'Gift finder',
        'gifting_steps_eyebrow' => 'Gifting, made effortless',
        'gifting_steps_title' => 'Send it straight to them — we handle the rest',

        // Product sections. source: auto | products | collection | category.
        // "auto" is what each section always did: products ticked Featured,
        // best sellers by sales, newest first.
        'best_selling_eyebrow' => 'Most loved',
        'best_selling_link_label' => 'All best sellers',
        'best_selling_link' => null,            // defaults to /best-sellers
        'best_source' => 'auto',
        'best_limit' => '8',
        'best_collection_id' => null,
        'best_category_id' => null,
        'best_product_ids' => [],

        // Collection spotlight (2026-11-27): a dark, cinematic band — a
        // looping video beside a headline, a row of spec figures and a
        // button — with the collection's own products underneath. Off until
        // the owner switches it on; it also hides with neither a video nor
        // products to show.
        'show_spotlight' => false,
        'spotlight_eyebrow' => 'New · The Moissanite Edit',
        'spotlight_title' => 'Brilliance, forever.',
        'spotlight_highlight' => 'forever.',
        'spotlight_text' => 'Lab-grown moissanite, D colour and VVS1 clear, hand-set in 925 sterling silver — more fire than a diamond, and it never goes dull. Every piece arrives with its GRA certificate.',
        'spotlight_cta_text' => 'Shop the edit',
        'spotlight_cta_link' => null,           // defaults to the shop
        'spotlight_from_label' => 'From',       // "From ৳1,890", from the lowest price shown
        'spotlight_video' => null,              // storage path or URL of an MP4
        'spotlight_image' => null,              // poster / picture when there is no video
        'spotlight_sound' => true,              // show a sound button on the video
        'spotlight_stats' => [
            ['value' => 'D', 'label' => 'Colour grade'],
            ['value' => 'VVS1', 'label' => 'Clarity'],
            ['value' => 'GRA', 'label' => 'Certified'],
            ['value' => '925', 'label' => 'Silver'],
        ],
        'spotlight_rail_title' => 'Shop the edit',
        'spotlight_source' => 'collection',
        'spotlight_limit' => '8',
        'spotlight_collection_id' => null,
        'spotlight_category_id' => null,
        'spotlight_product_ids' => [],

        'new_arrivals_eyebrow' => 'Just in',
        'new_arrivals_link_label' => "See what's new",
        'new_arrivals_link' => null,            // defaults to the shop, newest first
        'new_source' => 'auto',
        'new_limit' => '8',
        'new_collection_id' => null,
        'new_category_id' => null,
        'new_product_ids' => [],

        'show_featured' => true,
        'featured_eyebrow' => 'Curated',
        'featured_subtitle' => 'Our most-loved pieces, chosen for the season.',
        'featured_link_label' => 'Shop all jewelry',
        'featured_link' => null,                // defaults to the Shop page
        'featured_source' => 'auto',
        'featured_limit' => '7',
        'featured_collection_id' => null,
        'featured_category_id' => null,
        'featured_product_ids' => [],
        // The large tile. first = the section's first product; product = a
        // chosen one; custom = your own image and words; none = no large tile.
        'featured_lead_mode' => 'first',
        'featured_lead_product_id' => null,
        'featured_lead_image' => null,
        'featured_lead_eyebrow' => 'The piece of the season',
        'featured_lead_heading' => null,        // custom tile heading
        'featured_lead_text' => null,           // custom tile line under the heading
        'featured_lead_button' => 'Discover',
        'featured_lead_link' => null,           // custom tile link (defaults to the Shop page)

        // "Customer love" reviews band. Ticked reviews show in that order;
        // with none ticked, the newest 5-star reviews that have words.
        'show_reviews_band' => true,
        'reviews_eyebrow' => 'Customer love',
        'reviews_title' => "What they're saying",
        'reviews_caption' => 'From customers across Bangladesh',
        'reviews_ids' => [],
    ],

    // The built-in homepage sections, in their default order. `toggle` is the
    // home_content key that switches each one on and off. The hero is not
    // listed: it always opens the page.
    'sections' => [
        'ribbon' => ['label' => 'Reassurance ticker', 'toggle' => 'show_feature_strip', 'hint' => 'The slow-moving strip of trust points under the hero.'],
        'spotlight' => ['label' => 'Collection spotlight', 'toggle' => 'show_spotlight', 'hint' => 'A dark, cinematic band: a looping video, a big headline, spec figures and a button, with the collection’s products under it.'],
        'categories' => ['label' => 'Categories', 'toggle' => 'show_categories', 'hint' => 'Tall picture tiles, one per category.'],
        'collection_edit' => ['label' => 'Collection edit (The Earring Edit)', 'toggle' => 'show_collection_edit', 'hint' => 'A bento of picture tiles, one per chosen collection, each with its description and piece count.'],
        'picked' => ['label' => 'Picked for you', 'toggle' => 'show_picked_for_you', 'hint' => 'Each visitor sees their own picks. Hides itself until there is enough to show.'],
        'occasions' => ['label' => 'Shop by occasion', 'toggle' => 'show_occasions', 'hint' => 'A list of occasions; on a computer, hovering one shows its photo.'],
        'deals' => ['label' => 'Deals of the Day', 'toggle' => 'show_deals', 'hint' => 'One card per running offer under Offers. Hides itself when none are running.'],
        'spin_wheel' => ['label' => 'Spin & win', 'toggle' => 'show_spin_wheel', 'hint' => 'A band inviting visitors to spin the wheel. The slices and prizes live in Offers → Spin & win wheel; it hides itself while the wheel is off.'],
        'membership' => ['label' => 'Membership', 'toggle' => 'show_membership', 'hint' => 'What joining is worth. Its numbers come from the membership settings.'],
        'best' => ['label' => 'Best sellers', 'toggle' => 'show_best_selling', 'hint' => 'A grid of products.'],
        'recent' => ['label' => 'Recently viewed', 'toggle' => 'show_recently_viewed', 'hint' => 'Each visitor sees what they looked at. Hides itself until there are two.'],
        'gift_finder' => ['label' => 'Gift finder', 'toggle' => 'show_gift_finder', 'hint' => 'Occasion chips and budget buttons on a dark panel.'],
        'featured' => ['label' => 'Featured', 'toggle' => 'show_featured', 'hint' => 'One large tile beside a grid of products.'],
        'gifting_steps' => ['label' => 'How gifting works', 'toggle' => 'show_gifting_steps', 'hint' => 'Numbered steps.'],
        'reviews' => ['label' => 'Customer reviews', 'toggle' => 'show_reviews_band', 'hint' => 'Review cards with the average score.'],
        'promise' => ['label' => 'Our promise', 'toggle' => 'show_promise', 'hint' => 'A photo beside your promise and three short points.'],
        'new' => ['label' => 'New arrivals', 'toggle' => 'show_new_arrivals', 'hint' => 'A swipeable row of products.'],
    ],
];
