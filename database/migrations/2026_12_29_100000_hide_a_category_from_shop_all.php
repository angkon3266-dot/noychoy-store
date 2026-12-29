<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Hide from Shop All" on a category, switched on for Stock Clearance Sale
 * (owner, 29 Dec 2026: "Whatever is in this category, I don't want it to show
 * in shop all"). Every other category stays as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('hide_from_shop')->default(false)->after('is_preorder');
        });

        DB::table('categories')->where('slug', 'stock-clearance-sale')->update(['hide_from_shop' => true]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('hide_from_shop');
        });
    }
};
