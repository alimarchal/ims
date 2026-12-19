<?php

namespace Tests\Feature\Accounting;

use App\Models\Branch;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Accounting fixtures on top of the billing world (institute "Moon Test", branches A = main and B, "today" 2027-03-01).
 * QUEUE_CONNECTION=sync: billing events post into the ledger through PostBillingToLedger inside the test.
 */
abstract class AccountingTestCase extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

    protected function bridge(): AccountingBridge
    {
        return app(AccountingBridge::class);
    }

    /** Enrol a student (joining 15 March: only the admission invoice of 500 is issued today) and collect a cash payment. @return array{Student, string} student, payment id */
    protected function billed(Branch $branch, string $amount = '700', array $input = []): array
    {
        $s = $this->student($branch, 'S'.Str::random(3));

        return $this->as($branch, function () use ($s, $amount, $input) {
            app(ScheduleGenerator::class)->create($s, $this->input($input + ['joining_date' => '2027-03-15', 'room_id' => null, 'slot_id' => null]), $this->owner);
            $p = app(PaymentService::class)->collect($s, ['amount' => $amount, 'method' => 'cash', 'mode' => 'auto'], $this->owner);

            return [$s, $p->id];
        });
    }

    protected function accountant(Branch $branch): User
    {
        return $this->staff($this->company, ['accountant'], [$branch]);
    }

    protected function ledgerBranchId(Branch $branch): int
    {
        return (int) DB::table('branches')->where('id', $branch->id)->value('accounting_branch_id');
    }

    /** Post a manual Money In voucher in the branch through the bridge; returns the voucher number. */
    protected function moneyIn(Branch $branch, string $amount = '1500'): string
    {
        return $this->bridge()->moneyIn($branch, ['category' => 'exam', 'amount' => $amount, 'date' => '2027-03-01', 'method' => 'cash',
            'description' => 'Exam fee '.$branch->code, 'idempotency_key' => (string) Str::uuid()]);
    }

    /** @return array<string, mixed> voucher entry row */
    protected function entry(string $number): object
    {
        return DB::table('accounting_journal_entries')->where('voucher_number', $number)->first();
    }
}
