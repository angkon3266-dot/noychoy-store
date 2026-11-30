<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner, 2026-12-01: "keno amader theke kinben — add this for all products."
 *
 * The list is the owner's own wording from 2026-09-16 and has been the
 * default in config/theme.php ever since. But the live store's saved theme
 * holds an EMPTY `pdp_points` list (and the heading "Why buy from Us"), and a
 * saved value beats the default — so 87 of 95 products showed no list at all.
 *
 * This writes the default list and its Bangla heading into the saved theme,
 * only while the saved list is empty: a list the owner has since written in
 * Appearance is never replaced. Products and categories with their own list
 * (the moissanite pieces, #184) keep it — PdpPoints shows the most specific.
 */
return new class extends Migration
{
    public function up(): void
    {
        $theme = Setting::get('theme');
        if (! is_array($theme)) {
            return;   // nothing saved: the defaults already show
        }

        $saved = collect($theme['pdp_points'] ?? [])->filter(fn ($r) => is_array($r) && filled($r['title'] ?? null));
        if ($saved->isNotEmpty()) {
            return;
        }

        $theme['pdp_points'] = config('theme.defaults.pdp_points', []);
        // The English heading was a leftover over an empty list; one the owner
        // typed for a list of their own would have had a list under it.
        $theme['pdp_points_heading'] = config('theme.defaults.pdp_points_heading');

        Setting::put('theme', $theme);
    }

    public function down(): void
    {
        // One-way: the empty list was an accident of the first save, not a choice.
    }
};
