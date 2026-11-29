<?php

namespace App\Support;

use App\Http\Controllers\Shop\ReviewController;
use App\Models\Order;
use App\Models\Setting;

/**
 * The folded thank-you card slipped into every parcel (owner, 2026-11-29).
 *
 * Printed 4 × 3.5 inch on 300 gsm art paper, six to an A4 sheet, then folded
 * down the middle into two 2 × 3.5 inch panels:
 *
 *  - left: the website, the Facebook page, a short care line, and QR codes
 *    that open the order's review page — one per product for up to three
 *    products, or a single "review your order" code for more (three codes is
 *    all a 2-inch panel holds at the 15 mm a phone needs to read them);
 *  - right: "Dear {first name}," and a quote from the owner's own list,
 *    Bangla and English mixed, picked at random per order.
 *
 * Everything is printed by the browser, not a PHP PDF library: those break
 * Bangla conjuncts (ক্ষ, ঙ্ক, ত্র), and the browser shapes them correctly.
 */
class ThankYouCard
{
    /** Codes that fit on the left panel at a scannable size. */
    public const MAX_CODES = 3;

    /** Font families the card uses — built by Vite (see vite.config.js), never preloaded elsewhere. */
    public const FONT_ALIASES = ['great-vibes', 'cormorant-garamond', 'montserrat', 'tiro-bangla', 'galada'];

    /** Honorifics a Bangladeshi name often starts with — "Dear Md," reads wrong. */
    protected const PREFIXES = ['md', 'mohammad', 'mohammed', 'muhammad', 'mohd', 'mst', 'mosammat', 'mosammot',
        'mrs', 'mr', 'ms', 'miss', 'dr', 'sk', 'sheikh', 'syed', 'sayed', 'engr', 'prof'];

    public const DEFAULT_QUOTES = [
        "ছোট্ট একটা উপহার, অনেকখানি ভালোবাসা।\nA little sparkle, made just for you.",
        "আপনার হাসিটাই সবচেয়ে সুন্দর গয়না।\nYour smile is the finest jewel you own.",
        "নিজেকে ভালোবাসুন — প্রতিদিন।\nWear it for no reason at all.",
        "সুন্দর মুহূর্তগুলো যত্নে সাজিয়ে রাখুন।\nSome moments deserve to shine.",
        "Thank you for choosing us.\nআপনার বিশ্বাসই আমাদের অনুপ্রেরণা।",
        "Made to be worn, loved and remembered.\nভালো থাকুন, ঝলমলে থাকুন।",
    ];

    public const DEFAULT_CARE = 'Keep away from water, perfume and lotion. Wipe with a soft cloth and store in the pouch.';

    /** @return string[] */
    public static function quotes(): array
    {
        $saved = Setting::get('card_quotes');
        $saved = is_array($saved) ? array_values(array_filter(array_map(
            fn ($q) => trim(str_replace("\r\n", "\n", (string) $q)), $saved), 'filled')) : [];

        return $saved !== [] ? $saved : self::DEFAULT_QUOTES;
    }

    public static function care(): string
    {
        return trim((string) Setting::get('card_care', self::DEFAULT_CARE));
    }

    public static function website(): string
    {
        $saved = trim((string) Setting::get('card_website', ''));
        if ($saved !== '') {
            return $saved;
        }

        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        return preg_replace('/^www\./i', '', $host) ?: store_name();
    }

    /** What prints for the Facebook page — the owner's text, or the page link without its https://www. */
    public static function facebook(): string
    {
        $saved = trim((string) Setting::get('card_facebook', ''));
        if ($saved !== '') {
            return $saved;
        }

        $url = trim((string) theme(SocialLinks::key('facebook'), ''));

        return $url === '' ? '' : rtrim((string) preg_replace('#^https?://(www\.|m\.)?#i', '', $url), '/');
    }

    public static function signoff(): string
    {
        return trim((string) Setting::get('card_signoff', '— Team '.store_name()));
    }

    /** "Dear ___," — the first name, without Md./Mst. and friends, in Title Case when typed in one case. */
    public static function firstName(Order $order): string
    {
        $words = preg_split('/\s+/u', trim((string) $order->customer_name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        while (count($words) > 1) {
            $bare = strtolower(trim($words[0], '.'));
            if (! in_array($bare, self::PREFIXES, true)) {
                break;
            }
            array_shift($words);
        }

        $first = trim($words[0] ?? '', '.,');
        if ($first === '') {
            return '';
        }

        if (! self::isBangla($first) && ($first === mb_strtolower($first) || $first === mb_strtoupper($first))) {
            $first = mb_convert_case($first, MB_CASE_TITLE);
        }

        return $first;
    }

    public static function isBangla(string $text): bool
    {
        return (bool) preg_match('/\p{Bengali}/u', $text);
    }

    /**
     * The order's own message wins (the buyer's gift note, or one the owner
     * wrote for this customer); otherwise a quote from the list — random, but
     * fixed per order so the preview, a reprint and the print all agree.
     */
    public static function quoteFor(Order $order): string
    {
        if (filled($order->card_message)) {
            return trim(str_replace("\r\n", "\n", (string) $order->card_message));
        }

        $quotes = self::quotes();

        return $quotes[self::quoteIndex($order, count($quotes))];
    }

    public static function quoteIndex(Order $order, int $count): int
    {
        return $count > 0 ? crc32('card:'.$order->order_number) % $count : 0;
    }

    /**
     * The quote as lines, each tagged with its script so Bangla and English get
     * their own typeface.
     *
     * @return array<int, array{text: string, bn: bool}>
     */
    public static function lines(string $text): array
    {
        return collect(preg_split('/\n/', $text))
            ->map(fn ($l) => trim($l))
            ->filter(fn ($l) => $l !== '')
            ->map(fn ($l) => ['text' => $l, 'bn' => self::isBangla($l)])
            ->values()->all();
    }

    /**
     * The review codes for the left panel: one per product for up to three
     * products, else one for the whole order.
     *
     * @return array<int, array{label: string, url: string, svg: string}>
     */
    public static function codes(Order $order): array
    {
        $products = $order->items
            ->filter(fn ($i) => $i->product_id)
            ->unique('product_id')
            ->values();

        $base = ReviewController::shortLink((string) $order->order_number);

        $codes = $products->count() >= 1 && $products->count() <= self::MAX_CODES
            ? $products->map(fn ($i) => [
                'label' => (string) ($i->product?->name ?? $i->name ?? 'Your piece'),
                'url' => $base.'/'.$i->product_id,
            ])->all()
            : [['label' => 'Review your order', 'url' => $base]];

        return array_map(fn ($c) => $c + ['svg' => QrCode::svg($c['url'], 2)], $codes);
    }

    /** Inline @font-face rules for the card's typefaces only. */
    public static function fontCss(): string
    {
        $manifest = public_path('build/fonts-manifest.json');
        if (! is_file($manifest)) {
            return '';
        }

        $styles = json_decode((string) file_get_contents($manifest), true)['style']['familyStyles'] ?? [];

        return collect(self::FONT_ALIASES)
            ->map(fn ($alias) => is_string($styles[$alias] ?? null) ? $styles[$alias] : '')
            ->filter()->implode("\n");
    }
}
