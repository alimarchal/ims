<!DOCTYPE html>
@php($locale = str_replace('_', '-', app()->getLocale()))
<html lang="{{ $locale }}" dir="{{ $locale === 'ur' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="csp-nonce" content="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    <title inertia>{{ config('app.name', 'IMS') }}</title>
    {{-- Theme + locale before first paint (no flash). Values come from localStorage; the server locale is the fallback. --}}
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            try {
                var d = document.documentElement, t = localStorage.getItem('ims.theme') || 'system';
                var dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) d.classList.add('dark');
                var l = localStorage.getItem('ims.locale');
                if (l === 'ur' || l === 'en') { d.lang = l; d.dir = l === 'ur' ? 'rtl' : 'ltr'; }
            } catch (e) {}
        })();
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>
<body>
    @inertia
    <noscript><p style="padding:2rem;font-family:sans-serif">Please enable JavaScript to use this application.</p></noscript>
</body>
</html>
