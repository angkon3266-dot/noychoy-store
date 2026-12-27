<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login — {{ store_name() }}</title>
    @fonts(['inter'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
</head>
<body data-admin class="lg-page min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-sm">
        <div class="mb-6 flex flex-col items-center gap-3 text-center">
            <span class="sb-logo lg-logo" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(store_name(), 0, 1)) }}</span>
            <h1 class="text-xl font-semibold">Log in to {{ store_name() }}</h1>
        </div>
        <div class="card p-6">
            {{-- Why a session was ended (AdminSession): a role change, or two-step switched on elsewhere. --}}
            @if(session('status'))
                <div class="rounded-md bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2 text-sm mb-4">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-2 text-sm mb-4">{{ $errors->first() }}</div>
            @endif
            <form action="{{ route('admin.login.post') }}" method="POST" class="space-y-4">
                @csrf
                <div><label class="label" for="email">Email</label><input id="email" type="email" autocomplete="username" name="email" value="{{ old('email') }}" class="input" required autofocus></div>
                <div><label class="label" for="password">Password</label><input id="password" type="password" autocomplete="current-password" name="password" class="input" required></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember"> Remember me</label>
                <button class="btn-primary w-full">Log in</button>
            </form>
        </div>
    </div>
</body>
</html>
