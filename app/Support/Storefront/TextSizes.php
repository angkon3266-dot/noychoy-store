<?php

namespace App\Support\Storefront;

use App\Models\Setting;

/**
 * How big the shop's words are (owner, 27 Dec 2026: "add option to control the
 * site wise font size including product page, shop page, everywhere and make
 * sure I have the option to choose font separately for each page and also have
 * option to apply in a way that the font auto adjusts to the mobile size").
 *
 * Admin → Online store → Text size. Every size is a percentage of what the
 * design ships with, once for phones and once for computers:
 *
 *   whole site  ×  the page she is on  ×  the thing itself (Buy now, a title…)
 *
 * It works because the build rewrites every `font-size` in app.css to
 * `calc(<size> * var(--nc-fs, 1))` (vite.config.js: scalableText), so one
 * custom property scales text that was written in px, rem or a Tailwind class
 * alike. css() below only moves that property around: on :root, on the page's
 * <main data-fs-page>, and on the named elements. With nothing changed it
 * prints nothing, and every calc() falls back to 1.
 *
 * "Fit to the phone's width" nudges the whole lot down on a narrow phone and up
 * on a wide one, in steps, with no script and so no jump after the page paints.
 */
final class TextSizes
{
    public const KEY = 'text_sizes';

    public const MIN = 70;

    public const MAX = 160;

    /** Below this the layout is the phone's (Tailwind's md). */
    private const PHONE_MAX = 767;

    /** Page groups: what <main data-fs-page> says, by Inertia component. */
    public const PAGES = [
        'home' => ['Homepage', 'The first page of the shop.'],
        'shop' => ['Shop, category and collection pages', 'The product grids, search results, Discover and the wishlist.'],
        'product' => ['Product page', 'One piece: photos, title, price, details and reviews.'],
        'cart' => ['Cart page', 'The full cart page.'],
        'checkout' => ['Checkout', 'The order form.'],
        'thanks' => ['Thank-you page', 'What she sees after placing an order.'],
        'other' => ['Every other page', 'Account, order tracking, guides, policies, contact and landing pages.'],
        'chrome' => ['Menu, bars and pop-ups', 'The top menu, the bottom bar on phones, the cart drawer and the quick-buy pop-up.'],
    ];

    /** Inertia component → page group. Anything not listed is "other". */
    public const COMPONENT_PAGES = [
        'Home' => 'home',
        'Catalog' => 'shop', 'Discover' => 'shop', 'Wishlist' => 'shop',
        'Product' => 'product',
        'Cart' => 'cart',
        'Checkout' => 'checkout',
        'Confirmation' => 'thanks',
    ];

    /**
     * The named things: [label, where it is, CSS selector, px on a phone, px on
     * a computer]. The px are what the design ships with, shown beside the
     * slider so "110%" means something.
     */
    public const ELEMENTS = [
        'buy' => ['Buy now, Add to cart and Place order buttons', 'The big buttons on the product page, cart, pop-ups and checkout.', '.nc-btn', 15, 15],
        'product_title' => ['Product title', 'The name at the top of a product page.', '[data-fs="product-title"]', 26.4, 37.6],
        'product_price' => ['Product price', 'The price under the title on a product page.', '[data-fs="product-price"]', 27.2, 27.2],
        'shop_heading' => ['Category and collection heading', 'The big name at the top of a shop, category or collection page.', '[data-fs="shop-heading"]', 33.6, 57.6],
        'shop_pictures' => ['Category picture labels', 'The names under the round pictures at the top of a shop page.', '[data-fs="shop-pictures"]', 13, 13],
        'card_name' => ['Product name on cards', 'Under each photo in a grid or a row of products.', '[data-fs="card-name"]', 13.5, 13.5],
        'card_price' => ['Price on cards', 'The price under each product photo.', '[data-card-price]', 15, 15],
        'card_buttons' => ['Buttons on cards', 'Add to cart and Buy now under each product photo.', '.nc-card-btn', 12.5, 12.5],
        'headings' => ['Section headings', 'Every other large heading on a page.', ':where(main) :where(h1, h2, .display):not([data-fs])', null, null],
    ];

    /** How far one step of "fit to the phone's width" moves the text. */
    public const FIT = ['off' => 0.0, 'gentle' => 0.035, 'normal' => 0.06, 'strong' => 0.09];

    /** Fonts a page can be set in. "default" follows Appearance → Branding. */
    public const FONTS = [
        'default' => 'Same as the rest of the site',
        'modern' => 'Modern (Inter and Plus Jakarta Sans)',
        'classic' => 'Classic (your two brand fonts)',
    ];

    /**
     * @return array{site: array{phone:int, desktop:int}, fit: string,
     *     pages: array<string, array{phone:int, desktop:int, font:string}>,
     *     elements: array<string, array{phone:int, desktop:int}>}
     */
    public static function settings(): array
    {
        $saved = Setting::get(self::KEY, []);

        return self::clean(is_array($saved) ? $saved : []);
    }

    /** Whatever was posted or stored, as a complete and safe set. */
    public static function clean(array $raw): array
    {
        $pair = fn ($row) => [
            'phone' => self::percent($row['phone'] ?? null),
            'desktop' => self::percent($row['desktop'] ?? null),
        ];

        $out = [
            'site' => $pair($raw['site'] ?? []),
            'fit' => array_key_exists($raw['fit'] ?? '', self::FIT) ? $raw['fit'] : 'off',
            'pages' => [],
            'elements' => [],
        ];
        foreach (array_keys(self::PAGES) as $key) {
            $row = $raw['pages'][$key] ?? [];
            $font = $row['font'] ?? 'default';
            $out['pages'][$key] = $pair($row) + ['font' => array_key_exists($font, self::FONTS) ? $font : 'default'];
        }
        foreach (array_keys(self::ELEMENTS) as $key) {
            $out['elements'][$key] = $pair($raw['elements'][$key] ?? []);
        }

        return $out;
    }

    /** The page group a React page belongs to. */
    public static function page(?string $component): string
    {
        return self::COMPONENT_PAGES[$component ?? ''] ?? 'other';
    }

    /**
     * Which of the two font pairs each page group is set in: true for the
     * modern pair. Left on "default", the homepage keeps its own Playfair
     * design and everything else follows Appearance → "Menu and product page
     * font", as before this page existed.
     *
     * @return array<string, bool>
     */
    public static function modernFonts(): array
    {
        $siteModern = theme('storefront_font', 'modern') === 'modern';
        $out = [];
        foreach (self::settings()['pages'] as $key => $row) {
            $out[$key] = match ($row['font']) {
                'modern' => true,
                'classic' => false,
                default => $key === 'home' ? false : $siteModern,
            };
        }

        return $out;
    }

    /** The rules for the page's <head>. Empty while every size is 100%. */
    public static function css(): string
    {
        $s = self::settings();
        $phone = '@media (max-width:'.self::PHONE_MAX.'px)';
        $css = [];

        // Whole site, and the phone-width steps on top of it.
        $step = self::FIT[$s['fit']];
        if ($s['site']['desktop'] !== 100 || $s['site']['phone'] !== 100 || $step > 0) {
            $base = $s['site']['phone'] / 100;
            $css[] = ':root{--nc-dev:'.self::num($s['site']['desktop'] / 100).';--nc-p:var(--nc-dev);--nc-fs:var(--nc-p)}';
            $css[] = $phone.'{:root{--nc-dev:'.self::num($base).'}}';
            if ($step > 0) {
                // 375–409px is the phone the design was drawn on.
                $css[] = '@media (max-width:339px){:root{--nc-dev:'.self::num($base * (1 - 2 * $step)).'}}';
                $css[] = '@media (min-width:340px) and (max-width:374px){:root{--nc-dev:'.self::num($base * (1 - $step)).'}}';
                $css[] = '@media (min-width:410px) and (max-width:'.self::PHONE_MAX.'px){:root{--nc-dev:'.self::num($base * (1 + $step)).'}}';
            }
        }

        foreach ($s['pages'] as $key => $row) {
            if ($row['desktop'] === 100 && $row['phone'] === 100) {
                continue;
            }
            $sel = '[data-fs-page="'.$key.'"]';
            $css[] = $sel.'{--nc-p:calc(var(--nc-dev,1)*'.self::num($row['desktop'] / 100).');--nc-fs:var(--nc-p)}';
            if ($row['phone'] !== $row['desktop']) {
                $css[] = $phone.'{'.$sel.'{--nc-p:calc(var(--nc-dev,1)*'.self::num($row['phone'] / 100).')}}';
            }
        }

        foreach ($s['elements'] as $key => $row) {
            if ($row['desktop'] === 100 && $row['phone'] === 100) {
                continue;
            }
            $sel = self::ELEMENTS[$key][2];
            $css[] = $sel.'{--nc-fs:calc(var(--nc-p,1)*'.self::num($row['desktop'] / 100).')}';
            if ($row['phone'] !== $row['desktop']) {
                $css[] = $phone.'{'.$sel.'{--nc-fs:calc(var(--nc-p,1)*'.self::num($row['phone'] / 100).')}}';
            }
        }

        return implode('', $css);
    }

    private static function percent(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN, min(self::MAX, (int) round((float) $value))) : 100;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
    }
}
