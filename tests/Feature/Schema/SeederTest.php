<?php

namespace Tests\Feature\Schema;

use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\HolidaySeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\DB;

uses(SeederTestHelpers::class);

test('reference seeders are idempotent', function () {
    $i = $this->institute();
    $c = $i['company']->id;
    $first = $this->counts($c);

    LookupSeeder::seedFor($c);
    HolidaySeeder::seedFor($c);
    CatalogSeeder::seedFor($c);

    $this->assertSame($first, $this->counts($c));
    $this->assertSame(15, $first['courses']);
    $this->assertSame(31, $first['districts']);
    $this->assertSame(10, $first['time_slots']);
    $this->assertSame(10, DB::table('districts')->where('company_id', $c)->where('region', 'ajk')->count());
    $this->assertSame(8, DB::table('student_statuses')->where('company_id', $c)->where('is_system', true)->count()); // incl. inactive (lifecycle)
    // Eid ul Adha 2026 estimate shares 28 May with Youm-e-Takbeer: one row, both names
    $this->assertStringContainsString('Youm-e-Takbeer / Eid ul Adha', DB::table('holidays')->where('company_id', $c)->where('date', '2026-05-28')->value('name'));
    $this->assertGreaterThan(0, DB::table('holidays')->where('company_id', $c)->where('kind', 'religious')->count());
});

test('demo seeder builds consistent money and is idempotent', function () {
    $i = $this->institute();
    $seeder = new DemoSeeder;
    $seeder->companyId = $i['company']->id;
    $seeder->students = 40;
    $seeder->run();
    $c = $i['company']->id;

    $this->assertSame(40, DB::table('students')->where('company_id', $c)->count());
    $this->assertSame(2, DB::table('branches')->where('company_id', $c)->count());
    $this->assertGreaterThan(40, DB::table('invoices')->where('company_id', $c)->count());
    $this->assertGreaterThan(0, DB::table('payments')->where('company_id', $c)->count());

    // a late fine only on an invoice that was late (5 grace days), never on one still to fall due
    $this->assertSame(0, DB::table('invoices')->where('company_id', $c)->where('fine_total', '>', 0)->where('due_date', '>=', now('Asia/Karachi')->subDays(5)->toDateString())->count());

    // paid_amount cache = allocations of posted payments (what `ims:verify-billing`-style checks assert)
    $drift = DB::selectOne("SELECT count(*) AS n FROM invoices i WHERE i.company_id = ? AND i.paid_amount <> COALESCE((
        SELECT sum(a.amount) FROM payment_allocations a JOIN payments p ON p.id = a.payment_id AND p.status = 'posted' WHERE a.invoice_id = i.id), 0)", [$c]);
    $this->assertSame(0, (int) $drift->n);
    $over = DB::selectOne('SELECT count(*) AS n FROM payments p WHERE p.company_id = ? AND p.amount <
        COALESCE((SELECT sum(amount) FROM payment_allocations WHERE payment_id = p.id), 0) + COALESCE((SELECT sum(amount) FROM refunds WHERE payment_id = p.id), 0)', [$c]);
    $this->assertSame(0, (int) $over->n);
    $this->assertSame(0, DB::table('invoices')->where('company_id', $c)->where('status', '<>', 'scheduled')->where('status', '<>', 'void')->whereNull('number')->count());

    $again = new DemoSeeder;
    $again->companyId = $c;
    $again->students = 40;
    $again->run();
    $this->assertSame(40, DB::table('students')->where('company_id', $c)->count(), 'second run adds nothing');
});

trait SeederTestHelpers
{
    private const COUNTED = ['districts', 'qualifications', 'phone_networks', 'blood_groups', 'student_statuses', 'lookups', 'courses', 'programs',
        'program_courses', 'pace_plans', 'fee_types', 'fee_rates', 'discount_schemes', 'discount_scheme_fee_kinds', 'late_fee_rules',
        'assessment_components', 'rooms', 'time_slots', 'holidays'];

    private function counts(string $companyId): array
    {
        return collect(self::COUNTED)->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('company_id', $companyId)->count()])->all();
    }
}
