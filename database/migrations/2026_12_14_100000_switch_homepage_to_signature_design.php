<?php

use App\Models\Setting;
use App\Support\HomeLayout;
use Illuminate\Database\Migrations\Migration;

/**
 * The homepage moves to the owner's Figma design ("Signature", 2026-12-14:
 * "I need to redesign the noychoy.com homepage - here's an idea in figma").
 *
 * Three stored settings change, because a stored row beats the config
 * defaults and the live store has saved every one of them:
 *
 *  - theme.homepage_template: couture → signature;
 *  - the homepage words the Figma rewrites (hero, section labels and
 *    headings) — each only while it still holds the wording the store had
 *    before, so anything the owner has since typed is left alone;
 *  - the section order, so Best sellers follows Categories as in the Figma.
 *
 * Everything stays editable in Admin → Appearance → Homepage, and Couture is
 * one click away in its Design picker. down() puts the old wording and the
 * old design back.
 */
return new class extends Migration
{
    /** key => [the Figma's wording, [the wording it replaces]] */
    private function copy(): array
    {
        return [
            'hero_eyebrow' => ['Jewelry by NoyChoy', ['NoyChoy.Com', null, '']],
            'hero_highlight' => ['you are.', ['your story', null, '']],
            'hero_subtitle' => ['Handpicked jewelry for everyday moments and the occasions you’ll always remember.', ['Handpicked pieces, delivered across Bangladesh with cash on delivery.']],
            'hero_cta_text' => ['Shop all jewelry', ['Shop the collection']],
            'categories_eyebrow' => ['Find your style', ['Explore', null, '']],
            'categories_title' => ['Shop by category', ['Browse Our Categories']],
            'categories_link_label' => ['View all jewelry', ['View all', null, '']],
            'best_selling_title' => ['Best sellers', ['Best Selling Products']],
            'best_selling_link_label' => ['View all best sellers', ['All best sellers', null, '']],
            'spotlight_eyebrow' => ['The Moissanite Edit', ['New · The Moissanite Edit']],
            'spotlight_text' => ['Lab-grown moissanite set in 925 sterling silver. Every piece comes with a GRA certificate.', ['Lab-grown moissanite, D colour and VVS1 clear, hand-set in 925 sterling silver — more fire than a diamond, and it never goes dull. Every piece arrives with its GRA certificate.']],
            'spotlight_cta_text' => ['Shop moissanite', ['Shop the edit']],
            'occasions_eyebrow' => ['Shop by occasion', ['For every moment', null, '']],
            'occasions_title' => ['Give something meaningful.', ['Shop by occasion']],
            'occasions_subtitle' => ['Find a piece to celebrate someone special.', ['Who is it for, and what are they celebrating?']],
            'reviews_title' => ['What customers are saying', ["What they're saying", null, '']],
        ];
    }

    public function up(): void
    {
        // Only a store that has saved its settings — a fresh install keeps
        // the config defaults and writes nothing.
        $theme = Setting::get('theme');
        if (is_array($theme) && ($theme['homepage_template'] ?? 'couture') === 'couture') {
            $theme['homepage_template'] = 'signature';
            Setting::put('theme', $theme);
        }

        $home = Setting::get('home_content');
        if (! is_array($home)) {
            return;
        }

        foreach ($this->copy() as $key => [$new, $olds]) {
            // The accent only makes sense on the Figma's heading.
            if ($key === 'hero_highlight' && ($home['hero_heading'] ?? null) !== 'Unique as you are.') {
                continue;
            }
            // Unset means the config default, which is the old wording too.
            $current = $home[$key] ?? null;
            if ($current === null || in_array($current, $olds, true)) {
                $home[$key] = $new;
            }
        }

        // Best sellers right after Categories, as in the Figma.
        $order = HomeLayout::order(HomeLayout::withIds((array) ($home['sections'] ?? [])), (array) ($home['section_order'] ?? []));
        if (in_array('best', $order, true) && in_array('categories', $order, true)) {
            $order = array_values(array_diff($order, ['best']));
            array_splice($order, array_search('categories', $order, true) + 1, 0, ['best']);
            $home['section_order'] = $order;
        }

        Setting::put('home_content', $home);
    }

    public function down(): void
    {
        $theme = Setting::get('theme');
        if (is_array($theme) && ($theme['homepage_template'] ?? null) === 'signature') {
            $theme['homepage_template'] = 'couture';
            Setting::put('theme', $theme);
        }

        $home = Setting::get('home_content');
        if (! is_array($home)) {
            return;
        }
        foreach ($this->copy() as $key => [$new, $olds]) {
            if (($home[$key] ?? null) === $new) {
                $home[$key] = $olds[0];
            }
        }
        Setting::put('home_content', $home);
    }
};
