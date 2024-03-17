<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //

        DB::transaction(function () {
            $query = "
                    INSERT INTO `categories` (`name`, `category_type`, `created_at`, `updated_at`) VALUES
                        ('General', 'General',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('OBC / Refugee', 'General',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Special', 'General',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Physically', 'General',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Challenged', 'General',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('General', 'Admission Type',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Orphan', 'Admission Type',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Deserving', 'Admission Type',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Widow', 'Admission Type',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('None of Above', 'Admission Type',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Beginner', 'Computer Knowledge',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Satisfactory', 'Computer Knowledge',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Expert', 'Computer Knowledge',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('AJK-TEVTA', 'Certification Required',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('MCSIT', 'Certification Required',  '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('NAVTTAC', 'Certification Required',  '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";

            DB::statement($query);
        });
    }
}
