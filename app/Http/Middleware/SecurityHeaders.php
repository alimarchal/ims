<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers + nonce-based Content-Security-Policy. Vite's @vite tags carry the nonce automatically; any other inline
 * <script>/<style> in Blade needs nonce="{{ Vite::cspNonce() }}". The nonce is shared with React as the `csp_nonce` prop.
 * Mode (config ims.security.csp_mode): off | report-only | enforce (default: enforce in production, report-only elsewhere).
 * Everything is same-origin: the app is OFFLINE FIRST (no CDN), so no external origin is ever allowed.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = $this->mode();
        $nonce = $mode === 'off' || $request->is('api/*') ? null : Vite::useCspNonce();

        $response = $next($request);
        $h = $response->headers;

        // no server/version banner (PHP adds X-Powered-By unless expose_php=Off; the web server's Server header is set there)
        $h->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->set('X-Permitted-Cross-Domain-Policies', 'none');

        if ($request->is('api/*')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        if (config('ims.security.hsts') && $request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($nonce !== null && ! $h->has('Content-Security-Policy') && ! $h->has('Content-Security-Policy-Report-Only')) {
            $h->set($mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only', $this->policy($nonce));
        }

        return $response;
    }

    private function mode(): string
    {
        $mode = strtolower(trim((string) config('ims.security.csp_mode', '')));

        if (in_array($mode, ['off', 'report-only', 'enforce'], true)) {
            return $mode;
        }

        return app()->environment('production') ? 'enforce' : 'report-only';
    }

    private function policy(string $nonce): string
    {
        $hot = Vite::isRunningHot() ? $this->hotOrigins() : [];

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$hot],
            'style-src' => $hot === [] ? ["'self'", "'nonce-{$nonce}'"] : ["'self'", "'unsafe-inline'", ...$hot],
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'font-src' => ["'self'", 'data:', ...$hot],
            'connect-src' => ["'self'", ...$hot],
            'media-src' => ["'self'", 'blob:'],
            'frame-src' => ["'self'", 'blob:'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ];

        return implode('; ', array_map(fn ($k, $v) => $k.' '.implode(' ', array_unique($v)), array_keys($directives), $directives));
    }

    /** @return list<string> */
    private function hotOrigins(): array
    {
        $parts = parse_url(trim((string) @file_get_contents(Vite::hotFile()))) ?: [];

        if (! isset($parts['host'])) {
            return [];
        }

        $host = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return [($parts['scheme'] ?? 'http').'://'.$host, 'ws://'.$host, 'wss://'.$host];
    }
}
