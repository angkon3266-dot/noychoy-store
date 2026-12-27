<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings → System → Security has held "Secure (HTTPS-only) cookies: off"
 * since 14 Sep 2026, and a stored setting beats the config file — so the
 * production default added in config/session.php the same day as this could
 * not take effect, and the session cookie kept going out without the Secure
 * flag (site review, 27 Dec 2026).
 *
 * Switched on here, once, and only where the shop's own address is https:
 * every visitor is already on https there (plain http is redirected before it
 * reaches PHP), so nobody loses a session. The box in the panel still works;
 * unticking it later is the owner's choice and nothing turns it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_configs') || ! str_starts_with((string) config('app.url'), 'https://')) {
            return;
        }

        DB::table('system_configs')
            ->where('key', 'security.session_secure')
            ->where('value', '0')
            ->update(['value' => '1', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The earlier value was a leftover, not a choice worth restoring.
    }
};
