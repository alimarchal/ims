<?php

namespace Tests\Feature\Core;

use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Support\Install\InstallState;
use Spatie\Permission\Models\Role;

class InstallCommandTest extends CoreTestCase
{
    public function test_install_is_idempotent(): void
    {
        $marker = storage_path('framework/testing/installed-'.getmypid().'.json');
        @unlink($marker);
        config(['ims.installed_marker' => $marker]);
        InstallState::reset();

        $args = [
            '--company' => 'Moon Creations School of IT', '--short-name' => 'MCSIT',
            '--owner-name' => 'Owner', '--owner-email' => 'owner@mcsit.test', '--owner-password' => 'secret-123', '--no-interaction' => true,
        ];

        $this->artisan('ims:install', $args)->assertSuccessful();
        $this->artisan('ims:install', $args)->assertSuccessful();

        $this->assertSame(1, Company::query()->count());
        $this->assertSame(1, User::query()->where('email', 'owner@mcsit.test')->count());
        $this->assertSame(9, Role::query()->count());
        $this->assertTrue(User::query()->where('email', 'owner@mcsit.test')->first()->hasRole('owner'));
        $this->assertFileExists($marker);

        $company = Company::query()->first();
        $this->assertSame('PKR', $company->currency);
        $this->assertSame('Asia/Karachi', $company->timezone);
        $this->assertSame([0], Setting::lookup('calendar.weekly_off_days', null, $company->id));

        @unlink($marker);
    }

    public function test_company_create_command(): void
    {
        $this->artisan('ims:company:create', [
            '--name' => 'Second Institute', '--short-name' => 'SEC', '--owner-name' => 'Sec', '--owner-email' => 'sec@example.test', '--no-interaction' => true,
        ])->expectsOutputToContain('Temporary owner password')->assertSuccessful();

        $owner = User::query()->where('email', 'sec@example.test')->first();
        $this->assertNull($owner->password_changed_at);

        $this->artisan('ims:company:create', [
            '--name' => 'Second Institute', '--short-name' => 'SEC', '--owner-name' => 'Sec', '--owner-email' => 'sec@example.test', '--no-interaction' => true,
        ])->assertFailed();
    }
}
