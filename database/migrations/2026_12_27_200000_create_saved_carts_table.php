<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A copy of each shopper's bag, kept beside the session.
 *
 * The bag itself lives in the session, and a session ends after two idle
 * hours: someone who added a piece in the morning came back in the evening
 * to an empty bag. This table keeps what was in it under the two-year
 * visitor cookie, so App\Services\CartService can put it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_carts', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_token', 64)->unique();
            // [{product_id, variant_id, qty}] only: names, prices and offers
            // are read fresh from the catalogue when the bag is put back.
            $table->json('items');
            $table->string('coupon_code', 60)->nullable();
            $table->timestamps();
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_carts');
    }
};
