<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Recaller;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Signs a back-office session out when the account behind it has changed
 * since that session signed in.
 *
 * Two rules, checked on every admin request:
 *
 *  1. The password. Laravel's own AuthenticateSession (the parent class) keeps
 *     a fingerprint of the password in the session and ends the session when
 *     the password no longer matches it — so changing a password signs every
 *     other browser out, and the one that made the change carries on.
 *
 *  2. `users.sessions_valid_after`. Set when a user's role is changed or
 *     two-step sign-in is switched on (User::endSessions()). A session that
 *     signed in at or before that moment is over. Sessions live in Redis in
 *     production and cannot be looked up by user to be deleted, so each one
 *     carries the time it signed in and is judged when it next turns up.
 *
 * It extends the framework class rather than sitting beside it because
 * Laravel sorts AuthenticateSession ahead of the route's other middleware,
 * and rule 2 has to run first: it also clears notes left in the session by a
 * different user, which the parent would otherwise read as a changed password.
 */
class AdminSession extends AuthenticateSession
{
    /** Session key: who signed in here, and when — ['user' => id, 'at' => unix time]. */
    public const KEY = 'admin_sign_in';

    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && ($user = $request->user()) instanceof User) {
            $this->checkSignInTime($request, $user);
        }

        return parent::handle($request, $next);
    }

    /**
     * Note in the session that this user has just signed in. Called by the
     * sign-in itself, and by a page that has just ended the user's other
     * sessions and wants the one in hand to carry on.
     */
    public static function stamp(Request $request, User $user): void
    {
        // One second past the cut-off at the earliest: a sign-in in the same
        // second as the change that ended the old sessions is a new one.
        $cutoff = $user->sessions_valid_after?->getTimestamp() ?? 0;

        $request->session()->put(self::KEY, [
            'user' => $user->getAuthIdentifier(),
            'at' => max(now()->getTimestamp(), $cutoff + 1),
        ]);
    }

    protected function checkSignInTime(Request $request, User $user): void
    {
        $session = $request->session();
        $note = $session->get(self::KEY);

        // Notes about somebody else's sign-in say nothing about this user.
        // A real browser never gets here — signing out wipes the session —
        // but a session handed from one user to another (the test suite's
        // actingAs) must start clean instead of being judged by the previous
        // user's password and sign-in time.
        if (is_array($note) && (string) ($note['user'] ?? '') !== (string) $user->getAuthIdentifier()) {
            $session->forget([self::KEY, 'password_hash_'.$this->auth->getDefaultDriver()]);
            $note = null;
        }

        $signedInAt = is_array($note) ? (int) ($note['at'] ?? 0) : null;
        $cutoff = $user->sessions_valid_after?->getTimestamp();

        if ($signedInAt === null) {
            // No note: a session from before this check existed, or one that
            // "remember me" has just restored. With nothing to compare it
            // against it is taken as it comes. Once a cut-off exists, only the
            // remember-me cookie can vouch for it: ending a user's sessions
            // also replaces their remember-me token, so a cookie that still
            // matches was handed out by a sign-in after the cut-off.
            if ($cutoff !== null && ! $this->holdsCurrentRememberCookie($request, $user)) {
                $this->signOut($request);
            }

            static::stamp($request, $user);

            return;
        }

        if ($cutoff !== null && $signedInAt <= $cutoff) {
            $this->signOut($request);
        }
    }

    /** Does this browser carry the user's current remember-me cookie? */
    protected function holdsCurrentRememberCookie(Request $request, User $user): bool
    {
        $guard = $this->auth->guard();
        $cookie = $request->cookies->get($guard->getRecallerName());
        $token = (string) $user->getRememberToken();

        if (! is_string($cookie) || $cookie === '' || $token === '') {
            return false;
        }

        $recaller = new Recaller($cookie);

        return $recaller->valid()
            && (string) $recaller->id() === (string) $user->getAuthIdentifier()
            && hash_equals($token, (string) $recaller->token())
            && hash_equals($guard->hashPasswordForCookie($user->getAuthPassword()), (string) $recaller->hash());
    }

    /**
     * End this session only. Not Auth::logout(): that would also replace the
     * remember-me token, and a stale session must not be able to sign the
     * user's newer devices out.
     *
     * @throws AuthenticationException sent to the admin sign-in page (a JSON caller gets a 401)
     */
    protected function signOut(Request $request): never
    {
        $this->auth->guard()->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('status', 'You were signed out because your account was changed. Please sign in again.');

        throw new AuthenticationException('Unauthenticated.', [$this->auth->getDefaultDriver()]);
    }
}
