<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-15: on a collection's edit page, list the pieces it holds and
 * let one be taken out. An automatic collection rebuilds itself from its
 * conditions, so taking a piece out has to be remembered: these ids are left
 * out even when they still match.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('collections', 'excluded_product_ids')) {
            Schema::table('collections', function (Blueprint $table) {
                $table->json('excluded_product_ids')->nullable()->after('rules');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('collections', 'excluded_product_ids')) {
            Schema::table('collections', function (Blueprint $table) {
                $table->dropColumn('excluded_product_ids');
            });
        }
    }
};
