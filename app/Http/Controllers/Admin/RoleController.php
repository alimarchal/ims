<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/** Read-only viewer: roles are global and defined by the module manifests; exceptions per person are user overrides. */
class RoleController extends AdminController
{
    public function index(): Response
    {
        $companyId = $this->companyId();
        $counts = DB::table('model_has_roles as mr')->join('users as u', 'u.id', '=', 'mr.model_id')
            ->where('mr.model_type', (new User)->getMorphClass())->where('u.company_id', $companyId)->whereNull('u.deleted_at')
            ->groupBy('mr.role_id')->selectRaw('mr.role_id, count(*) as n')->pluck('n', 'role_id');

        $roles = Role::query()->withCount('permissions')->where('name', '!=', 'super_admin')->get()
            ->sortBy(fn (Role $r) => array_search($r->name, PermissionCatalog::ROLES, true))
            ->map(fn (Role $r) => [
                'name' => $r->name,
                'label' => PermissionCatalog::ROLE_LABELS[$r->name] ?? ['en' => $r->name, 'ur' => $r->name],
                'permissions_count' => $r->permissions_count,
                'users_count' => (int) ($counts[$r->id] ?? 0),
            ])->values();

        return Inertia::render('Admin/Roles/Index', ['roles' => $roles, 'permissions_total' => count(PermissionCatalog::names())]);
    }

    public function show(string $role): Response
    {
        $model = Role::query()->where('name', $role)->where('name', '!=', 'super_admin')->with('permissions:id,name')->firstOrFail();
        $granted = array_flip($model->permissions->pluck('name')->all());

        $modules = [];
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            $modules[$meta['module']][] = ['name' => $name, 'label' => $meta['label'], 'granted' => isset($granted[$name])];
        }

        return Inertia::render('Admin/Roles/Show', [
            'role' => ['name' => $model->name, 'label' => PermissionCatalog::ROLE_LABELS[$model->name] ?? ['en' => $model->name, 'ur' => $model->name]],
            'modules' => collect($modules)->map(fn ($perms, $key) => [
                'key' => $key,
                'label' => config("modules.{$key}.label", ['en' => ucfirst($key), 'ur' => ucfirst($key)]),
                'permissions' => $perms,
            ])->values(),
        ]);
    }
}
