<?php

namespace Database\Seeders;

use DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class InstituteClassSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $query = "
                    INSERT INTO `institute_classes` (`name`, `status`,`created_at`, `updated_at`) VALUES
                        ('Lab 1', 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Office', 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Room 1', 1, '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
