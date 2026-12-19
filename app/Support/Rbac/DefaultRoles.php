<?php

namespace App\Support\Rbac;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Provisions the global permission + default role set from PermissionCatalog. Idempotent: runs on every deploy
 * (ims:install, db:seed, new institute).
 *
 * Customised roles are never overwritten:
 *  - a default role nobody edited (`roles.is_customized = false`) follows the manifests exactly;
 *  - a customised role only RECEIVES manifest grants it was never offered before (new modules / new permissions), tracked in
 *    `role_default_grants`; permissions an admin removed stay removed and nothing is ever taken away by a deploy;
 *  - `owner` and `super_admin` always hold every permission;
 *  - custom institute roles (`roles.company_id` set) are not touched at all.
 */
final class DefaultRoles
{
    public const GUARD = 'web';

    /** Roles that always hold every permission and cannot be edited in the UI. */
    public const PROTECTED = ['owner', 'super_admin'];

    /** @return array{permissions:int, roles:int, added:int} */
    public static function sync(): array
    {
        $catalog = PermissionCatalog::names();
        $added = 0;

        DB::transaction(function () use ($catalog, &$added) {
            $now = now();
            $existing = Permission::query()->where('guard_name', self::GUARD)->pluck('name')->all();
            $missing = array_diff($catalog, $existing);

            if ($missing !== []) {
                Permission::query()->insert(array_map(fn ($n) => ['name' => $n, 'guard_name' => self::GUARD, 'created_at' => $now, 'updated_at' => $now], array_values($missing)));
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $ids = Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $catalog)->pluck('id', 'name');

            foreach (PermissionCatalog::ROLES as $roleName) {
                $role = Role::query()->where('name', $roleName)->where('guard_name', self::GUARD)->first()
                    ?? Role::create(['name' => $roleName, 'guard_name' => self::GUARD]);
                $defaults = collect(PermissionCatalog::grantsFor($roleName))->map(fn ($n) => $ids[$n] ?? null)->filter()->values()->all();

                if (in_array($roleName, self::PROTECTED, true)) {
                    $role->permissions()->sync($ids->values()->all());
                    self::rememberOffered($role->id, $defaults, exact: true);

                    continue;
                }

                if (! (bool) $role->getAttribute('is_customized')) {
                    $role->permissions()->sync($defaults);
                    self::rememberOffered($role->id, $defaults, exact: true);

                    continue;
                }

                $offered = DB::table('role_default_grants')->where('role_id', $role->id)->pluck('permission_id')->all();
                $new = array_values(array_diff($defaults, $offered));

                if ($new !== []) {
                    $added += count($role->permissions()->syncWithoutDetaching($new)['attached']);
                    self::rememberOffered($role->id, $new, exact: false);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['permissions' => count($catalog), 'roles' => count(PermissionCatalog::ROLES), 'added' => $added];
    }

    /** @param list<int> $permissionIds */
    private static function rememberOffered(int $roleId, array $permissionIds, bool $exact): void
    {
        if ($exact) {
            DB::table('role_default_grants')->where('role_id', $roleId)->whereNotIn('permission_id', $permissionIds ?: [0])->delete();
        }

        if ($permissionIds !== []) {
            DB::table('role_default_grants')->insertOrIgnore(array_map(fn ($id) => ['role_id' => $roleId, 'permission_id' => $id], $permissionIds));
        }
    }
}
