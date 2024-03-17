<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;

class StatusSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $query = "
                    INSERT INTO `statuses` (`name`, `created_at`, `updated_at`) VALUES
                        ('Enrolled', NOW(), NOW()),
                        ('Active', NOW(), NOW()),
                        ('Inactive', NOW(), NOW()),
                        ('Graduated', NOW(), NOW()),
                        ('Withdrawn', NOW(), NOW()),
                        ('Suspended', NOW(), NOW()),
                        ('Probation', NOW(), NOW()),
                        ('Deferred', NOW(), NOW()),
                        ('Discontinued', NOW(), NOW()),
                        ('Transferred', NOW(), NOW()),
                        ('Completed Coursework', NOW(), NOW()),
                        ('On Internship', NOW(), NOW()),
                        ('Awaiting Certification', NOW(), NOW()),
                        ('Certified', NOW(), NOW()),
                        ('Failed Certification', NOW(), NOW()),
                        ('Repeating Course', NOW(), NOW()),
                        ('On-Project', NOW(), NOW()),
                        ('Awaiting Final Evaluation', NOW(), NOW());
                ";

            DB::statement($query);
        });
    }
}
