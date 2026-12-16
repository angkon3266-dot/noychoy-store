<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-16: "I want to show the first 5/10 products of my choosing
 * when they click that category or collection." The chosen pieces, in the
 * owner's order; the rest of the page follows in its usual sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['collections', 'categories'] as $table) {
            if (! Schema::hasColumn($table, 'first_product_ids')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->json('first_product_ids')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['collections', 'categories'] as $table) {
            if (Schema::hasColumn($table, 'first_product_ids')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('first_product_ids');
                });
            }
        }
    }
};
