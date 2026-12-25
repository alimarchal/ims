<?php

namespace Tests\Feature\Core;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

uses(PermissionTestHelpers::class);

test('direct url without permission is 403', function () {
    $i = $this->institute();
    $receptionist = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

    foreach (['/admin/users', '/admin/roles', '/admin/company', '/admin/settings', '/admin/audit', '/admin/branches/create'] as $url) {
        $this->actingAs($receptionist)->get($url)->assertForbidden();
    }

    $this->actingAs($receptionist)->post('/admin/branches', ['code' => 'X1', 'name' => 'X'])->assertForbidden();
    $this->actingAs($receptionist)->get('/admin/branches')->assertOk();
});

test('per user deny wins over role and grant adds', function () {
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
});

test('access changes cannot escalate', function () {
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
});

test('nobody takes over the account of a person with more administration rights', function () {
    $i = $this->institute();
    $manager = $this->staff($i['company'], ['branch_manager'], [$i['branch']]);
    $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
    $owner = $i['owner'];
    $password = $owner->fresh()->password;

    $this->actingAs($manager)->get('/admin/users/'.$owner->uuid)->assertOk()->assertInertia(fn ($p) => $p->where('can.update', false)->where('can.access', false));
    $this->actingAs($manager)->post('/admin/users/'.$owner->uuid.'/reset-password')->assertSessionHas('rule.reason', 'user_outranks_you')->assertSessionMissing('temporary_password');
    $this->actingAs($manager)->put('/admin/users/'.$owner->uuid, ['name' => 'X', 'email' => 'mine@example.test'])->assertSessionHas('rule.reason', 'user_outranks_you');
    $this->assertSame([$password, $owner->email], [$owner->fresh()->password, $owner->fresh()->email]);

    $this->actingAs($manager)->post('/admin/users/'.$clerk->uuid.'/reset-password')->assertSessionHas('temporary_password');
    $this->actingAs($manager)->put('/admin/users/'.$manager->uuid, ['name' => 'My new name', 'email' => $manager->email])->assertSessionHas('success');
});

test('a role the person already has can be kept, and an exception is entered once', function () {
    $i = $this->institute();
    $admin = $this->staff($i['company'], ['head_office_admin'], [$i['branch']]);
    $teacher = $this->staff($i['company'], ['teacher'], [$i['branch']]); // holds teaching.portal, which the admin does not
    $access = ['roles' => ['teacher'], 'branch_ids' => [$i['branch']->id]];

    $this->actingAs($admin)->put('/admin/users/'.$teacher->uuid.'/access', $access)->assertSessionHasNoErrors()->assertSessionHas('success');
    $twice = [['permission' => 'audit.view', 'effect' => 'grant'], ['permission' => 'audit.view', 'effect' => 'deny']];
    $this->actingAs($admin)->put('/admin/users/'.$teacher->uuid.'/access', $access + ['overrides' => $twice])->assertSessionHasErrors('overrides.0.permission');
});

test('owner manages access and it is audited', function () {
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
});

test('shared inertia props contract', function () {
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
            && collect($nav)->last()['items'][0]['key'] === 'settings-hub'
            && collect(collect($nav)->last()['items'])->firstWhere('key', 'users')['label']['ur'] === 'صارفین')
        ->where('flash.rule', null)
        ->where('locale', 'en')
        ->has('csp_nonce')
        ->where('app.offline', true)
        ->has('roles', 8));
});

test('nav is filtered by permission', function () {
    $i = $this->institute();
    $receptionist = $this->staff($i['company'], ['receptionist'], [$i['branch']]);

    // admin screens are not in a receptionist's menu (the full per-role menu is covered by Access\NavPerRoleTest)
    $this->actingAs($receptionist)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('nav', fn ($nav) => collect($nav)->doesntContain('key', 'settings')
            && collect($nav)->flatMap(fn ($g) => $g['items'])->every(fn ($item) => $item['permission'] === null || $receptionist->can($item['permission'])))
        ->where('branch.can_view_all', false));
});

test('owner can open every core page', function () {
    $i = $this->institute();
    $clerk = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
    $pages = [
        '/admin/users' => 'Admin/Users/Index', '/admin/users/create' => 'Admin/Users/Form', '/admin/users/'.$clerk->uuid => 'Admin/Users/Form',
        '/admin/roles' => 'Admin/Roles/Index', '/admin/roles/receptionist' => 'Admin/Roles/Show', '/admin/branches' => 'Admin/Branches/Index',
        '/admin/branches/create' => 'Admin/Branches/Form', '/admin/branches/'.$i['branch']->id.'/edit' => 'Admin/Branches/Form',
        '/admin/company' => 'Admin/Company/Edit', '/admin/settings' => 'Admin/Settings/Edit', '/admin/settings?branch_id='.$i['branch']->id => 'Admin/Settings/Edit',
        '/admin/audit' => 'Admin/Audit/Index', '/admin/setup' => 'Admin/Settings/Index', '/admin/lists' => 'Admin/Lists/Index', '/account/password' => 'Auth/ChangePassword', '/account/two-factor' => 'Auth/TwoFactorSetup', '/dashboard' => config('modules.dashboard') ? 'Dashboard/Index' : 'Admin/Home',
        '/settings/profile' => 'Settings/Profile', '/settings/password' => 'Auth/ChangePassword', '/settings/two-factor' => 'Auth/TwoFactorSetup',
        '/settings/appearance' => 'Settings/Appearance', '/settings/notifications' => 'Settings/Notifications',
    ];

    foreach ($pages as $url => $component) {
        $this->actingAs($i['owner'])->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
    }

    $this->actingAs($i['owner'])->get('/admin/users?filter[q]=staff&filter[role]=receptionist&sort=-last_login_at')->assertOk()
        ->assertInertia(fn ($p) => $p->has('users.data', 1)->where('users.meta.total', 1));
});

test('owner creates branch and user with temporary password', function () {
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
});

trait PermissionTestHelpers
{
    private function override(int $userId, string $permission, string $effect, string $companyId): void
    {
        DB::table('user_permission_overrides')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $companyId, 'user_id' => $userId,
            'permission_id' => Permission::findByName($permission)->id, 'effect' => $effect,
        ]);
    }
}
