<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return \Inertia\Inertia::render('Auth/Login', [
            'pageTitle' => 'Login',
            'old' => ['phone' => old('phone')],
        ])->withViewData(['pageTitle' => 'Login']);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        // Phones are stored canonically (01XXXXXXXXX) — normalise the input the
        // same way and match exactly, so a partial number can't hit the wrong
        // account (and the query can use the phone index).
        $customer = Customer::where('phone', bd_phone($data['phone']))->whereNotNull('password')->first();

        if (! $customer || ! Hash::check($data['password'], $customer->password)) {
            throw ValidationException::withMessages(['phone' => 'Invalid phone or password.']);
        }

        Auth::guard('customer')->login($customer, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('account'));
    }

    public function showRegister(Request $request)
    {
        $inviter = \App\Support\Referral::pending($request);

        return \Inertia\Inertia::render('Auth/Register', [
            'pageTitle' => 'Register',
            'old' => [
                'name' => old('name'),
                'phone' => old('phone'),
                'email' => old('email'),
            ],
            // Named so the page can say who invited them and what it is worth.
            'invitedBy' => $inviter ? [
                'name' => $inviter->firstName(),
                'points' => app(\App\Services\LoyaltyService::class)->referralPoints(),
            ] : null,
        ])->withViewData(['pageTitle' => 'Register']);
    }

    public function register(Request $request)
    {
        // Canonicalise before validating, or "unique" compares the typed string
        // against stored 01… numbers and lets a duplicate through — which the
        // model mutator would then turn into a database constraint error.
        $request->merge(['phone' => bd_phone($request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', new \App\Rules\BdPhone, 'unique:customers,phone'],
            'email' => ['nullable', 'email', 'max:160', 'unique:customers,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'phone.regex' => 'Please enter a valid Bangladeshi mobile number (e.g. 01XXXXXXXXX).',
            // Ordering as a guest makes the account row, so this is mostly a
            // buyer who never had a password rather than a second sign-up.
            'phone.unique' => 'This number already has an account, from an earlier order or sign-up. Use "Forgot password" on the login page to set a password for it.',
            'email.unique' => 'This email already has an account. Log in, or use "Forgot password" to set a new password.',
        ]);

        $customer = Customer::create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
        ]);

        // Arrived on a member's invite link? Attribute it (paid on first delivery).
        \App\Support\Referral::attach($customer, $request);

        // Welcome loyalty bonus (Admin → Offers → Loyalty & points).
        $loyalty = app(\App\Services\LoyaltyService::class);
        if ($loyalty->enabled() && $loyalty->signupPoints() > 0) {
            $loyalty->award($customer, $loyalty->signupPoints(), 'signup', 'Welcome bonus');
        }

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('account')
            ->with('success', 'Welcome to '.store_name().'!')
            ->with('prompt_push', 'register');   // per-trigger key; see Shared/Chrome/PushPrompt.jsx
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
