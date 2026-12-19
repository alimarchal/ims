{{-- Plain HTTP error page (403/404/419/429/500/503). Overrides the framework's errors::minimal so the inline style carries
     the CSP nonce (the framework page is unstyled under the enforced policy) and offers a way back. No external assets. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f5f5f7;color:#1d1d1f;
            font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans",sans-serif}
        main{max-width:420px;width:100%;background:#fff;border-radius:18px;padding:32px 28px;box-shadow:0 1px 3px rgba(0,0,0,.06),0 8px 24px rgba(0,0,0,.06);text-align:center}
        .code{font-size:44px;font-weight:700;letter-spacing:-.02em;margin:0;color:#0071e3}
        h1{font-size:18px;font-weight:600;margin:8px 0 20px}
        a{display:inline-block;padding:10px 18px;border-radius:10px;background:#0071e3;color:#fff;text-decoration:none;font-weight:500}
        a:focus-visible{outline:3px solid #99c7ff;outline-offset:2px}
        @media (prefers-color-scheme:dark){body{background:#000;color:#f5f5f7}main{background:#1c1c1e;box-shadow:none}.code{color:#2997ff}}
    </style>
</head>
<body>
    <main>
        <p class="code">@yield('code')</p>
        <h1>@yield('message')</h1>
        <a href="{{ url('/') }}">{{ __('Back to dashboard') }}</a>
    </main>
</body>
</html>
