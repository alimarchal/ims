<?php

namespace App\Http\Middleware;

use App\Support\Session\ParallelSessionHandler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Requests that run side by side do not undo each other's change of branch or language (see ParallelSessionHandler). Before ResolveTenant. */
class KeepSessionChoices
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            $session = $request->session();
            // JSON lists, searches, the live stream, and pages that refresh themselves on a timer (X-Background)
            $background = $request->isMethodSafe() && ($request->hasHeader('X-Background')
                || (! $request->header('X-Inertia') && ($request->expectsJson() || str_contains((string) $request->header('Accept'), 'text/event-stream'))));
            $session->setHandler(new ParallelSessionHandler($session->getHandler(), $session->all(), $background));
        }

        return $next($request);
    }
}
