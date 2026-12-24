<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:20,1` counts per user AND route. Laravel keeps one counter per user for all routes without a prefix, so marking a class
 * (240 a minute) would lock the user out of every page with a lower limit. Bound over ThrottleRequests in AppServiceProvider.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (! is_numeric($maxAttempts)) {
            return parent::handle($request, $next, $maxAttempts); // a named limiter has its own key
        }
        if ($prefix === '' && $route = $request->route()) {
            $prefix = implode('|', $route->methods()).$route->uri();
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
