<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminSession;
use App\Models\User;
use App\Support\Totp;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Session key: the secret a user is in the middle of setting up. It is
     * not on the account until they prove their phone shows the right code —
     * otherwise a half-finished set-up would lock them out of signing in.
     */
    public const SETUP = 'admin_two_step_setup';

    /** Wrong codes allowed on this page before the two-step forms close for a while. */
    protected const CODE_TRIES = 5;

    protected const CODE_LOCK_SECONDS = 900;

    public function edit(Request $request)
    {
        return $this->page($request);
    }

    /**
     * The profile page. $backupCodes are codes made by this very request:
     * they go straight into the page that answers it and are stored nowhere
     * readable — not in the session, not flashed. (A flash lasts until the
     * session's next request of any kind, and the notification bell's poll
     * can be that request; the codes would be gone before anyone saw them.)
     *
     * @param  string[]  $backupCodes
     */
    protected function page(Request $request, array $backupCodes = [])
    {
        /** @var User $user */
        $user = auth()->user();
        $on = $user->hasTwoStep();
        $secret = $on ? null : $request->session()->get(self::SETUP);

        return view('admin.profile', [
            'user' => $user,
            'twoStepOn' => $on,
            // Set-up in progress: the picture to scan and the same secret as text.
            'setupSecret' => $secret ? Totp::readable($secret) : null,
            'setupQr' => $secret ? TwoStep::qrSvg($user, $secret) : null,
            'backupCodesLeft' => $on ? TwoStep::backupCodesLeft($user) : 0,
            'backupCodes' => $backupCodes,
        ]);
    }

    public function update(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:10', 'confirmed'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.min' => 'Your new password needs at least 10 characters.',
        ]);

        $newPassword = filled($data['password'] ?? null) ? $data['password'] : null;

        $user->name = $data['name'];
        $user->email = $data['email'];
        if ($newPassword !== null) {
            $user->password = $newPassword; // hashed by cast
        }
        $user->save();

        if ($newPassword !== null) {
            // A new password signs every other browser out: each session
            // carries a fingerprint of the password it signed in with, and
            // AdminSession ends one whose fingerprint no longer matches.
            // logoutOtherDevices() also re-issues this browser's remember-me
            // cookie, which carries the same fingerprint.
            Auth::logoutOtherDevices($newPassword);

            // This browser made the change, so it carries on: give its
            // session the new fingerprint, in the form the middleware reads.
            $request->session()->put(
                'password_hash_'.Auth::getDefaultDriver(),
                Auth::guard()->hashPasswordForCookie($user->getAuthPassword()),
            );

            return back()->with('success', 'Profile updated. Your new password has signed you out on every other device.');
        }

        return back()->with('success', 'Profile updated.');
    }

    /** "Turn on": make a secret and show it. Nothing changes on the account yet. */
    public function twoStepStart(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();

        if (! $user->hasTwoStep()) {
            $request->session()->put(self::SETUP, Totp::newSecret());
        }

        return $this->toCard();
    }

    public function twoStepCancel(Request $request)
    {
        $request->session()->forget(self::SETUP);

        return $this->toCard();
    }

    /** The user has scanned the code: check their password and what the phone shows, then switch it on. */
    public function twoStepConfirm(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        $secret = $request->session()->get(self::SETUP);

        // Already on (the page that showed the backup codes was reloaded, say):
        // nothing to do, and nothing to complain about.
        if ($user->hasTwoStep()) {
            return $this->toCard();
        }
        if (! is_string($secret) || $secret === '') {
            return $this->toCard()->with('error', 'Please start again: press "Turn on" and scan the new code.');
        }

        $data = $this->validateProof($request);
        $this->refuseWhenLocked($user);

        $step = Totp::verify($secret, $data['code'], null, now()->getTimestamp());
        if ($step === null) {
            $this->wrongCode($user, 'That code is not right. Check the app shows this shop, wait for a new code and try again.');
        }

        $codes = TwoStep::turnOn($user, $secret, $step);
        $request->session()->forget(self::SETUP);
        RateLimiter::clear($this->codeKey($user));

        // Anyone already signed in elsewhere got there with the password
        // alone. Sign those sessions out; this one has just proved both steps.
        $user->endSessions();
        AdminSession::stamp($request, $user);

        // Answered with the page itself, not a redirect: the codes are in
        // this response and nowhere else.
        $request->session()->now('success', 'Two-step sign-in is on. Save your backup codes now — they are shown only once.');

        return response($this->page($request, $codes))->header('Cache-Control', 'no-store');
    }

    /** A fresh set of backup codes; the old ones stop working. */
    public function twoStepCodes(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        if (! $user->hasTwoStep()) {
            return $this->toCard();
        }

        $this->proveItIsYou($request, $user);

        $codes = TwoStep::newBackupCodes($user);

        $request->session()->now('success', 'New backup codes made. The old ones no longer work — save these now, they are shown only once.');

        return response($this->page($request, $codes))->header('Cache-Control', 'no-store');
    }

    public function twoStepOff(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        if (! $user->hasTwoStep()) {
            return $this->toCard();
        }

        $this->proveItIsYou($request, $user);
        TwoStep::turnOff($user);

        return $this->toCard()->with('success', 'Two-step sign-in is off. Signing in now needs only your password.');
    }

    /**
     * Changing two-step needs both steps again — the current password and a
     * code from the app (or a backup code) — so a browser left signed in on
     * somebody's desk cannot quietly switch it off.
     */
    protected function proveItIsYou(Request $request, User $user): void
    {
        $data = $this->validateProof($request);
        $this->refuseWhenLocked($user);

        if (! TwoStep::accepts($user, $data['code'])) {
            $this->wrongCode($user, 'That code is not right. Codes change every 30 seconds and each one works once — wait for a new one and try again.');
        }

        RateLimiter::clear($this->codeKey($user));
    }

    /** @return array{current_password: string, code: string} */
    protected function validateProof(Request $request): array
    {
        return $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'string', 'max:40'],
        ], [
            'current_password.required' => 'Type your current password.',
            'current_password.current_password' => 'Your current password is incorrect.',
            'code.required' => 'Type the 6-digit code from your authenticator app.',
        ]);
    }

    /** Six digits can be guessed in time, so wrong codes on this page are counted per user. */
    protected function refuseWhenLocked(User $user): void
    {
        if (RateLimiter::tooManyAttempts($this->codeKey($user), self::CODE_TRIES)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($this->codeKey($user)) / 60));

            throw ValidationException::withMessages([
                'code' => 'Too many wrong codes. Please wait '.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').'.',
            ]);
        }
    }

    protected function wrongCode(User $user, string $message): never
    {
        RateLimiter::hit($this->codeKey($user), self::CODE_LOCK_SECONDS);

        throw ValidationException::withMessages(['code' => $message]);
    }

    protected function codeKey(User $user): string
    {
        return 'admin-two-step-change|'.$user->getKey();
    }

    protected function toCard()
    {
        return redirect()->to(route('admin.profile').'#two-step');
    }
}
