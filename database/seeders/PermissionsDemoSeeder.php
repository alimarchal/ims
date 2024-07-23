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

        Permission::create(['name' => 'account-categories-access']);
        Permission::create(['name' => 'account-categories-create']);
        Permission::create(['name' => 'account-categories-edit']);

        Permission::create(['name' => 'transaction-access']);
        Permission::create(['name' => 'transaction-create']);

        Permission::create(['name' => 'bank-deposit-access']);
        Permission::create(['name' => 'bank-deposit-add']);



        Permission::create(['name' => 'students-access']);
        Permission::create(['name' => 'reports-access']);
        Permission::create(['name' => 'note-register-access']);
        Permission::create(['name' => 'audit-register-access']);
        Permission::create(['name' => 'administration-access']);
        Permission::create(['name' => 'multiple-branch-access']);
        Permission::create(['name' => 'self-branch-access']);

        Permission::create(['name' => 'student-new-admission']);
        Permission::create(['name' => 'student-profile-access']);
        Permission::create(['name' => 'student-profile-update']);
        Permission::create(['name' => 'student-planner-access']);
        Permission::create(['name' => 'student-planner-create']);
        Permission::create(['name' => 'student-planner-delete']);
        Permission::create(['name' => 'student-invoicing-access']);
        Permission::create(['name' => 'student-invoicing-print']);
        Permission::create(['name' => 'student-invoicing-edit']);
        Permission::create(['name' => 'student-invoicing-collect-fee']);
        Permission::create(['name' => 'student-invoicing-delete']);
        Permission::create(['name' => 'student-assessment-access']);
        Permission::create(['name' => 'student-assessment-create']);
        Permission::create(['name' => 'student-notes-access']);
        Permission::create(['name' => 'student-notes-create']);
        Permission::create(['name' => 'student-make-certificate-access']);
        Permission::create(['name' => 'student-make-certificate-create']);
        Permission::create(['name' => 'student-issued-certificate-access']);
        Permission::create(['name' => 'student-log-access']);
        Permission::create(['name' => 'student-profile-print-access']);

        Role::create(['name' => 'Super-Admin']);
        Role::create(['name' => 'admin']);
        Role::create(['name' => 'accountant']);
        Role::create(['name' => 'parent']);
        Role::create(['name' => 'teacher']);
        Role::create(['name' => 'receptionist']);
        Role::create(['name' => 'student']);
        Role::create(['name' => 'printer']);
        Role::create(['name' => 'branch-admin']);

//
//
//
//        $role3 = Role::create(['name' => 'Super-Admin']);
//        // gets all permissions via Gate::before rule; see AuthServiceProvider
//
//
//        $role2 = Role::create(['name' => 'admin']);
//        // $role2->givePermissionTo('publish articles');
//        // $role2->givePermissionTo('unpublish articles');
//
//
//        $user = \App\Models\User::factory()->create([
//            'name' => 'Super-Admin User',
//            'username' => 'superadmin',
//            'email' => 'superadmin@example.com',
//            'password' => Hash::make('12345678'),
//        ]);
//        $user->assignRole($role3);
//
//
//        $user = \App\Models\User::factory()->create([
//            'name' => 'Admin User',
//            'username' => 'admin',
//            'email' => 'admin@example.com',
//            'password' => Hash::make('12345678'),
//        ]);
//        $user->assignRole($role2);
//
//
//
//
//
//        $user_teacher = \App\Models\User::factory()->create([
//            'name' => 'Ali Raza Marchal',
//            'username' => 'ali',
//            'email' => 'ali@example.com',
//            'password' => Hash::make('12345678'),
//        ]);
//        $user_teacher->assignRole('teacher');
//
//        $user_teacher = \App\Models\User::factory()->create([
//            'name' => 'Shabar',
//            'username' => 'shabarali',
//            'email' => 'shabar@example.com',
//            'password' => Hash::make('12345678'),
//        ]);
//        $user_teacher->assignRole('teacher');
        // php artisan migrate:fresh --seed --seeder=PermissionsDemoSeeder

    }
}
