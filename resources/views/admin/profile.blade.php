@extends('layouts.admin')
@section('title', 'My profile')
@section('heading', 'My profile')

@section('content')
<div class="max-w-lg">
    {{-- "Saved" and other one-line notices are shown by the layout, above the page. --}}
    @if($errors->any())<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-2.5 text-sm"><ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="card p-6">
        <form action="{{ route('admin.profile.update') }}" method="POST" class="space-y-4">
            @csrf @method('PUT')
            <div><label class="label">Name</label><input name="name" value="{{ old('name', $user->name) }}" class="input" required></div>
            <div><label class="label">Email (login)</label><input name="email" type="email" value="{{ old('email', $user->email) }}" class="input" required></div>

            <hr class="border-ink-100">
            <p class="text-sm text-ink-700/60">Leave password fields blank to keep your current password. A new password needs at least 10 characters, and signs you out on every other device.</p>
            <div><label class="label">Current password</label><input name="current_password" type="password" class="input" autocomplete="current-password"></div>
            <div><label class="label">New password</label><input name="password" type="password" class="input" autocomplete="new-password" minlength="10"></div>
            <div><label class="label">Confirm new password</label><input name="password_confirmation" type="password" class="input" autocomplete="new-password"></div>

            <button class="btn-primary">Save changes</button>
        </form>
    </div>

    {{-- Two-step sign-in (App\Support\TwoStep). Each user switches it on for
         their own account. These forms are plain page loads on purpose
         (data-no-ajax): the page they come back to shows a QR code or backup
         codes that exist for one request only. --}}
    <div class="card p-6 mt-6" id="two-step">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold">Two-step sign-in</h2>
            @if($twoStepOn)
                <span class="badge bg-green-50 text-green-800">On</span>
            @else
                <span class="badge bg-ink-100 text-ink-700">Off</span>
            @endif
        </div>

        @if(! empty($backupCodes))
            <div class="mt-4 rounded-md bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                <p class="font-medium">Your backup codes — save them now</p>
                <p class="mt-1">This is the only time they are shown. Write them down or keep them in your password manager, away from your phone. Each one signs you in once if you do not have your phone.</p>
                <div class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-ink-900" style="user-select: all">
                    @foreach($backupCodes as $backupCode)<span>{{ $backupCode }}</span>@endforeach
                </div>
            </div>
        @endif

        @if($twoStepOn)
            <p class="mt-3 text-sm text-ink-700/60">
                Signing in asks for your password, then a 6-digit code from your authenticator app.
                @if($user->two_factor_confirmed_at) On since {{ store_time($user->two_factor_confirmed_at)->format('j M Y') }}. @endif
            </p>
            <p class="mt-2 text-sm">
                Backup codes left: <strong>{{ $backupCodesLeft }}</strong>
                @if($backupCodesLeft <= 2)<span class="text-red-600"> — make new ones soon.</span>@endif
            </p>

            <details class="mt-4 pt-4 border-t border-ink-100">
                <summary class="cursor-pointer text-sm text-gold-700">New backup codes</summary>
                <p class="mt-2 text-sm text-ink-700/60">Makes 8 new codes. The ones you have now stop working.</p>
                <form action="{{ route('admin.profile.two-step.codes') }}" method="POST" class="space-y-3 mt-3" data-no-ajax>
                    @csrf
                    <div><label class="label">Current password</label><input name="current_password" type="password" class="input" autocomplete="current-password" required></div>
                    <div><label class="label">Code from your app (or a backup code)</label><input name="code" type="text" class="input" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="40" required></div>
                    <button class="btn-outline">Make new backup codes</button>
                </form>
            </details>

            <details class="mt-4 pt-4 border-t border-ink-100">
                <summary class="cursor-pointer text-sm text-red-600">Turn off two-step sign-in</summary>
                <p class="mt-2 text-sm text-ink-700/60">After this, signing in needs only your password.</p>
                <form action="{{ route('admin.profile.two-step.off') }}" method="POST" class="space-y-3 mt-3" data-no-ajax>
                    @csrf @method('DELETE')
                    <div><label class="label">Current password</label><input name="current_password" type="password" class="input" autocomplete="current-password" required></div>
                    <div><label class="label">Code from your app (or a backup code)</label><input name="code" type="text" class="input" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="40" required></div>
                    <button class="btn-outline">Turn off</button>
                </form>
            </details>
        @elseif($setupSecret)
            <ol class="mt-3 list-decimal list-inside space-y-3 text-sm">
                <li>Open an authenticator app on your phone (Google Authenticator, Microsoft Authenticator or Authy) and choose to add an account.</li>
                <li>
                    @if($setupQr)
                        Scan this code with the app.
                        <div class="mt-2" style="width: 176px">{!! $setupQr !!}</div>
                        <p class="mt-2 text-ink-700/60">Cannot scan it? Type this key into the app instead:</p>
                    @else
                        Type this key into the app:
                    @endif
                    <p class="font-mono break-all" style="user-select: all">{{ $setupSecret }}</p>
                </li>
                <li>Type your password and the 6-digit code the app now shows.</li>
            </ol>
            <form action="{{ route('admin.profile.two-step.confirm') }}" method="POST" class="space-y-3 mt-4" data-no-ajax>
                @csrf
                <div><label class="label">Current password</label><input name="current_password" type="password" class="input" autocomplete="current-password" required></div>
                <div><label class="label">6-digit code from the app</label><input name="code" type="text" inputmode="numeric" class="input" autocomplete="one-time-code" maxlength="10" required></div>
                <p class="text-sm text-ink-700/60">Turning this on signs you out on every other device.</p>
                <button class="btn-primary">Turn on two-step sign-in</button>
            </form>
            <form action="{{ route('admin.profile.two-step.cancel') }}" method="POST" class="mt-3" data-no-ajax>
                @csrf
                <button class="text-sm text-ink-700/60 hover:underline">Cancel</button>
            </form>
        @else
            <p class="mt-3 text-sm text-ink-700/60">
                A second lock on your account. After your password, signing in also asks for a 6-digit code from an authenticator app on your phone — so a stolen or guessed password is not enough to get in.
            </p>
            <form action="{{ route('admin.profile.two-step.start') }}" method="POST" class="mt-4" data-no-ajax>
                @csrf
                <button class="btn-primary">Turn on</button>
            </form>
        @endif

        <p class="mt-4 text-xs text-ink-700/60">If you lose your phone and your backup codes, your developer can switch this off from the server.</p>
    </div>
</div>
@endsection
