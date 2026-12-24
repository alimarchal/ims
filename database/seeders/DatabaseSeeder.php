<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // migrate:fresh --seed --empty (App\Support\Console\FreshCommand): wins over the environment and IMS_SEED_DEMO
        if (config('ims.setup.empty')) {
            $this->call(EmptySetupSeeder::class);

            return;
        }

        if (app()->environment('local', 'testing') || env('IMS_SEED_DEMO')) {
            $this->call(DemoSeeder::class);
        }
    }
}
