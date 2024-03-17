<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FineDiscountCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //

        $faker = Faker::create();

        DB::transaction(function () {
            $query = "
                    INSERT INTO `fine_discount_categories` (`name`, `amount`, `type`, `category`,  `status`, `created_at`, `updated_at`) VALUES
                        ('Late Fine (Percentage)', 5 , 'Late Fee', 'PERCENTAGE', 1, NOW(), NOW()),
                        ('Late Fine (Flat)', 5 , 'Late Fee', 'FLAT', 1, NOW(), NOW()),
                        ('Discount (Flat)', 5 , 'Discount', 'FLAT', 1, NOW(), NOW()),
                        ('Discount (Percentage)', 5 , 'Discount', 'PERCENTAGE', 1, NOW(), NOW()),
                        ('No Discount', 5 , 'Discount', 'NO DISCOUNT', 1, NOW(), NOW());
                ";
            DB::statement($query);
        });
    }
}
