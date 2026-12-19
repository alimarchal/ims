<?php

namespace Tests\Feature\Core;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

class PermissionTest extends CoreTestCase
{
    private function override(int $userId, string $permission, string $effect, string $companyId): void
    {
        DB::table('user_permission_overrides')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $companyId, 'user_id' => $userId,
            'permission_id' => Permission::findByName($permission)->id, 'effect' => $effect,
        ]);
    }

    public function test_direct_url_without_permission_is_403(): void
    {
        $i = $this->institute();
        $receptionist = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        foreach (['/admin/users', '/admin/roles', '/admin/company', '/admin/settings', '/admin/audit', '/admin/branches/create'] as $url) {
            $this->actingAs($receptionist)->get($url)->assertForbidden();
        }

        $this->actingAs($receptionist)->post('/admin/branches', ['code' => 'X1', 'name' => 'X'])->assertForbidden();
        $this->actingAs($receptionist)->get('/admin/branches')->assertOk();
    }

    public function test_per_user_deny_wins_over_role_and_grant_adds(): void
    {
        $i = $this->institute();
        $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);
        $receptionist = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        $this->actingAs($manager)->get('/admin/users')->assertOk();
        $this->override($manager->id, 'users.view', 'deny', $i['company']->id);
        $this->app->forgetScopedInstances();
        $this->actingAs($manager->fresh())->get('/admin/users')->assertForbidden();
        $this->assertFalse($manager->fresh()->can('users.view'));

        $this->override($receptionist->id, 'audit.view', 'grant', $i['company']->id);
        $this->app->forgetScopedInstances();
        $this->actingAs($receptionist->fresh())->get('/admin/audit')->assertOk();
    }

    public function test_access_changes_cannot_escalate(): void
    {
        $i = $this->institute();
        $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);
        $this->override($manager->id, 'users.manage_access', 'grant', $i['company']->id);
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        $this->actingAs($manager)->put('/admin/users/'.$clerk->uuid.'/access', [
            'roles' => ['owner'], 'branch_ids' => [$i['branch']->id],
        ])->assertSessionHasErrors('roles.0');

        $this->actingAs($manager)->put('/admin/users/'.$clerk->uuid.'/access', [
            'roles' => ['receptionist'], 'branch_ids' => [$i['branch']->id],
            'overrides' => [['permission' => 'company.manage', 'effect' => 'grant']],
        ])->assertSessionHas('rule.reason', 'grant_exceeds_own');

        $this->assertFalse($clerk->fresh()->hasRole('owner'));
    }

    public function test_owner_manages_access_and_it_is_audited(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        $this->actingAs($i['owner'])->put('/admin/users/'.$clerk->uuid.'/access', [
            'roles' => ['accountant'], 'branch_ids' => [$i['branch']->id],
            'overrides' => [['permission' => 'audit.view', 'effect' => 'grant', 'reason' => 'audit week']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $clerk = $clerk->fresh();
        $this->app->forgetScopedInstances();
        $this->assertTrue($clerk->hasRole('accountant'));
        $this->assertTrue($clerk->can('audit.view'));
        $this->assertDatabaseHas('activity_log', ['event' => 'user.access_changed', 'company_id' => $i['company']->id]);
    }

    public function test_shared_inertia_props_contract(): void
    {
        $i = $this->institute('Moon Creations', 'MCSIT');

        $this->actingAs($i['owner'])->get('/admin/roles')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Admin/Roles/Index')
            ->where('auth.user.uuid', $i['owner']->uuid)
            ->where('auth.user.is_platform', false)
            ->where('auth.user.locale', 'en')
            ->where('auth.roles', ['owner'])
            ->where('auth.permissions', fn ($p) => collect($p)->contains('users.view') && collect($p)->contains('branches.view_all'))
            ->where('company.name', 'Moon Creations')
            ->where('company.short_name', 'MCSIT')
            ->where('company.logo_url', null)
            ->where('branch.current.code', 'HO')
            ->has('branch.accessible', 1)
            ->where('branch.can_view_all', true)
            ->where('nav', fn ($nav) => count($nav) <= 7 && collect($nav)->last()['key'] === 'settings'
                && collect($nav)->last()['items'][0]['key'] === 'users' && collect($nav)->last()['items'][0]['label']['ur'] === 'صارفین')
            ->where('flash.rule', null)
            ->where('locale', 'en')
            ->has('csp_nonce')
            ->where('app.offline', true)
            ->has('roles', 8));
    }

    public function test_nav_is_filtered_by_permission(): void
    {
        $i = $this->institute();
        $receptionist = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

        // admin screens are not in a receptionist's menu (the full per-role menu is covered by Access\NavPerRoleTest)
        $this->actingAs($receptionist)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
            ->where('nav', fn ($nav) => collect($nav)->doesntContain('key', 'settings')
                && collect($nav)->flatMap(fn ($g) => $g['items'])->every(fn ($item) => $item['permission'] === null || $receptionist->can($item['permission'])))
            ->where('branch.can_view_all', false));
    }

    public function test_owner_can_open_every_core_page(): void
    {
        $i = $this->institute();
        $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
        $pages = [
            '/admin/users' => 'Admin/Users/Index', '/admin/users/create' => 'Admin/Users/Form', '/admin/users/'.$clerk->uuid => 'Admin/Users/Form',
            '/admin/roles' => 'Admin/Roles/Index', '/admin/roles/receptionist' => 'Admin/Roles/Show', '/admin/branches' => 'Admin/Branches/Index',
            '/admin/branches/create' => 'Admin/Branches/Form', '/admin/branches/'.$i['branch']->id.'/edit' => 'Admin/Branches/Form',
            '/admin/company' => 'Admin/Company/Edit', '/admin/settings' => 'Admin/Settings/Edit', '/admin/settings?branch_id='.$i['branch']->id => 'Admin/Settings/Edit',
            '/admin/audit' => 'Admin/Audit/Index', '/account/password' => 'Auth/ChangePassword', '/account/two-factor' => 'Auth/TwoFactorSetup', '/dashboard' => config('modules.dashboard') ? 'Dashboard/Index' : 'Admin/Home',
            '/settings/profile' => 'Settings/Profile', '/settings/password' => 'Auth/ChangePassword', '/settings/two-factor' => 'Auth/TwoFactorSetup',
            '/settings/appearance' => 'Settings/Appearance', '/settings/notifications' => 'Settings/Notifications',
        ];

        foreach ($pages as $url => $component) {
            $this->actingAs($i['owner'])->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
        }

        $this->actingAs($i['owner'])->get('/admin/users?filter[q]=staff&filter[role]=receptionist&sort=-last_login_at')->assertOk()
            ->assertInertia(fn ($p) => $p->has('users.data', 1)->where('users.meta.total', 1));
    }

    public function test_owner_creates_branch_and_user_with_temporary_password(): void
    {
        $i = $this->institute();

        $this->actingAs($i['owner'])->post('/admin/branches', ['code' => 'ctr', 'name' => 'City Campus'])->assertRedirect('/admin/branches');
        $branch = Branch::withoutGlobalScopes()->where('company_id', $i['company']->id)->where('code', 'CTR')->firstOrFail();

        $this->actingAs($i['owner'])->post('/admin/users', [
            'name' => 'New Clerk', 'email' => 'new.clerk@example.test', 'roles' => ['receptionist'], 'branch_ids' => [$branch->id],
        ])->assertSessionHas('temporary_password');

        $user = User::query()->where('email', 'new.clerk@example.test')->firstOrFail();
        $this->assertSame($i['company']->id, $user->company_id);
        $this->assertSame($branch->id, $user->default_branch_id);
        $this->assertNull($user->password_changed_at);
    }
}
