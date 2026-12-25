<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Category;

/**
 * Addresses from the WordPress shop that stood on noychoy.com before this one.
 *
 * Google still asks for them (Search Console, Dec 2026: most of its 92 "not
 * found" pages), so each goes to the category that sells the same thing now.
 * One with no match stays a plain 404: Google treats a redirect to an unrelated
 * page as an error, and a removed product has no page of its own to go to.
 */
class OldShopController extends Controller
{
    /**
     * The category's slug here, by what the old address contains. First match
     * wins, so "earring" comes before "ring" and a narrow name before a broad one.
     */
    private const CATEGORIES = [
        'earring' => 'earrings',
        '925-silver' => '925-silver-ring',
        'gemstone' => 'gemstone-rings',
        'fashion-ring' => 'fashion-ring',
        'ring' => 'rings',
        'premium-necklace' => 'premium-statement-necklace',
        'necklace' => 'necklace',
        'premium-bracelet' => 'premium-statement-bracelet',
        'bracelet' => 'bracelet',
    ];

    public function category(string $path = '')
    {
        $path = strtolower($path);

        // Men's jewellery and watches are not sold here any more.
        abort_if(preg_match('#(^|[/-])mens([/-]|$)|watches#', $path) === 1, 404);

        foreach (self::CATEGORIES as $word => $slug) {
            if (str_contains($path, $word)) {
                abort_unless(Category::active()->where('slug', $slug)->exists(), 404);

                return redirect()->route('category.show', $slug, 301);
            }
        }

        // The old top levels: /product-category/womens, /item, /womens.
        abort_unless(in_array(trim($path, '/'), ['', 'womens', 'item'], true), 404);

        return redirect()->route('shop', [], 301);
    }
}
