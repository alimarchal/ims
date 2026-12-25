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
 * With `security.two_factor_required` on, two-factor sign-in must then be set up before anything else opens.
 */
class EnsurePasswordIsCurrent
{
    private const ALLOWED = ['password.change', 'password.change.update', 'logout', 'locale.switch'];

    private const TWO_FACTOR = ['settings.two-factor', 'two-factor.show', 'two-factor.enable', 'two-factor.confirm'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || in_array($request->route()?->getName(), self::ALLOWED, true)) {
            return $next($request);
        }

        if (! self::mustChange($user)) {
            return self::needsTwoFactor($user) && ! in_array($request->route()?->getName(), self::TWO_FACTOR, true)
                ? $this->stop($request, 'settings.two-factor', 'two_factor_required', __('Your institute requires two-factor sign-in. Set it up to continue.'))
                : $next($request);
        }

        return $this->stop($request, 'password.change', 'password_change_required', __('You must change your password first.'));
    }

    private function stop(Request $request, string $route, string $reason, string $message): Response
    {

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $reason], 403);
        }

        return redirect()->route($route);
    }

    public static function needsTwoFactor(User $user): bool
    {
        return ! $user->hasTwoFactorEnabled() && (bool) Setting::lookup('security.two_factor_required', false);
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
