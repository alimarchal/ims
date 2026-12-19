<?php

namespace Tests\Feature\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Billing\Payment;
use App\Models\Payroll\PayrollRun;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Payroll\Paisa;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollStaffService;
use Illuminate\Support\Facades\DB;

/** Fee share, splits, effective dates, deductions, retention and advances: the maths of a payroll run. */
class PayrollCalculationTest extends PayrollTestCase
{
    public function test_paisa_helpers_are_exact(): void
    {
        $this->assertSame(500, Paisa::percentOf(1000, 5000));
        $this->assertSame(333, Paisa::percentOf(1000, 3333));
        $this->assertSame(-167, Paisa::percentOf(-333, 5000));
        $this->assertSame([34, 33, 33], array_values(Paisa::split(100, [1, 1, 1])));
        $this->assertSame([67, 33], array_values(Paisa::split(100, [2, 1])));
        $this->assertSame(-100, array_sum(Paisa::split(-100, [3, 3, 1])));
    }

    public function test_share_of_collected_fees_follows_partial_payments_month_by_month(): void
    {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'fee_share', ['percent' => '50']);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);

        $this->pay($this->branchA, $s, $inv, '400');             // partial payment of the 1000 tuition
        $march = $this->newRun($this->branchA);
        $this->assertSame(['share' => '200.00'], $this->items($march, $p));
        $this->assertSame('200.00', $this->net($march, $p));
        app(PayrollRunService::class)->post($march, $this->owner);

        $this->today('2027-04-05');
        $this->pay($this->branchA, $s, $inv, '600');              // the rest, next month
        $april = $this->newRun($this->branchA, '2027-04');
        $this->assertSame(['share' => '300.00'], $this->items($april, $p), 'only the new money is shared, nothing twice');
        $this->assertSame($march->period->endOfMonth()->addDay()->toDateString(), $april->share_from->toDateString());

        // fees of another kind (admission) and payments without a taught course give nothing
        $this->assertSame(0, DB::table('payroll_share_basis')->where('run_id', $april->id)->where('fee_amount', '<=', 0)->count());
    }

    public function test_every_invoice_line_is_classified_even_after_an_ineligible_one(): void
    {
        // regression: an arrow fn returning false inside each() stopped the loop at the first ineligible line
        $t = $this->teacher($this->branchA);
        $this->enrolTaught($this->branchA, $t);
        $invoiceIds = DB::table('invoice_lines')->distinct()->pluck('invoice_id')->all();
        $this->assertGreaterThan(1, DB::table('invoice_lines')->count(), 'the fixture has several invoice lines');
        $m = new \ReflectionMethod(\App\Services\Payroll\ShareCalculator::class, 'eligibleLines');
        foreach ([[], ['tuition'], ['registration']] as $kinds) {
            $lines = $m->invoke(new \App\Services\Payroll\ShareCalculator, $this->company->id, $invoiceIds, $kinds)->flatten(1);
            $this->assertTrue($lines->every(fn ($l) => property_exists($l, 'eligible')), 'kinds: '.implode(',', $kinds));
        }
    }

    public function test_voided_invoice_and_refund_claw_back_the_share_already_paid(): void
    {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'fee_share', ['percent' => '40']);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);
        $paymentId = $this->pay($this->branchA, $s, $inv, '1000');
        $march = $this->newRun($this->branchA);
        $this->assertSame(['share' => '400.00'], $this->items($march, $p));
        app(PayrollRunService::class)->post($march, $this->owner);

        $this->today('2027-04-02');
        $this->as($this->branchA, function () use ($inv, $paymentId) {
            app(InvoiceService::class)->void($inv->refresh(), 'Student left', $this->owner);          // money becomes credit
            app(PaymentService::class)->refund(Payment::query()->findOrFail($paymentId), '1000', 'cash', 'Refund on leaving', $this->owner);
        });
        $april = $this->newRun($this->branchA, '2027-04');
        $this->assertSame(['clawback' => '400.00'], $this->items($april, $p));
        $this->assertSame('-400.00', $this->net($april, $p));

        // a negative net cannot be approved; an adjustment fixes it
        try {
            app(PayrollRunService::class)->post($april, $this->owner);
            $this->fail('negative net must be refused');
        } catch (RuleViolation $e) {
            $this->assertSame('payroll_negative', $e->reason);
        }
    }

    public function test_voided_payment_claws_back_and_refund_of_unused_credit_changes_nothing(): void
    {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'fee_share', ['percent' => '50']);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);
        $this->pay($this->branchA, $s, $inv, '1000');
        // over-payment kept as credit and refunded: not a tuition allocation, no share impact
        $extra = $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '300', 'method' => 'cash', 'mode' => 'manual', 'allocations' => []], $this->owner));
        $this->as($this->branchA, fn () => app(PaymentService::class)->refund($extra, '300', 'cash', 'Over-paid', $this->owner));
        $march = $this->newRun($this->branchA);
        $this->assertSame(['share' => '500.00'], $this->items($march, $p));
        app(PayrollRunService::class)->post($march, $this->owner);

        $this->today('2027-04-03');
        $pid = DB::table('payment_allocations')->where('invoice_id', $inv->id)->value('payment_id');
        $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($pid), 'Cheque bounced', $this->owner));
        $april = $this->newRun($this->branchA, '2027-04');
        $this->assertSame(['clawback' => '500.00'], $this->items($april, $p));
    }

    public function test_class_with_two_teachers_is_split_by_weight(): void
    {
        $lead = $this->teacher($this->branchA, 'Lead');
        $co = $this->teacher($this->branchA, 'Co');
        $pl = $this->profile($this->branchA, $lead);
        $pc = $this->profile($this->branchA, $co);
        $this->rule($pl, 'fee_share', ['percent' => '30']);
        $this->rule($pc, 'fee_share', ['percent' => '30']);
        [$s, $inv, $item] = $this->enrolTaught($this->branchA, $lead);
        $this->as($this->branchA, fn () => EnrollmentItemTeacher::query()->create(['enrollment_item_id' => $item->id, 'teacher_id' => $co->id, 'role' => 'Practical']));

        $this->pay($this->branchA, $s, $inv, '900');
        $run = $this->newRun($this->branchA);
        $this->assertSame(['share' => '135.00'], $this->items($run, $pl), 'equal split: 450 x 30%');
        $this->assertSame(['share' => '135.00'], $this->items($run, $pc));

        $this->as($this->branchA, fn () => app(PayrollStaffService::class)->saveWeights($item->id, [$lead->id => 2, $co->id => 1]));
        app(PayrollRunService::class)->recalculate($run);
        $this->assertSame(['share' => '180.00'], $this->items($run, $pl), '600 x 30%');
        $this->assertSame(['share' => '90.00'], $this->items($run, $pc), '300 x 30%');
    }

    public function test_rate_change_in_the_middle_of_the_month_follows_the_payment_date(): void
    {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'fee_share', ['percent' => '30']);
        $this->as($this->branchA, fn () => app(PayrollStaffService::class)->addRule($p, ['kind' => 'fee_share', 'percent' => '40', 'effective_from' => '2027-03-15', 'reason' => 'Raise'], $this->owner));
        $this->assertSame('2027-03-14', DB::table('payroll_rules')->where('profile_id', $p->id)->where('percent', 30)->value('effective_to'), 'old rule closed the day before');

        [$s1, $inv1] = $this->enrolTaught($this->branchA, $t, 'A');
        [$s2, $inv2] = $this->enrolTaught($this->branchA, $t, 'B');
        $this->today('2027-03-10');
        $this->pay($this->branchA, $s1, $inv1, '1000');
        $this->today('2027-03-20');
        $this->pay($this->branchA, $s2, $inv2, '1000');
        $this->today('2027-03-31');
        $run = $this->newRun($this->branchA);

        $this->assertSame(['share' => '700.00'], $this->items($run, $p), '300 (30% before the 15th) + 400 (40% after)');
        $this->assertSame(['30.00', '40.00'], DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')
            ->where('l.run_id', $run->id)->orderBy('it.percent')->pluck('it.percent')->all());

        // a third overlapping rule that starts before the latest one is refused
        $this->expectException(RuleViolation::class);
        $this->as($this->branchA, fn () => app(PayrollStaffService::class)->addRule($p, ['kind' => 'fee_share', 'percent' => '35', 'effective_from' => '2027-03-01'], $this->owner));
    }

    public function test_retention_example_10000_to_5000_to_4500(): void
    {
        DB::table('fee_rates')->where('company_id', $this->company->id)->where('amount', '1000.00')->whereNull('effective_to')->update(['amount' => '10000.00']);
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'fee_share', ['percent' => '50']);
        $this->rule($p, 'security_retention', ['percent' => '10', 'unit' => 'pay']);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);
        $this->assertSame('10000.00', (string) $inv->refresh()->total);
        $this->pay($this->branchA, $s, $inv, '10000');

        $run = $this->newRun($this->branchA);
        $this->assertSame(['retention' => '500.00', 'share' => '5000.00'], $this->items($run, $p));
        $this->assertSame('4500.00', $this->net($run, $p));

        $run = app(PayrollRunService::class)->post($run, $this->owner);
        $this->assertSame(['2103' => '-4500.00', '2109' => '-500.00', '5120' => '5000.00'], $this->entryLines((int) $run->journal_entry_id));
        $this->assertSame('500.00', (string) DB::table('payroll_security_entries')->where('profile_id', $p->id)->where('kind', 'retain')->value('amount'));

        // refund at exit: Dr 2109 / Cr cash; never more than held
        $refund = $this->as($this->branchA, fn () => app(PayrollStaffService::class)->refundSecurity($p, $this->branchA->id, '500', 'cash', '2027-03-01', 'Left', $this->owner));
        $this->assertSame(['1101' => '-500.00', '2109' => '500.00'], $this->entryLines((int) $refund->journal_entry_id));
        $this->expectException(RuleViolation::class);
        $this->as($this->branchA, fn () => app(PayrollStaffService::class)->refundSecurity($p, $this->branchA->id, '1', 'cash', '2027-03-01', null, $this->owner));
    }

    public function test_retention_cap_stops_holding_more(): void
    {
        $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
        $this->rule($p, 'base_salary', ['amount' => '10000']);
        $this->rule($p, 'security_retention', ['percent' => '10', 'unit' => 'pay', 'cap' => '1500']);
        $jan = $this->newRun($this->branchA, '2027-01');
        $this->assertSame('1000.00', $this->items($jan, $p)['retention']);
        app(PayrollRunService::class)->post($jan, $this->owner);
        $feb = $this->newRun($this->branchA, '2027-02');
        $this->assertSame('500.00', $this->items($feb, $p)['retention'], 'only up to the 1500 cap');
    }

    public function test_base_salary_deductions_fines_and_advances(): void
    {
        $this->today('2027-03-31');
        $p = $this->profile($this->branchA, $this->teacher($this->branchA), '2027-03-01');
        $this->rule($p, 'base_salary', ['amount' => '31000']);
        $this->rule($p, 'absence_deduction', ['amount' => '500', 'unit' => 'per_day']);
        $this->rule($p, 'monthly_fine', ['amount' => '200', 'label' => 'Late arrivals']);
        $this->rule($p, 'allowance', ['amount' => '1500', 'label' => 'Travel']);
        $staff = app(PayrollStaffService::class);
        $this->as($this->branchA, function () use ($staff, $p) {
            $staff->saveAbsence($p, ['absent_on' => '2027-03-03', 'kind' => 'absent', 'is_paid' => false, 'classes_missed' => 1, 'reason' => 'No show'], $this->owner);
            $staff->saveAbsence($p, ['absent_on' => '2027-03-04', 'kind' => 'leave', 'is_paid' => false, 'classes_missed' => 1], $this->owner);
            $staff->saveAbsence($p, ['absent_on' => '2027-03-05', 'kind' => 'leave', 'is_paid' => true, 'classes_missed' => 1], $this->owner);          // paid leave: no cut
            $staff->saveAbsence($p, ['absent_on' => '2027-03-06', 'kind' => 'missed_class', 'is_paid' => false, 'classes_missed' => 2, 'deduct_amount' => '150'], $this->owner); // fixed amount
            $staff->giveAdvance($p, ['kind' => 'advance', 'amount' => '3000', 'instalment' => '1000', 'given_on' => '2027-03-02', 'method' => 'cash'], $this->owner);
        });

        $run = $this->newRun($this->branchA);
        $this->assertSame(['absence' => '1150.00', 'advance' => '1000.00', 'allowance' => '1500.00', 'base' => '31000.00', 'fine' => '200.00'], $this->items($run, $p));
        $this->assertSame('30150.00', $this->net($run, $p), '31000 + 1500 - 1150 - 200 - 1000');

        // manual bonus with a reason survives recalculation
        $line = DB::table('payroll_run_lines')->where('run_id', $run->id)->first();
        $this->as($this->branchA, fn () => app(PayrollRunService::class)->addAdjustment($run, \App\Models\Payroll\PayrollRunLine::query()->findOrFail($line->id), 'bonus', '2500', 'Eid bonus', $this->owner));
        app(PayrollRunService::class)->recalculate($run);
        $this->assertSame('32650.00', $this->net($run, $p));

        $run = app(PayrollRunService::class)->post($run, $this->owner);
        $this->assertSame(['1105' => '-1000.00', '2103' => '-32650.00', '4202' => '-200.00', '5101' => '33850.00'], $this->entryLines((int) $run->journal_entry_id),
            'salary 31000 + 1500 + 2500 - 1150 absences');
        $this->assertSame('active', DB::table('payroll_advances')->value('status'));
    }

    public function test_joining_mid_month_prorates_the_base_salary(): void
    {
        $this->today('2027-03-31');
        $p = $this->profile($this->branchA, null, '2027-03-17', 'New clerk');
        $this->rule($p, 'base_salary', ['amount' => '31000']);
        $run = $this->newRun($this->branchA);
        $this->assertSame(['base' => '15000.00'], $this->items($run, $p), '15 of 31 days');
    }

    public function test_runs_are_sequential_per_branch(): void
    {
        $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
        $this->rule($p, 'base_salary', ['amount' => '10000']);
        $this->newRun($this->branchA, '2027-02');
        try {
            $this->newRun($this->branchA, '2027-03');
            $this->fail('previous draft must block');
        } catch (RuleViolation $e) {
            $this->assertSame('payroll_previous_draft', $e->reason);
        }
        try {
            $this->newRun($this->branchA, '2027-05');
            $this->fail('future month');
        } catch (RuleViolation $e) {
            $this->assertSame('payroll_future', $e->reason);
        }
        $this->assertSame(1, PayrollRun::query()->withoutGlobalScopes()->count());
    }
}
