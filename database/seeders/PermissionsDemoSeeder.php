<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Support\Facades\Hash;

class PermissionsDemoSeeder extends Seeder
{
    /**
     * Create the initial roles and permissions.
     *
     * @return void
     */
    public function run()
    {
// Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // create permissions
        Permission::create(['name' => 'users-access']);
        Permission::create(['name' => 'users-create']);
        Permission::create(['name' => 'users-view']);
        Permission::create(['name' => 'users-edit']);

        Permission::create(['name' => 'branches-access']);
        Permission::create(['name' => 'branches-create']);
        Permission::create(['name' => 'branches-edit']);
        Permission::create(['name' => 'branches-view']);

        Permission::create(['name' => 'courses-access']);
        Permission::create(['name' => 'course-create']);
        Permission::create(['name' => 'course-edit']);
        Permission::create(['name' => 'course-view']);

        Permission::create(['name' => 'certificate-category-access']);
        Permission::create(['name' => 'certificate-category-create']);
        Permission::create(['name' => 'certificate-category-edit']);
        Permission::create(['name' => 'certificate-category-view']);


        Permission::create(['name' => 'class-rooms-access']);
        Permission::create(['name' => 'class-rooms-create']);
        Permission::create(['name' => 'class-rooms-edit']);
        Permission::create(['name' => 'class-rooms-view']);


        Permission::create(['name' => 'students-access']);
        Permission::create(['name' => 'students-multiple-branch-access']);

        Permission::create(['name' => 'student-new-admission']);
        Permission::create(['name' => 'student-edit-profile-access']);
        Permission::create(['name' => 'student-edit-profile']);
        Permission::create(['name' => 'student-view-profile']);

        Permission::create(['name' => 'student-planner-access']);
        Permission::create(['name' => 'student-planner-create']);
        Permission::create(['name' => 'student-planner-delete']);

        Permission::create(['name' => 'student-fee-access']);
        Permission::create(['name' => 'student-fee-delete']);
        Permission::create(['name' => 'student-fee-collect']);
        Permission::create(['name' => 'student-fee-print']);

        Permission::create(['name' => 'student-assessment-access']);
        Permission::create(['name' => 'student-assessment-create']);

        Permission::create(['name' => 'student-notes-access']);
        Permission::create(['name' => 'student-notes-create']);

        Permission::create(['name' => 'student-profile-print-access']);

        Permission::create(['name' => 'student-make-certificate']);
        Permission::create(['name' => 'student-issued-certificate-access']);
        Permission::create(['name' => 'student-log-access']);
        Permission::create(['name' => 'student-audit-access']);



        $role3 = Role::create(['name' => 'Super-Admin']);
        // gets all permissions via Gate::before rule; see AuthServiceProvider


        $role2 = Role::create(['name' => 'admin']);
        // $role2->givePermissionTo('publish articles');
        // $role2->givePermissionTo('unpublish articles');


        $user = \App\Models\User::factory()->create([
            'name' => 'Super-Admin User',
            'username' => 'superadmin',
            'email' => 'superadmin@example.com',
            'password' => Hash::make('12345678'),
        ]);
        $user->assignRole($role3);


        $user = \App\Models\User::factory()->create([
            'name' => 'Admin User',
            'username' => 'admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('12345678'),
        ]);
        $user->assignRole($role2);


        Role::create(['name' => 'accountant']);
        Role::create(['name' => 'parent']);
        Role::create(['name' => 'teacher']);
        Role::create(['name' => 'receptionist']);
        Role::create(['name' => 'student']);
        Role::create(['name' => 'printer']);
        // php artisan migrate:fresh --seed --seeder=PermissionsDemoSeeder

    }
}
