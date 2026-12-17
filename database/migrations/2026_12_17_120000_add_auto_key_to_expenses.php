<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses the store writes by itself (owner, 2026-12-17: the day's Meta ad
 * spend, with VAT). `auto_key` names the row — "meta_ads:2026-12-16" — so
 * each sync updates the same row instead of adding another. Rows typed by
 * hand leave it null; editing an automatic row clears it, so the owner's
 * figure wins from then on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('expenses', 'auto_key')) {
            return;
        }

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('auto_key', 64)->nullable()->unique()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropUnique(['auto_key']);
            $table->dropColumn('auto_key');
        });
    }
};
