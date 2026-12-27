{{--
    The shop's own error page (27 Dec 2026). Before this a wrong link showed
    the framework's bare grey "404 | NOT FOUND" with no way back into the shop.

    Deliberately self-contained: no built CSS or JavaScript, and nothing from
    the database it cannot do without. This is what renders when something is
    already broken, so it must not need the thing that might be the broken
    part.
--}}
@php
    // The name as the owner set it, when the database can be asked; the
    // configured one when the database is the thing that is down.
    try {
        $shop = store_name();
    } catch (\Throwable $e) {
        $shop = config('store.name') ?: config('app.name');
    }
    $inAdmin = request()->is('admin', 'admin/*');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ $shop }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        *{box-sizing:border-box}
        html{-webkit-text-size-adjust:100%}
        body{margin:0;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;background:#fcfaf6;color:#17283d;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali",sans-serif;line-height:1.55}
        header{padding:22px 20px;text-align:center;border-bottom:1px solid #ded5c5}
        .mark{font-family:Georgia,"Times New Roman",serif;font-size:26px;font-weight:500;letter-spacing:-.03em;color:#17283d;text-decoration:none}
        main{flex:1;display:grid;place-items:center;padding:40px 20px}
        .box{max-width:460px;text-align:center}
        .code{font-size:13px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:#a84d08;margin:0 0 14px}
        h1{font-family:Georgia,"Times New Roman",serif;font-weight:500;font-size:30px;line-height:1.2;letter-spacing:-.02em;margin:0 0 12px}
        p{margin:0;color:#55554f;font-size:16px}
        .row{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin-top:28px}
        .btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:0 22px;border-radius:999px;font-size:15px;font-weight:600;text-decoration:none;border:1px solid #17283d;color:#17283d;background:transparent}
        .btn.main{background:#17283d;color:#fff}
        .btn:focus-visible,.mark:focus-visible{outline:2px solid #a84d08;outline-offset:3px}
        footer{padding:18px 20px 26px;text-align:center;font-size:13px;color:#55554f}
        footer a{color:inherit}
        @media (min-width:640px){h1{font-size:36px}}
    </style>
</head>
<body>
    <header><a class="mark" href="{{ $inAdmin ? '/admin' : '/' }}">{{ $shop }}</a></header>
    <main>
        <div class="box">
            <p class="code">@yield('code')</p>
            <h1>@yield('heading')</h1>
            <p>@yield('message')</p>
            <div class="row">
                @hasSection('actions')
                    @yield('actions')
                @elseif($inAdmin)
                    <a class="btn main" href="/admin">Back to the dashboard</a>
                @else
                    <a class="btn main" href="/shop">Browse the shop</a>
                    <a class="btn" href="/">Home</a>
                    <a class="btn" href="/track">Track an order</a>
                @endif
            </div>
        </div>
    </main>
    <footer>{{ $shop }}</footer>
</body>
</html>
