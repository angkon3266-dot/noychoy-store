<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-product switch for sending the product's uploaded videos to the Meta
 * catalogue (owner, 2026-12-16). On by default so nothing changes until the
 * owner turns a product off; off means Meta's copy of the item drops its
 * videos, while the website keeps showing them in the gallery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('meta_video')->default(true)->after('video_urls');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('meta_video');
        });
    }
};
