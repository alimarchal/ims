<?php

namespace Tests\Feature\Access;

use App\Models\User;
use App\Services\Access\EffectivePermissions;
use App\Support\Install\InstallState;
use App\Support\Rbac\DefaultRoles;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Core\CoreTestCase;

/** Roles & permissions manager: matrix sync, protected roles, escalation, last owner, customised roles survive deploys, 403s. */
class RoleManagerTest extends CoreTestCase
{
    private function grants(string $role): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Role::findByName($role)->permissions()->pluck('name')->sort()->values()->all();
    }

    private function savePerms(User $actor, string $role, array $permissions)
    {
        return $this->actingAs($actor)->from("/admin/roles/{$role}")->put("/admin/roles/{$role}/permissions", ['permissions' => $permissions], ['X-Inertia' => 'true']);
    }

    public function test_owner_sees_the_matrix_with_every_permission_and_labels(): void
    {
        $i = $this->institute();

        $this->actingAs($i['owner'])->get('/admin/roles/receptionist')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Admin/Roles/Show')
            ->where('editable', true)
            ->where('role.is_protected', false)
            ->where('modules', fn ($modules) => collect($modules)->sum(fn ($m) => count($m['permissions'])) === count(PermissionCatalog::names())
                && collect($modules)->flatMap(fn ($m) => $m['permissions'])->every(fn ($perm) => $perm['label']['en'] !== '' && $perm['label']['ur'] !== '')));
    }

    public function test_matrix_save_syncs_permissions_marks_customised_and_audits(): void
    {
        $i = $this->institute();
        $before = $this->grants('receptionist');
        $after = array_values(array_diff([...$before, 'students.delete'], ['students.update']));

        $this->savePerms($i['owner'], 'receptionist', $after)->assertRedirect('/admin/roles/receptionist')->assertSessionHas('success');

        $this->assertContains('students.delete', $this->grants('receptionist'));
        $this->assertNotContains('students.update', $this->grants('receptionist'));
        $this->assertTrue((bool) Role::findByName('receptionist')->is_customized);
        $this->assertDatabaseHas('activity_log', ['event' => 'role.permissions_changed', 'company_id' => $i['company']->id]);

        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $this->assertTrue($clerk->fresh()->can('students.delete'));
        $this->assertFalse($clerk->fresh()->can('students.update'));
    }

    public function test_customised_role_survives_seed_install_and_new_institutes_but_gets_new_permissions(): void
    {
        $i = $this->institute();
        $grants = $this->grants('receptionist');
        $this->savePerms($i['owner'], 'receptionist', array_values(array_diff($grants, ['students.update', 'payments.collect'])))->assertSessionHasNoErrors();
        $customised = $this->grants('receptionist');

        // a deploy re-runs the seeder, ims:install and onboarding: nothing removed comes back
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder', '--force' => true])->assertSuccessful();
        $this->assertSame($customised, $this->grants('receptionist'));

        // an untouched default role still follows the manifests exactly
        $this->assertSame(PermissionCatalog::grantsFor('accountant'), $this->grants('accountant'));

        // a module adds a permission and grants it to receptionist: only that one is added to the customised role
        config([
            'modules.zz_new.permissions' => ['zz.thing' => ['en' => 'Do the new thing', 'ur' => 'نیا کام']],
            'modules.zz_new.roles' => ['receptionist' => ['zz.thing'], 'accountant' => ['zz.thing']],
        ]);
        $result = DefaultRoles::sync();

        $this->assertSame(1, $result['added']);
        $this->assertSame(collect([...$customised, 'zz.thing'])->sort()->values()->all(), $this->grants('receptionist'));
        $this->assertNotContains('students.update', $this->grants('receptionist'));
        $this->assertContains('zz.thing', $this->grants('accountant'));
        $this->assertContains('zz.thing', $this->grants('owner'));

        // the admin removes the new one too: the next sync leaves it removed
        $this->savePerms($i['owner'], 'receptionist', $customised)->assertSessionHasNoErrors();
        DefaultRoles::sync();
        $this->assertNotContains('zz.thing', $this->grants('receptionist'));

        // onboarding another institute runs the sync again
        $this->institute('Second Institute');
        $this->assertSame($customised, $this->grants('receptionist'));
    }

    public function test_customised_role_survives_ims_install(): void
    {
        $i = $this->institute();
        $this->savePerms($i['owner'], 'teacher', ['marks.view'])->assertSessionHasNoErrors();
        $marker = storage_path('framework/testing/installed-access-'.getmypid().'.json');
        @unlink($marker);
        config(['ims.installed_marker' => $marker]);
        InstallState::reset();

        $this->artisan('ims:install', ['--skip-company' => true, '--no-interaction' => true])->assertSuccessful();

        $this->assertSame(['marks.view'], $this->grants('teacher'));
        @unlink($marker);
    }

    public function test_owner_and_super_admin_are_protected(): void
    {
        $i = $this->institute();

        $this->savePerms($i['owner'], 'owner', ['users.view'])->assertSessionHas('rule.reason', 'role_protected');
        $this->assertSame(count(PermissionCatalog::names()), count($this->grants('owner')));
        $this->actingAs($i['owner'])->get('/admin/roles/owner')->assertOk()->assertInertia(fn ($p) => $p->where('editable', false)->where('reason', 'protected'));
        $this->actingAs($i['owner'])->get('/admin/roles/super_admin')->assertNotFound();
    }

    public function test_actor_cannot_grant_what_it_does_not_hold(): void
    {
        $i = $this->institute();
        $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);
        $roleManage = Permission::findByName('roles.manage');
        DB::table('user_permission_overrides')->insert(['id' => (string) Str::uuid7(), 'company_id' => $i['company']->id, 'user_id' => $manager->id, 'permission_id' => $roleManage->id, 'effect' => 'grant', 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->grants('receptionist');

        $this->savePerms($manager, 'receptionist', [...$before, 'company.manage'])->assertSessionHas('rule.reason', 'grant_exceeds_own');
        $this->assertSame($before, $this->grants('receptionist'));

        // a permission the manager holds is fine
        $this->assertTrue($manager->fresh()->can('students.delete'));
        $this->savePerms($manager, 'receptionist', [...$before, 'students.delete'])->assertSessionHasNoErrors()->assertSessionMissing('rule');
        $this->assertContains('students.delete', $this->grants('receptionist'));

        // the matrix shows what cannot be given
        $this->actingAs($manager)->get('/admin/roles/receptionist')->assertInertia(fn ($p) => $p
            ->where('modules', fn ($modules) => collect($modules)->flatMap(fn ($m) => $m['permissions'])->firstWhere('name', 'company.manage')['grantable'] === false));
    }

    public function test_clone_copies_only_the_actors_permissions_and_stays_in_the_institute(): void
    {
        $i = $this->institute();
        $other = $this->institute('Other Institute');

        $this->actingAs($i['owner'])->post('/admin/roles', ['label_en' => 'Front desk lead', 'label_ur' => 'فرنٹ ڈیسک', 'clone_from' => 'receptionist'])->assertRedirect();
        $role = Role::query()->where('label_en', 'Front desk lead')->firstOrFail();
        $this->assertSame($i['company']->id, $role->company_id);
        $this->assertSame($this->grants('receptionist'), $this->grants($role->name));
        $this->assertDatabaseHas('activity_log', ['event' => 'role.created']);

        // assignable in its own institute, invisible to the other one
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $this->actingAs($i['owner'])->put("/admin/users/{$clerk->uuid}/access", ['roles' => [$role->name], 'branch_ids' => [$i['branch']->id]])->assertSessionHasNoErrors();
        $this->assertTrue($clerk->fresh()->hasRole($role->name));
        $this->actingAs($other['owner'])->get("/admin/roles/{$role->name}")->assertNotFound();
        $this->actingAs($other['owner'])->get('/admin/roles')->assertInertia(fn ($p) => $p->where('roles', fn ($roles) => collect($roles)->doesntContain('name', $role->name)));

        // in use: cannot delete
        $this->actingAs($i['owner'])->from("/admin/roles/{$role->name}")->delete("/admin/roles/{$role->name}")->assertSessionHas('rule.reason', 'role_in_use');

        // a manager with roles.manage cloning the owner role gets only what they hold
        $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);
        DB::table('user_permission_overrides')->insert(['id' => (string) Str::uuid7(), 'company_id' => $i['company']->id, 'user_id' => $manager->id, 'permission_id' => Permission::findByName('roles.manage')->id, 'effect' => 'grant', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($manager)->post('/admin/roles', ['label_en' => 'Almost owner', 'clone_from' => 'owner'])->assertRedirect();
        $clone = Role::query()->where('label_en', 'Almost owner')->firstOrFail();
        $this->assertNotContains('company.manage', $this->grants($clone->name));
        $this->assertSame([], array_diff($this->grants($clone->name), app(EffectivePermissions::class)->names($manager->fresh())));
    }

    public function test_default_roles_are_read_only_for_institute_admins_on_a_multi_institute_server(): void
    {
        $i = $this->institute();
        $this->institute('Neighbour School');

        $this->savePerms($i['owner'], 'receptionist', ['students.view'])->assertSessionHas('rule.reason', 'role_not_editable');
        $this->actingAs($i['owner'])->get('/admin/roles/receptionist')->assertInertia(fn ($p) => $p->where('editable', false)->where('reason', 'shared'));
    }

    public function test_last_owner_cannot_lose_the_owner_role_or_be_deactivated(): void
    {
        $i = $this->institute();

        $this->actingAs($i['owner'])->from("/admin/users/{$i['owner']->uuid}")
            ->put("/admin/users/{$i['owner']->uuid}/access", ['roles' => ['head_office_admin'], 'branch_ids' => [$i['branch']->id]])
            ->assertSessionHas('rule.reason', 'last_owner');
        $this->assertTrue($i['owner']->fresh()->hasRole('owner'));

        $second = $this->staff($i['company'], ['owner'], [$i['branch']]);
        $this->actingAs($i['owner'])->from("/admin/users/{$second->uuid}")
            ->put("/admin/users/{$second->uuid}/access", ['roles' => ['viewer'], 'branch_ids' => [$i['branch']->id]])
            ->assertSessionMissing('rule');
        $this->assertFalse($second->fresh()->hasRole('owner'));
    }

    public function test_users_without_roles_manage_get_403_by_direct_url(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);

        $this->actingAs($clerk)->get('/admin/roles')->assertForbidden();
        $this->actingAs($clerk)->get('/admin/roles/receptionist')->assertForbidden();
        $this->actingAs($clerk)->put('/admin/roles/receptionist/permissions', ['permissions' => ['users.view']])->assertForbidden();

        // branch manager may look (roles.view) but not change
        $this->actingAs($manager)->get('/admin/roles/receptionist')->assertOk()->assertInertia(fn ($p) => $p->where('editable', false)->where('reason', 'no_permission'));
        $this->actingAs($manager)->put('/admin/roles/receptionist/permissions', ['permissions' => ['users.view']])->assertForbidden();
        $this->actingAs($manager)->post('/admin/roles', ['label_en' => 'X role'])->assertForbidden();
        $this->actingAs($manager)->delete('/admin/roles/receptionist')->assertForbidden();
        $this->assertNotContains('users.view', $this->grants('receptionist'));
    }

    public function test_user_page_explains_effective_permissions(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $this->actingAs($i['owner'])->put("/admin/users/{$clerk->uuid}/access", [
            'roles' => ['receptionist'], 'branch_ids' => [$i['branch']->id],
            'overrides' => [['permission' => 'students.view', 'effect' => 'deny', 'reason' => 'test'], ['permission' => 'audit.view', 'effect' => 'grant']],
        ])->assertSessionHasNoErrors();

        $this->actingAs($i['owner'])->get("/admin/users/{$clerk->uuid}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('user.explain', function ($rows) {
                $rows = collect($rows)->keyBy('permission');

                return $rows['students.view']['override'] === 'deny' && $rows['students.view']['effective'] === false && $rows['students.view']['roles'] === ['receptionist']
                    && $rows['audit.view']['override'] === 'grant' && $rows['audit.view']['effective'] === true
                    && $rows['students.create']['roles'] === ['receptionist'] && $rows['students.create']['effective'] === true
                    && $rows['company.manage']['effective'] === false;
            }));
    }
}
