<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * "add New arrival somewhere" (owner, 2026-12-14). The New arrivals row was
 * switched on but sat last in the homepage order, and the Signature design
 * did not draw it. It now goes straight after Best sellers, and its title
 * reads "New arrivals" while it still holds the old wording. down() puts it
 * back at the end with the old title.
 */
return new class extends Migration
{
    private const OLD_TITLE = 'New Arrival Products';

    private const NEW_TITLE = 'New arrivals';

    public function up(): void
    {
        $home = Setting::get('home_content');
        if (! is_array($home)) {
            return;   // a fresh install keeps the config defaults
        }

        $order = $home['section_order'] ?? null;
        if (is_array($order) && in_array('best', $order, true)) {
            $order = array_values(array_diff($order, ['new']));
            array_splice($order, array_search('best', $order, true) + 1, 0, ['new']);
            $home['section_order'] = $order;
        }

        if (($home['new_arrivals_title'] ?? null) === self::OLD_TITLE) {
            $home['new_arrivals_title'] = self::NEW_TITLE;
        }

        Setting::put('home_content', $home);
    }

    public function down(): void
    {
        $home = Setting::get('home_content');
        if (! is_array($home)) {
            return;
        }

        if (is_array($home['section_order'] ?? null) && in_array('new', $home['section_order'], true)) {
            $home['section_order'] = [...array_values(array_diff($home['section_order'], ['new'])), 'new'];
        }
        if (($home['new_arrivals_title'] ?? null) === self::NEW_TITLE) {
            $home['new_arrivals_title'] = self::OLD_TITLE;
        }

        Setting::put('home_content', $home);
    }
};
