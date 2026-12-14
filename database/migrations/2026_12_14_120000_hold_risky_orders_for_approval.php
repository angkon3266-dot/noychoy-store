<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-12-14: "there are many spam, fake orders coming recently … want
 * to block them. When someone orders you check it with BD Courier instantly.
 * If parcel qty is more than 70 and success rate 80+ then record the order
 * instantly and Meta will count it. If it is less than that — don't record
 * the order but send them for my approval and only I can convert them to
 * order. Don't let Meta count them. Customer won't know anything."
 *
 * An order that fails the check is still written here, because the customer
 * has to be able to see and track it, but it is HELD: `is_held` keeps it out
 * of every order list, report and count (Order's "recorded" scope), and its
 * status is "held", which Order::NOT_SALES keeps out of the sales figures the
 * raw queries build. App\Support\OrderScreening holds the rule.
 *
 * The rule is switched on here, at the numbers the owner gave, because a
 * stored setting is what production reads and there is no row yet — but only
 * where BDCourier is already connected. A shop (or a test database) without
 * a key has nothing to ask, and gets the rule switched off until it does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'is_held')) {
                // True while it waits for approval, and for good if it is rejected.
                // No index on purpose: nearly every row is false, so MySQL
                // would not use one, and SQLite did — which reordered every
                // "latest orders" list whose rows share a timestamp.
                $table->boolean('is_held')->default(false);
                $table->timestamp('held_at')->nullable();
                // no-history | few-parcels | low-success | unchecked
                $table->string('hold_reason', 40)->nullable();
                // What BDCourier said, and the browser context Meta's Purchase
                // needs if the order is approved later.
                $table->json('hold_meta')->nullable();
                $table->timestamp('hold_resolved_at')->nullable();
                $table->string('hold_resolved_by')->nullable();
                // approved | rejected
                $table->string('hold_outcome', 20)->nullable();
            }
        });

        if (Schema::hasTable('settings') && Setting::get('order_screening') === null) {
            $int = (array) Setting::get('integrations', []);

            Setting::put('order_screening', [
                'enabled' => ! empty($int['bdcourier_enabled']) && filled($int['bdcourier_api_key'] ?? null),
                'min_parcels' => 70,
                'min_success' => 80,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach (['is_held', 'held_at', 'hold_reason', 'hold_meta', 'hold_resolved_at', 'hold_resolved_by', 'hold_outcome'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
