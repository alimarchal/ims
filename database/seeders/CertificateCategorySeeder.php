<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CertificateCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        DB::transaction(function () {
            $query = "
                    INSERT INTO `certificate_categories` (`name`, `is_fast_track`, `status`, `created_at`, `updated_at`) VALUES
                        ('3 Months Computer Certificate', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('6 Months Computer Diploma', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('6 Months Fast Track Computer Diploma', 1, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Year Computer Diploma', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Year Fast Track Computer Diploma', 1, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Year Fast Track Computer Diploma CRASH PROGRAM', 2, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('3 Months Web Development', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('3 Months Freelancing', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Month Canva Designing', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Month Post Designing', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('1 Month Social Media Marketing', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('3 Months Android App. Development', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('3 Months Programming Languages', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Auto CAD', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('English Language', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('IELTS', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('NTS', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Chines Languages', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Others / Special Course', 0, 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
