<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollLeave;
use App\Services\Payroll\PayPeriod;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Payroll\PayrollStaffService;

uses(PaySetupTestHelpers::class, PayrollFairnessHelpers::class, PayrollPeriodHelpers::class);

/*
 | Pay period (5th to 4th, own dates) and absence from one day to another. Amounts worked by hand (docs/guides/payroll.md).
 */

test('a period from the 5th to the 4th uses the same days for salary and fees', function () {
    $this->tuition('2000');
    PayrollSettings::save($this->company->id, 'collected', ['tuition'], 5);
    [$t, $p] = $this->teacherOn('50', [$this->c('base_salary', ['amount' => '31000'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->today('2027-04-04');
    $this->pay($this->branchA, $s, $inv, '1000');
    $march = $this->newRun($this->branchA);
    $this->assertSame(['2027-03-05', '2027-04-04', '2027-03-01'], [$march->starts_on->toDateString(), $march->ends_on->toDateString(), $march->period->toDateString()]);
    $this->assertEquals(['base' => '31000.00', 'share' => '500.00'], $this->items($march, $p));
    app(PayrollRunService::class)->post($march, $this->owner);

    $this->today('2027-04-05');
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-05-04');
    $this->assertEquals(['base' => '31000.00', 'share' => '500.00'], $this->items($this->newRun($this->branchA, '2027-04'), $p));
});

test('after a change of the period a short payroll pays the days between, fees included, once', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50', [$this->c('base_salary', ['amount' => '30000'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->today('2027-03-31');
    $this->assertSame(['base' => '30000.00'], $this->items($this->approve('2027-03'), $p));
    PayrollSettings::save($this->company->id, 'collected', ['tuition'], 5);
    $this->today('2027-04-03');
    $this->pay($this->branchA, $s, $inv, '600');
    $this->today('2027-04-05');
    $this->pay($this->branchA, $s, $inv, '400');
    $this->today('2027-05-10');
    $next = PayPeriod::next($this->company->id, $this->branchA->id);
    $this->assertSame(['2027-04-01', '2027-04-04', true], [$next['from'], $next['to'], $next['bridge']]);
    $bridge = $this->runFor('2027-04-01', '2027-04-04');
    $this->assertEquals(['base' => '4000.00', 'share' => '300.00'], $this->items($bridge, $p), '30000 x 4 / 30');
    app(PayrollRunService::class)->post($bridge, $this->owner);
    $next = PayPeriod::next($this->company->id, $this->branchA->id);
    $this->assertSame(['2027-04-05', '2027-05-04', false], [$next['from'], $next['to'], $next['bridge']]);
    $this->assertEquals(['base' => '30000.00', 'share' => '200.00'], $this->items($this->runFor('2027-04-05', '2027-05-04'), $p));
});

test('two halves of a month pay one salary', function () {
    $p = $this->salaried('31000');
    $this->today('2027-03-31');
    $first = $this->runFor('2027-03-01', '2027-03-15');
    $this->assertSame(['base' => '15000.00'], $this->items($first, $p));
    app(PayrollRunService::class)->post($first, $this->owner);
    $this->assertSame(['base' => '16000.00'], $this->items($this->runFor('2027-03-16', '2027-03-31'), $p));
});

test('payrolls of a branch neither overlap nor leave days out silently', function () {
    $this->salaried('31000');
    $this->today('2027-03-31');
    $this->approve('2027-03');
    $this->today('2027-04-30');
    foreach ([['2027-03-20', '2027-04-19', 'payroll_overlap'], ['2027-04-05', '2027-05-04', 'payroll_gap'], ['2027-04-01', '2027-07-01', 'payroll_days'], ['2027-05-01', '2027-05-31', 'payroll_future']] as [$from, $to, $reason]) {
        $this->refused($reason, fn () => $this->runFor($from, $to));
    }
    $run = app(PayrollRunService::class)->create($this->branchA, null, $this->owner, null, ['2027-04-05', '2027-05-04'], true);
    $this->assertSame('2027-04-01', $run->share_from->toDateString(), 'fees of the skipped days still count');
});

test('absent from the 1st to the 15th', function (string $pay, ?string $amount, ?string $cut, string $net) {
    $p = $this->salaried('31000');
    $this->today('2027-03-31');
    $this->away($p, '2027-03-01', '2027-03-15', $pay, $amount);
    $run = $this->newRun($this->branchA);
    $this->assertEquals(array_filter(['base' => '31000.00', 'absence' => $cut]), $this->items($run, $p));
    $this->assertSame($net, $this->net($run, $p));
})->with([
    'unpaid: 31000 x 15 / 31' => ['unpaid', null, '15000.00', '16000.00'],
    'half' => ['half', null, '7500.00', '23500.00'],
    'paid' => ['paid', null, null, '31000.00'],
    'own amount' => ['custom', '4000', '4000.00', '27000.00'],
]);

test('an absence is not cut twice', function () {
    $p = $this->salaried('31000', '2027-03-11');
    $staff = app(PayrollStaffService::class);
    $this->today('2027-03-31');
    $this->as($this->branchA, fn () => $staff->saveAbsence($p, ['absent_on' => '2027-03-12', 'kind' => 'absent', 'deduct_amount' => '900'], $this->owner));
    $this->away($p, '2027-03-01', '2027-03-15', 'unpaid');
    $run = $this->newRun($this->branchA);
    $this->assertEquals(['base' => '21000.00', 'absence' => '5000.00'], $this->items($run, $p), 'joined on the 11th: 21 days, 5 of them absent; the single day inside is not cut again');

    $this->refused('payroll_leave_overlap', fn () => $this->away($p, '2027-03-15', '2027-03-20', 'unpaid'));
    $this->refused('payroll_leave_overlap', fn () => $this->as($this->branchA, fn () => $staff->saveAbsence($p, ['absent_on' => '2027-03-13', 'kind' => 'absent'], $this->owner)));
    app(PayrollRunService::class)->post($run, $this->owner);
    $this->refused('payroll_month_closed', fn () => $this->as($this->branchA, fn () => $staff->deleteLeave(PayrollLeave::query()->where('profile_id', $p->id)->firstOrFail())));
});

test('an own amount over two payrolls adds up to what was typed', function () {
    $p = $this->salaried('30000');
    $this->today('2027-04-30');
    $this->away($p, '2027-03-25', '2027-04-05', 'custom', '4000');
    $march = $this->newRun($this->branchA);
    $this->assertSame('2333.33', $this->items($march, $p)['absence'], '7 of 12 days');
    app(PayrollRunService::class)->post($march, $this->owner);
    $this->assertSame('1666.67', $this->items($this->newRun($this->branchA, '2027-04'), $p)['absence'], 'the rest');
});

test('absent days leave the fee share alone unless asked, and a cancelled fee takes back only what was paid', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50', [$this->c('security_retention', ['percent' => '10', 'unit' => 'share'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $receipt = $this->pay($this->branchA, $s, $inv, '2000');
    $this->today('2027-03-31');
    $leave = $this->away($p, '2027-03-01', '2027-03-15', 'unpaid');
    $run = $this->newRun($this->branchA);
    $this->assertEquals(['share' => '1000.00', 'retention' => '100.00'], $this->items($run, $p));

    $this->as($this->branchA, fn () => app(PayrollStaffService::class)->deleteLeave($leave));
    $this->away($p, '2027-03-01', '2027-03-15', 'unpaid', null, true);
    app(PayrollRunService::class)->recalculate($run);
    $this->assertEquals(['share' => '1000.00', 'absence' => '483.87', 'retention' => '51.61'], $this->items($run, $p), '1000 x 15 / 31; 10 % of 516.13');
    $run = app(PayrollRunService::class)->post($run->refresh(), $this->owner);
    $this->assertEqualsWithDelta(0, array_sum(array_map('floatval', $this->entryLines((int) $run->journal_entry_id))), 0.001);

    $this->today('2027-04-30');
    $this->voidReceipt($receipt);
    $this->assertSame('516.13', $this->items($this->newRun($this->branchA, '2027-04'), $p)['clawback']);
});

test('the screens for period and absences work', function () {
    $p = $this->salaried('31000');
    $this->today('2027-03-31');
    $this->actingAs($this->owner)->post('/payroll/leaves', ['profile_id' => $p->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-15', 'pay' => 'unpaid', 'cut_share' => false])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($this->owner)->post('/payroll/leaves', ['profile_id' => $p->id, 'starts_on' => '2027-03-20', 'ends_on' => '2027-03-19', 'pay' => 'custom'])->assertSessionHasErrors(['ends_on', 'amount']);
    $this->assertCount(1, $this->actingAs($this->owner)->get('/payroll/absences?month=2027-03')->assertOk()->viewData('page')['props']['leaves']);
    $this->actingAs($this->owner)->post('/payroll/runs', ['branch_id' => $this->branchA->id, 'from' => '2027-03-01', 'to' => '2027-03-31'])->assertSessionHasNoErrors()->assertRedirect();
    $next = $this->actingAs($this->owner)->get('/payroll')->assertOk()->viewData('page')['props']['next'];
    $this->assertSame('2027-04-01', ((array) $next)[$this->branchA->id]['from']);
});
