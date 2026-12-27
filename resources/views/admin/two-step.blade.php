<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Two-step sign-in — {{ store_name() }}</title>
    @fonts(['inter'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
</head>
{{-- The second page of the admin sign-in, shown only to accounts with two-step
     sign-in on. The password was right; nobody is signed in until the code is. --}}
<body data-admin class="lg-page min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-sm">
        <div class="mb-6 flex flex-col items-center gap-3 text-center">
            <span class="sb-logo lg-logo" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(store_name(), 0, 1)) }}</span>
            <h1 class="text-xl font-semibold">One more step</h1>
            <p class="text-sm text-ink-700/60">Open your authenticator app and type the 6-digit code it shows for {{ store_name() }}.</p>
        </div>
        <div class="card p-6">
            @if($errors->any())
                <div class="rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-2 text-sm mb-4">{{ $errors->first() }}</div>
            @endif
            <form action="{{ route('admin.login.code.post') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="label" for="code">Code</label>
                    <input id="code" type="text" name="code" class="input" required autofocus
                           autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="40">
                    <p class="mt-2 text-xs text-ink-700/60">No phone with you? Type one of your backup codes instead. Each backup code works once.</p>
                </div>
                <button class="btn-primary w-full">Sign in</button>
            </form>
        </div>
        <p class="mt-4 text-center text-sm"><a href="{{ route('admin.login') }}" class="text-gold-700 hover:underline">Start again</a></p>
    </div>
</body>
</html>
