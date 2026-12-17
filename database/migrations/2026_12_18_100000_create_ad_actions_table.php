<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change the Ads page sends to Meta (owner, 2026-12-18): who switched
 * what on or off, or moved which budget, from what to what — kept whether Meta
 * accepted it or not, so a surprise in Ads Manager can be traced here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('object_type', 16);          // campaign | adset | ad
            $table->string('object_id', 40);
            $table->string('object_name', 255)->nullable();
            $table->string('action', 16);               // pause | resume | budget
            $table->string('before', 40)->nullable();
            $table->string('after', 40)->nullable();
            $table->string('source', 16)->default('manual'); // manual | suggestion | ai
            $table->boolean('ok')->default(false);
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index('object_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_actions');
    }
};
