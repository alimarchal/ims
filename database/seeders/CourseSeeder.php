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
                    INSERT INTO `courses` (`name`, `amount`,`created_at`, `updated_at`) VALUES
                        ('Registration Fee', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Word (MS-Word)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Excel (MS-Excel)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Power Point (MS.P.Point)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('InPage (Urdu)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Photoshop', 2500, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Illustrator', 2500, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Swish Max', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Adobe Flash', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Access (MS Access)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Excel Advance', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft One Note', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Publisher (Publisher)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Diploma Charges (AJK-TEVTA)', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Diploma Charges', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Microsoft Info Path', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Corel Draw', 2000, '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
