<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web group, after the session starts: signs out inactive users / inactive institutes and resolves the current branch
 * (session `current_branch_id`, validated against the user's accessible branches every request).
 * Session value NULL = "all branches", honoured only with `branches.view_all`. A user with no usable branch and no
 * view_all is locked out of branch-level rows (fail closed).
 */
class ResolveTenant
{
    public const SESSION_BRANCH = 'current_branch_id';

    public function __construct(private readonly CurrentTenant $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->tenant->user();

        if ($user === null) {
            return $next($request);
        }

        $companyActive = $user->company_id === null
            || Company::query()->whereKey($user->company_id)->where('is_active', true)->exists();

        if (! $user->is_active || $user->trashed() || ! $companyActive) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = $companyActive ? __('Your account is disabled.') : __('This institute is suspended.');

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message, 'reason' => 'account_disabled'], 401)
                : redirect()->route('login')->with('error', $message);
        }

        if ($user->company_id === null) {
            return $next($request); // platform admin: no tenant until an audited act-as flow exists
        }

        $allowed = $this->tenant->accessibleBranchIds($user);
        $viewAll = $user->can('branches.view_all');
        $stored = $request->session()->get(self::SESSION_BRANCH, 'unset');

        $current = match (true) {
            $stored === null && $viewAll => null,
            is_string($stored) && in_array($stored, $allowed, true) => $stored,
            $user->default_branch_id !== null && in_array($user->default_branch_id, $allowed, true) => $user->default_branch_id,
            default => $allowed[0] ?? null,
        };

        $request->session()->put(self::SESSION_BRANCH, $current);
        $this->tenant->setBranchId($current);

        if ($current === null && ! $viewAll) {
            $this->tenant->lockOutOfBranches();
        }

        return $next($request);
    }
}
