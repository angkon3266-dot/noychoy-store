<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google" for customers — implemented directly against Google's
 * OAuth2 endpoints (no Socialite dependency, friendlier to shared hosting).
 * Credentials come from Admin → Integrations first, falling back to
 * config/services.php (env GOOGLE_CLIENT_ID/SECRET/REDIRECT).
 */
class GoogleController extends Controller
{
    /** Read a Google setting from the admin Integrations panel, with config fallback. */
    protected function cfg(string $key, $default = null)
    {
        $int = Setting::get('integrations', []);
        $value = is_array($int) ? ($int[$key] ?? null) : null;

        return ($value !== null && $value !== '') ? $value : $default;
    }

    protected function clientId(): ?string { return $this->cfg('google_client_id', config('services.google.client_id')); }
    protected function clientSecret(): ?string { return $this->cfg('google_client_secret', config('services.google.client_secret')); }
    protected function redirectUri(): string { return $this->cfg('google_redirect', config('services.google.redirect')) ?: route('customer.google.callback'); }

    public static function isEnabled(): bool
    {
        return (new self)->configured();
    }

    protected function configured(): bool
    {
        return filled($this->clientId()) && filled($this->clientSecret());
    }

    public function redirect(Request $request)
    {
        if (! $this->configured()) {
            return redirect()->route('customer.login')
                ->with('error', 'Google login is not configured yet.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $params = http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$params);
    }

    public function callback(Request $request)
    {
        if (! $this->configured()) {
            return redirect()->route('customer.login')->with('error', 'Google login is not configured.');
        }

        // CSRF protection on the OAuth round-trip.
        if (! $request->filled('state') || $request->get('state') !== $request->session()->pull('google_oauth_state')) {
            return redirect()->route('customer.login')->with('error', 'Google login expired. Please try again.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('customer.login')->with('error', 'Google login was cancelled.');
        }

        // Exchange the authorization code for tokens.
        $tokenResp = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $request->get('code'),
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenResp->ok() || ! $tokenResp->json('access_token')) {
            return redirect()->route('customer.login')->with('error', 'Could not verify your Google account. Please try again.');
        }

        // Fetch the user's basic profile.
        $profile = Http::withToken($tokenResp->json('access_token'))
            ->get('https://www.googleapis.com/oauth2/v3/userinfo')->json();

        $email = $profile['email'] ?? null;
        $googleId = $profile['sub'] ?? null;
        if (! $email || ! $googleId) {
            return redirect()->route('customer.login')->with('error', 'Google did not return an email address.');
        }

        // An address Google has not confirmed proves nothing about whose it is,
        // so it may not open (or claim) the account that uses it here.
        $confirmed = filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOL);
        if (! $confirmed && ! Customer::where('google_id', $googleId)->exists()) {
            return redirect()->route('customer.login')->with('error', 'Google has not confirmed this email address yet. Confirm it with Google, or log in with your phone number.');
        }

        // Match by google_id, then by email; otherwise create a new account.
        $customer = Customer::where('google_id', $googleId)->first()
            ?? Customer::where('email', $email)->first();

        if ($customer) {
            $customer->forceFill([
                'google_id' => $googleId,
                'avatar' => $profile['picture'] ?? $customer->avatar,
                'name' => $customer->name ?: ($profile['name'] ?? 'Customer'),
            ])->save();
        } else {
            $customer = Customer::create([
                'name' => $profile['name'] ?? 'Customer',
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $profile['picture'] ?? null,
            ]);

            // A brand-new member, exactly like register(): attribute the
            // invite they arrived on, and pay the welcome bonus.
            // This path used to skip both.
            \App\Support\Referral::attach($customer, $request);
            $loyalty = app(\App\Services\LoyaltyService::class);
            if ($loyalty->enabled() && $loyalty->signupPoints() > 0) {
                $loyalty->award($customer, $loyalty->signupPoints(), 'signup', 'Welcome bonus');
            }
        }

        Auth::guard('customer')->login($customer, true);
        $request->session()->regenerate();

        return redirect()->intended(route('account'))->with('success', 'Signed in with Google.');
    }
}
