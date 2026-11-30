<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-01: "make sure the full details are mentioned like the
 * finish, material, stone etc. right now it's missing."
 *
 * Of the 95 live products, 47 recorded no Finish and 77 no base Metal. The
 * owner's answers the same day, applied from
 * database/data/product-material-details.json:
 *
 *  - Metal: "Brass" on every non-silver piece that had none (#336 is named
 *    925 Sterling Silver and gets that; #281 is left alone, its metal unknown);
 *  - Finish: judged from each product's own photos, as the owner chose —
 *    silver-coloured "Rhodium Plated" (their wording since 2026-09-12),
 *    gold-coloured "Gold Plated", rose-gold-coloured "Rose Gold Plated".
 *    Left blank where the photo cannot say: two pieces in a dark finish
 *    (#212, #314), three plain 925 silver rings (#273–275) and #281;
 *  - Stone: "Zircon" renamed "Cubic Zirconia" on the eleven pieces that said
 *    it — the owner confirmed they are the same stone.
 *
 * Guarded like the story-row copy was: a row is applied only to the product
 * with that id AND that name, a line is only added where the product has no
 * line with that label, and the stone is only renamed while it still reads
 * exactly "Zircon". The details as they were are copied to
 * product_detail_backups first, so down() puts them back.
 *
 * Written with the query builder, not $product->save(): a save would fire the
 * product observers (catalogue feeds, price and stock alerts) for what is
 * only a details change.
 */
return new class extends Migration
{
    public function up(): void
    {
        $file = database_path('data/product-material-details.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($rows) || ! Schema::hasColumn('products', 'custom_fields')) {
            return;
        }

        if (! Schema::hasTable('product_detail_backups')) {
            Schema::create('product_detail_backups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->json('custom_fields')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        foreach ($rows as $id => $row) {
            $product = DB::table('products')->where('id', (int) $id)->first(['id', 'name', 'custom_fields']);
            if (! $product || trim((string) $product->name) !== trim((string) ($row['name'] ?? ''))) {
                continue;
            }

            $before = json_decode((string) ($product->custom_fields ?? ''), true);
            $fields = is_array($before) ? array_values($before) : [];
            $has = fn (string $label) => collect($fields)
                ->contains(fn ($f) => strcasecmp(trim((string) ($f['label'] ?? '')), $label) === 0 && trim((string) ($f['value'] ?? '')) !== '');

            if (isset($row['Stone'])) {
                foreach ($fields as $i => $f) {
                    if (strcasecmp(trim((string) ($f['label'] ?? '')), 'Stone') === 0 && trim((string) ($f['value'] ?? '')) === 'Zircon') {
                        $fields[$i]['value'] = $row['Stone'];
                    }
                }
            }

            // Read in the order a jeweller would say it: stone, metal, finish.
            $add = [];
            foreach (['Metal', 'Finish'] as $label) {
                if (isset($row[$label]) && ! $has($label)) {
                    $add[] = ['label' => $label, 'value' => $row[$label], 'show' => true];
                }
            }
            if ($add) {
                $after = collect($fields)->search(fn ($f) => strcasecmp(trim((string) ($f['label'] ?? '')), 'Stone') === 0);
                $at = $after === false ? 0 : $after + 1;
                // A Metal the product already has stays ahead of a new Finish.
                $metalAt = collect($fields)->search(fn ($f) => strcasecmp(trim((string) ($f['label'] ?? '')), 'Metal') === 0);
                if ($metalAt !== false && $metalAt >= $at) {
                    $at = $metalAt + 1;
                }
                array_splice($fields, $at, 0, $add);
            }

            if ($fields == (is_array($before) ? array_values($before) : [])) {
                continue;
            }

            DB::table('product_detail_backups')->insert([
                'product_id' => $product->id,
                'custom_fields' => $product->custom_fields,
                'created_at' => now(),
            ]);
            DB::table('products')->where('id', $product->id)->update(['custom_fields' => json_encode($fields, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_detail_backups')) {
            return;
        }

        // The oldest copy of each product is the one from before this ran.
        foreach (DB::table('product_detail_backups')->orderBy('id')->get()->unique('product_id') as $backup) {
            DB::table('products')->where('id', $backup->product_id)->update(['custom_fields' => $backup->custom_fields]);
        }

        Schema::drop('product_detail_backups');
    }
};
