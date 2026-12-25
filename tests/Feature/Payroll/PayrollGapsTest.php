<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollProfile;
use App\Models\User;
use App\Services\Payroll\CarryForward;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Payroll\PayrollStaffService;
use App\Services\Payroll\PaySetupService;
use Illuminate\Support\Facades\DB;

uses(PaySetupTestHelpers::class, PayrollFairnessHelpers::class, PayrollPeriodHelpers::class, PayrollGapsHelpers::class);

/*
 | Teaching pay in absences and split months, one-off items of leavers, days beside a payslip approved alone, cuts above the pay.
 | The class: two courses of 4 days in early March, one hour a day, one student. Amounts worked by hand.
 */

test('an absence from - to cuts class, hour and student pay exactly as the screen says', function (string $pay, ?string $amount, array $want) {
    $p = $this->taught();
    $this->today('2027-03-31');
    if ($pay !== 'none') {
        $this->away($p, '2027-03-01', '2027-03-15', $pay, $amount);
    }
    $this->assertEquals($want, $this->items($this->newRun($this->branchA), $p));
})->with([
    'no absence' => ['none', null, ['per_class' => '800.00', 'per_hour' => '4000.00', 'per_student' => '620.00']],
    'paid: nothing is cut' => ['paid', null, ['per_class' => '800.00', 'per_hour' => '4000.00', 'per_student' => '620.00']],
    'half: 2 x 310 x 23.5 / 31' => ['half', null, ['per_class' => '400.00', 'per_hour' => '2000.00', 'per_student' => '470.00']],
    'unpaid: 2 x 310 x 16 / 31' => ['unpaid', null, ['per_student' => '320.00']],
    'own amount: only that' => ['custom', '150', ['per_class' => '800.00', 'per_hour' => '4000.00', 'per_student' => '620.00', 'absence' => '150.00']],
]);

test('a single day of paid leave does not cost the classes of that day', function () {
    $p = $this->taught();
    $this->today('2027-03-31');
    $this->as($this->branchA, fn () => app(PayrollStaffService::class)->saveAbsence($p, ['absent_on' => '2027-03-02', 'kind' => 'leave', 'is_paid' => true], $this->owner));
    $this->assertSame('800.00', $this->items($this->newRun($this->branchA), $p)['per_class']);
});

test('pay per student: the parts of a month add up to the whole month', function (array $parts, ?string $left, array $want) {
    $p = $this->taught();
    $this->salaried('10');
    if ($left !== null) {
        DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => $left]);
    }
    $this->today('2027-03-31');
    $got = [];
    foreach ($parts as [$from, $to]) {
        $run = $this->runFor($from, $to);
        $got[] = $this->items($run, $p)['per_student'] ?? '0.00';
        app(PayrollRunService::class)->post($run, $this->owner);
    }
    $this->assertSame($want, $got);
})->with([
    'whole month' => [[['2027-03-01', '2027-03-31']], null, ['620.00']],
    'halves, students finished in the first' => [[['2027-03-01', '2027-03-15'], ['2027-03-16', '2027-03-31']], null, ['300.00', '320.00']],
    'thirds' => [[['2027-03-01', '2027-03-10'], ['2027-03-11', '2027-03-20'], ['2027-03-21', '2027-03-31']], null, ['200.00', '200.00', '220.00']],
    'teacher left on the 10th' => [[['2027-03-01', '2027-03-15'], ['2027-03-16', '2027-03-31']], '2027-03-10', ['620.00', '0.00']],
]);

test('a one-off item of somebody who left is paid once by the next payroll and shown as unpaid until then', function () {
    PayrollSettings::save($this->company->id, 'collected', ['tuition'], 5);
    $p = $this->profile($this->branchA);
    $this->salaried('10');
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '31000'])], '2027-01-01', ['extras' => [['direction' => 'earning', 'label' => 'Gratuity', 'amount' => '500', 'month' => '2027-04']]]);
    DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => '2027-04-04']);
    $state = function () use ($p): array {
        $x = app(PaySetupService::class)->current($p->refresh())['extras'][0];

        return [$x['locked'], $x['due']];
    };
    $this->today('2027-04-04');
    $this->assertSame(['base' => '31000.00'], $this->items($this->approve('2027-03'), $p));
    $this->assertSame([false, false], $state());
    $this->today('2027-05-04');
    $this->assertSame([false, true], $state(), 'over and not paid');
    $this->assertSame(['bonus' => '500.00'], $this->items($this->approve('2027-04'), $p));
    $this->assertSame([true, false], $state());
    $this->today('2027-06-04');
    $this->assertSame([], $this->items($this->newRun($this->branchA, '2027-05'), $p), 'not twice');
});

test('a one-off item of a leaver in a month paid in halves', function () {
    $p = $this->profile($this->branchA);
    $this->salaried('10');
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '31000'])], '2027-01-01', ['extras' => [['direction' => 'earning', 'label' => 'Incentive', 'amount' => '500', 'month' => '2027-03']]]);
    DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => '2027-03-10']);
    $this->today('2027-03-31');
    $first = $this->runFor('2027-03-01', '2027-03-15');
    $this->assertSame(['base' => '10000.00'], $this->items($first, $p));
    app(PayrollRunService::class)->post($first, $this->owner);
    $this->assertSame(['bonus' => '500.00'], $this->items($this->runFor('2027-03-16', '2027-03-31'), $p));
});

test('days before a payslip approved alone are still paid', function () {
    $p = $this->salaried('31000');
    $this->salaried('10');
    $this->today('2027-03-31');
    $service = app(PayrollRunService::class);
    $half = $this->runFor('2027-03-16', '2027-03-31');
    $own = $service->approveAlone($half, $this->line($half, $p), $this->owner);
    $this->assertSame('16000.00', $this->net($own, $p));
    $service->delete($half->refresh());

    $march = $this->newRun($this->branchA);
    $this->assertSame(['base' => '15000.00'], $this->items($march, $p), '1st to 15th');
    $march = $service->post($march, $this->owner);
    $this->refused('payroll_not_latest', fn () => $service->unpost($own->refresh(), 'test', $this->owner));
    $this->assertSame('draft', $service->unpost($march, 'test', $this->owner)->status);
});

test('only fees taken back may bring a payslip below zero, any other cut above the pay needs a confirmation', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50');
    $this->salaried('10');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $receipt = $this->pay($this->branchA, $s, $inv, '200');
    $this->today('2027-03-31');
    $this->approve('2027-03');
    $this->today('2027-04-30');
    $this->voidReceipt($receipt);
    $run = $this->newRun($this->branchA, '2027-04');
    $line = $this->line($run, $p);
    app(PayrollRunService::class)->addAdjustment($run, $line, 'deduction', '50000', 'typing mistake', $this->owner);
    $this->assertSame('-50100.00', $this->net($run, $p));
    $this->refused('payroll_negative', fn () => app(PayrollRunService::class)->post($run, $this->owner));
    $props = $this->actingAs($this->owner)->get("/payroll/runs/{$run->id}")->assertOk()->viewData('page')['props'];
    $this->assertSame([$line->id => '50000.00'], (array) $props['warnings']['over_cut']);

    $this->actingAs($this->owner)->post("/payroll/runs/{$run->id}/post", ['cuts_ok' => [$line->id]])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertSame('posted', $run->refresh()->status);
    $this->assertSame([$p->id => 5010000], CarryForward::balances($this->company->id, $this->branchA->id));
});

trait PayrollGapsHelpers
{
    /** 100 a class, 500 an hour, 310 a month per student; one student in both courses. */
    protected function taught(): PayrollProfile
    {
        /** @var User $t */
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->saveSetup($p, [$this->c('per_class', ['amount' => '100']), $this->c('per_hour', ['amount' => '500']), $this->c('per_student', ['amount' => '310'])]);
        $this->enrolTaught($this->branchA, $t);

        return $p;
    }
}
