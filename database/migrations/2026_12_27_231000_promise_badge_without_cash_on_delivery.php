<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * The last of the homepage's stored "cash on delivery" words (owner, 27 Dec
 * 2026: "Remove them all … the badge"): the first of the three badges in the
 * "Our promise" block, home_content.badge1_title / badge1_text ("Cash on
 * Delivery · Pay when you receive"). 2026_12_27_230000 took the others.
 *
 * A badge whose title says cash on delivery is emptied, with its line; the
 * homepage now leaves out a badge that has no title (HomePageData). The old
 * values are kept in BACKUP, and down() puts them back.
 */
return new class extends Migration
{
    private const BACKUP = 'copy_before_2026_12_27_cod_badge';

    private const COD = '/cash\s+on\s+delivery|\bCOD\b|ক্যাশ\s*অন\s*ডেলিভারি/iu';

    public function up(): void
    {
        $home = Setting::get('home_content');
        if (! is_array($home)) {
            return;
        }

        $was = [];
        foreach ([1, 2, 3] as $b) {
            $title = $home["badge{$b}_title"] ?? null;
            if (is_string($title) && preg_match(self::COD, $title) === 1) {
                $was["badge{$b}_title"] = $title;
                $was["badge{$b}_text"] = $home["badge{$b}_text"] ?? null;
                $home["badge{$b}_title"] = null;
                $home["badge{$b}_text"] = null;
            }
        }
        if ($was === []) {
            return;
        }

        Setting::put(self::BACKUP, $was);
        Setting::put('home_content', $home);
    }

    public function down(): void
    {
        $was = Setting::get(self::BACKUP);
        $home = Setting::get('home_content');
        if (is_array($was) && is_array($home)) {
            Setting::put('home_content', array_merge($home, $was));
        }
    }
};
