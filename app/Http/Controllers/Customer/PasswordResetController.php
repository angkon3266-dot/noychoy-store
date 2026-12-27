<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Mail\CustomerPasswordResetMail;
use App\Models\Customer;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Password reset for customers via a one-time code (OTP) sent over SMS.
 * The OTP is held in the cache (10 min) — no extra table needed.
 */
class PasswordResetController extends Controller
{
    protected function cacheKey(string $phone): string
    {
        // Canonical, like the lookup: the code asked for on "+880 17…" must be
        // found again when the next form says "017…".
        return 'pwotp:'.bd_phone($phone);
    }

    /** Wrong codes tried against the code now waiting for this number. */
    protected function triesKey(string $phone): string
    {
        return $this->cacheKey($phone).':tries';
    }

    public const NO_SMS = 'We can\'t send codes by text right now. Message us on WhatsApp and we\'ll help you get back in.';

    public const NO_EMAIL = 'We can\'t send reset emails right now. Message us on WhatsApp and we\'ll help you get back in.';

    /**
     * Can a reset email actually leave the server? The "log" mailer writes it
     * to a file and "array" keeps it in memory; either way nobody receives it.
     * Read after App\Services\MailConfigurator has applied the admin's SMTP.
     */
    protected function mailCanDeliver(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    /**
     * Where to send someone we cannot send a code to: the shop's WhatsApp
     * with the first line written, or the contact page when no number is set.
     * A local 01… number gets the 88 wa.me insists on (as AssistantService).
     */
    protected function helpLink(): array
    {
        $digits = preg_replace('/\D/', '', (string) theme('whatsapp_number'));
        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            $digits = '88'.$digits;
        }

        return $digits !== ''
            ? ['label' => 'Message us on WhatsApp', 'url' => 'https://wa.me/'.$digits.'?text='.rawurlencode('Hi, I need help getting back into my '.store_name().' account.')]
            : ['label' => 'Contact us', 'url' => route('page.contact')];
    }

    public function showForgot(SmsService $sms)
    {
        return \Inertia\Inertia::render('Auth/ForgotPassword', [
            'pageTitle' => 'Forgot password',
            'old' => ['email' => old('email'), 'phone' => old('phone')],
            // Said before she types anything: with SMS switched off the page
            // used to take the number and answer "we sent a code" that was
            // never sent (site review, 2026-12-27). The same for everybody,
            // so it says nothing about which numbers have accounts.
            'smsAvailable' => $sms->isEnabled(),
            'emailAvailable' => $this->mailCanDeliver(),
            'noSmsText' => self::NO_SMS,
            'help' => $this->helpLink(),
        ])->withViewData(['pageTitle' => 'Forgot password']);
    }

    public function sendOtp(Request $request, SmsService $sms)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', new \App\Rules\BdPhone],
        ], ['phone.regex' => 'Enter a valid Bangladeshi mobile number.']);

        // Nothing can be sent: say so, whoever the number belongs to, rather
        // than walk her to a page that waits for a code that is not coming.
        if (! $sms->isEnabled()) {
            return redirect()->route('customer.password.forgot')->withInput()->with('error', self::NO_SMS);
        }

        $customer = Customer::where('phone', bd_phone($data['phone']))->first();

        // Always behave the same way to avoid leaking which numbers exist.
        if ($customer) {
            $otp = (string) random_int(100000, 999999);
            Cache::put($this->cacheKey($data['phone']), ['otp' => Hash::make($otp)], now()->addMinutes(10));
            // A new code starts its own count (reset() says why it is separate).
            Cache::put($this->triesKey($data['phone']), 0, now()->addMinutes(10));

            // Editable template (Admin → Integrations → SMS templates → "Password reset code").
            $template = $sms->template('password_reset') ?: 'Your {store} password reset code is {code}. Valid for {minutes} minutes.';
            $message = strtr($template, [
                '{store}' => store_name(),
                '{code}' => $otp,
                '{minutes}' => '10',
            ]);
            $sms->send($customer->phone, $message);
        }

        return redirect()->route('customer.password.reset', ['phone' => $data['phone']])
            ->with('success', 'If that number has an account, we sent a 6-digit code by SMS.');
    }

    public function showReset(Request $request)
    {
        return \Inertia\Inertia::render('Auth/ResetPassword', [
            'pageTitle' => 'Enter code',
            'phone' => old('phone', $request->query('phone', '')),
        ])->withViewData(['pageTitle' => 'Enter code']);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'otp' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $key = $this->cacheKey($data['phone']);
        $triesKey = $this->triesKey($data['phone']);
        $record = Cache::get($key);

        if (! $record) {
            Cache::forget($triesKey);

            return back()->withInput()->with('error', 'Code expired or too many attempts. Please request a new code.');
        }

        // Count the attempt BEFORE checking it, in one atomic step. The count
        // used to be read, the code checked (a slow hash), and the count
        // written back — so twenty guesses sent at once all read "0 tries"
        // and all got checked, and five-per-code became as many as fit in
        // one burst. increment() cannot be raced: each request gets its own
        // number, and the sixth onward is refused without a check.
        // add() only makes the counter if it is missing, with the same life
        // as the code, so a counter never outlives it.
        Cache::add($triesKey, 0, now()->addMinutes(10));
        $attempt = (int) Cache::increment($triesKey);

        if ($attempt > 5) {
            Cache::forget($key);
            Cache::forget($triesKey);

            return back()->withInput()->with('error', 'Code expired or too many attempts. Please request a new code.');
        }

        if (! Hash::check($data['otp'], $record['otp'])) {
            return back()->withInput()->with('error', 'Incorrect code. Please try again.');
        }

        $customer = Customer::where('phone', bd_phone($data['phone']))->first();
        if (! $customer) {
            return back()->with('error', 'Account not found.');
        }

        $customer->update(['password' => $data['password']]); // hashed cast
        // The code went to the phone and came back: the number is hers. From
        // here the account also shows orders placed on it without signing in
        // (Customer::visibleOrders()).
        $customer->markPhoneVerified();
        Cache::forget($key);
        Cache::forget($triesKey);
        auth('customer')->login($customer);

        return redirect()->route('account')->with('success', 'Password updated — you are now logged in.');
    }

    // ── Email link reset ────────────────────────────────────────────────────

    /** Email a one-time reset link (token held in cache for 60 min). */
    public function sendEmailLink(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        // As sendOtp(): no pretending a link is on its way when no email can
        // leave the server. Said to everyone, account or not.
        if (! $this->mailCanDeliver()) {
            return back()->withInput()->with('error', self::NO_EMAIL);
        }

        $customer = Customer::where('email', $data['email'])->first();

        // Anti-enumeration: always respond the same.
        if ($customer) {
            $token = Str::random(64);
            Cache::put('pwreset:'.hash('sha256', $token), $customer->email, now()->addMinutes(60));
            $url = route('customer.password.email.form', ['token' => $token, 'email' => $customer->email]);
            try {
                Mail::to($customer->email)->send(new CustomerPasswordResetMail($customer, $url));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('success', 'If that email has an account, we sent a password reset link. Please check your inbox.');
    }

    public function showEmailReset(Request $request)
    {
        return \Inertia\Inertia::render('Auth/ResetPasswordEmail', [
            'pageTitle' => 'Choose a new password',
            'token' => $request->query('token', ''),
            'email' => $request->query('email', ''),
        ])->withViewData(['pageTitle' => 'Choose a new password']);
    }

    public function resetViaEmail(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $cacheKey = 'pwreset:'.hash('sha256', $data['token']);
        $email = Cache::get($cacheKey);

        if (! $email || $email !== $data['email']) {
            return back()->withInput()->with('error', 'This reset link is invalid or has expired. Please request a new one.');
        }

        $customer = Customer::where('email', $email)->first();
        if (! $customer) {
            return back()->with('error', 'Account not found.');
        }

        $customer->update(['password' => $data['password']]);
        // The link was sent to this address and came back, so the address is
        // hers (GoogleController reads this before trusting an email match).
        $customer->markEmailVerified();
        Cache::forget($cacheKey);
        auth('customer')->login($customer);

        return redirect()->route('account')->with('success', 'Password updated — you are now logged in.');
    }
}
