<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/** Shared helpers for the core administration screens. */
abstract class AdminController extends Controller
{
    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    protected function companyId(): string
    {
        return $this->tenant()->companyId() ?? abort(403, __('No institute selected.'));
    }

    protected function actor(Request $request): User
    {
        return $request->user();
    }

    protected function perPage(Request $request): int
    {
        return max(5, min(100, (int) $request->query('per_page', 25)));
    }

    /**
     * Roles the actor may hand out: never super_admin; only roles whose whole grant set the actor already holds (no escalation).
     *
     * @return list<string>
     */
    protected function assignableRoles(User $actor): array
    {
        $mine = array_flip(app(EffectivePermissions::class)->names($actor));

        return Role::query()->with('permissions:id,name')->where('name', '!=', 'super_admin')->get()
            ->filter(fn (Role $r) => $r->permissions->every(fn ($p) => isset($mine[$p->name])))
            ->pluck('name')->values()->all();
    }
}
