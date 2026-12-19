<?php

namespace App\Support\Rbac;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Provisions the global permission + role set from PermissionCatalog. Idempotent: safe on every deploy (ims:install, ims:upgrade).
 * Role grants are owned by the module manifests; exceptions per person go to user_permission_overrides, never into the roles.
 */
final class DefaultRoles
{
    public const GUARD = 'web';

    /** Create missing permissions and roles and set every role's grants to the catalog. Returns counts for reporting. */
    public static function sync(): array
    {
        $catalog = PermissionCatalog::names();

        DB::transaction(function () use ($catalog) {
            $now = now();
            $existing = Permission::query()->where('guard_name', self::GUARD)->pluck('name')->all();
            $missing = array_diff($catalog, $existing);

            if ($missing !== []) {
                Permission::query()->insert(array_map(fn ($n) => ['name' => $n, 'guard_name' => self::GUARD, 'created_at' => $now, 'updated_at' => $now], array_values($missing)));
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $ids = Permission::query()->where('guard_name', self::GUARD)->pluck('id', 'name');

            foreach (PermissionCatalog::ROLES as $roleName) {
                $role = Role::findOrCreate($roleName, self::GUARD);
                $grantIds = collect(PermissionCatalog::grantsFor($roleName))->map(fn ($n) => $ids[$n] ?? null)->filter()->values()->all();
                $role->permissions()->sync($grantIds);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['permissions' => count($catalog), 'roles' => count(PermissionCatalog::ROLES)];
    }
}
