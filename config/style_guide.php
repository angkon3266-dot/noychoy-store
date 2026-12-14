<?php

/*
|--------------------------------------------------------------------------
| "How to style it" — the styling notes on every product page
|--------------------------------------------------------------------------
|
| Owner, 2026-12-14: "Replace 'What it is made of' with how you can style
| with it … can you research and make this and implement?"
|
| Nothing is written per product. App\Support\Storefront\StyleGuide reads a
| piece's name, categories and Details, works out
|
|   - what kind of piece it is   (`types`, first match wins, then `categories`)
|   - the colour of its stones   (`colours`, first match wins, else `families`)
|   - its metal tone             (`tones`, from Finish / Metal)
|   - where it is worn           (`occasions`, the type's default, or "bridal"
|                                 when the name says so)
|
| and shows four short notes: Wear it with · Pair it with · Colours · Where to
| wear it. A new product gets its notes the moment it is named and filed.
|
| Every line here is a rule that jewellery houses' own style guides agree on
| (Blue Nile, Brilliant Earth, Tanishq / Mia, Harrods, Swarovski, Libas, The
| Knot — researched 2026-12-14). Points the guides disagree on were left out
| on purpose: which necklace a boat or crew neck takes, whether rose gold
| suits every skin tone, which side of a watch a bracelet sits. Keep it that
| way: say only what a stylist would not argue with.
|
| `match` values are regular expressions (case-insensitive) tested against
| the product NAME for types and name + colours for colours.
|
*/

return [
    'heading' => 'How to style it',

    'titles' => [
        'wear' => ['icon' => 'user', 'title' => 'Wear it with'],
        'pair' => ['icon' => 'diamond', 'title' => 'Pair it with'],
        'colour' => ['icon' => 'sparkle', 'title' => 'Colours'],
        'occasion' => ['icon' => 'calendar', 'title' => 'Where to wear it'],
    ],

    /*
    | Order matters: the first type whose `match` fits the name wins. Rings
    | come before sets ("Cluster Ring Set" is a ring), sets before earrings
    | ("Necklace and Earrings Set" is a set), bracelets before drops ("Crystal
    | Drop Bracelet" is a bracelet), studs before statement earrings.
    */
    'types' => [
        'mens_bracelet' => [
            'match' => '\bmen\'?s\b.*\bbracelet|\bbracelet\b.*\bmen\'?s\b',
            'occasion' => 'everyday',
            'wear' => 'Leather and beads read casual; a slim metal chain dresses up. For formal wear keep to one slim, discreet piece.',
            'pair' => 'The usual place is the wrist opposite your watch. One or two bracelets with a watch is plenty, and metal against a metal watch scratches both.',
        ],
        'anklet' => [
            'match' => '\b(anklets?|payal|nupur)\b',
            'occasion' => 'everyday',
            'wear' => 'An anklet needs a visible ankle: a cropped or rolled hem, a saree or salwar that clears it, and open sandals, heels or flats.',
            'pair' => 'Match its weight to the fabric: a fine chain with cotton and everyday wear, a fuller one with silk and party wear. Either ankle is fine.',
        ],
        'bangle' => [
            'match' => '\b(bangles?|churi|kada)\b',
            'occasion' => 'party',
            'wear' => 'Bangles want a bare wrist: short or three-quarter sleeves, or push a long sleeve up a little.',
            'pair' => 'Wear one alone for a clean look, or stack several and mix thick with thin. Keep the other wrist quieter so one side leads.',
        ],
        'ring_statement' => [
            'match' => '^(?!.*\b(engagement|wedding|promise)\b).*\b(cocktail|statement|cluster)\b.*\brings?\b',
            'occasion' => 'party',
            'wear' => 'One statement ring at a time. By convention a cocktail ring goes on the right hand, clear of a wedding band, but any finger it fits is fine.',
            'pair' => 'Pair it with slim bands, never another wide ring, and keep the bracelets on that hand minimal.',
        ],
        'ring' => [
            'match' => '\brings?\b',
            'occasion' => 'everyday',
            'wear' => 'Wear it alone, or stack it with thin bands on the same finger or spread across both hands.',
            'pair' => 'Let one ring on each hand lead and keep the others slim. Engagement and wedding rings traditionally go on the left ring finger; that is a custom, not a rule.',
        ],
        'set' => [
            'match' => '\b(sets?|ensemble)\b',
            'occasion' => 'bridal',
            'wear' => 'A full set needs room: a deep or wide blouse or dress neckline shows the necklace best. Over a high or heavily worked neckline, wear the earrings on their own.',
            'pair' => 'The set is already matched, so add very little: a slim bangle or a single ring. For a lighter look, wear the necklace with small studs, or the earrings alone.',
        ],
        'pendant' => [
            'match' => '\b(pendants?|lockets?)\b',
            'occasion' => 'everyday',
            'wear' => 'A fine chain like this sits between the base of the neck and the collarbone. A V-neck is the classic match, because the pendant echoes the V; a scoop neck works too. With a collared shirt, wear it inside the open collar.',
            'pair' => 'Layer it with one or two more chains, each about 5 cm (2 in) longer than the last, three at most. Studs or small drops finish the look without competing.',
        ],
        'choker' => [
            'match' => '\bchokers?\b',
            'occasion' => 'party',
            'wear' => 'A choker sits on the neck itself, so a deep or wide-open neckline frames it best. Leave it off over a high or heavily embellished neck.',
            'pair' => 'Heavy at the neck, light at the ear: wear it with studs or small drops and let it lead.',
        ],
        'necklace' => [
            'match' => '\b(necklaces?|mala|haar)\b',
            'occasion' => 'party',
            'wear' => 'A statement necklace wants an open neckline with room for it: deep, wide or round. Leave it off over a high or heavily embellished neck and let your earrings lead instead.',
            'pair' => 'Heavy at the neck, light at the ear: wear it with studs or small drops and let it lead.',
        ],
        'tennis' => [
            'match' => '\btennis\b',
            'occasion' => 'party',
            'wear' => 'A tennis bracelet works alone for every day and dresses up for the evening. Short or three-quarter sleeves show it; push a long sleeve up a little.',
            'pair' => 'Stack it with a fine chain bracelet, or wear it with a watch: keep the bracelet slimmer than the watch, or put it on the other wrist.',
        ],
        'bracelet' => [
            'match' => '\bbracelets?\b',
            'occasion' => 'party',
            'wear' => 'Short or three-quarter sleeves show a bracelet best; with long sleeves, push the cuff up a little.',
            'pair' => 'Mix thick with thin and let one wrist be the focal point. With a watch, keep the bracelet slimmer than the watch or wear it on the other wrist.',
        ],
        'stud' => [
            'match' => '\bstuds?\b',
            'occasion' => 'everyday',
            'wear' => 'Studs go with everything you own, from an office kurti to a party saree, and they are the earring for a high or embellished neckline.',
            'pair' => 'They are the right partner for a statement necklace or choker: heavy at the neck, light at the ear. With more than one piercing, keep the largest stud in the lobe and go smaller as you go up.',
        ],
        'hoop' => [
            'match' => '\b(hoops?|huggies?)\b',
            'occasion' => 'everyday',
            'wear' => 'Small hoops are an everyday and office size; a larger hoop reads as an evening piece. Lighter hoops are the comfortable ones for a long day.',
            'pair' => 'Hoops layer easily with a fine chain or pendant. With a large pair, keep the necklace light so the two do not compete.',
        ],
        'drop' => [
            'match' => '\b(drops?|dangles?|cascade|chandeliers?|tassels?|jhumkas?|chandbali|statement)\b',
            'occasion' => 'party',
            'wear' => 'Wear your hair up or tucked behind the ear so they are seen; loose hair hides them. They look best with an open neckline, and over a high neck they stand in for a necklace.',
            'pair' => 'Make them the one focal point: skip the necklace, or keep it to a very fine, short chain.',
        ],
        'earring' => [
            'match' => '\b(earrings?|dul)\b',
            'occasion' => 'party',
            'wear' => 'Tuck your hair behind the ear or wear it up so they are seen. They suit an open neckline, and over a high neck they can stand in for a necklace.',
            'pair' => 'Decide which piece leads. If these are the bold piece, skip the necklace or keep to a fine chain; under a statement necklace, a smaller pair is the better choice.',
        ],
    ],

    /*
    | For a name that says nothing about the kind of piece ("Pearl Blossom
    | Bridal Elegance"): the category slug decides. First match wins.
    */
    'categories' => [
        'earring' => 'earring',
        'anklet' => 'anklet',
        'bangle' => 'bangle',
        'bracelet' => 'bracelet',
        'necklace' => 'necklace',
        'ring' => 'ring',
    ],

    /*
    | Stone colour, matched against each of the product's colours (or its name
    | when it has none). "Rose" only
    | counts when it is not "Rose Gold". First match wins, so a piece with
    | several colours in its name is caught by `multi` first.
    */
    'colours' => [
        'multi' => [
            'match' => '\b(prismatic|multi(colou?r(ed)?)?|rainbow|navaratna)\b',
            'text' => 'With several colours in one piece, a plain, neutral outfit lets it do the talking.',
        ],
        'blue' => [
            'match' => '\b(turquoise|azure|blue|oceanic|sapphire|aqua(marine)?|teal|navy)\b',
            'text' => 'Let the blue lead on a neutral outfit: white, ivory, black or grey. For contrast wear it with yellow, orange or earth tones; for a tonal look, a blue a shade lighter or darker than the stone.',
        ],
        'red' => [
            'match' => '\b(crimson|ruby|red|maroon|scarlet|garnet)\b',
            'text' => 'Red stones are strongest on neutrals: black, white or ivory. For a tonal look choose a red a shade lighter or darker than the stone, not an exact match.',
        ],
        'green' => [
            'match' => '\b(emerald|green|olive|verdant|moss|jade|peridot)\b',
            'text' => 'Green stones stand out on white, ivory, black and camel. Avoid very dark, close colours such as navy, where the stone gets lost; a green a shade lighter or darker gives a tonal look.',
        ],
        'purple' => [
            'match' => '\b(purple|amethyst|violet|lilac|lavender)\b',
            'text' => 'Purple stones stand out on neutrals: white, ivory, grey or black. Yellow is the contrast colour; lilac and plum give a tonal look.',
        ],
        'yellow' => [
            'match' => '\b(yellow|citrine|champagne|amber|topaz)\b',
            'text' => 'Yellow stones glow on white, ivory, black and grey. For contrast pair them with purple or blue; for a tonal look stay a shade lighter or darker than the stone.',
        ],
        'pink' => [
            'match' => '\b(pink|blush|magenta|fuchsia|rose(?! gold))\b',
            'text' => 'A coloured stone is safest on a neutral outfit: white, ivory, grey or black. For a tonal look wear pink a shade lighter or darker than the stone, not an exact match.',
        ],
    ],

    /*
    | The product's own Colours field is read first ("Pink", "Blue", "Silver").
    | These words in it are metal tones or neutrals, not stone colours. A colour
    | no rule above knows (orange, brown…) gets `colour_default`.
    */
    'colour_ignore' => '^(gold(en)?|silver|rose( gold)?|white|black|clear|ivory|cream|gr[ae]y|gunmetal|platinum|rhodium|transparent|pearl)$',
    'colour_default' => 'A coloured stone is safest on a neutral outfit: white, ivory, grey or black. For a tonal look, wear its colour a shade lighter or darker, not an exact match.',

    /* No colour in the name: what the Stone line says. First match wins. */
    'families' => [
        'pearl' => [
            'match' => 'pearl',
            'text' => 'Pearls go with every colour and stand out most on dark or solid outfits. They move easily from a shirt or blazer by day to evening wear at night.',
        ],
        'neutral' => [
            'match' => 'moonstone|opal|mother of pearl|quartz|agate',
            'text' => 'A soft, pale stone like this sits easily beside any colour, and shows best on a plain outfit.',
        ],
        'clear' => [
            'match' => 'moissanite|zircon|\bcz\b|crystal|diamond',
            'text' => 'Clear stones carry no colour of their own, so they go with every outfit. They show brightest against black and dark, solid colours.',
        ],
    ],

    /* Metal tone, from Finish then Metal. Added to the Colours note. First match wins. */
    'tones' => [
        'rose' => [
            'match' => 'rose gold',
            'text' => 'Rose gold mixes well with other metals: let one tone lead and repeat the second at least once.',
        ],
        'gold' => [
            'match' => 'gold',
            'text' => 'The gold tone suits warm skin undertones and sits naturally with warm colours.',
        ],
        'silver' => [
            'match' => 'rhodium|platinum|palladium|silver|925|white',
            'text' => 'The silver tone suits cool skin undertones and stands out on black, grey, white and cool colours.',
        ],
    ],

    /*
    | A type's default occasion is overridden by "bridal" when the name of an
    | earring, necklace or set says bridal / wedding / bride.
    */
    'bridal_match' => '\b(bridal|bride|wedding)\b',
    'bridal_types' => ['set', 'necklace', 'choker', 'drop', 'earring'],

    /*
    |--------------------------------------------------------------------------
    | The visuals (owner, 2026-12-14: "on how to style — can add some visuals?")
    |--------------------------------------------------------------------------
    | Each note carries a small drawing (resources/js/Shared/StyleArt.jsx),
    | drawn in the piece's own metal tone and stone colours, and the Colours
    | note shows the outfit colours its text names as swatches.
    |
    | `palettes` is keyed like `colours` and `families` above, plus `default`
    | for a colour no rule knows. `stone` is the colour the drawing's stones
    | take; `swatches` are the outfit colours, in the order the text gives
    | them. Keep the swatches to colours the text actually names.
    */
    'palettes' => [
        'multi' => ['stone' => '#C2577E', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Grey' => '#A5A9B0', 'Black' => '#1C1C1E']],
        'blue' => ['stone' => '#3F7FBF', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Black' => '#1C1C1E', 'Grey' => '#A5A9B0', 'Yellow' => '#E2B93B', 'Orange' => '#D27A3C']],
        'red' => ['stone' => '#B3202F', 'swatches' => ['Black' => '#1C1C1E', 'White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Soft red' => '#D9646E']],
        'green' => ['stone' => '#1F7A54', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Black' => '#1C1C1E', 'Camel' => '#C19A6B', 'Sage' => '#9DBF9E']],
        'purple' => ['stone' => '#7B4FA3', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Grey' => '#A5A9B0', 'Black' => '#1C1C1E', 'Yellow' => '#E2B93B', 'Lilac' => '#C9B6E4']],
        'yellow' => ['stone' => '#E0B93B', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Black' => '#1C1C1E', 'Grey' => '#A5A9B0', 'Purple' => '#6F4A9A', 'Blue' => '#3D6FB0']],
        'pink' => ['stone' => '#E08AA8', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Grey' => '#A5A9B0', 'Black' => '#1C1C1E', 'Blush' => '#F3C9D3']],
        'default' => ['stone' => '#C9A14A', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Grey' => '#A5A9B0', 'Black' => '#1C1C1E']],
        'pearl' => ['stone' => '#F4EEE1', 'swatches' => ['Black' => '#1C1C1E', 'Navy' => '#1F2A44', 'Maroon' => '#6E1F2B', 'Emerald' => '#1F6F54']],
        'neutral' => ['stone' => '#E7E4F2', 'swatches' => ['White' => '#FFFFFF', 'Ivory' => '#F3ECDD', 'Grey' => '#A5A9B0', 'Black' => '#1C1C1E']],
        'clear' => ['stone' => '#EEF4F8', 'swatches' => ['Black' => '#1C1C1E', 'Navy' => '#1F2A44', 'Maroon' => '#6E1F2B', 'Emerald' => '#1F6F54']],
    ],

    /* The metal the drawing's settings and chains take, keyed like `tones`. */
    'tone_hex' => ['rose' => '#C98F7A', 'gold' => '#B8902F', 'silver' => '#8E97A1'],

    'occasions' => [
        'everyday' => 'Easy for every day and the office, with a kurti, a cotton saree or a shirt. For an evening out, add one bolder piece beside it.',
        'party' => 'Made for evenings: parties, dinners, dawats and festive days. On a plain saree, kameez or dress it can be as bold as you like; with heavy embroidery or zari, let it be the one statement piece.',
        'bridal' => 'For weddings and big festive days, with a silk or heavily worked saree or lehenga. As a guest, choose heavy at the neck or heavy at the ear, not both.',
    ],
];
