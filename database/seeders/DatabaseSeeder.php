<?php

namespace Database\Seeders;

use App\Models\CertificateCategoryCourse;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

//        User::factory()->create([
//            'name' => 'Test User',
//            'email' => 'test@example.com',
//        ]);

        // write a seeder

        $this->call([
            PermissionsDemoSeeder::class,
            SettingSeeder::class,
            PhoneNetworkSeeder::class,
            BloodGroupSeeder::class,
            StatusSeeder::class,
            BranchSeeder::class,
            CategorySeeder::class,
            CertificateCategorySeeder::class,
            CourseSeeder::class,
            InstituteClassSeeder::class,
            SessionYearSeeder::class,
            FineDiscountCategorySeeder::class,
            InstituteClassTimeSeeder::class,
            CertificateCategoryCourseSeeder::class,
            AccountCategorySeeder::class,
        ]);

        DB::statement('UPDATE courses SET branch_id= 1');
        DB::statement('UPDATE institute_classes SET branch_id= 1');
        DB::statement('UPDATE users SET branch_id= 1');
    }
}
