<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-orders for one variation (owner, 2 Jan 2027): a piece in brown and black
 * can take pre-orders for black while brown sells as it always did. The order
 * line remembers that it was a pre-order, because the tick comes off again once
 * the stock lands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('stock_quantity');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('attributes');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('is_preorder'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('is_preorder'));
    }
};
