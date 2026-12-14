<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Owner, 2026-12-14: "In the stone, all the pieces have Cubic Zirconia and
 * then Pearl too. Don't mention imitation pearl. Just say Pearl and also add
 * Cubic Zirconia Stone."
 *
 * Twelve products said "Imitation Pearl" or "Simulated Pearl" on their Stone
 * line and in their descriptions; the other fourteen pearl pieces already said
 * "Pearl". This makes them read the same:
 *
 *  - Stone line: "Imitation Pearl", "Simulated Pearl" and "Imitation
 *    (Simulated) Pearl" become "Pearl";
 *  - a Stone line that names a pearl and no zirconia gets "Cubic Zirconia"
 *    put in front (#221 said only "Imitation Pearl");
 *  - the same words in the description, short description, meta description,
 *    story rows and why-buy lines.
 *
 * Only the pearl wording changes. "Imitation Turquoise" stays as it is: the
 * owner asked about pearls.
 *
 * The rows as they were go to storage/app first, so down() puts them back.
 * Written with the query builder, not $product->save(): a save would fire the
 * product observers (catalogue feeds, alerts) for what is only a wording
 * change.
 */
return new class extends Migration
{
    private const BACKUP = 'pearl-wording-backup-2026-12-14.json';

    private const TEXT_COLUMNS = ['short_description', 'description', 'meta_description', 'content_sections', 'pdp_points'];

    public function up(): void
    {
        if (! Schema::hasColumn('products', 'custom_fields')) {
            return;
        }

        $columns = array_values(array_filter(self::TEXT_COLUMNS, fn ($c) => Schema::hasColumn('products', $c)));
        $backup = [];

        foreach (DB::table('products')->get(array_merge(['id', 'custom_fields'], $columns)) as $product) {
            $changes = [];

            $fields = json_decode((string) ($product->custom_fields ?? ''), true);
            if (is_array($fields)) {
                $after = $fields;
                foreach ($after as $i => $field) {
                    if (preg_match('/^stones?$/i', trim((string) ($field['label'] ?? '')))) {
                        $after[$i]['value'] = self::stone((string) ($field['value'] ?? ''));
                    }
                }
                if ($after !== $fields) {
                    $changes['custom_fields'] = json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            foreach ($columns as $column) {
                $text = $product->{$column};
                if (is_string($text) && $text !== '' && ($new = self::wording($text)) !== $text) {
                    $changes[$column] = $new;
                }
            }

            if ($changes) {
                $backup[$product->id] = array_intersect_key((array) $product, $changes);
                DB::table('products')->where('id', $product->id)->update($changes);
            }
        }

        if ($backup) {
            Storage::disk('local')->put(self::BACKUP, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }

    public function down(): void
    {
        $backup = Storage::disk('local')->exists(self::BACKUP)
            ? json_decode((string) Storage::disk('local')->get(self::BACKUP), true)
            : null;

        foreach ((array) $backup as $id => $columns) {
            DB::table('products')->where('id', (int) $id)->update($columns);
        }
    }

    /** A Stone line: "Pearl", with the zirconia named beside it. */
    public static function stone(string $value): string
    {
        // "Imitation Pearl & Turquoise" meant both: keep the word on the turquoise.
        $value = preg_replace('/\bimitation\s+pearl\s*&\s*turquoise\b/i', 'Pearl & Imitation Turquoise', $value);
        $value = self::wording($value);

        if (preg_match('/pearl/i', $value) && ! preg_match('/zircon|\bcz\b/i', $value)) {
            $value = 'Cubic Zirconia, '.$value;
        }

        return $value;
    }

    /** "imitation pearls", "imitation-pearl", "simulated pearl" → "pearls", "pearl". */
    public static function wording(string $text): string
    {
        $text = preg_replace_callback(
            '/\b(imitation\s*\(simulated\)|imitation|simulated|faux)[\s-]+pearl/i',
            fn ($m) => ctype_upper($m[1][0]) ? 'Pearl' : 'pearl',
            $text,
        );

        // #188 read "with imitation pearls convincing to the eye".
        return preg_replace('/\bpearls convincing to the eye/i', 'lustrous pearls', $text);
    }
};
