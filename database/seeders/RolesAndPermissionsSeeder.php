<?php

namespace Database\Seeders;

use App\Support\Rbac\DefaultRoles;
use Illuminate\Database\Seeder;

/** Global permissions + roles from config/modules/*.php. Idempotent. */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $result = DefaultRoles::sync();
        $this->command?->info("Synced {$result['permissions']} permissions and {$result['roles']} roles.");
    }
}
