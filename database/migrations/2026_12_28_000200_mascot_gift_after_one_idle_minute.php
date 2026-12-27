<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Her gift waits one idle minute, not two (owner, 27 Dec 2026: "after one
 * idle minute she gives the ৳50").
 *
 * The default moved in config/theme.php, but saving the Appearance page stores
 * every field on it, and a stored row beats the default. Only the old default
 * (2) is changed: a wait the owner chose themselves is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $theme = Setting::get('theme');
        if (is_array($theme) && isset($theme['mascot_gift_minutes']) && (float) $theme['mascot_gift_minutes'] === 2.0) {
            $theme['mascot_gift_minutes'] = 1;
            Setting::put('theme', $theme);
        }
    }

    public function down(): void
    {
        $theme = Setting::get('theme');
        if (is_array($theme) && isset($theme['mascot_gift_minutes']) && (float) $theme['mascot_gift_minutes'] === 1.0) {
            $theme['mascot_gift_minutes'] = 2;
            Setting::put('theme', $theme);
        }
    }
};
