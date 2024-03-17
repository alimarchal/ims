<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Faker\Factory as Faker;


class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        DB::table('settings')->insert([
            'branch_id' => 1, // Randomly generates alphanumeric string
            'favicon' => 'logo-and-icon/favicon.ico', // Generates a fake image URL
            'logo' => 'logo-and-icon/android-chrome-192x192.png', // Generates a fake image URL
            'certificate_logo' => $faker->imageUrl(640, 480, 'business', true), // Generates a fake image URL
            'status' => $faker->randomElement(['active', 'inactive']), // Randomly picks either 'active' or 'inactive'
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }   
}
