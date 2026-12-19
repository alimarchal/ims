<?php

namespace App\Http\Middleware;

use App\Models\Platform\Setting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A temporary password (password_changed_at NULL: new user, admin reset) or one older than the institute's
 * `security.password_max_age_days` must be changed first; until then only change-password and logout are reachable.
 */
class EnsurePasswordIsCurrent
{
    private const ALLOWED = ['password.change', 'password.change.update', 'logout', 'locale.switch'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! self::mustChange($user) || in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => __('You must change your password first.'), 'reason' => 'password_change_required'], 403);
        }

        return redirect()->route('password.change');
    }

    public static function mustChange(User $user): bool
    {
        if ($user->password_changed_at === null) {
            return true;
        }

        $maxAge = (int) Setting::lookup('security.password_max_age_days', 0);

        return $maxAge > 0 && $user->password_changed_at->lt(now()->subDays($maxAge));
    }
}
