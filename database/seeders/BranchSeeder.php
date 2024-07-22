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
                ('MC-0001', 'MOON CREATIONS SCHOOL OF INFORMATION TECHNOLOGY - Main Branch', 'MCSIT', 'MCSIT', 'MCSIT-MB', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'MADINA MARKET OPPOSIT BROADWAY, 1ST FLOOR, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });

        DB::transaction(function () {
            $query = "
            INSERT INTO `branches` (`branch_custom_code`, `name`, `acronym`, `sub_company_name`, `short_name`, `telephone`, `cell_phone`, `city`, `address`, `country`, `status`, `created_at`, `updated_at`) VALUES
                ('MC-0002', 'Lab 2', 'MCSIT', 'MCSIT', 'MCSIT-L2', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'MADINA MARKET OPPOSIT BROADWAY, 1ST FLOOR, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });


        DB::transaction(function () {
            $query = "
            INSERT INTO `branches` (`branch_custom_code`, `name`, `acronym`, `sub_company_name`, `short_name`, `telephone`, `cell_phone`, `city`, `address`, `country`, `status`, `created_at`, `updated_at`) VALUES
                ('MC-0003', 'Sub Branch Plate', 'MCSIT', 'MCSIT', 'MCSIT-SB', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'Sub Branch Plate, Muzaffarabad, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });


        DB::transaction(function () {
            $query = "
            INSERT INTO `branches` (`branch_custom_code`, `name`, `acronym`, `sub_company_name`, `short_name`, `telephone`, `cell_phone`, `city`, `address`, `country`, `status`, `created_at`, `updated_at`) VALUES
                ('MC-0004', 'Garhi Dupatta Branch ', 'MCSIT', 'MCSIT', 'MCSIT-GB', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'Garhi Dupatta Branch, Muzaffarabad, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });


        DB::transaction(function () {
            $query = "
            INSERT INTO `branches` (`branch_custom_code`, `name`, `acronym`, `sub_company_name`, `short_name`, `telephone`, `cell_phone`, `city`, `address`, `country`, `status`, `created_at`, `updated_at`) VALUES
                ('MC-0005', 'Tariqabad Branch', 'MCSIT', 'MCSIT', 'MCSIT-TB', '+92-5822-123456', '+92-300-1234567', 'MUZAFFARABAD', 'Tariqabad Branch, Muzaffarabad, AJK', 'PAKISTAN', 'active', NOW(), NOW());
                ";
            DB::statement($query);
        });
    }
}
