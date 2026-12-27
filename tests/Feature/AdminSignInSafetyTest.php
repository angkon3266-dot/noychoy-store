<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Middleware\AdminSession;
use App\Models\User;
use App\Support\AdminNav;
use App\Support\Totp;
use App\Support\TwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The back-office sign-in, hardened on 27 Dec 2026. Three things are pinned:
 *
 *  1. Wrong tries are counted per account, not only per IP address, so
 *     guessing from many addresses meets the same wall.
 *  2. A changed password or role ends that user's other sessions, although
 *     sessions cannot be deleted by user (they live in Redis in production).
 *  3. Two-step sign-in: off unless a user turns it on; once on, a right
 *     password alone signs nobody in.
 *
 * The clock is frozen (travelTo), so a code is "now" for the whole test and
 * moving on 30 seconds is a deliberate step.
 */
class AdminSignInSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'correct-horse-battery';

    protected int $ip = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-27 10:00:10'));
    }

    protected function user(string $role = 'admin', string $password = self::PASSWORD): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'@signin.test',
            'password' => $password, // hashed by the cast
            'role' => $role,
        ]);
    }

    /** Two-step already on for this user. Returns [secret, backup codes]. */
    protected function withTwoStep(User $user): array
    {
        $secret = Totp::newSecret();
        // Switched on "a while ago", so the code on the phone right now is unused.
        $codes = TwoStep::turnOn($user, $secret, Totp::stepAt(now()->getTimestamp()) - 10);

        return [$secret, $codes];
    }

    /** What the phone shows right now. */
    protected function codeNow(string $secret): string
    {
        return Totp::codeAt($secret, now()->getTimestamp());
    }

    /** A code that is certainly not right, now or one step either side. */
    protected function wrongCode(string $secret): string
    {
        $near = [];
        foreach ([-1, 0, 1] as $offset) {
            $near[] = Totp::codeForStep($secret, Totp::stepAt(now()->getTimestamp()) + $offset);
        }
        foreach (['000000', '111111', '222222', '333333'] as $candidate) {
            if (! in_array($candidate, $near, true)) {
                return $candidate;
            }
        }

        return '444444';
    }

    /**
     * Each request from a different address: the route's own per-IP limit
     * (5 a minute) is not what these tests are about, and an attacker who
     * rotates addresses is exactly who the per-account limit is for.
     */
    protected function fromNewAddress(): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.20.'.intdiv(++$this->ip, 250).'.'.($this->ip % 250 + 1)]);
    }

    protected function signIn(string $email, string $password = self::PASSWORD, array $extra = [])
    {
        return $this->fromNewAddress()->post(route('admin.login.post'), ['email' => $email, 'password' => $password] + $extra);
    }

    protected function typeCode(string $code)
    {
        return $this->fromNewAddress()->post(route('admin.login.code.post'), ['code' => $code]);
    }

    /**
     * Requests in one test share a session, like one browser. This starts a
     * second browser: nobody signed in, and whatever session it is handed.
     */
    protected function anotherBrowser(array $session = []): static
    {
        Auth::forgetGuards();
        // invalidate(), not flush(): the array driver would read the last
        // request's saved session straight back in under the same id.
        $this->app['session']->driver()->invalidate();

        return $this->withSession($session);
    }

    /** The session a browser holds after this user signed in at $signedInAt. */
    protected function sessionOf(User $user, int $signedInAt): array
    {
        $guard = Auth::guard('web');

        return [
            $guard->getName() => $user->id,
            'password_hash_web' => $guard->hashPasswordForCookie($user->password),
            AdminSession::KEY => ['user' => $user->id, 'at' => $signedInAt],
        ];
    }

    // ── The codes themselves ────────────────────────────────────────────────

    public function test_codes_match_the_rfc_6238_table(): void
    {
        // RFC 6238, Appendix B: the SHA-1 rows. The shared secret is the
        // ASCII string "12345678901234567890"; the table lists 8-digit codes.
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);

        $table = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];

        foreach ($table as $time => $expected) {
            $this->assertSame($expected, Totp::codeAt($secret, $time, 8), "8 digits at $time");
            // The six digits an app shows are the last six of the same number.
            $this->assertSame(substr($expected, 2), Totp::codeAt($secret, $time), "6 digits at $time");
        }
    }

    public function test_a_new_secret_is_twenty_random_bytes_in_base32(): void
    {
        $secret = Totp::newSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertSame(20, strlen(Totp::base32Decode($secret)));
        $this->assertNotSame($secret, Totp::newSecret());

        // Typed by hand off the screen — spaces and lower case are forgiven.
        $this->assertSame(Totp::base32Decode($secret), Totp::base32Decode(strtolower(Totp::readable($secret))));

        $this->assertSame(
            'otpauth://totp/Noy%20Choy:owner%40shop.test?secret='.$secret.'&issuer=Noy%20Choy',
            Totp::uri($secret, 'owner@shop.test', 'Noy Choy'),
        );
    }

    public function test_a_code_is_taken_one_step_either_side_and_never_twice(): void
    {
        $secret = Totp::newSecret();
        $now = 1_800_000_015;
        $step = Totp::stepAt($now);

        $this->assertSame($step, Totp::verify($secret, Totp::codeForStep($secret, $step), null, $now));
        // A phone whose clock is half a minute off, either way.
        $this->assertSame($step - 1, Totp::verify($secret, Totp::codeForStep($secret, $step - 1), null, $now));
        $this->assertSame($step + 1, Totp::verify($secret, Totp::codeForStep($secret, $step + 1), null, $now));
        // Further off than that is wrong.
        $this->assertNull(Totp::verify($secret, Totp::codeForStep($secret, $step - 2), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::codeForStep($secret, $step + 2), null, $now));

        // Used once: that step, and every step before it, is finished.
        $this->assertNull(Totp::verify($secret, Totp::codeForStep($secret, $step), $step, $now));
        $this->assertNull(Totp::verify($secret, Totp::codeForStep($secret, $step - 1), $step, $now));
        $this->assertSame($step + 1, Totp::verify($secret, Totp::codeForStep($secret, $step + 1), $step, $now));

        // Not six digits is never a code.
        $this->assertNull(Totp::verify($secret, '12345', null, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
        $this->assertNull(Totp::verify($secret, '', null, $now));
    }

    // ── Signing in without two-step: as before ──────────────────────────────

    public function test_signing_in_without_two_step_works_as_it_always_did(): void
    {
        $user = $this->user();

        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, session(AdminSession::KEY)['user']);
        $this->get(route('admin.profile'))->assertOk()->assertSee('Two-step sign-in');

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_a_wrong_password_and_an_unknown_email_are_told_the_same_thing(): void
    {
        $user = $this->user();

        $known = $this->signIn($user->email, 'not-the-password');
        $unknown = $this->signIn('nobody@signin.test', 'not-the-password');

        $known->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $unknown->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    // ── 1. Tries are counted per account ────────────────────────────────────

    public function test_five_wrong_tries_close_the_account_whatever_address_they_come_from(): void
    {
        $user = $this->user();

        for ($i = 1; $i <= 4; $i++) {
            $this->signIn($user->email, 'guess-'.$i)
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }
        // The fifth says so.
        $this->signIn($user->email, 'guess-5')->assertSessionHasErrors([
            'email' => 'These credentials do not match our records. Too many tries. Please wait 15 minutes.',
        ]);

        // Closed to everyone now — the right password from a new address included.
        $this->signIn($user->email)->assertSessionHasErrors(['email' => 'Too many tries. Please wait 15 minutes.']);
        $this->assertGuest();

        // The same account in other capitals shares the count.
        $this->signIn(strtoupper($user->email))->assertSessionHasErrors(['email']);
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_email_nobody_has_is_closed_in_the_same_words(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signIn('nobody@signin.test', 'guess-'.$i);
        }

        $this->signIn('nobody@signin.test', 'guess-6')
            ->assertSessionHasErrors(['email' => 'Too many tries. Please wait 15 minutes.']);
    }

    public function test_signing_in_forgets_the_wrong_tries(): void
    {
        $user = $this->user();

        foreach ([1, 2] as $round) {
            for ($i = 1; $i <= 4; $i++) {
                $this->signIn($user->email, 'guess-'.$i)->assertSessionHasErrors(['email']);
            }
            // Four wrong, then right — twice over. Had the first four still
            // counted, the second round would have closed the account.
            $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->post(route('admin.logout'));
            $this->assertGuest();
        }
    }

    // ── 3. Two-step sign-in ─────────────────────────────────────────────────

    public function test_with_two_step_on_the_password_alone_signs_nobody_in(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);

        $this->signIn($user->email)->assertRedirect(route('admin.login.code'));

        $this->assertGuest();
        $this->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.login.code'))->assertOk()->assertSee('One more step')->assertSee('backup codes');

        // A wrong code, then the right one.
        $this->typeCode($this->wrongCode($secret))->assertSessionHasErrors(['code']);
        $this->assertGuest();

        $this->typeCode($this->codeNow($secret))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has(AuthController::PENDING));
        $this->get(route('admin.profile'))->assertOk();
    }

    public function test_the_code_page_is_only_for_somebody_who_has_typed_the_password(): void
    {
        $this->get(route('admin.login.code'))->assertRedirect(route('admin.login'));
        $this->typeCode('123456')->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_a_code_that_has_been_used_cannot_be_used_again(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);
        $code = $this->codeNow($secret);

        $this->signIn($user->email);
        $this->typeCode($code)->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.logout'));

        // Somebody who watched it being typed, with the password too, while
        // the code is still on the phone's screen.
        $this->signIn($user->email)->assertRedirect(route('admin.login.code'));
        $this->typeCode($code)->assertSessionHasErrors(['code']);
        $this->assertGuest();

        // The next code the phone shows is fine.
        $this->travel(Totp::PERIOD)->seconds();
        $this->typeCode($this->codeNow($secret))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_backup_code_signs_in_once(): void
    {
        $user = $this->user();
        [, $codes] = $this->withTwoStep($user);
        $this->assertCount(TwoStep::BACKUP_CODES, $codes);

        $this->signIn($user->email);
        $this->typeCode($codes[0])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(TwoStep::BACKUP_CODES - 1, TwoStep::backupCodesLeft($user->fresh()));
        $this->post(route('admin.logout'));

        // Spent.
        $this->signIn($user->email);
        $this->typeCode($codes[0])->assertSessionHasErrors(['code']);
        $this->assertGuest();

        // Another one, typed in capitals without the dash, is the same code.
        $this->typeCode(strtoupper(str_replace('-', '', $codes[1])))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(TwoStep::BACKUP_CODES - 2, TwoStep::backupCodesLeft($user->fresh()));
    }

    public function test_the_second_step_has_to_be_done_within_five_minutes(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);

        $this->signIn($user->email)->assertRedirect(route('admin.login.code'));

        $this->travel(AuthController::PENDING_SECONDS + 1)->seconds();

        $this->typeCode($this->codeNow($secret))
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email' => 'That took too long. Please sign in again.']);
        $this->assertGuest();
        $this->get(route('admin.login.code'))->assertRedirect(route('admin.login'));
    }

    public function test_five_wrong_codes_go_back_to_the_password_and_close_the_account(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);
        $wrong = $this->wrongCode($secret);

        $this->signIn($user->email);
        for ($i = 1; $i <= 4; $i++) {
            $this->typeCode($wrong)->assertSessionHasErrors(['code']);
        }
        $this->typeCode($wrong)
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email' => 'Too many tries. Please wait 15 minutes.']);
        $this->assertFalse(session()->has(AuthController::PENDING));

        // Starting again with the right password does not buy five more codes.
        $this->signIn($user->email)->assertSessionHasErrors(['email' => 'Too many tries. Please wait 15 minutes.']);
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->signIn($user->email)->assertRedirect(route('admin.login.code'));
        $this->typeCode($this->codeNow($secret))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_right_password_does_not_wipe_the_count_before_the_code(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);

        for ($i = 1; $i <= 4; $i++) {
            $this->signIn($user->email, 'guess-'.$i);
        }
        $this->signIn($user->email)->assertRedirect(route('admin.login.code'));

        // The fifth wrong try on this account, although it is the first code.
        $this->typeCode($this->wrongCode($secret))
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email' => 'Too many tries. Please wait 15 minutes.']);
        $this->assertGuest();
    }

    public function test_remember_me_is_only_handed_out_after_the_code(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);
        $cookie = Auth::guard('web')->getRecallerName();

        $this->signIn($user->email, self::PASSWORD, ['remember' => '1'])
            ->assertRedirect(route('admin.login.code'))
            ->assertCookieMissing($cookie);
        $this->assertNull($user->fresh()->remember_token);

        $this->typeCode($this->codeNow($secret))
            ->assertRedirect(route('admin.dashboard'))
            ->assertCookie($cookie);
        $this->assertNotNull($user->fresh()->remember_token);
    }

    // ── 2. A changed password or role ends the other sessions ───────────────

    public function test_changing_your_own_password_keeps_this_browser_and_signs_out_the_others(): void
    {
        $user = $this->user();
        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));

        // A second browser, signed in with the same (old) password.
        $elsewhere = $this->sessionOf($user, now()->getTimestamp());

        $this->from(route('admin.profile'))->put(route('admin.profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => self::PASSWORD,
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertRedirect(route('admin.profile'))->assertSessionHasNoErrors();

        // This browser carries on…
        $this->get(route('admin.profile'))->assertOk();
        $this->assertAuthenticatedAs($user);

        // …the other one is signed out the next time it asks for anything.
        $this->anotherBrowser($elsewhere)->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->assertGuest();

        // And only the new password signs in.
        $this->anotherBrowser();
        $this->signIn($user->email)->assertSessionHasErrors(['email']);
        $this->signIn($user->email, 'a-brand-new-password')->assertRedirect(route('admin.dashboard'));
    }

    public function test_an_administrator_setting_somebodys_password_signs_them_out(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');
        $staff->forceFill(['remember_token' => 'remembered-on-the-old-password'])->save();
        $theirs = $this->sessionOf($staff, now()->getTimestamp());

        $this->actingAs($admin)->put(route('admin.users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff',
            'password' => 'set-by-the-owner',
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('remembered-on-the-old-password', $staff->fresh()->remember_token);
        // The role did not change, so only the password rule is at work here.
        $this->assertNull($staff->fresh()->sessions_valid_after);

        $this->anotherBrowser($theirs)->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_changing_a_role_signs_that_user_out_everywhere(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');
        $staff->forceFill(['remember_token' => 'old-remember-token'])->save();

        // Signed in a minute before the change.
        $before = $this->sessionOf($staff, now()->getTimestamp());
        $this->travel(1)->minutes();

        $this->actingAs($admin)->put(route('admin.users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'manager',
        ])->assertSessionHasNoErrors();

        $staff->refresh();
        $this->assertSame('manager', $staff->role);
        $this->assertNotNull($staff->sessions_valid_after);
        $this->assertNotSame('old-remember-token', $staff->remember_token);

        // The old session is refused, and told why on the sign-in page.
        $this->anotherBrowser($before)->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->get(route('admin.login'))->assertOk()->assertSee('You were signed out because your account was changed');

        // So is one signed in at the very second of the change, and one that
        // carries no sign-in time at all.
        $atTheChange = $this->sessionOf($staff, $staff->sessions_valid_after->getTimestamp());
        $this->anotherBrowser($atTheChange)->get(route('admin.profile'))->assertRedirect(route('admin.login'));

        $noNote = $atTheChange;
        unset($noNote[AdminSession::KEY]);
        $this->anotherBrowser($noNote)->get(route('admin.profile'))->assertRedirect(route('admin.login'));

        // Signing in again afterwards works, with the new role.
        $this->anotherBrowser();
        $this->signIn($staff->email)->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.profile'))->assertOk();
        $this->get(route('admin.products.index'))->assertOk();
    }

    public function test_saving_a_user_without_changing_role_or_password_ends_nothing(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');
        $theirs = $this->sessionOf($staff, now()->getTimestamp());

        $this->actingAs($admin)->put(route('admin.users.update', $staff), [
            'name' => 'Renamed', 'email' => $staff->email, 'role' => 'staff',
        ])->assertSessionHasNoErrors();

        $this->assertNull($staff->fresh()->sessions_valid_after);
        $this->anotherBrowser($theirs)->get(route('admin.profile'))->assertOk();
    }

    public function test_deleting_a_user_ends_their_session(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');
        $theirs = $this->sessionOf($staff, now()->getTimestamp());

        $this->actingAs($admin)->delete(route('admin.users.destroy', $staff))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);

        $this->anotherBrowser($theirs)->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_a_current_remember_me_cookie_vouches_for_a_session_with_no_sign_in_time(): void
    {
        $user = $this->user('staff');
        $user->endSessions(); // a cut-off now exists, and a new remember-me token
        $user->refresh();

        $guard = Auth::guard('web');
        $session = [$guard->getName() => $user->id];
        $cookie = fn (string $token) => $user->id.'|'.$token.'|'.$guard->hashPasswordForCookie($user->password);

        // "Remember me" restored this session after the cut-off: its cookie
        // carries the token made at the cut-off, so it is let in and stamped.
        $this->anotherBrowser($session)
            ->withCookie($guard->getRecallerName(), $cookie($user->remember_token))
            ->get(route('admin.profile'))->assertOk();
        $this->assertGreaterThan($user->sessions_valid_after->getTimestamp(), session(AdminSession::KEY)['at']);

        // A cookie from before the cut-off carries the old token: refused.
        $this->anotherBrowser($session)
            ->withCookie($guard->getRecallerName(), $cookie('the-token-before-the-cut-off'))
            ->get(route('admin.profile'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_a_new_password_needs_ten_characters_but_an_old_short_one_still_signs_in(): void
    {
        $admin = $this->user('admin', 'short1'); // made before the rule
        $this->signIn($admin->email, 'short1')->assertRedirect(route('admin.dashboard'));

        $this->put(route('admin.profile.update'), [
            'name' => $admin->name, 'email' => $admin->email,
            'current_password' => 'short1', 'password' => 'nine-char', 'password_confirmation' => 'nine-char',
        ])->assertSessionHasErrors(['password']);

        $this->post(route('admin.users.store'), [
            'name' => 'New', 'email' => 'new@signin.test', 'password' => 'nine-char', 'role' => 'staff',
        ])->assertSessionHasErrors(['password']);
        $this->assertDatabaseMissing('users', ['email' => 'new@signin.test']);

        $this->post(route('admin.users.store'), [
            'name' => 'New', 'email' => 'new@signin.test', 'password' => 'ten-chars!', 'role' => 'staff',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new@signin.test']);

        $staff = User::where('email', 'new@signin.test')->first();
        $this->put(route('admin.users.update', $staff), [
            'name' => 'New', 'email' => 'new@signin.test', 'role' => 'staff', 'password' => 'nine-char',
        ])->assertSessionHasErrors(['password']);
    }

    // ── Turning two-step on and off (My profile) ────────────────────────────

    public function test_turning_two_step_on_needs_the_password_and_a_code_from_the_app(): void
    {
        $user = $this->user('staff'); // every role has a profile
        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));
        $elsewhere = $this->sessionOf($user, now()->getTimestamp());

        $this->get(route('admin.profile'))->assertOk()->assertSee('Turn on')
            ->assertSee('your developer can switch this off from the server');

        // "Turn on" shows a code to scan and the same secret as text; the
        // account itself is untouched until the phone is proved.
        $this->post(route('admin.profile.two-step.start'))->assertRedirect();
        $secret = session(ProfileController::SETUP);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->get(route('admin.profile'))->assertOk()
            ->assertSee('<svg', false)
            ->assertSee(Totp::readable($secret));
        $this->assertFalse($user->fresh()->hasTwoStep());

        $confirm = fn (string $password, string $code) => $this->from(route('admin.profile'))
            ->post(route('admin.profile.two-step.confirm'), ['current_password' => $password, 'code' => $code]);

        // A right code with the wrong password, and the other way round.
        $confirm('not-my-password', $this->codeNow($secret))->assertSessionHasErrors(['current_password']);
        $this->assertFalse($user->fresh()->hasTwoStep());
        $confirm(self::PASSWORD, $this->wrongCode($secret))->assertSessionHasErrors(['code']);
        $this->assertFalse($user->fresh()->hasTwoStep());

        // Both right.
        // Both right: the answer is the page itself, carrying the backup codes.
        $response = $confirm(self::PASSWORD, $this->codeNow($secret))->assertOk();
        $codes = $response->viewData('backupCodes');
        $this->assertCount(TwoStep::BACKUP_CODES, $codes);
        $this->assertCount(TwoStep::BACKUP_CODES, array_unique($codes));
        $response->assertSee($codes[0])->assertSee($codes[7])->assertSee('shown only once')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue($user->fresh()->hasTwoStep());
        $this->assertFalse(session()->has(ProfileController::SETUP));

        // They are in that one answer and nowhere else: not kept in the
        // session, and not on the page the next time it is opened.
        $this->assertStringNotContainsString($codes[0], json_encode(session()->all()));
        $this->get(route('admin.profile'))->assertOk()->assertDontSee($codes[0])->assertSee('Backup codes left');

        // Neither the secret nor a backup code can be read out of the database…
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($secret, (string) $row->two_factor_secret);
        $this->assertSame($secret, $user->fresh()->two_factor_secret);
        foreach ($user->fresh()->two_factor_recovery_codes as $stored) {
            $this->assertNotContains($stored, $codes);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $stored);
        }
        // …or out of the model when it is turned into JSON.
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->fresh()->toArray());

        // The code that proved the phone cannot also sign in.
        $this->assertFalse(TwoStep::accepts($user->fresh(), $this->codeNow($secret)));

        // Browsers signed in with the password alone are signed out; this one is not.
        $this->get(route('admin.profile'))->assertOk();
        $this->anotherBrowser($elsewhere)->get(route('admin.profile'))->assertRedirect(route('admin.login'));
    }

    public function test_new_backup_codes_and_turning_it_off_need_both_steps_again(): void
    {
        $user = $this->user();
        [$secret, $old] = $this->withTwoStep($user);
        $this->actingAs($user);

        $this->get(route('admin.profile'))->assertOk()
            ->assertSee('Backup codes left')
            ->assertSee('On since 27 Dec 2026')
            ->assertDontSee('Scan this code');

        $post = fn (string $route, string $method, string $password, string $code) => $this->from(route('admin.profile'))
            ->{$method}(route($route), ['current_password' => $password, 'code' => $code]);

        // New backup codes.
        $post('admin.profile.two-step.codes', 'post', 'not-my-password', $this->codeNow($secret))->assertSessionHasErrors(['current_password']);
        $post('admin.profile.two-step.codes', 'post', self::PASSWORD, $this->wrongCode($secret))->assertSessionHasErrors(['code']);
        $made = $post('admin.profile.two-step.codes', 'post', self::PASSWORD, $this->codeNow($secret))->assertOk();

        $new = $made->viewData('backupCodes');
        $made->assertSee($new[0]);
        $this->assertCount(TwoStep::BACKUP_CODES, $new);
        $this->assertSame([], array_intersect($old, $new));
        $this->assertFalse(TwoStep::accepts($user->fresh(), $old[0]), 'the old backup codes stop working');

        // Turning it off: the app code just used will not do twice…
        $post('admin.profile.two-step.off', 'delete', self::PASSWORD, $this->codeNow($secret))->assertSessionHasErrors(['code']);
        $this->assertTrue($user->fresh()->hasTwoStep());
        // …a backup code will.
        $post('admin.profile.two-step.off', 'delete', self::PASSWORD, $new[0])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->hasTwoStep());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);

        // And signing in is back to the password alone.
        $this->anotherBrowser();
        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));
    }

    public function test_wrong_codes_on_the_profile_page_are_counted_too(): void
    {
        $user = $this->user();
        [$secret] = $this->withTwoStep($user);
        $this->actingAs($user);

        $off = fn (string $code) => $this->from(route('admin.profile'))
            ->delete(route('admin.profile.two-step.off'), ['current_password' => self::PASSWORD, 'code' => $code]);

        for ($i = 1; $i <= 5; $i++) {
            $off($this->wrongCode($secret))->assertSessionHasErrors(['code']);
        }

        // Even the right code now waits.
        $off($this->codeNow($secret))->assertSessionHasErrors(['code' => 'Too many wrong codes. Please wait 15 minutes.']);
        $this->assertTrue($user->fresh()->hasTwoStep());
    }

    public function test_the_server_command_switches_two_step_off(): void
    {
        $user = $this->user();
        $this->withTwoStep($user);

        $this->artisan('admin:two-step-off', ['email' => 'nobody@signin.test'])->assertFailed();
        $this->assertTrue($user->fresh()->hasTwoStep());

        $this->artisan('admin:two-step-off', ['email' => $user->email])->assertSuccessful();

        $user->refresh();
        $this->assertFalse($user->hasTwoStep());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_last_step);

        // Password alone again.
        $this->signIn($user->email)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_admin_search_finds_two_step_sign_in(): void
    {
        foreach (['admin', 'manager', 'staff'] as $role) {
            $entry = collect(AdminNav::searchIndex($this->user($role)))->firstWhere('label', 'Two-step sign-in');

            $this->assertNotNull($entry, "$role cannot find it");
            $this->assertStringEndsWith('/admin/profile#two-step', $entry['url']);
        }
    }
}
