<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per spin of the spin & win wheel (owner, 2026-11-29).
 *
 * Prizes were already traceable through their minted coupons, but a "Try
 * again" left no trace at all, and nothing said where the spinner came from.
 * Source is the visitor's own attribution at spin time — the same last
 * non-direct touch an order is stamped with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spin_wheel_spins', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_token', 40)->nullable()->index();
            $table->string('segment_label', 40);
            $table->string('segment_type', 20);
            $table->string('coupon_code', 40)->nullable()->index();
            $table->string('source_channel', 40)->nullable()->index();
            $table->string('source_campaign', 120)->nullable();
            $table->string('landing_path')->nullable();
            $table->string('device', 20)->nullable();
            $table->decimal('cart_value', 10, 2)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spin_wheel_spins');
    }
};
