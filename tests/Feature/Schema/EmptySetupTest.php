<?php

namespace Tests\Feature\Schema;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmptySetupSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

uses(EmptySetupTestHelpers::class);

/** `php artisan migrate:fresh --seed --empty`: all master data, nothing else. (The wipe itself is Laravel's; the seeding is tested here.) */
test('empty setup seeds master data but no people activity or money', function () {
    $this->seedEmpty(['company' => 'Real Institute', 'owner_email' => 'boss@example.test', 'owner_password' => 'secret-123']);

    foreach (['roles', 'permissions', 'districts', 'qualifications', 'phone_networks', 'blood_groups', 'student_statuses', 'lookups', 'holidays', 'courses', 'programs',
        'program_courses', 'fee_types', 'fee_rates', 'pace_plans', 'rooms', 'time_slots', 'discount_schemes', 'message_templates', 'reminder_rules',
        'certificate_templates'] as $table) {
        $this->assertGreaterThan(0, DB::table($table)->count(), "{$table} must be filled");
    }

    foreach (['students', 'guardians', 'student_guardians', 'contact_points', 'student_documents', 'enrollments', 'enrollment_items', 'attendance', 'enrollment_marks', 'invoices',
        'invoice_lines', 'payments', 'payment_allocations', 'refunds', 'leads', 'offers', 'coupons', 'online_registrations', 'certificate_issues', 'message_outbox',
        'payroll_profiles', 'payroll_runs', 'fee_revisions'] as $table) {
        $this->assertSame(0, DB::table($table)->count(), "{$table} must be empty");
    }

    $this->assertSame(1, DB::table('companies')->count());
    $this->assertSame(1, DB::table('branches')->count());
    $this->assertSame(1, User::query()->withoutGlobalScopes()->count(), 'only the owner');
});

test('the owner of an empty setup can sign in and work at once', function () {
    $this->withoutVite();
    $this->seedEmpty(['owner_email' => 'boss@example.test', 'owner_password' => 'secret-123']);

    $this->post('/login', ['email' => 'boss@example.test', 'password' => 'secret-123'])->assertRedirect();
    $this->assertAuthenticated();
    $this->get('/admin/lists')->assertOk();
});

test('without a password the owner gets a temporary one that must be changed', function () {
    $this->seedEmpty(['owner_email' => 'boss@example.test']);
    $owner = User::query()->withoutGlobalScopes()->where('email', 'boss@example.test')->firstOrFail();

    $this->assertNull($owner->password_changed_at);
    $this->assertFalse(Hash::check('password', $owner->password), 'never the demo password');
});

test('empty wins over the demo switch and is safe to run twice', function () {
    putenv('IMS_SEED_DEMO=true');
    try {
        $this->seedEmpty([]);
        $before = DB::table('districts')->count();
        $this->seedEmpty([]);
    } finally {
        putenv('IMS_SEED_DEMO');
    }

    $this->assertSame(0, DB::table('students')->count());
    $this->assertSame(1, DB::table('companies')->count());
    $this->assertSame($before, DB::table('districts')->count());
});

test('migrate fresh and ims fresh know the empty switch', function () {
    $commands = app(Kernel::class)->all();

    $this->assertTrue($commands['migrate:fresh']->getDefinition()->hasOption('empty'));
    $this->assertTrue($commands['migrate:fresh']->getDefinition()->hasOption('force'));
    $this->assertTrue($commands['ims:fresh']->getDefinition()->hasOption('empty'));
});

test('a wrong owner address is refused before anything is wiped', function () {
    config(['ims.setup.owner_email' => 'not-an-address']);

    $this->expectException(InvalidArgumentException::class);
    EmptySetupSeeder::setup();
});

test('a new institute gets every form list', function () {
    $i = $this->institute(catalog: false);

    foreach (['districts', 'qualifications', 'phone_networks', 'blood_groups', 'student_statuses', 'lookups'] as $table) {
        $this->assertGreaterThan(0, DB::table($table)->where('company_id', $i['company']->id)->count(), $table);
    }
});

trait EmptySetupTestHelpers
{
    private function seedEmpty(array $setup): void
    {
        config(['ims.setup' => ['empty' => true] + $setup]);
        $this->seed(DatabaseSeeder::class);
    }
}
