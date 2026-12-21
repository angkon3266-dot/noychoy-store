<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Meta's purchases were worth, per ad per day (owner, 2026-12-22: the
 * dashboard's ad card counts Meta's purchases, as the Meta ads page does, so
 * it needs their value for the return). Null = synced before this column
 * existed; the next `meta:sync-ad-spend` run reads those days again once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_spend_days', function (Blueprint $table) {
            $table->decimal('meta_value', 12, 2)->nullable()->after('meta_purchases');
        });
    }

    public function down(): void
    {
        Schema::table('ad_spend_days', function (Blueprint $table) {
            $table->dropColumn('meta_value');
        });
    }
};
