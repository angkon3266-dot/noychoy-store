<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Remove this notification" in the admin bell: the admin's decision to take
 * one alert off their own list, on top of having read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('admin_alert_reads', 'hidden_at')) {
            return;
        }

        Schema::table('admin_alert_reads', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('admin_alert_reads', 'hidden_at')) {
            Schema::table('admin_alert_reads', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
        }
    }
};
