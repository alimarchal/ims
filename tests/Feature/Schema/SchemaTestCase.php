<?php

namespace Tests\Feature\Schema;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\HolidaySeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A real database. Institutes are built with the production onboarding action, then lookups/catalogue/holidays are seeded. */
abstract class SchemaTestCase extends TestCase
{
    use RefreshDatabase;

    /** Domain tables owned by the schema migrations 2026_12_21..29. */
    public const DOMAIN_TABLES = [
        'districts', 'qualifications', 'phone_networks', 'blood_groups', 'student_statuses', 'lookups',
        'students', 'guardians', 'student_guardians', 'contact_points', 'student_documents', 'student_notes', 'student_status_history', 'student_transfers', 'student_applied_programs',
        'courses', 'programs', 'program_courses', 'pace_plans', 'rooms', 'time_slots', 'holidays', 'assessment_components', 'course_teachers', 'program_elective_groups',
        'enrollments', 'enrollment_items', 'enrollment_marks', 'attendance', 'enrollment_item_teachers',
        'fee_types', 'fee_rates', 'discount_schemes', 'discount_scheme_fee_kinds', 'enrollment_discounts', 'late_fee_rules',
        'invoices', 'invoice_lines', 'payments', 'payment_attachments', 'payment_allocations', 'refunds', 'cash_closings',
        'fee_revisions', 'fee_revision_rates', 'fee_revision_items',
        'certificate_templates', 'certificate_issues',
        'message_templates', 'message_outbox', 'reminder_rules', 'reminder_rule_channels',
    ];

    /** @return array{company: Company, branch: Branch, owner: User} */
    protected function institute(string $name = 'Schema Institute', bool $catalog = true): array
    {
        $short = strtoupper(Str::random(5));
        $i = app(CreateCompanyWithDefaults::class)([
            'name' => $name, 'short_name' => $short, 'owner_name' => 'Owner', 'owner_email' => Str::lower($short).'@example.test', 'owner_password' => 'secret-123',
        ]);

        if ($catalog) {
            LookupSeeder::seedFor($i['company']->id);
            HolidaySeeder::seedFor($i['company']->id);
            CatalogSeeder::seedFor($i['company']->id);
        }

        return $i;
    }

    protected function branch(Company $company, string $code): Branch
    {
        return app(CurrentTenant::class)->withoutTenancy(function () use ($company, $code) {
            $b = new Branch;
            $b->forceFill(['company_id' => $company->id, 'code' => $code, 'name' => 'Branch '.$code, 'is_main' => false, 'is_active' => true])->save();

            return $b;
        });
    }

    protected function as(Company $company, ?Branch $branch, Closure $callback): mixed
    {
        return app(CurrentTenant::class)->runAs($company->id, $branch?->id, $callback);
    }

    protected function idOf(string $table, string $companyId, string $code, string $column = 'code'): string
    {
        return (string) DB::table($table)->where('company_id', $companyId)->where($column, $code)->value('id');
    }

    /** The statement must fail with a database error whose message contains $needle (savepoint keeps the test transaction usable). */
    protected function assertDbRejects(string $needle, Closure $callback): void
    {
        try {
            DB::transaction($callback);
        } catch (QueryException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }

        $this->fail("Expected the database to reject the change with [{$needle}].");
    }
}
