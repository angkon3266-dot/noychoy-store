<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the piece is bought from (an Alibaba / 1688 listing, usually), so the
 * admin product list can open it in one click. Admin-only: never sent to the
 * storefront.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('source_url')->nullable()->after('transport_cost');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('source_url');
        });
    }
};
