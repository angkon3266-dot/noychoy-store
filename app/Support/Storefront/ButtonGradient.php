<?php

namespace App\Support\Storefront;

/**
 * The colour of the things to press: Buy now, the bag, the discount badges. Two
 * colours, one fading into the other, or the first one alone, chosen in Admin →
 * Appearance → Branding (owner, 27 Dec 2026: "change this gradient to orange to
 * off white and build option to change this in admin", then "add a way to change
 * font colour of the buy now button too, add option to add solid colour").
 *
 * app.css paints `.sun-grad` and `.nc-btn-buy` from the custom properties
 * written here. The words are navy or white, whichever reads better, until the
 * owner picks a colour; the admin says so when a pick is hard to read.
 */
class ButtonGradient
{
    public const FROM = '#f38b18';

    public const TO = '#fcfaf6';

    private const NAVY = '#17283d';

    /** The declarations for the page's :root. */
    public static function css(): string
    {
        $from = self::hex(theme('button_from'), self::FROM);
        $to = theme('button_style') === 'solid' ? $from : self::hex(theme('button_to'), self::TO);
        $ink = self::hex(theme('button_ink'), self::ink($from, $to));

        return "--sun-from: {$from}; --sun-to: {$to}; --sun-ink: {$ink};";
    }

    /** Navy or white: whichever reads better on the worse of the two colours. */
    public static function ink(string $from, string $to): string
    {
        $worst = fn (string $ink) => min(self::contrast($ink, $from), self::contrast($ink, $to));

        return $worst(self::NAVY) >= $worst('#ffffff') ? self::NAVY : '#ffffff';
    }

    private static function hex(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : $default;
    }

    private static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($part) {
            $c = hexdec($part) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
