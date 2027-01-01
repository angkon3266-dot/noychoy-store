<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ship-to addresses the owner keeps under a name ("FRK Cargo, Guangzhou") to
 * pick on a purchase order. A PO keeps its own copy of the text in
 * purchase_orders.ship_to, so changing or deleting one here never rewrites an
 * order that was already sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ship_to_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->text('address');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ship_to_addresses');
    }
};
