<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Console\Command;

/**
 * Switch two-step sign-in off for one admin user. The way back in for somebody
 * who has lost both their phone and their backup codes — run on the server:
 *
 *   php artisan admin:two-step-off owner@example.com
 *
 * Only two-step is cleared. The password stays as it is, and the user can turn
 * two-step on again from My profile with a new phone.
 */
class AdminTwoStepOff extends Command
{
    protected $signature = 'admin:two-step-off {email : The email the user signs in with}';

    protected $description = 'Switch two-step sign-in off for an admin user who has lost their phone and backup codes';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error('No admin user signs in with '.$email.'.');

            return self::FAILURE;
        }

        if (! $user->hasTwoStep()) {
            $this->info('Two-step sign-in is already off for '.$user->email.'. Nothing changed.');

            return self::SUCCESS;
        }

        TwoStep::turnOff($user);

        $this->info('Two-step sign-in is now off for '.$user->email.'. They can sign in with their password alone.');
        $this->line('They can turn it on again from My profile.');

        return self::SUCCESS;
    }
}
