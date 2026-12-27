<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * The homepage headline (owner, 27 Dec 2026: "Why it says jewelry in
 * Bangladesh at the homepage — give something better suited and elegant, that
 * goes with a premium jewelry shop").
 *
 * It said so for the search engines (the 25 Dec SEO pass). The words after
 * the dash are still in the same <h1>, set small under the headline
 * (hero_heading_html), and the page title keeps "Jewelry Online in
 * Bangladesh", so only the big line changes. A headline the owner has since
 * written themselves is left alone. down() puts the old one back.
 */
return new class extends Migration
{
    private const BACKUP = 'copy_before_2026_12_28_hero_headline';

    private const HEADLINE = 'Made to be treasured';

    public function up(): void
    {
        $home = Setting::get('home_content');
        $was = is_array($home) ? ($home['hero_heading'] ?? null) : null;
        if (! is_string($was) || preg_match('/^\s*Jewelry in Bangladesh\b(.*)$/isu', $was, $m) !== 1) {
            return;
        }

        Setting::put(self::BACKUP, ['hero_heading' => $was]);
        $home['hero_heading'] = self::HEADLINE.$m[1];
        Setting::put('home_content', $home);
    }

    public function down(): void
    {
        $was = Setting::get(self::BACKUP);
        $home = Setting::get('home_content');
        if (is_array($was) && is_array($home) && isset($was['hero_heading'])) {
            $home['hero_heading'] = $was['hero_heading'];
            Setting::put('home_content', $home);
        }
    }
};
