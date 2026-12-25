<?php

namespace Tests\Feature\Payroll;

use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Payroll\PaySetupService;
use Illuminate\Support\Facades\DB;

/** Pay setup in one call, a tuition for both courses, and the payslip of a person (on PayrollTestCase). */
trait PaySetupTestHelpers
{
    /** A complete component as the form sends it. @param array<string, mixed> $data @return array<string, mixed> */
    protected function c(string $kind, array $data = []): array
    {
        return $data + ['kind' => $kind] + array_fill_keys(['amount', 'percent', 'unit', 'cap', 'label', 'branch_id', 'course_id', 'program_id', 'student_id', 'enrollment_id', 'time_from', 'time_to'], null);
    }

    /** @param list<array<string, mixed>> $components @param array<string, mixed> $more */
    protected function saveSetup(PayrollProfile $p, array $components, string $from = '2027-01-01', array $more = []): int
    {
        return app(PaySetupService::class)->save($p, ['components' => $components, 'effective_from' => $from] + $more, $this->owner);
    }

    protected function tuition(string $amount): void
    {
        DB::table('fee_rates')->where('company_id', $this->company->id)
            ->whereIn('fee_type_id', DB::table('fee_types')->where('company_id', $this->company->id)->where('kind', 'tuition')->select('id'))->update(['amount' => $amount]);
    }

    /** @return array{Student, Invoice, Invoice, EnrollmentItem, EnrollmentItem} student, bill of course 1 and 2, their runs */
    protected function enrolBoth(User $teacher): array
    {
        [$s, $inv, $item] = $this->enrolTaught($this->branchA, $teacher);

        return $this->as($this->branchA, function () use ($s, $inv, $item) {
            $second = EnrollmentItem::query()->where('enrollment_id', $item->enrollment_id)->where('sequence', '>', $item->sequence)->orderBy('sequence')->firstOrFail();

            return [$s, $inv, Invoice::query()->whereHas('lines', fn ($q) => $q->where('enrollment_item_id', $second->id))->firstOrFail(), $item, $second];
        });
    }

    protected function line(PayrollRun $run, PayrollProfile $p): PayrollRunLine
    {
        return $this->as($this->branchA, fn () => PayrollRunLine::query()->where('run_id', $run->id)->where('profile_id', $p->id)->firstOrFail());
    }
}
