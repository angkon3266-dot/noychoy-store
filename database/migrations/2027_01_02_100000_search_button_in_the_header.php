<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Search is back in the header (owner, 2 Jan 2027: "Search button is missing
 * throughout the site, so add a small search button just beside the shop all
 * in mobile and add 2 in desktop").
 *
 * The button was built but switched off in the stored settings, and a stored
 * value beats the default in config/theme.php. Admin → Menu → "Show search box
 * in header" still turns it off.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap(false, true);
    }

    public function down(): void
    {
        $this->swap(true, false);
    }

    private function swap(bool $from, bool $to): void
    {
        $theme = Setting::get('theme');
        if (is_array($theme) && isset($theme['menu_show_search']) && (bool) $theme['menu_show_search'] === $from) {
            $theme['menu_show_search'] = $to;
            Setting::put('theme', $theme);
        }
    }
};
