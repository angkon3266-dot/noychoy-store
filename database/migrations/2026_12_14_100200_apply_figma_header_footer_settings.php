<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * The owner's Figma header and footer (2026-12-14: "apply the header and
 * footer too"): the announcement bar is navy with cream text, and the footer
 * signs off "NoyChoy". These are admin settings (Appearance → Branding /
 * Footer), so the stored values are changed rather than overridden in code —
 * each only while it still holds the value the live store had, so a later
 * choice of the owner's is never undone. down() puts the old values back.
 */
return new class extends Migration
{
    /** key => [the Figma's value, the value it replaces] */
    private array $map = [
        'announcement_bg' => ['#17283d', '#b08768'],
        'announcement_color' => ['#fcfaf6', '#ffffff'],
        'footer_brand' => ['NoyChoy', 'NoyChoy.Com'],
    ];

    private function apply(int $from, int $to): void
    {
        $theme = Setting::get('theme');
        if (! is_array($theme)) {
            return;   // a fresh install keeps the config defaults
        }

        $changed = false;
        foreach ($this->map as $key => $values) {
            if (array_key_exists($key, $theme) && strcasecmp((string) $theme[$key], $values[$from]) === 0) {
                $theme[$key] = $values[$to];
                $changed = true;
            }
        }

        if ($changed) {
            Setting::put('theme', $theme);
        }
    }

    public function up(): void
    {
        $this->apply(1, 0);
    }

    public function down(): void
    {
        $this->apply(0, 1);
    }
};
