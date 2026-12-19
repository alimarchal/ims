<?php

namespace App\Http\Middleware;

use App\Support\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until `php artisan ims:install` has run (storage/app/installed.json), every page answers 503 with the install instructions,
 * so a half-configured server never shows a broken app. Static assets and the health check stay reachable.
 */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (InstallState::isInstalled() || $request->is('up', 'build/*', 'fonts/*', 'favicon.ico', 'robots.txt')) {
            return $next($request);
        }

        $message = 'IMS is not installed yet. On the server run: php artisan ims:install (or bin/install.sh).';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'reason' => 'not_installed'], 503);
        }

        return response(
            '<!doctype html><html><head><meta charset="utf-8"><title>Install IMS</title></head>'
            .'<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
            .'<h1>Institute Management System</h1><p>'.e($message).'</p></body></html>',
            503,
        );
    }
}
