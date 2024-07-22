<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CourseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        DB::transaction(function () {
            $query = "
                    INSERT INTO `courses` (`name`, `amount`,`old_amount`,`created_at`, `updated_at`) VALUES
                        ('Registration Fee', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Word', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Excel', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Power Point', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('InPage (Urdu)', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Photoshop', 3500, 2500, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Illustrator', 3500, 2500, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Swish Max', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Flash', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Access (MS Access)', 2000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Excel Advance', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft One Note', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Publisher', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Diploma Charges (AJK-TEVTA)', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Diploma Charges', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Info Path', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Corel Draw', 3000, 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
