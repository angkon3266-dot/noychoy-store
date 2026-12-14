<?php

/*
|--------------------------------------------------------------------------
| "Know your piece" — plain-language notes on the materials we sell
|--------------------------------------------------------------------------
|
| The product page turns each line of a product's Details (Stone, Finish,
| Metal…) into a tile; a tile whose value matches an entry here opens a short
| explainer (App\Support\Storefront\PieceGuide, resources/js/Shared/PieceGuide.jsx).
|
| `match` is a case-insensitive regular expression tested against the spec's
| value. Entries are tried in order and every match is shown, so
| "Cubic Zirconia & Pearl" opens both notes.
|
| Keep every line a fact a shopper could check: what the material is, why
| jewellers use it, and what looking after it honestly involves. `hardness`
| is the Mohs figure and draws the stone on the scale beside diamond and
| glass; leave it out for metals and finishes.
|
*/

return [
    'entries' => [
        'moissanite' => [
            'match' => 'moissanite',
            'title' => 'Moissanite',
            'kicker' => 'The stone that out-sparkles diamond',
            'summary' => 'A lab-grown gemstone made of silicon carbide. It is the closest thing to a diamond that is not one, and it throws more rainbow fire than a diamond does.',
            'points' => [
                'Second only to diamond in hardness, so it stays bright and unscratched through daily wear.',
                'Bends light more than diamond, which is where the extra flashes of colour come from.',
                'D colour is the top, completely colourless grade. VVS1 clarity means any marks inside are so small they are very hard to find even under a jeweller\'s 10x lens.',
                'Each stone comes with its GRA card recording the size, colour and clarity.',
            ],
            'care' => 'Wipe with a soft cloth after wearing. Soap film and lotion dull the sparkle, and a rinse in warm soapy water brings it straight back.',
            'hardness' => 9.25,
        ],
        'cz' => [
            // The catalogue writes these stones both ways; "zircon" here is
            // the trade's short name for cubic zirconia.
            'match' => 'cubic zirconia|zircon|\bcz\b',
            'title' => 'Cubic Zirconia (CZ)',
            'kicker' => 'The world\'s favourite diamond look',
            'summary' => 'A crystal grown in a lab to be flawless and perfectly clear. It is cut and polished the same way a diamond is, which is why it sparkles like one at a small part of the price.',
            'points' => [
                'Flawless by design: no cloudy spots or marks inside, which natural stones almost always have.',
                'Much harder than glass or crystal, so the facets stay sharp and keep catching the light.',
                'Can be made in any colour, so the pink, blue and green stones are as bright as the clear ones.',
            ],
            'care' => 'Keep it away from perfume, lotion and soap, which leave a film that dulls it. A soft cloth after wearing keeps it bright.',
            'hardness' => 8.5,
        ],
        'moonstone' => [
            'match' => 'moonstone',
            'title' => 'Moonstone',
            'kicker' => 'A natural stone with a glow inside',
            'summary' => 'A natural gemstone known for the soft blue-white light that moves across it as you turn your hand. No two stones glow quite the same way.',
            'points' => [
                'The glow comes from thin natural layers inside the stone scattering the light.',
                'Every stone is cut from natural rock, so yours is one of a kind.',
            ],
            'care' => 'It is softer than most gems. Take it off for housework and store it apart from harder jewellery.',
            'hardness' => 6.0,
        ],
        'moss-agate' => [
            'match' => 'moss agate',
            'title' => 'Moss Agate',
            'kicker' => 'A tiny landscape in every stone',
            'summary' => 'A natural stone with green, moss-like patterns frozen inside clear crystal. Each one looks like a small garden, and no two are alike.',
            'points' => [
                'The green patterns are natural minerals, not dye or paint.',
                'Hard enough for a ring you wear every day.',
            ],
            'care' => 'Wipe with a soft damp cloth. Keep it away from harsh cleaners.',
            'hardness' => 6.75,
        ],
        'rose-quartz' => [
            'match' => 'rose quartz',
            'title' => 'Rose Quartz',
            'kicker' => 'The soft pink stone of love',
            'summary' => 'A natural pink quartz, given for centuries as a token of love. Its colour is soft and milky rather than glassy.',
            'points' => [
                'A natural stone: slight differences in shade from piece to piece are part of it.',
                'Hard enough for everyday wear.',
            ],
            'care' => 'Keep it out of strong sunlight for long periods, which can slowly fade the pink.',
            'hardness' => 7.0,
        ],
        // Shown as "Pearl" (owner, 2026-12-14: "don't mention imitation pearl,
        // just say Pearl"). The key and the wording below still say what it is:
        // a coated bead, not a farmed pearl. Not "mother of pearl", which is shell.
        'imitation-pearl' => [
            'match' => '(?<!mother of )(?<!mother-of-)pearl',
            'title' => 'Pearl',
            'kicker' => 'Pearl lustre, evenly matched',
            'summary' => 'A bead coated in layers of pearl-like lustre. It gives the look of a pearl with a perfectly even shape and colour, at a price that suits fashion jewellery.',
            'points' => [
                'Every pearl on the piece matches in size, shape and shine.',
                'A consistent look: the pearls you see in the photos are the pearls that arrive.',
            ],
            'care' => 'Put it on last, after perfume and hairspray, and wipe it with a soft cloth before putting it away.',
        ],
        'silver-925' => [
            'match' => '925|sterling',
            'title' => '925 Sterling Silver',
            'kicker' => 'Real silver, made strong enough to wear',
            'summary' => 'Sterling silver is 92.5% pure silver. The other 7.5% is added because pure silver is too soft to hold a stone safely. "925" is the international mark for it.',
            'points' => [
                'A precious metal, not a coating: it is silver all the way through.',
                'Gentle on most skin, including ears that react to cheaper metals.',
                'Can be polished and re-plated, so it lasts for years.',
            ],
            'care' => 'Silver darkens slowly in air. Store it in the pouch it came in, and a silver cloth brings back the shine.',
        ],
        'brass' => [
            'match' => 'brass',
            'title' => 'Brass',
            'kicker' => 'The solid base under the shine',
            'summary' => 'A strong metal made of copper and zinc. Jewellers use it under the plating because it holds fine detail and keeps its shape.',
            'points' => [
                'A step up from the zinc alloys used in cheaper fashion jewellery.',
                'Takes plating well, so the finish on top stays smooth and even.',
            ],
            'care' => 'Keep it dry. Water and sweat are what wear plating down fastest.',
        ],
        'rhodium' => [
            'match' => 'rhodium',
            'title' => 'Rhodium Plating',
            'kicker' => 'The finish fine jewellers put on white gold',
            'summary' => 'Rhodium is a precious metal from the platinum family, and one of the rarest on earth. A layer of it gives jewellery a bright, mirror-white shine.',
            'points' => [
                'It is the same finish used on white-gold and diamond jewellery worldwide.',
                'It does not tarnish or turn dark the way silver does.',
                'Whiter and more reflective than silver or steel, which makes the stones look brighter.',
            ],
            'care' => 'Like all plating it is a thin layer. Take it off before washing, bathing or applying perfume and it will keep its shine far longer.',
        ],
        'platinum-plated' => [
            'match' => 'platinum',
            'title' => 'Platinum Plating',
            'kicker' => 'A cool white, precious-metal finish',
            'summary' => 'A layer of platinum-family metal over the piece. It gives a cool, bright white colour that does not darken.',
            'points' => [
                'Does not tarnish or turn dark over time.',
                'A cooler, whiter tone than silver.',
            ],
            'care' => 'Take it off before washing, bathing or applying perfume so the layer lasts.',
        ],
        'gold-filled' => [
            'match' => 'gold[- ]filled',
            'title' => 'Gold Filled',
            'kicker' => 'A much thicker layer of real gold',
            'summary' => 'Gold filled means a thick layer of real gold is bonded to the metal underneath with heat and pressure. It carries many times more gold than ordinary plating.',
            'points' => [
                'The gold layer is far thicker than plating, so it lasts much longer.',
                'Real gold on the surface, so the colour is true.',
            ],
            'care' => 'Wipe with a soft cloth. Keep it away from chlorine and harsh cleaners.',
        ],
        'gold-plated' => [
            'match' => 'gold(?![- ]filled)',
            'title' => 'Gold Plating',
            'kicker' => 'A layer of real gold',
            'summary' => 'A layer of real gold is bonded over the metal underneath, so the colour you see is gold itself. 18k means the gold used is 75% pure, the warm shade used in fine jewellery.',
            'points' => [
                'The colour is real gold, not paint or lacquer.',
                'Rose gold gets its pink tone from a little copper in the gold. Antique gold is darkened slightly for a vintage look.',
            ],
            'care' => 'Plating is a thin layer. Put it on after perfume and lotion, and take it off before washing or bathing.',
        ],
    ],

    // The scale every stone is drawn against.
    'hardness_scale' => [
        ['label' => 'Diamond', 'value' => 10],
        ['label' => 'Glass', 'value' => 5.5],
    ],
];
