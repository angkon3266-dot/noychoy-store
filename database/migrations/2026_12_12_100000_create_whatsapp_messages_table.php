<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every WhatsApp message the shop sends through the Cloud API, and every one a
 * customer sends back. Meta reports what happened to a sent message later, by
 * webhook (sent → delivered → read, or failed), keyed by its `wamid`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 3);                 // out | in
            $table->string('phone', 20)->index();            // 8801XXXXXXXXX
            $table->string('contact_name', 120)->nullable(); // the WhatsApp profile name, on replies
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 40);                      // order_received, order_shipped, test, reply
            $table->string('template', 120)->nullable();
            $table->text('body')->nullable();                // what the customer saw, or wrote
            $table->string('wamid', 191)->nullable()->unique();
            // accepted → sent → delivered → read; failed; or received (in).
            $table->string('status', 20);
            $table->string('error', 300)->nullable();
            $table->string('pricing_category', 30)->nullable();
            $table->boolean('billable')->nullable();
            $table->json('response')->nullable();
            $table->timestamp('read_at')->nullable();        // an admin opened a reply
            $table->timestamps();

            $table->index(['direction', 'read_at']);
            $table->index(['order_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
