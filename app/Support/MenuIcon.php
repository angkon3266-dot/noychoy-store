<?php

namespace App\Support;

/**
 * The icon beside each entry of the phone menu (owner, 27 Dec 2026: "give each
 * menu its own icon"). The admin can pick one per entry; until then it comes
 * from the entry's own words, so a menu nobody has touched already has them.
 */
class MenuIcon
{
    /** Offered in the menu editor, in this order. */
    public const CHOICES = [
        'earrings', 'necklace', 'ring', 'bracelet', 'diamond', 'crown', 'gift', 'sparkle', 'heart',
        'tag', 'medal', 'discover', 'bag', 'calendar', 'truck', 'home', 'bulb', 'mail',
    ];

    /** First match wins, so "earring" is asked before "ring". */
    protected const WORDS = [
        'home' => '/^home$|হোম/u',
        'diamond' => '/moissanite|diamond|zircon|solitaire|gemstone|হীরা/u',
        'earrings' => '/ear ?ring|jhumk|\bstuds?\b|\bhoops?\b|\bdrops?\b|\bear\b|দুল/u',
        'necklace' => '/necklace|pendant|\bchains?\b|locket|choker|নেকলেস|হার\b/u',
        'bracelet' => '/bracelet|bangle|churi|anklet|\bcuffs?\b|চুড়ি|ব্রেসলেট/u',
        'ring' => '/\brings?\b|আংটি/u',
        'crown' => '/bridal|wedding|\bsets?\b|festive|premium|luxury|বিয়ে/u',
        'gift' => '/gift|surprise|birthday|anniversary|উপহার/u',
        'tag' => '/\bsale\b|offer|deal|discount|clearance|অফার/u',
        'medal' => '/best|top rated|popular|trending/u',
        'sparkle' => '/\bnew\b|arrival|collection|\bedit\b|নতুন/u',
        'discover' => '/\ball\b|\bshop\b|categor|browse|সব/u',
        'truck' => '/track|delivery/u',
        'mail' => '/contact/u',
        'bulb' => '/about|guide|story|blog|care/u',
    ];

    public static function for(string $label, ?string $picked = null): string
    {
        if ($picked && in_array($picked, StorefrontIcons::names(), true)) {
            return $picked;
        }

        $label = mb_strtolower(trim($label));
        foreach (self::WORDS as $icon => $pattern) {
            if (preg_match($pattern, $label)) {
                return $icon;
            }
        }

        return 'sparkle';
    }

    /** name => drawn icon, for the editor's picker. */
    public static function choices(): array
    {
        return collect(self::CHOICES)->mapWithKeys(fn ($n) => [$n => StorefrontIcons::svg($n, 'w-5 h-5')])->all();
    }
}
