<?php

/*
|--------------------------------------------------------------------------
| Collection filters — how product details turn into shopper filters
|--------------------------------------------------------------------------
|
| A collection can carry its own filter sidebar (Products → Collections →
| edit → "Shopper filters"; App\Services\CollectionFilters). The values come
| straight from what the products carry: their Details (Stone, Metal,
| Finish…), their variation options (Size…), colours, categories and price.
|
| Details are written by hand, so the same thing arrives several ways. The
| engine already splits combined values ("Cubic Zirconia & Pearl" offers both
| Cubic Zirconia and Pearl), drops the bracketed spec ("Moissanite (D colour,
| VVS1)" is Moissanite) and merges spellings that differ only in case. The
| lists below handle what that cannot.
|
*/

return [

    // Detail values that mean the same thing, per detail label. Matched
    // without regard to case; the right-hand side is what the shopper sees.
    'value_aliases' => [
        'Metal' => [
            '925 Silver' => '925 Sterling Silver',
            'Sterling Silver' => '925 Sterling Silver',
        ],
        'Finish' => [
            'Antique Gold' => 'Antique Gold Plated',
        ],
    ],

    // Variation option names typed differently on different products.
    'option_aliases' => [
        'Szie' => 'Size',
        'Color' => 'Colour',
    ],

    // Details that start switched on when a collection is first given its own
    // filters. Everything else the products carry is listed, switched off.
    'default_on_details' => ['Metal', 'Stone', 'Finish', 'Material', 'Plating'],

    // Variation options that start switched on.
    'default_on_options' => ['Size'],

    // Price bands a new set of filters starts with (taka, inclusive; null =
    // no upper limit). The owner edits them per collection.
    'default_price_ranges' => [[0, 999], [1000, 1499], [1500, 2999], [3000, null]],
];
