<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a change was made, when a guard made it by itself (owner, 2026-12-22):
 * "Stop-loss: ৳1,240 spent in 3 days, no purchase". Shown in the Ads page's
 * log so an ad that stopped overnight explains itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_actions', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('ad_actions', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
