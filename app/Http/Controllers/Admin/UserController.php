<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', [
            'users' => User::orderBy('name')->get(),
            'roles' => User::ROLES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ], [
            'password.min' => 'The password needs at least 10 characters.',
        ]);

        User::create($data); // password hashed by cast

        return back()->with('success', 'User created.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            // Existing passwords are left alone; only a new one has to meet this.
            'password' => ['nullable', 'string', 'min:10'],
        ], [
            'password.min' => 'The new password needs at least 10 characters.',
        ]);

        // Don't let the last admin be demoted.
        if ($user->role === 'admin' && $data['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'You cannot demote the only administrator.');
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $roleChanged = $data['role'] !== $user->role;
        $passwordChanged = isset($data['password']);

        $user->fill($data);
        if ($passwordChanged) {
            // A new password already ends that user's sessions and saved
            // remember-me cookies — both carry a fingerprint of the old one
            // (AdminSession). A new token as well costs nothing and does not
            // lean on that alone.
            $user->setRememberToken(Str::random(60));
        }
        $user->save();

        if ($passwordChanged && $user->is($request->user())) {
            // Your own password, changed from this list instead of My
            // profile: this browser carries on, like it does there. The
            // sign-in has to be told about the saved row first, or it would
            // go on comparing against the old password and sign you out.
            Auth::setUser($user);
            Auth::logoutOtherDevices($data['password']);
        }

        if ($roleChanged) {
            // The role is read fresh on every request, so the new one applies
            // at once. Ending the sessions as well means whoever is signed in
            // as this user — on any device, remembered or not — has to sign
            // in again. That includes this browser when you change your own.
            $user->endSessions();
        }

        return back()->with('success', match (true) {
            $roleChanged => 'User updated. They have been signed out and will need to sign in again.',
            $passwordChanged => 'User updated. Their new password has signed them out on their other devices.',
            default => 'User updated.',
        });
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'You cannot delete the only administrator.');
        }

        $user->delete();

        return back()->with('success', 'User deleted.');
    }
}
