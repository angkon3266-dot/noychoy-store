<?php

use App\Models\Review;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Words the shop has stored (they win over config), changed on the owner's ask
 * of 24 Dec 2026:
 *
 * - Returns are 3 days, not 7, on the Refund & Return Policy, the product
 *   pages and About. Orders already placed keep the 7 days they were promised,
 *   and the policy says so.
 * - About tells two lines apart: everyday cubic zirconia, and the moissanite
 *   that comes with a GRA certificate. It said every stone was cubic zirconia.
 * - About no longer offers a phone call: the shop is reached on WhatsApp and
 *   Messenger (the storefront shows no number since 24 Oct 2026).
 * - The hero's second button goes to Best sellers instead of Track order,
 *   which the header already has.
 * - The homepage shows six chosen reviews instead of the newest two.
 *
 * Each change replaces the exact words that shipped. Anything the owner has
 * since rewritten does not match and is left alone. What was there before is
 * kept in the BACKUP setting, and down() puts it back.
 */
return new class extends Migration
{
    private const BACKUP = 'copy_before_2026_12_24';

    /** Review id => author: ids mean something else in any other database. */
    private const REVIEWS = [
        524 => 'Safira', 7 => 'Sayada fatama', 3 => 'Munia',
        6 => 'Shahedin', 5 => 'Areeba', 2 => 'Shayla Rahman',
    ];

    public function up(): void
    {
        $pages = Setting::get('pages');
        $theme = Setting::get('theme');
        $home = Setting::get('home_content');

        Setting::put(self::BACKUP, [
            'about' => is_array($pages) ? ($pages['about']['body'] ?? null) : null,
            'refund' => is_array($pages) ? ($pages['refund']['body'] ?? null) : null,
            'pdp_returns_text' => is_array($theme) ? ($theme['pdp_returns_text'] ?? null) : null,
            'home' => is_array($home) ? array_intersect_key($home, array_flip(['hero_secondary_text', 'hero_secondary_link', 'reviews_ids'])) : null,
        ]);

        if (is_array($pages)) {
            if (filled($pages['about']['body'] ?? null)) {
                $pages['about']['body'] = $this->swap($pages['about']['body'], $this->about());
            }
            if (filled($pages['refund']['body'] ?? null)) {
                $pages['refund']['body'] = $this->swap($pages['refund']['body'], [
                    '<h3>7 days to change your mind</h3>' => '<h3>3 days to change your mind</h3>',
                    'you have 7 days from delivery to return it for an exchange or a refund — no reason needed. Contact us with your order number and we will arrange the pickup or drop-off.'
                        => 'you have 3 days from delivery to return it for an exchange or a refund — no reason needed. Contact us with your order number and we will arrange the pickup or drop-off. Orders placed on or before 24 December 2026 keep the 7 days they were promised.',
                ]);
            }
            Setting::put('pages', $pages);
        }

        if (is_array($theme) && filled($theme['pdp_returns_text'] ?? null)) {
            $theme['pdp_returns_text'] = $this->swap($theme['pdp_returns_text'], [
                '7 days to change your mind' => '3 days to change your mind',
            ]);
            Setting::put('theme', $theme);
        }

        if (is_array($home)) {
            if (($home['hero_secondary_text'] ?? null) === 'Track order') {
                $home['hero_secondary_text'] = 'Best sellers';
                $home['hero_secondary_link'] = null;   // null → the Best sellers page
            }

            if (empty($home['reviews_ids'])) {
                $found = Review::where('status', 'approved')->whereIn('id', array_keys(self::REVIEWS))
                    ->get(['id', 'author_name'])
                    ->filter(fn ($r) => $r->author_name === self::REVIEWS[$r->id])->pluck('id')->all();
                $ids = array_values(array_intersect(array_keys(self::REVIEWS), $found));
                if (count($ids) === count(self::REVIEWS)) {
                    $home['reviews_ids'] = $ids;
                }
            }
            Setting::put('home_content', $home);
        }
    }

    public function down(): void
    {
        $was = Setting::get(self::BACKUP);
        if (! is_array($was)) {
            return;
        }

        $pages = Setting::get('pages');
        if (is_array($pages)) {
            foreach (['about', 'refund'] as $page) {
                if (filled($was[$page] ?? null)) {
                    $pages[$page]['body'] = $was[$page];
                }
            }
            Setting::put('pages', $pages);
        }

        $theme = Setting::get('theme');
        if (is_array($theme) && filled($was['pdp_returns_text'] ?? null)) {
            Setting::put('theme', array_merge($theme, ['pdp_returns_text' => $was['pdp_returns_text']]));
        }

        $home = Setting::get('home_content');
        if (is_array($home) && is_array($was['home'] ?? null)) {
            Setting::put('home_content', array_merge($home, $was['home']));
        }
    }

    /** @param array<string,string> $pairs */
    private function swap(string $text, array $pairs): string
    {
        return str_replace(array_keys($pairs), array_values($pairs), $text);
    }

    /** @return array<string,string> */
    private function about(): array
    {
        return [
            '<p>Brilliant-cut cubic zirconia set in gold-plated and rhodium-plated settings, with sterling silver on selected pieces. Earrings, necklaces, rings, bracelets and anklets — everyday pieces and occasion pieces, made to be worn to work on Tuesday and to a wedding on Friday.</p>'
                => '<p>Two lines, kept clearly apart.</p>'."\n"
                    .'<p><strong>The everyday line</strong> is brilliant-cut cubic zirconia, often with pearl, in gold-plated and rhodium-plated settings, with sterling silver on selected pieces. Earrings, necklaces, rings and bracelets, made to be worn to work on Tuesday and to a wedding on Friday.</p>'."\n"
                    .'<p><strong>The moissanite line</strong> is lab-grown moissanite set in 925 sterling silver. Every piece comes with its own GRA certificate.</p>',
            '<p>Our stones are cubic zirconia: lab-made, cut the same way a diamond is, and brilliant in the light. They are not diamonds, and we will never imply otherwise. Plenty of shops in this category leave that comfortably vague. We would rather put the material on every product page and let the piece earn its place.</p>'
                => '<p>Cubic zirconia and moissanite are two different lab-made stones, and neither is a diamond. We will never imply otherwise. Moissanite is the harder and more brilliant of the two, which is why it costs more and carries a certificate. Plenty of shops in this category leave that comfortably vague. We would rather put the stone and the metal on the product page and let the piece earn its place.</p>',
            'you have seven days to tell us and we will make it right.' => 'you have three days from delivery to tell us and we will make it right.',
            '<p>If you would rather talk to a person first, call or message us. Someone here will answer.</p>'
                => '<p>If you would rather ask a person first, message us on WhatsApp or Messenger.</p>',
        ];
    }
};
