<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;

class PhoneNetworkSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        DB::transaction(function () {
            $query = "
                    INSERT INTO `phone_networks` (`name`, `created_at`, `updated_at`) VALUES
                        ('Mobilink Jazz', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Telenor', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('UFone', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Zong', '2023-03-02 03:35:01', '2023-03-02 03:35:01'),
                        ('Warid', '2023-03-02 03:35:01', '2023-03-02 03:35:01');
                ";
            DB::statement($query);
        });
    }
}
