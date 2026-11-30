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
 *  - left: the logo, website and Facebook page, care points in Bangla, and
 *    one QR code that opens the order's review page, where each piece is
 *    rated on its own;
 *  - right: "Dear {first name}," and a motivational quote — Bangla or
 *    English, never both — picked at random per order. Nothing else: the
 *    sign-off and a wallet-credit note were tried and taken off the same day.
 *
 * Everything is printed by the browser, not a PHP PDF library: those break
 * Bangla conjuncts (ক্ষ, ঙ্ক, ত্র), and the browser shapes them correctly.
 */
class ThankYouCard
{
    /** Font families the card uses — built by Vite (see vite.config.js), never preloaded elsewhere. */
    public const FONT_ALIASES = ['great-vibes', 'cormorant-garamond', 'montserrat', 'noto-serif-bengali', 'galada'];

    /** Honorifics a Bangladeshi name often starts with — "Dear Md," reads wrong. */
    protected const PREFIXES = ['md', 'mohammad', 'mohammed', 'muhammad', 'mohd', 'mst', 'mosammat', 'mosammot',
        'mrs', 'mr', 'ms', 'miss', 'dr', 'sk', 'sheikh', 'syed', 'sayed', 'engr', 'prof'];

    /**
     * Motivational, one language each, and never about the shop (owner,
     * 2026-11-29: "it should be all motivational quote").
     */
    public const DEFAULT_QUOTES = [
        'Shine in your own way.',
        'You are stronger than you know.',
        'Little by little, a little becomes a lot.',
        'Be proud of how far you have come.',
        'Your story is still being written — make it beautiful.',
        'Bloom where you are planted.',
        'Every day is a fresh start.',
        'Believe in yourself, and the way will open.',
        'Small steps every day lead to big dreams.',
        'Kindness is the brightest thing you can wear.',
        'You were made to shine.',
        'Good things take time — keep going.',
        'Carry your confidence like your favourite jewel.',
        'নিজের আলোয় উজ্জ্বল হোন।',
        'আপনি যতটা ভাবেন, তার চেয়েও বেশি শক্তিশালী।',
        'প্রতিটি নতুন দিন, নতুন একটি শুরু।',
        'ছোট ছোট পদক্ষেপেই বড় স্বপ্ন পূরণ হয়।',
        'নিজের উপর বিশ্বাস রাখুন — পথ নিজেই খুলে যাবে।',
        'হাসিমুখে এগিয়ে চলুন, সুন্দর দিন আসবেই।',
        'আপনার গল্পটা আপনিই লিখবেন — সুন্দর করে লিখুন।',
        'ধৈর্য রাখুন, ভালো কিছু সময় নিয়েই আসে।',
        'নিজেকে ভালোবাসাই সবচেয়ে সুন্দর সাজ।',
        'স্বপ্ন দেখুন, আর সাহস করে এগিয়ে যান।',
        'যেখানেই থাকুন, ফুলের মতো ফুটে উঠুন।',
        'দয়া আর হাসি — দুটোই কখনো পুরনো হয় না।',
        'আজকের চেষ্টাই আগামীর সাফল্য।',
        // 50 more (owner, 2026-11-30).
        'Today is a good day to begin again.',
        'Your light is needed in this world.',
        'Grow through what you go through.',
        'Dream big, start small, keep going.',
        'You are allowed to take up space.',
        'Courage looks good on you.',
        'Be gentle with yourself — you are doing your best.',
        'Every small win still counts.',
        'There is beauty in your becoming.',
        'Trust the timing of your life.',
        'You have made it through every hard day so far.',
        'Let your heart be braver than your fears.',
        'The best is still ahead of you.',
        'Choose joy, even in the little things.',
        'Your smile can change someone’s day.',
        'Keep going — you are closer than you think.',
        'Be the reason someone believes in kindness.',
        'Celebrate yourself, often.',
        'Hope is a quiet kind of strength.',
        'Make today a little brighter than yesterday.',
        'Rest if you must, but never give up.',
        'You are enough, just as you are.',
        'Great things grow from small beginnings.',
        'Walk with your head held high.',
        'Your dreams are worth the effort.',
        'আজ নতুন করে শুরু করার জন্য একটি সুন্দর দিন।',
        'আপনার আলো এই পৃথিবীর জন্য প্রয়োজন।',
        'বড় স্বপ্ন দেখুন, ছোট করে শুরু করুন।',
        'সাহস আপনাকে সবচেয়ে বেশি মানায়।',
        'নিজের প্রতি একটু কোমল হোন — আপনি আপনার সেরাটাই দিচ্ছেন।',
        'প্রতিটি ছোট জয়ও একটি জয়।',
        'সময়ের উপর ভরসা রাখুন, সব ঠিক হয়ে যাবে।',
        'ভয়ের চেয়ে আপনার মন যেন বেশি সাহসী হয়।',
        'সবচেয়ে ভালো দিনগুলো এখনো সামনে।',
        'ছোট ছোট জিনিসেও আনন্দ খুঁজে নিন।',
        'আপনার একটি হাসি কারো দিন বদলে দিতে পারে।',
        'থামবেন না — আপনি যতটা ভাবছেন, তার চেয়েও কাছে।',
        'নিজেকে উদযাপন করুন, বারবার।',
        'আশা হলো এক নীরব শক্তি।',
        'আজকের দিনটা গতকালের চেয়ে একটু উজ্জ্বল করুন।',
        'দরকার হলে বিশ্রাম নিন, কিন্তু হাল ছাড়বেন না।',
        'আপনি যেমন আছেন, তেমনই যথেষ্ট।',
        'মনের শান্তিই সবচেয়ে বড় সম্পদ।',
        'মাথা উঁচু করে পথ চলুন।',
        'আপনার স্বপ্নগুলো চেষ্টার যোগ্য।',
        'কঠিন দিনগুলো আপনাকে আরও শক্ত করে তোলে।',
        'মন ভালো রাখুন, বাকিটা সুন্দর হবেই।',
        'প্রতিটি সকাল নতুন সম্ভাবনা নিয়ে আসে।',
        'নিজের উপর গর্ব করুন — আপনি অনেক দূর এসেছেন।',
        'ভালোবাসা দিন, ভালোবাসা ফিরে আসবেই।',
    ];

    /** One point per line, in Bangla (owner, 2026-11-29). */
    public const DEFAULT_CARE = "পানি ও পারফিউম থেকে দূরে রাখুন\nনরম, শুকনো কাপড় দিয়ে মুছে নিন\nব্যবহারের পর পাউচে রেখে দিন";

    /** @return string[] */
    public static function quotes(): array
    {
        $saved = Setting::get('card_quotes');
        $saved = is_array($saved) ? array_values(array_filter(array_map(
            fn ($q) => trim(str_replace("\r\n", "\n", (string) $q)), $saved), 'filled')) : [];

        return $saved !== [] ? $saved : self::DEFAULT_QUOTES;
    }

    /** The care text as the owner saved it (one point per line). */
    public static function care(): string
    {
        return trim(str_replace("\r\n", "\n", (string) Setting::get('card_care', self::DEFAULT_CARE)));
    }

    /**
     * The care points. A paragraph saved before the points layout is split
     * at its full stops, so an old setting still prints as points.
     *
     * @return string[]
     */
    public static function carePoints(): array
    {
        $care = self::care();
        $parts = str_contains($care, "\n") ? explode("\n", $care) : preg_split('/(?<=[.।])\s+/u', $care);

        return array_values(array_filter(array_map(fn ($p) => rtrim(trim((string) $p), '.।'), $parts), 'filled'));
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

    /** The shop's logo for the card, or null to fall back to the name. */
    public static function logo(): ?string
    {
        return theme_asset(theme('logo')) ?: (theme_asset(theme('logo_mobile')) ?: null);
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
     * The message as lines, each tagged with its script so Bangla and English
     * get their own typeface (a buyer's gift note may still mix them).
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
     * One QR code for the whole order (owner, 2026-11-29). It opens the
     * order's review page, where each piece has its own stars and photos —
     * one code is larger and quicker to scan than three small ones.
     */
    public static function qr(Order $order): array
    {
        $url = ReviewController::shortLink((string) $order->order_number);

        return ['url' => $url, 'svg' => QrCode::svg($url, 2)];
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
