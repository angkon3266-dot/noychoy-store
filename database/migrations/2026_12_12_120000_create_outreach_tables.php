<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promotional messages the owner sends by hand from the customer list
 * (owner, 2026-12-12): saved templates, and a log of every message so the
 * list can say who was messaged when and nobody gets the same offer twice.
 *
 * WhatsApp sends happen in the owner's own WhatsApp, so the shop only knows
 * the chat was opened with the text filled in ("opened"); SMS goes through
 * the gateway and is "sent" or "failed".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->text('body');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outreach_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);   // whatsapp | sms
            $table->string('phone', 20);
            $table->text('body');
            $table->json('links')->nullable(); // [{type, id, label, url}]
            $table->string('status', 10);    // opened | sent | failed
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
        });

        // Two starters so the composer is usable on day one; the owner edits them.
        $now = now();
        DB::table('outreach_templates')->insert([
            [
                'name' => 'New arrivals',
                'body' => "Hi {first_name}! New pieces just landed at {store} and we thought of you 💛\n\n{link}\n\nReply here if you'd like us to hold one for you.",
                'position' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'নতুন কালেকশন (বাংলা)',
                'body' => "আসসালামু আলাইকুম {first_name}, {store}-এ নতুন ডিজাইন এসেছে। আপনার জন্য বেছে রেখেছি 💛\n\n{link}\n\nপছন্দ হলে এখানেই জানাবেন।",
                'position' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_messages');
        Schema::dropIfExists('outreach_templates');
    }
};
