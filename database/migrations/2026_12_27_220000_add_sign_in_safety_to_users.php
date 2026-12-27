<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Back-office sign-in safety (27 Dec 2026).
 *
 * Two-step sign-in, off for everyone until a user turns it on for their own
 * account: the secret shared with their authenticator app (encrypted by the
 * model), when they proved the phone holds it, their backup codes (hashes,
 * encrypted) and the last 30-second step a code was accepted for, so one code
 * is never taken twice.
 *
 * `sessions_valid_after`: sessions that signed in at or before this moment are
 * over. Set when a user's role changes or two-step is switched on — sessions
 * live in Redis and cannot be deleted by user id.
 *
 * Every column is nullable and nothing is backfilled: null means "as before".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedInteger('two_factor_last_step')->nullable();
            $table->timestamp('sessions_valid_after')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'two_factor_last_step',
                'sessions_valid_after',
            ]);
        });
    }
};
