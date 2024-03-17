<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $query = "
            INSERT INTO `branches` (`branch_custom_code`, `name`, `acronym`, `sub_company_name`, `short_name`, `telephone`, `cell_phone`, `city`, `address`, `country`, `status`, `created_at`, `updated_at`) VALUES
                ('MC-0001', 'MOON CREATIONS SCHOOL OF INFORMATION TECHNOLOGY', 'MCSIT', 'MCSIT', 'MCSIT', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'MADINA MARKET OPPOSIT BROADWAY, 1ST FLOOR, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });
    }
}
