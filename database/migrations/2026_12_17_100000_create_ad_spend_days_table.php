<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each Meta ad spent, per day (owner, 2026-12-17: "think of some more
 * analytics that I'm missing" → real return on ad spend). Filled hourly by
 * `meta:sync-ad-spend` from the ad account's insights, so the dashboard can
 * set spend against the orders each ad brought — and against the ones that
 * were actually delivered, which Ads Manager cannot see.
 *
 * Ids are strings: Meta's are 15–18 digits, and production's driver wraps
 * integers over 2^31 (see the session-recordings fix).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_spend_days', function (Blueprint $table) {
            $table->id();
            $table->date('date');                       // the ad account's own day (Asia/Dhaka)
            $table->string('ad_id', 40);
            $table->string('ad_name', 255)->nullable();
            $table->string('adset_id', 40)->nullable();
            $table->string('adset_name', 255)->nullable();
            $table->string('campaign_id', 40)->nullable();
            $table->string('campaign_name', 255)->nullable();
            $table->decimal('spend', 12, 2)->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedInteger('link_clicks')->default(0);
            $table->unsignedInteger('meta_purchases')->default(0);   // what Meta credited itself
            $table->string('currency', 3)->nullable();
            $table->timestamps();

            $table->unique(['date', 'ad_id']);
            $table->index('ad_id');
            $table->index('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_spend_days');
    }
};
