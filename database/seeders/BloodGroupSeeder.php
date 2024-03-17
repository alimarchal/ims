<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;

class BloodGroupSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        
        DB::transaction(function () {
            $query = "
                    INSERT INTO `blood_groups` (`id`, `name`, `created_at`, `updated_at`) VALUES
                    (1, 'A Positive (A+)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (2, 'A Negative (A-)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (3, 'B Positive (B+)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (4, 'B Negative (B-)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (5, 'O Positive (O+)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (6, 'O Negative (O-)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (7, 'AB Positive (AB+)', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                    (8, 'AB Negative (AB-)', '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";

            DB::statement($query);
        });
    }
}
