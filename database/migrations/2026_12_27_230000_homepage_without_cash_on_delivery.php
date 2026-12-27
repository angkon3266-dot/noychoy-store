<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * "Cash on delivery" comes off the homepage's stored words (owner, 27 Dec
 * 2026: "Remove them all. Clear it from the hero chip, badge, gift tile,
 * footer line and meta description"). Stored rows win over config, so taking
 * the promise line out of the page was not enough:
 *
 * - home_content.hero_trust: the chip under the hero buttons.
 * - home_content.gift_promises: the "Cash on delivery / Pay when it arrives" tile.
 * - home_content.seo_description: the sentence at the end of the meta description.
 * - theme.footer_about: the sentence in the footer (also the shop's description
 *   in its structured data).
 * - theme.trust_badges: the badge in the footer. The same list feeds the
 *   footer of every page and the Story page's strip, so it goes from those too.
 *
 * Only a line, tile, badge or sentence that says cash on delivery is taken;
 * everything else stays as the owner wrote it. The cart's own promise line
 * (theme.trust_cod) and the policy pages are not touched: paying on delivery
 * is still how the shop works. What was there is kept in BACKUP, and down()
 * puts it back.
 */
return new class extends Migration
{
    private const BACKUP = 'copy_before_2026_12_27_cod';

    private const COD = '/cash\s+on\s+delivery|ক্যাশ\s*অন\s*ডেলিভারি/iu';

    private const HOME_KEYS = ['hero_trust', 'gift_promises', 'seo_description'];

    private const THEME_KEYS = ['footer_about', 'trust_badges'];

    public function up(): void
    {
        $home = Setting::get('home_content');
        $theme = Setting::get('theme');
        if (! is_array($home) && ! is_array($theme)) {
            return;
        }

        Setting::put(self::BACKUP, [
            'home' => is_array($home) ? array_intersect_key($home, array_flip(self::HOME_KEYS)) : null,
            'theme' => is_array($theme) ? array_intersect_key($theme, array_flip(self::THEME_KEYS)) : null,
        ]);

        if (is_array($home)) {
            if (is_array($home['hero_trust'] ?? null)) {
                $home['hero_trust'] = array_values(array_filter($home['hero_trust'], fn ($line) => ! $this->says($line)));
            }
            if (is_array($home['gift_promises'] ?? null)) {
                $home['gift_promises'] = $this->without($home['gift_promises']);
            }
            if (is_string($home['seo_description'] ?? null)) {
                // Empty falls back to the hero's own line, as it does for a shop that never wrote one.
                $home['seo_description'] = $this->sentenceOut($home['seo_description']) ?: null;
            }
            Setting::put('home_content', $home);
        }

        if (is_array($theme)) {
            if (is_string($theme['footer_about'] ?? null)) {
                $theme['footer_about'] = $this->sentenceOut($theme['footer_about']);
            }
            if (is_array($theme['trust_badges'] ?? null)) {
                $theme['trust_badges'] = $this->without($theme['trust_badges']);
            }
            Setting::put('theme', $theme);
        }
    }

    public function down(): void
    {
        $was = Setting::get(self::BACKUP);
        if (! is_array($was)) {
            return;
        }
        foreach (['home' => 'home_content', 'theme' => 'theme'] as $part => $key) {
            $now = Setting::get($key);
            if (is_array($now) && is_array($was[$part] ?? null)) {
                Setting::put($key, array_merge($now, $was[$part]));
            }
        }
    }

    private function says(mixed $text): bool
    {
        return is_string($text) && preg_match(self::COD, $text) === 1;
    }

    /** Tiles or badges, minus the one whose title is cash on delivery. */
    private function without(array $items): array
    {
        return array_values(array_filter($items, fn ($item) => ! (is_array($item) && $this->says($item['title'] ?? null))));
    }

    /** The text without the sentence that says cash on delivery. */
    private function sentenceOut(string $text): string
    {
        $out = preg_replace('/(?:^|(?<=[.!?।])\s+)[^.!?।]*(?:cash\s+on\s+delivery|ক্যাশ\s*অন\s*ডেলিভারি)[^.!?।]*[.!?।]?/iu', '', $text);

        return trim((string) ($out ?? $text));
    }
};
