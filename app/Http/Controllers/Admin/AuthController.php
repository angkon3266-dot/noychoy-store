<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminSession;
use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Wrong tries one account may have before it is closed to everyone for a while. */
    public const MAX_TRIES = 5;

    /** How long those tries are remembered, and so how long the account stays closed. */
    public const LOCK_SECONDS = 900;

    /** Session key: the password was right and the second step is still owed. */
    public const PENDING = 'admin_two_step_pending';

    /** How long somebody has to type their code before starting again. */
    public const PENDING_SECONDS = 300;

    /** Wrong codes allowed in one sign-in before it goes back to the password. */
    public const CODE_TRIES = 5;

    protected const ROLES = ['admin', 'manager', 'staff'];

    protected const BAD_LOGIN = 'These credentials do not match our records.';

    public function showLogin()
    {
        if (auth()->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // The route's own limit counts tries per IP address, which somebody
        // guessing from many addresses walks straight around. This one counts
        // per account, wherever the tries come from. It is keyed on the
        // stored email when the account exists, so "Owner@…" and "owner@…"
        // (one account, to the database) cannot each have their own tries.
        $account = User::where('email', $data['email'])->first();
        $key = $this->throttleKey($account?->email ?? $data['email']);

        // Refused before the password is even looked at, and in the same
        // words whether or not the email belongs to anyone.
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages(['email' => $this->waitMessage($key)]);
        }

        if (! Auth::validate($data)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            throw ValidationException::withMessages([
                'email' => RateLimiter::tooManyAttempts($key, self::MAX_TRIES)
                    ? self::BAD_LOGIN.' '.$this->waitMessage($key)
                    : self::BAD_LOGIN,
            ]);
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();

        if (! in_array($user->role, self::ROLES, true)) {
            throw ValidationException::withMessages(['email' => 'This account cannot access the admin area.']);
        }

        // Two-step sign-in: a right password is only half of it. Nobody is
        // signed in yet — the session just notes who is owed the second step.
        // The wrong tries are not forgotten here either, or a thief holding
        // the password could reset the count before every batch of codes.
        if ($user->hasTwoStep()) {
            $request->session()->put(self::PENDING, [
                'user' => $user->id,
                'at' => now()->getTimestamp(),
                'remember' => $request->boolean('remember'),
                'tries' => 0,
            ]);
            // A new session id for the half-signed-in state, as for a full sign-in.
            $request->session()->regenerate();

            return redirect()->route('admin.login.code');
        }

        RateLimiter::clear($key);

        return $this->signIn($request, $user, $request->boolean('remember'));
    }

    /** The second page: the code from the authenticator app, or a backup code. */
    public function showCode(Request $request)
    {
        if (auth()->check()) {
            return redirect()->route('admin.dashboard');
        }
        if (! $this->pending($request)) {
            return redirect()->route('admin.login');
        }

        return view('admin.two-step');
    }

    public function code(Request $request)
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return $this->startAgain($request, 'That took too long. Please sign in again.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
        ], [
            'code.required' => 'Type the 6-digit code from your authenticator app.',
        ]);

        // Read again rather than trusted from the session: the account may
        // have been deleted, demoted or had two-step switched off meanwhile.
        $user = User::find($pending['user']);
        if (! $user || ! $user->hasTwoStep() || ! in_array($user->role, self::ROLES, true)) {
            return $this->startAgain($request, 'Please sign in again.');
        }

        // Wrong codes count against the same per-account limit as wrong
        // passwords, so it holds across IP addresses and fresh sign-ins too.
        $key = $this->throttleKey($user->email);
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            return $this->startAgain($request, $this->waitMessage($key));
        }

        if (! TwoStep::accepts($user, $data['code'])) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
                return $this->startAgain($request, $this->waitMessage($key));
            }

            $pending['tries']++;
            if ($pending['tries'] >= self::CODE_TRIES) {
                return $this->startAgain($request, 'Too many wrong codes. Please sign in again.');
            }
            $request->session()->put(self::PENDING, $pending);

            throw ValidationException::withMessages([
                'code' => 'That code is not right. Codes change every 30 seconds and each one works once — wait for a new one and try again.',
            ]);
        }

        $request->session()->forget(self::PENDING);
        RateLimiter::clear($key);

        return $this->signIn($request, $user, (bool) $pending['remember']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /** The one place a user is actually signed in — after every step they owe. */
    protected function signIn(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);

        $request->session()->regenerate();

        // When this session signed in, so a later role change (or two-step
        // being switched on) can tell it is older than the change.
        AdminSession::stamp($request, $user);

        return redirect()->intended(route('admin.dashboard'));
    }

    /**
     * The "password was right" note, if there is one and it is still fresh.
     *
     * @return array{user: int, at: int, remember: bool, tries: int}|null
     */
    protected function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ! isset($pending['user'], $pending['at'])
            || now()->getTimestamp() - (int) $pending['at'] > self::PENDING_SECONDS) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return [
            'user' => (int) $pending['user'],
            'at' => (int) $pending['at'],
            'remember' => (bool) ($pending['remember'] ?? false),
            'tries' => (int) ($pending['tries'] ?? 0),
        ];
    }

    /** Back to the password page, with the reason. */
    protected function startAgain(Request $request, string $why)
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route('admin.login')->withErrors(['email' => $why]);
    }

    protected function throttleKey(string $email): string
    {
        return 'admin-sign-in|'.Str::lower(trim($email));
    }

    protected function waitMessage(string $key): string
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

        return 'Too many tries. Please wait '.$minutes.' '.Str::plural('minute', $minutes).'.';
    }
}
