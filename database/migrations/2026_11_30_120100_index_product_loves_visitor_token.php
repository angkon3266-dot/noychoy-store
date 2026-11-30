<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Pieces you loved" (Recommendations) looks loves up by visitor token alone
 * on the homepage and every product page; the only index leads with
 * product_id, so that lookup scanned the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('product_loves', ['visitor_token'])) {
            Schema::table('product_loves', fn (Blueprint $table) => $table->index('visitor_token'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('product_loves', ['visitor_token'])) {
            Schema::table('product_loves', fn (Blueprint $table) => $table->dropIndex(['visitor_token']));
        }
    }
};
