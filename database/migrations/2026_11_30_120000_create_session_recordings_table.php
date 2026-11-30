<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Session recordings: one row per browser tab a shopper browsed in, the
 * rrweb events themselves on disk (SessionRecording::chunkPath). The row is
 * what the admin list filters on — how far she got, what she was on, where
 * she came from — so the recordings never have to be opened to be searched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_recordings', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->string('visitor_token', 40)->nullable()->index();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('last_event_at')->nullable();
            // The browser's clock at its first event, in ms: durations are
            // measured on one clock (hers), never hers against the server's.
            $table->unsignedBigInteger('first_event_ms')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('chunks')->default(0);
            $table->unsignedInteger('events')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedSmallInteger('pages')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedSmallInteger('rage_clicks')->default(0);
            $table->string('entry_path', 255)->nullable();
            $table->string('last_path', 255)->nullable();
            $table->json('paths')->nullable();
            $table->boolean('reached_product')->default(false);
            $table->boolean('reached_cart')->default(false);
            $table->boolean('reached_checkout')->default(false);
            $table->boolean('ordered')->default(false);
            $table->string('order_number', 40)->nullable();
            $table->string('device', 16)->nullable();
            $table->string('os', 40)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('source', 40)->nullable();
            $table->unsignedSmallInteger('viewport_w')->nullable();
            $table->unsignedSmallInteger('viewport_h')->nullable();
            $table->boolean('starred')->default(false);
            $table->timestamps();

            $table->index(['reached_checkout', 'ordered', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_recordings');
    }
};
