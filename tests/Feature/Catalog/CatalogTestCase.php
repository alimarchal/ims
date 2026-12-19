<?php

namespace Tests\Feature\Catalog;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Fee\FeeRate;
use App\Models\Student\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\HolidaySeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Real PostgreSQL. One institute with the demo catalogue; helpers to build students, enrolments and invoices. */
abstract class CatalogTestCase extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Branch $branch;

    protected User $owner;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->bootInstitute();
    }

    protected function bootInstitute(string $name = 'Catalog Institute'): void
    {
        $short = strtoupper(Str::random(5));
        $i = app(CreateCompanyWithDefaults::class)([
            'name' => $name, 'short_name' => $short, 'owner_name' => 'Owner', 'owner_email' => Str::lower($short).'@example.test', 'owner_password' => 'secret-123',
        ]);
        $this->company = $i['company'];
        $this->branch = $i['branch'];
        $this->owner = $i['owner'];
        LookupSeeder::seedFor($this->company->id);
        HolidaySeeder::seedFor($this->company->id);
        CatalogSeeder::seedFor($this->company->id);
    }

    protected function otherBranch(string $code = 'B2'): Branch
    {
        return app(CurrentTenant::class)->withoutTenancy(function () use ($code) {
            $b = new Branch;
            $b->forceFill(['company_id' => $this->company->id, 'code' => $code, 'name' => 'Branch '.$code, 'is_main' => false, 'is_active' => true])->save();

            return $b;
        });
    }

    /** @param list<string> $roles @param list<Branch> $branches */
    protected function staff(array $roles, ?array $branches = null): User
    {
        $branches ??= [$this->branch];
        $u = new User;
        $u->forceFill([
            'name' => 'Staff '.Str::random(4), 'email' => Str::lower(Str::random(8)).'@example.test', 'password' => Hash::make('secret-123'),
            'company_id' => $this->company->id, 'default_branch_id' => $branches[0]->id, 'is_active' => true, 'password_changed_at' => now(),
        ])->save();
        $u->syncBranches(array_map(fn ($b) => $b->id, $branches));
        $u->syncRoles($roles);

        return $u;
    }

    protected function as(?Branch $branch, Closure $callback): mixed
    {
        return app(CurrentTenant::class)->runAs($this->company->id, $branch?->id ?? $this->branch->id, $callback);
    }

    protected function id(string $table, string $code, string $column = 'code'): string
    {
        return (string) DB::table($table)->where('company_id', $this->company->id)->where($column, $code)->value('id');
    }

    protected function student(?Branch $branch = null): Student
    {
        $branch ??= $this->branch;

        return $this->as($branch, function () {
            $s = new Student;
            $s->forceFill(['admission_no' => 'T-'.str_pad((string) ++$this->seq, 4, '0', STR_PAD_LEFT), 'first_name' => 'Stud'.$this->seq, 'last_name' => 'Test', 'gender' => 'male',
                'status_id' => $this->id('student_statuses', 'active'), 'admitted_on' => '2026-11-01'])->save();

            return $s;
        });
    }

    protected function enrollment(Student $s, string $program = 'CIT', bool $locked = false): Enrollment
    {
        return $this->as($this->branch, function () use ($s, $program, $locked) {
            $e = new Enrollment;
            $e->forceFill(['student_id' => $s->id, 'program_id' => $this->id('programs', $program), 'pace_plan_id' => $this->id('pace_plans', 'regular'),
                'enrolled_on' => '2027-01-05', 'joining_date' => '2027-01-10', 'status' => 'active', 'price_locked_as_of' => $locked ? '2027-01-05' : null])->save();

            return $e;
        });
    }

    /** One invoice with one line priced from $rate. @return array{invoice: Invoice, line: InvoiceLine} */
    protected function billed(Student $s, FeeRate $rate, string $due, string $status = 'issued', ?Enrollment $enrollment = null, ?string $unit = null, string $discount = '0'): array
    {
        return $this->as($this->branch, function () use ($s, $rate, $due, $status, $enrollment, $unit, $discount) {
            $inv = new Invoice;
            $inv->forceFill(['student_id' => $s->id, 'enrollment_id' => $enrollment?->id, 'number' => $status === 'scheduled' ? null : 'INV-'.++$this->seq,
                'issue_date' => '2027-01-01', 'due_date' => $due, 'status' => $status])->save();
            $line = new InvoiceLine;
            $line->forceFill(['invoice_id' => $inv->id, 'fee_type_id' => $rate->fee_type_id, 'fee_rate_id' => $rate->id, 'description' => 'Fee line',
                'unit_amount' => $unit ?? (string) $rate->amount, 'discount_amount' => $discount])->save();

            return ['invoice' => $inv->refresh(), 'line' => $line];
        });
    }

    protected function rate(string $feeType, ?string $course = null, ?string $program = null, ?string $pace = null, ?string $date = null): ?FeeRate
    {
        return $this->as($this->branch, fn () => FeeRate::query()->where('fee_type_id', $this->id('fee_types', $feeType))
            ->when($course, fn ($q) => $q->where('course_id', $this->id('courses', $course)), fn ($q) => $q->whereNull('course_id'))
            ->when($program, fn ($q) => $q->where('program_id', $this->id('programs', $program)), fn ($q) => $q->whereNull('program_id'))
            ->when($pace, fn ($q) => $q->where('pace_plan_id', $this->id('pace_plans', $pace)), fn ($q) => $q->whereNull('pace_plan_id'))
            ->whereNull('branch_id')->when($date, fn ($q) => $q->effectiveOn($date))->orderBy('effective_from')->first());
    }
}
