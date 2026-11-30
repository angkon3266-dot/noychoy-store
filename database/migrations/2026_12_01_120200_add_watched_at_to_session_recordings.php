<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-01: "the record session — whatever I have seen, mark them so
 * I know." Stamped the first time a recording is opened in the admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('session_recordings', 'watched_at')) {
            Schema::table('session_recordings', fn (Blueprint $table) => $table->timestamp('watched_at')->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('session_recordings', 'watched_at')) {
            Schema::table('session_recordings', function (Blueprint $table) {
                $table->dropIndex(['watched_at']);
                $table->dropColumn('watched_at');
            });
        }
    }
};
