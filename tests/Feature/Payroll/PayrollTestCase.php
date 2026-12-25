<?php

namespace Tests\Feature\Payroll;

use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Branch;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRule;
use App\Models\Payroll\PayrollRun;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollStaffService;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Accounting\AccountingTestCase;

/**
 * Payroll fixtures on the accounting world ("today" 2027-03-01, branches A and B, program TST: courses T1 / T2, tuition 1000 each).
 */
abstract class PayrollTestCase extends AccountingTestCase
{
    protected function teacher(Branch $branch, string $name = 'Teacher'): User
    {
        $u = $this->staff($this->company, ['teacher'], [$branch]);
        $u->forceFill(['name' => $name.' '.Str::random(3)])->save();

        return $u;
    }

    protected function profile(Branch $branch, ?User $user = null, string $joined = '2026-01-01', ?string $name = null): PayrollProfile
    {
        return $this->as($branch, fn () => app(PayrollStaffService::class)->saveProfile(null, [
            'user_id' => $user?->id, 'name' => $name ?? $user?->name ?? 'Staff '.Str::random(3), 'joined_on' => $joined, 'is_active' => true,
        ], $branch->id, $this->owner));
    }

    /** @param array<string, mixed> $data */
    protected function rule(PayrollProfile $p, string $kind, array $data): PayrollRule
    {
        return $this->as($this->branchA, fn () => app(PayrollStaffService::class)->addRule($p, $data + ['kind' => $kind, 'effective_from' => '2026-01-01'], $this->owner));
    }

    /** Enrol a student taught by $teacher; returns [student, tuition invoice of course 1, item of course 1]. @return array{Student, Invoice, EnrollmentItem} */
    protected function enrolTaught(Branch $branch, User $teacher, string $first = 'S'): array
    {
        $s = $this->student($branch, $first.Str::random(3));

        return $this->as($branch, function () use ($s, $teacher) {
            $e = app(ScheduleGenerator::class)->create($s, $this->input(['teacher_id' => $teacher->id, 'room_id' => null, 'slot_id' => null]), $this->owner);
            $item = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->firstOrFail();
            $inv = Invoice::query()->whereHas('lines', fn ($q) => $q->where('enrollment_item_id', $item->id))->firstOrFail();

            return [$s, $inv, $item];
        });
    }

    protected function pay(Branch $branch, Student $s, Invoice $inv, string $amount, ?string $on = null): string
    {
        return $this->as($branch, fn () => app(PaymentService::class)->collect($s, ['amount' => $amount, 'method' => 'cash', 'mode' => 'auto',
            'include_scheduled' => true, 'invoice_ids' => [$inv->id], 'received_on' => $on], $this->owner)->id);
    }

    protected function newRun(Branch $branch, string $month = '2027-03'): PayrollRun
    {
        return app(PayrollRunService::class)->create($branch, $month, $this->owner);
    }

    protected function today(string $date): void
    {
        CarbonImmutable::setTestNow($date.' 10:00:00');
        Carbon::setTestNow($date.' 10:00:00');
    }

    /** @return array<string, string> kind => total of a run line */
    protected function items(PayrollRun $run, PayrollProfile $p): array
    {
        return DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')
            ->where('l.run_id', $run->id)->where('l.profile_id', $p->id)->groupBy('it.kind')->orderBy('it.kind')
            ->selectRaw('it.kind, '.Sql::text('SUM(it.amount)').' AS total')->pluck('total', 'kind')->all();
    }

    protected function net(PayrollRun $run, PayrollProfile $p): ?string
    {
        return DB::table('payroll_run_lines')->where('run_id', $run->id)->where('profile_id', $p->id)->value('net');
    }

    /** @return array<string, string> account code => signed balance (debit - credit) of one journal entry */
    protected function entryLines(int $entryId): array
    {
        return DB::table('accounting_journal_entry_lines as l')->join('accounting_chart_of_accounts as a', 'a.id', '=', 'l.chart_of_account_id')
            ->where('l.journal_entry_id', $entryId)->groupBy('a.account_code')
            ->selectRaw('a.account_code, '.Sql::text('SUM(l.debit - l.credit)').' AS amt')->pluck('amt', 'account_code')->all();
    }
}
