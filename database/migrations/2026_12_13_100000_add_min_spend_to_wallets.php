<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A minimum spend on wallet credit (owner, 2026-12-13: "while adding money in
 * the wallet, I will be able to fix how much they need to spend minimum, I
 * will keep it blank if this is applicable to any amount").
 *
 * One figure per wallet, set by the latest top-up: the credit is only used
 * on an order whose products come to at least this much, after every other
 * discount. Null = any order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->decimal('min_spend', 12, 2)->nullable()->after('balance');
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->dropColumn('min_spend');
        });
    }
};
