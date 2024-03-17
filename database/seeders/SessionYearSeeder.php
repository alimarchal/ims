<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SessionYearSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        DB::transaction(function () {
            $query = "
                    INSERT INTO `session_years` (`start_year`, `end_year`, `status`, `created_at`, `updated_at`) VALUES
                        ('2023-07-01 00:00:00','2024-06-30 23:59:59', 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('2024-07-01 00:00:00','2025-06-30 23:59:59', 0, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('2025-07-01 00:00:00','2026-06-30 23:59:59', 0, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('2026-07-01 00:00:00','2027-06-30 23:59:59', 0, '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
