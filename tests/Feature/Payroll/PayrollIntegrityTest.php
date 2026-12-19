<?php

/*
 * Payroll approve (post) and pay write the run, its security ledger and the journal voucher in ONE transaction: a failure at
 * the last step leaves the run a draft / the salary unpaid with no voucher; repeating an approve or a pay is refused.
 */

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Payroll\PayrollSecurityEntry;
use App\Services\Payroll\PayrollRunService;
use Illuminate\Support\Facades\DB;

function payrollFingerprint(): array
{
    return [
        'journal' => DB::table('accounting_journal_entries')->count(),
        'journal_lines' => DB::table('accounting_journal_entry_lines')->count(),
        'security' => DB::table('payroll_security_entries')->count(),
        'runs' => DB::table('payroll_runs')->orderBy('id')->get(['status', 'post_count', 'journal_entry_id'])->toJson(),
        'lines' => DB::table('payroll_run_lines')->orderBy('id')->get(['paid_on', 'payment_entry_id'])->toJson(),
    ];
}

uses(PayrollIntegrityHelpers::class);

test('approve rolls back the voucher and security ledger when its last write fails', function () {
    [$run] = $this->integrityDraft();
    $before = payrollFingerprint();

    $armed = true;
    PayrollSecurityEntry::created(function () use (&$armed) {
        if ($armed) {
            throw new RuntimeException('injected failure');
        }
    });

    expect(fn () => app(PayrollRunService::class)->post($run, $this->owner))->toThrow(RuntimeException::class);
    expect(payrollFingerprint())->toBe($before);

    $armed = false;
    $posted = app(PayrollRunService::class)->post($run->fresh(), $this->owner);
    expect($posted->status)->toBe('posted');

    // a second approve (double click, retry) is refused and books nothing
    $after = payrollFingerprint();
    expect(fn () => app(PayrollRunService::class)->post($posted->fresh(), $this->owner))->toThrow(RuleViolation::class);
    expect(payrollFingerprint())->toBe($after);
});

test('paying a salary is all or nothing and cannot be paid twice', function () {
    [$run, $line] = $this->integrityDraft();
    $run = app(PayrollRunService::class)->post($run, $this->owner);
    $before = payrollFingerprint();

    $armed = true;
    PayrollRunLine::saved(function () use (&$armed) {
        if ($armed) {
            throw new RuntimeException('injected failure');
        }
    });

    expect(fn () => app(PayrollRunService::class)->pay($run, $line, 'cash', '2027-03-01', null, $this->owner))->toThrow(RuntimeException::class);
    expect(payrollFingerprint())->toBe($before);

    $armed = false;
    app(PayrollRunService::class)->pay($run->fresh(), $line->fresh(), 'cash', '2027-03-01', null, $this->owner);
    $paid = payrollFingerprint();
    expect($paid['journal'])->toBe($before['journal'] + 1);

    expect(fn () => app(PayrollRunService::class)->pay($run->fresh(), $line->fresh(), 'cash', '2027-03-01', null, $this->owner))
        ->toThrow(RuleViolation::class);
    expect(payrollFingerprint())->toBe($paid);
});

trait PayrollIntegrityHelpers
{
    /** A draft run of branch A: one teacher on base 10,000 with a 10 % security retention. */
    private function integrityDraft(): array
    {
        $user = $this->teacher($this->branchA, 'Asma');
        $p = $this->profile($this->branchA, $user);
        $this->rule($p, 'base_salary', ['amount' => '10000']);
        $this->rule($p, 'security_retention', ['percent' => '10', 'unit' => 'pay']);
        $run = $this->as($this->branchA, fn () => $this->newRun($this->branchA, '2027-02'));

        return [$run, $this->as($this->branchA, fn () => PayrollRunLine::query()->where('run_id', $run->id)->firstOrFail())];
    }
}
