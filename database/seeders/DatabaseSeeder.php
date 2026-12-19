<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (app()->environment('local', 'testing') || env('IMS_SEED_DEMO')) {
            $this->call(DemoSeeder::class);
        }
    }
}
