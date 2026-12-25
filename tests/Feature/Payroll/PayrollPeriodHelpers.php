<?php

namespace Tests\Feature\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Billing\Payment;
use App\Models\Payroll\PayrollLeave;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Services\Billing\PaymentService;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollStaffService;

trait PayrollPeriodHelpers
{
    protected function salaried(string $amount, string $joined = '2026-01-01'): PayrollProfile
    {
        $p = $this->profile($this->branchA, null, $joined);
        $this->saveSetup($p, [$this->c('base_salary', ['amount' => $amount])], max('2027-01-01', $joined));

        return $p;
    }

    protected function runFor(string $from, string $to): PayrollRun
    {
        return app(PayrollRunService::class)->create($this->branchA, null, $this->owner, null, [$from, $to]);
    }

    protected function away(PayrollProfile $p, string $from, string $to, string $pay, ?string $amount = null, bool $cutShare = false): PayrollLeave
    {
        return $this->as($this->branchA, fn () => app(PayrollStaffService::class)->saveLeave($p, ['starts_on' => $from, 'ends_on' => $to, 'pay' => $pay, 'amount' => $amount, 'cut_share' => $cutShare], $this->owner));
    }

    protected function voidReceipt(string $id): void
    {
        $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($id), 'test', $this->owner));
    }

    protected function refused(string $reason, callable $f): void
    {
        try {
            $f();
        } catch (RuleViolation $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }
        $this->fail($reason.' was not refused');
    }
}
