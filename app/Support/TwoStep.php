<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Two-step sign-in for the back office: what is stored on a user, and the one
 * place a typed code is judged — at sign-in and on the profile page alike.
 *
 * Off unless a user turns it on for their own account. The secret the phone
 * and the server share is encrypted in the database (the model's cast), and
 * the backup codes are kept only as hashes, so neither can be read back out —
 * a backup code is shown once, on the page that made it.
 *
 * A lost phone with no backup codes is fixed from the server:
 * `php artisan admin:two-step-off someone@example.com`.
 */
class TwoStep
{
    /** How many backup codes a user is given at a time. */
    public const BACKUP_CODES = 8;

    /** No 0/O, 1/l/i: a code is copied by hand off a piece of paper. */
    protected const BACKUP_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Is this what the user's app shows right now, or one of their unused
     * backup codes? Saying yes uses it up: an app code cannot be typed twice,
     * and a backup code is struck off the list.
     */
    public static function accepts(User $user, string $typed): bool
    {
        if (! $user->hasTwoStep()) {
            return false;
        }

        $compact = preg_replace('/\s+/', '', $typed) ?? '';

        // Six digits can only be an app code; a backup code is ten letters and digits.
        return preg_match('/^\d{'.Totp::DIGITS.'}$/', $compact)
            ? static::acceptsAppCode($user, $compact)
            : static::acceptsBackupCode($user, $compact);
    }

    protected static function acceptsAppCode(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step, now()->getTimestamp());
        if ($step === null) {
            return false;
        }

        // The database settles it when the same code arrives twice at once:
        // only one of the two updates finds the older step still in place.
        $claimed = User::query()->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]);

        if ($claimed !== 1) {
            return false;
        }

        $user->two_factor_last_step = $step;
        $user->syncOriginalAttribute('two_factor_last_step');

        return true;
    }

    protected static function acceptsBackupCode(User $user, string $code): bool
    {
        $hash = static::hashBackupCode($code);

        $used = DB::transaction(function () use ($user, $hash) {
            // Locked, so two requests cannot both spend the same code.
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                return false;
            }

            $left = [];
            $found = false;
            foreach ((array) $fresh->two_factor_recovery_codes as $stored) {
                if (! $found && hash_equals((string) $stored, $hash)) {
                    $found = true;

                    continue;
                }
                $left[] = $stored;
            }

            if ($found) {
                $fresh->forceFill(['two_factor_recovery_codes' => $left])->save();
            }

            return $found;
        });

        if ($used) {
            $user->refresh();
        }

        return $used;
    }

    /**
     * Switch it on with a secret the user has just proved their phone holds.
     * $step is the step of the code they proved it with, so that same code
     * cannot also be used to sign in. Returns the backup codes to show once.
     *
     * @return string[]
     */
    public static function turnOn(User $user, string $secret, int $step): array
    {
        [$plain, $hashes] = static::freshBackupCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $hashes,
            'two_factor_last_step' => $step,
        ])->save();

        return $plain;
    }

    public static function turnOff(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * Replace every backup code — the old ones stop working. Returns the new
     * ones to show once.
     *
     * @return string[]
     */
    public static function newBackupCodes(User $user): array
    {
        [$plain, $hashes] = static::freshBackupCodes();

        $user->forceFill(['two_factor_recovery_codes' => $hashes])->save();

        return $plain;
    }

    public static function backupCodesLeft(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    /**
     * The picture an authenticator app scans, drawn here — the secret is never
     * sent to an outside QR service. Null when the address is too long for the
     * shop's QR encoder (a very long email); the page then offers only the
     * key to type in, which works just as well.
     */
    public static function qrSvg(User $user, string $secret): ?string
    {
        try {
            return QrCode::svg(static::uri($user, $secret), 3);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public static function uri(User $user, string $secret): string
    {
        return Totp::uri($secret, (string) $user->email, (string) store_name());
    }

    /** @return array{0: string[], 1: string[]} the codes as shown, and as stored */
    protected static function freshBackupCodes(): array
    {
        $plain = [];
        $hashes = [];
        $last = strlen(self::BACKUP_ALPHABET) - 1;

        for ($i = 0; $i < self::BACKUP_CODES; $i++) {
            $code = '';
            for ($c = 0; $c < 10; $c++) {
                $code .= self::BACKUP_ALPHABET[random_int(0, $last)];
            }
            $plain[] = substr($code, 0, 5).'-'.substr($code, 5);
            $hashes[] = static::hashBackupCode($code);
        }

        return [$plain, $hashes];
    }

    /**
     * Typed with or without the dash, in capitals or not, it is the same code.
     * SHA-256 is enough here: a code is ten random characters, not a password
     * somebody chose, and the list is encrypted in the database as well.
     */
    protected static function hashBackupCode(string $code): string
    {
        return hash('sha256', strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''));
    }
}
