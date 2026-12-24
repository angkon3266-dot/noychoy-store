<?php

namespace App\Support;

/**
 * "Cash on delivery · ৳80 delivery · 3-day returns" — the line beside every buy
 * button and under the homepage hero (owner, 2026-12-24: the cost of delivery
 * and the terms were only told late, in the cart and at checkout).
 *
 * Nothing here is typed in twice: the charge is what DeliveryZone bills, the
 * free-delivery threshold is the cart's own, and the return window is
 * config('seo.return_days'), the figure the structured data sends to Google.
 * The Refund & Return Policy page is the written promise behind the last one:
 * change the two together.
 */
final class BuyPromise
{
    /** @return array{cod:string, delivery:string, free:string, returns:?string, freeFrom:?float} */
    public static function toArray(): array
    {
        return [
            'cod' => Locale::t('Cash on delivery', 'ক্যাশ অন ডেলিভারি'),
            'delivery' => self::delivery(),
            // For a piece that earns free delivery on its own price.
            'free' => Locale::t('Free delivery', 'ফ্রি ডেলিভারি'),
            'freeFrom' => free_shipping_threshold(),
            'returns' => ($days = self::returnDays()) > 0
                ? Locale::t($days.'-day returns', $days.' দিনের মধ্যে রিটার্ন') : null,
        ];
    }

    /** The checkout's return line, in Bangla (owner, 2026-12-24). */
    public static function returnLine(): string
    {
        $days = strtr((string) self::returnDays(), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);

        return "পছন্দ না হলে {$days} দিনের মধ্যে সহজ রিটার্ন";
    }

    public static function returnDays(): int
    {
        return max(0, (int) config('seo.return_days', 0));
    }

    /** One rate, or the span when the zones are charged differently. */
    private static function delivery(): string
    {
        $rates = [DeliveryZone::rate(true), DeliveryZone::rate(false)];
        [$low, $high] = [min($rates), max($rates)];

        if ($high <= 0) {
            return Locale::t('Free delivery', 'ফ্রি ডেলিভারি');
        }

        $text = $low === $high ? money($low) : money($low).'–'.money($high);

        return Locale::t($text.' delivery', 'ডেলিভারি '.$text);
    }
}
