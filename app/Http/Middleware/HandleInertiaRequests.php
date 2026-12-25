<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Support\Access\NavBuilder;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Middleware;

/**
 * Shared props contract (the React shell depends on EXACTLY this shape, see docs/design/backend-core.md):
 * auth{user,permissions,roles} company branch{current,accessible,can_view_all} nav flash{success,error,rule} locale csp_nonce app.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return config('ims.version').'-'.parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'auth' => fn () => $this->auth($user),
            'company' => fn () => $this->company($user),
            'branch' => fn () => $this->branch($user),
            'nav' => fn () => NavBuilder::build($user),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
                'rule' => $request->session()->get('rule'),
            ],
            'locale' => app()->getLocale() === 'ur' ? 'ur' : 'en',
            'csp_nonce' => Vite::cspNonce(),
            'app' => ['name' => config('app.name'), 'version' => config('ims.version'), 'offline' => true],
        ];
    }

    private function auth(?User $user): array
    {
        if ($user === null) {
            return ['user' => null, 'permissions' => [], 'roles' => []];
        }

        return [
            'user' => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale === 'ur' ? 'ur' : 'en',
                'is_platform' => $user->company_id === null,
            ],
            'permissions' => app(EffectivePermissions::class)->names($user),
            'roles' => $user->getRoleNames()->values()->all(),
            // first sign-in or expired password, two-factor not set up: every other request is refused until it is done
            'blocked' => EnsurePasswordIsCurrent::mustChange($user) || EnsurePasswordIsCurrent::needsTwoFactor($user),
        ];
    }

    private function company(?User $user): ?array
    {
        $companyId = app(CurrentTenant::class)->companyId();

        if ($user === null || $companyId === null) {
            return null;
        }

        $company = Company::query()->find($companyId);

        return $company === null ? null : [
            'name' => $company->name,
            'short_name' => $company->short_name,
            'logo_url' => $company->logoUrl(),
            'address' => trim($company->address.' '.$company->city) ?: null,
            'phone' => $company->phone,
        ];
    }

    private function branch(?User $user): array
    {
        $tenant = app(CurrentTenant::class);

        if ($user === null || $tenant->companyId() === null) {
            return ['current' => null, 'accessible' => [], 'can_view_all' => false];
        }

        $ids = $tenant->accessibleBranchIds($user);
        $branches = Branch::withoutGlobalScopes()->whereIn('id', $ids)->where('company_id', $tenant->companyId())
            ->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code', 'address', 'city', 'phone']);
        $current = $tenant->branchId();
        $shape = fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code];

        return [
            'current' => ($c = $branches->firstWhere('id', $current)) ? $shape($c) + ['address' => trim($c->address.' '.$c->city) ?: null, 'phone' => $c->phone] : null, // address, phone: printed letterhead
            'accessible' => $branches->map($shape)->values()->all(),
            'can_view_all' => $user->can('branches.view_all'),
        ];
    }
}
