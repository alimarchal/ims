<?php

namespace App\Support\Rbac;

use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role administration rules (the UI and the tests go through here):
 *  - `owner` / `super_admin` are protected: always every permission, never edited, never deleted;
 *  - no privilege escalation: an actor can only ADD permissions it holds itself (and only clone what it holds);
 *  - default roles are global: an institute admin edits them only on a single-institute install (or as platform admin);
 *    on a multi-institute platform they copy the role into a custom role of their institute instead;
 *  - every edit marks the role `is_customized` (deploys then never undo it, see DefaultRoles) and is audit-logged.
 */
final class RoleManager
{
    public function __construct(private readonly EffectivePermissions $effective, private readonly AuditLogger $audit) {}

    /** Roles visible to an institute: global ones (minus platform roles) + its own custom roles. */
    public static function visibleQuery(?string $companyId): Builder
    {
        return Role::query()->where('guard_name', DefaultRoles::GUARD)
            ->whereNotIn('name', PermissionCatalog::PLATFORM_ROLES)
            ->where(fn ($q) => $q->whereNull('company_id')->when($companyId, fn ($w) => $w->orWhere('company_id', $companyId)));
    }

    /** @return array{en:string, ur:string} */
    public static function label(Role $role): array
    {
        if ($role->getAttribute('label_en')) {
            return ['en' => (string) $role->getAttribute('label_en'), 'ur' => (string) ($role->getAttribute('label_ur') ?: $role->getAttribute('label_en'))];
        }

        return PermissionCatalog::ROLE_LABELS[$role->name] ?? ['en' => Str::headline($role->name), 'ur' => Str::headline($role->name)];
    }

    public static function isProtected(Role $role): bool
    {
        return in_array($role->name, DefaultRoles::PROTECTED, true);
    }

    public static function isDefault(Role $role): bool
    {
        return $role->getAttribute('company_id') === null;
    }

    /** Can this actor change the grants of this role at all (ignoring which permissions)? */
    public function canEdit(User $actor, Role $role): bool
    {
        if (self::isProtected($role) || ! $actor->can('roles.manage')) {
            return false;
        }

        if (! self::isDefault($role)) {
            return $role->getAttribute('company_id') === $actor->company_id || $actor->isPlatformAdmin();
        }

        return $actor->isPlatformAdmin() || Company::query()->count() <= 1;
    }

    /** @return list<string> */
    public function actorPermissions(User $actor): array
    {
        return $this->effective->names($actor);
    }

    /**
     * Replace the grants of a role. Returns the diff that was applied.
     *
     * @param  list<string>  $permissions
     * @return array{added:list<string>, removed:list<string>}
     */
    public function syncPermissions(User $actor, Role $role, array $permissions): array
    {
        if (self::isProtected($role)) {
            throw new RuleViolation('role_protected', __('The :role role always has every permission and cannot be changed.', ['role' => self::label($role)['en']]));
        }

        if (! $this->canEdit($actor, $role)) {
            throw new RuleViolation('role_not_editable', __('This role is shared by every institute on this server. Make a copy for your institute and change the copy.'));
        }

        $catalog = PermissionCatalog::names();
        $wanted = array_values(array_unique(array_intersect($permissions, $catalog)));
        $current = $role->permissions()->pluck('name')->all();
        $added = array_values(array_diff($wanted, $current));
        $removed = array_values(array_diff($current, $wanted));
        $this->assertNoEscalation($actor, $added);

        if ($added === [] && $removed === []) {
            return ['added' => [], 'removed' => []];
        }

        DB::transaction(function () use ($role, $wanted, $added, $removed) {
            // permissions outside the catalog (other packages) are kept as they are
            $keep = array_values(array_diff($role->permissions()->pluck('name')->all(), PermissionCatalog::names()));
            $role->syncPermissions([...$wanted, ...$keep]);
            $role->forceFill(['is_customized' => true])->save();
            $this->audit->log('role.permissions_changed', $role, ['role' => $role->name, 'added' => $added, 'removed' => $removed]);
        });

        $this->flush();

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * New custom role of the actor's institute, optionally cloned from another visible role (only the permissions the actor holds).
     *
     * @param  array{label_en:string, label_ur?:?string, description?:?string, clone_from?:?string}  $data
     */
    public function create(User $actor, string $companyId, array $data): Role
    {
        $source = null;
        if (! empty($data['clone_from'])) {
            $source = self::visibleQuery($companyId)->where('name', $data['clone_from'])->firstOrFail();
        }

        $mine = array_flip($this->actorPermissions($actor));
        $grants = $source ? array_values(array_filter($source->permissions()->pluck('name')->all(), fn ($p) => isset($mine[$p]))) : [];

        $role = DB::transaction(function () use ($data, $companyId, $grants, $source) {
            $base = Str::of($data['label_en'])->slug('_')->limit(40, '')->trim('_')->value() ?: 'role';
            do {
                $name = 'c_'.$base.'_'.Str::lower(Str::random(4));
            } while (Role::query()->where('name', $name)->exists());

            $role = Role::create(['name' => $name, 'guard_name' => DefaultRoles::GUARD]);
            $role->forceFill([
                'company_id' => $companyId,
                'label_en' => $data['label_en'],
                'label_ur' => $data['label_ur'] ?? null,
                'description' => $data['description'] ?? null,
                'is_customized' => true,
            ])->save();
            $role->syncPermissions($grants);
            $this->audit->log('role.created', $role, ['role' => $name, 'label' => $data['label_en'], 'cloned_from' => $source?->name, 'permissions' => $grants], null, $companyId);

            return $role;
        });

        $this->flush();

        return $role;
    }

    /** @param array{label_en:string, label_ur?:?string, description?:?string} $data */
    public function rename(User $actor, Role $role, array $data): void
    {
        if (self::isDefault($role) || ! $this->canEdit($actor, $role)) {
            throw new RuleViolation('role_not_editable', __('Only custom roles of your institute can be renamed.'));
        }

        $before = $role->only(['label_en', 'label_ur', 'description']);
        $role->forceFill(['label_en' => $data['label_en'], 'label_ur' => $data['label_ur'] ?? null, 'description' => $data['description'] ?? null])->save();
        $this->audit->log('role.renamed', $role, ['old' => $before, 'new' => $role->only(array_keys($before))]);
    }

    public function delete(User $actor, Role $role): void
    {
        if (self::isDefault($role) || ! $this->canEdit($actor, $role)) {
            throw new RuleViolation('role_not_deletable', __('Default roles cannot be deleted.'));
        }

        $users = DB::table('model_has_roles')->where('role_id', $role->id)->count();
        if ($users > 0) {
            throw new RuleViolation('role_in_use', trans_choice('{1} One user still has this role. Give them another role first.|[2,*] :count users still have this role. Give them another role first.', $users, ['count' => $users]));
        }

        $this->audit->log('role.deleted', $role, ['role' => $role->name, 'label' => $role->getAttribute('label_en')]);
        $role->delete();
        $this->flush();
    }

    /** @param list<string> $added */
    public function assertNoEscalation(User $actor, array $added): void
    {
        $mine = array_flip($this->actorPermissions($actor));
        $beyond = array_values(array_filter($added, fn ($p) => ! isset($mine[$p])));

        if ($beyond !== []) {
            throw new RuleViolation('grant_exceeds_own', __('You can only give permissions you have yourself (:p).', ['p' => implode(', ', array_slice($beyond, 0, 5))]), ['permissions' => $beyond]);
        }
    }

    private function flush(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->effective->forget();
    }
}
