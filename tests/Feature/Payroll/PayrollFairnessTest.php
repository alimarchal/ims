<?php

namespace Tests\Feature\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Billing\Payment;
use App\Models\Payroll\PayrollRun;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Payroll\CarryForward;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Students\StudentService;
use App\Support\Database\Sql;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

uses(PaySetupTestHelpers::class, PayrollFairnessHelpers::class, PayrollPeriodHelpers::class);

/*
 | Every rupee of eligible fee is shared exactly once between the people entitled to it; what is not paid is shown, never silent.
 | Amounts are worked by hand (docs/guides/payroll.md).
 */

test('somebody who left keeps the days worked and the share of the last month', function (bool $active) {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50', [$this->c('base_salary', ['amount' => '31000'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->approve('2027-03');
    $this->today('2027-04-08');
    $this->pay($this->branchA, $s, $inv, '500');
    DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => '2027-04-10', 'is_active' => $active]);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertEquals(['base' => '10333.33', 'share' => '250.00'], $this->items($april, $p), '31000 x 10 / 30 days; 500 x 50%');
    app(PayrollRunService::class)->post($april, $this->owner);

    // a fee of the class received after leaving still earns the share (the class has no other teacher)
    $this->today('2027-05-31');
    $this->pay($this->branchA, $s, $inv, '500');
    $this->assertSame(['share' => '250.00'], $this->items($this->newRun($this->branchA, '2027-05'), $p));
})->with([true, false]);

test('per class pay stops on the last day', function () {
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('per_class', ['amount' => '100'])]);
    [, , $item] = $this->enrolTaught($this->branchA, $t);
    DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => $item->starts_on, 'is_active' => false]);
    $this->assertSame(['per_class' => '100.00'], $this->items($this->newRun($this->branchA), $p), 'one day');
});

test('a fee received after an early approval is counted by the next payroll, once', function (string $basis) {
    $this->tuition('2000');
    PayrollSettings::save($this->company->id, $basis, ['tuition']);
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-03-25');
    $march = $this->newRun($this->branchA);
    $page = $this->actingAs($this->owner)->get("/payroll/runs/{$march->id}")->assertOk()->viewData('page')['props'];
    $this->assertSame('2027-03-31', $page['warnings']['early'], 'approving before the month ends is announced');
    app(PayrollRunService::class)->post($march, $this->owner);

    $this->today('2027-03-28');
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame(['share' => '500.00'], $this->items($april, $p));
    app(PayrollRunService::class)->post($april, $this->owner);
    $this->today('2027-05-31');
    $this->assertSame([], $this->items($this->newRun($this->branchA, '2027-05'), $p));
})->with(['collected', 'completed']);

test('the first payroll of a branch starts clean from its own month', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-04-10');
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-04-30');
    $this->assertSame(['share' => '500.00'], $this->items($this->newRun($this->branchA, '2027-04'), $p), 'the March receipt was before payroll began');
});

test('a fee shared already is not shared again with a new teacher after a change of basis or course end', function (string $first) {
    $this->tuition('3000');
    PayrollSettings::save($this->company->id, $first, ['tuition']);
    [$t, $x] = $this->teacherOn('50');
    [$t2, $y] = $this->teacherOn('50');
    [$s, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '3000');
    $this->today('2027-03-31');
    $this->assertSame(['share' => '1500.00'], $this->items($this->approve('2027-03'), $x));

    PayrollSettings::save($this->company->id, 'completed', ['tuition']);
    $this->today('2027-04-02');
    $this->teach($item, $t2);
    DB::table('enrollment_items')->where('id', $item->id)->update(['ends_on' => '2027-04-10']);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame([[], []], [$this->items($april, $x), $this->items($april, $y)]);
})->with(['collected', 'completed']);

test('billed: a new teacher gets only what was not shared yet, and an edited bill is taken back from who was paid', function () {
    $this->tuition('3000');
    [$t, $x] = $this->teacherOn('50');
    [$t2, $y] = $this->teacherOn('40');
    [$s, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->approve('2027-03');                                                                   // X: 1000 x 50%
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-02');
    $this->teach($item, $t2);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame([['2000.00', '800.00']], $this->shares($april, $y, $inv->id), 'the 2000 nobody was paid for x 40%');
    app(PayrollRunService::class)->post($april, $this->owner);

    // bill 3000 -> 2400: X had 1000, Y 2000 of it: 600 back as 200 and 400
    $this->today('2027-05-10');
    $this->discount($inv->id, '600');
    $this->today('2027-05-31');
    $may = $this->newRun($this->branchA, '2027-05');
    $this->assertSame([['-200.00', '-100.00']], $this->shares($may, $x, $inv->id));
    $this->assertSame([['-400.00', '-160.00']], $this->shares($may, $y, $inv->id));
});

test('billed: teacher change and edited bill together share nothing twice', function () {
    $this->tuition('3000');
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    [$t, $x] = $this->teacherOn('50');
    [$t2, $y] = $this->teacherOn('50');
    [, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->today('2027-03-31');
    $this->approve('2027-03');
    $this->today('2027-04-05');
    $this->teach($item, $t2);
    $this->discount($inv->id, '100');
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame([['-100.00', '-50.00']], $this->shares($april, $x, $inv->id));
    $this->assertSame([], $this->shares($april, $y, $inv->id));
});

test('the part of a co-teacher on salary stays with the institute when the other teacher changes', function () {
    $this->tuition('2000');
    [$t, $x] = $this->teacherOn('50');
    [$t2, $y] = $this->teacherOn('50');
    $salaried = $this->teacher($this->branchA, 'Salary');
    $this->saveSetup($this->profile($this->branchA, $salaried), [$this->c('base_salary', ['amount' => '1000'])]);
    [$s, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->coTeacher($item, $salaried);
    $this->pay($this->branchA, $s, $inv, '2000');
    $this->assertSame(['share' => '500.00'], $this->items($this->approve('2027-03'), $x), 'half of 2000 x 50%');
    $this->today('2027-04-02');
    $this->teach($item, $t2);
    DB::table('payment_allocations')->where('invoice_id', $inv->id)->update(['updated_at' => now()]);       // looked at again
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame([[], []], [$this->items($april, $x), $this->items($april, $y)]);
});

test('a payroll with only left-out students is approved without a voucher and can be undone', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '2000');
    $runs = app(PayrollRunService::class);
    $march = $this->newRun($this->branchA);
    $runs->leaveOut($march, $this->line($march, $p), $s->id, 'Disputed', $this->owner);
    $page = $this->actingAs($this->owner)->get("/payroll/runs/{$march->id}")->viewData('page')['props'];
    $this->assertSame(['students' => 1, 'amount' => '1000.00'], $page['warnings']['left_out']);
    $march = $runs->post($march, $this->owner);
    $this->assertSame(['posted', null], [$march->status, $march->journal_entry_id]);
    $march = $runs->unpost($march, 'Look again', $this->owner);
    $this->assertSame('draft', $march->status);
    $runs->post($march, $this->owner);
    $this->today('2027-04-30');
    $this->assertSame(['share' => '1000.00'], $this->items($this->newRun($this->branchA, '2027-04'), $p));
});

test('a cancelled receipt carries the amount to the next payrolls with balanced vouchers', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50', [$this->c('security_retention', ['percent' => '10', 'unit' => 'share'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $receipt = $this->pay($this->branchA, $s, $inv, '2000');
    $this->approve('2027-03');                                                                   // share 1000, held 100, paid 900
    $this->today('2027-04-30');
    $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($receipt), 'Bounced', $this->owner));
    $april = $this->approve('2027-04');
    $this->assertSame('-1000.00', $this->net($april, $p));
    $this->assertEquals(['2103' => '1000.00', '5120' => '-1000.00'], $this->entryLines((int) $april->journal_entry_id));
    $this->assertSame([$p->id => 100000], CarryForward::balances($this->company->id, $this->branchA->id));
    try {
        app(PayrollRunService::class)->pay($april, $this->line($april, $p), 'cash', '2027-04-30', null, $this->owner);
        $this->fail('nothing to pay');
    } catch (RuleViolation $e) {
        $this->assertSame('payroll_nothing_to_pay', $e->reason);
    }
    $staff = $this->actingAs($this->owner)->get("/payroll/staff/{$p->id}")->assertOk()->viewData('page')['props'];
    $this->assertSame('1000.00', $staff['carry'][0]['amount']);

    $this->today('2027-05-31');
    [$s2, $inv2] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s2, $inv2, '800');
    $may = $this->approve('2027-05');
    $this->assertEquals(['share' => '400.00', 'retention' => '40.00', 'deduction' => '360.00'], $this->items($may, $p));
    $this->assertSame('0.00', $this->net($may, $p));
    $this->assertEquals(['2103' => '-360.00', '2109' => '-40.00', '5120' => '400.00'], $this->entryLines((int) $may->journal_entry_id), 'no fine income');
    $this->assertSame([$p->id => 64000], CarryForward::balances($this->company->id, $this->branchA->id));
});

test('somebody who left can settle the amount from the security held', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50', [$this->c('security_retention', ['percent' => '10', 'unit' => 'share'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $receipt = $this->pay($this->branchA, $s, $inv, '2000');
    $this->approve('2027-03');
    $this->today('2027-04-30');
    $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($receipt), 'Bounced', $this->owner));
    DB::table('payroll_profiles')->where('id', $p->id)->update(['left_on' => '2027-04-10', 'is_active' => false]);
    $april = $this->newRun($this->branchA, '2027-04');
    $line = fn (PayrollRun $r) => array_intersect_key($this->actingAs($this->owner)->get("/payroll/runs/{$r->id}")->viewData('page')['props']['lines'][0], array_flip(['carry', 'settle']));
    $this->assertSame(['carry' => '1000.00', 'settle' => '100.00'], $line($april));
    app(PayrollRunService::class)->addAdjustment($april, $this->line($april, $p), 'release', '100', 'Settled from security', $this->owner);
    $this->assertSame(['carry' => '900.00', 'settle' => '0.00'], $line($april));
    $april = app(PayrollRunService::class)->post($april, $this->owner);
    $this->assertEquals(['2103' => '900.00', '2109' => '100.00', '5120' => '-1000.00'], $this->entryLines((int) $april->journal_entry_id));

    // still visible next month, although nothing was earned
    $this->today('2027-05-31');
    $this->assertSame(['carry' => '900.00', 'settle' => '0.00'], $line($this->newRun($this->branchA, '2027-05')));
});

test('a typed deduction above the pay is still refused', function () {
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '100'])]);
    $run = $this->newRun($this->branchA);
    app(PayrollRunService::class)->addAdjustment($run, $this->line($run, $p), 'deduction', '500', 'Typing mistake', $this->owner);
    try {
        app(PayrollRunService::class)->post($run, $this->owner);
        $this->fail('approved');
    } catch (RuleViolation $e) {
        $this->assertSame('payroll_negative', $e->reason);
    }
});

test('a left-out fee goes with the class, or stays with the first teacher when the new one had no share that day', function (string $hired, array $expected) {
    $this->tuition('2000');
    [$t, $x] = $this->teacherOn('50');
    [$a, $invA, $item] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $a, $invA, '2000');
    $march = $this->newRun($this->branchA);
    app(PayrollRunService::class)->leaveOut($march, $this->line($march, $x), $a->id, 'Disputed', $this->owner);
    app(PayrollRunService::class)->post($march, $this->owner);

    $this->today('2027-04-05');
    $t2 = $this->teacher($this->branchA);
    $y = $this->profile($this->branchA, $t2, $hired);
    $this->saveSetup($y, [$this->c('fee_share', ['percent' => '40'])], $hired);
    $this->teach($item, $t2);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame($expected, [$this->items($april, $x)['share'] ?? null, $this->items($april, $y)['share'] ?? null]);
})->with([['2027-04-01', ['1000.00', null]], ['2026-01-01', [null, '800.00']]]);

test('a bill reduced after a change of basis is taken back, whichever basis is used now', function () {
    $this->tuition('3000');
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->approve('2027-03');
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-30');
    $this->approve('2027-04');
    PayrollSettings::save($this->company->id, 'collected', ['tuition']);
    $this->today('2027-05-10');
    $this->discount($inv->id, '600');
    $this->today('2027-05-31');
    $may = $this->newRun($this->branchA, '2027-05');
    $this->assertSame([['-600.00', '-300.00']], $this->shares($may, $p, $inv->id), '3000 -> 2400');
});

/*
 | Bill 2000: 500 received and counted in March, the other 1500 counted as billed in April, basis back to received, the 500 cancelled in May.
 | Together a bill and its receipts count for the larger of the billed part (1500) and the money received so far.
 */
test('after a change from billed, receipts add only what goes beyond the billed part', function (?string $last, array $june, string $fee, string $share) {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $first = $this->pay($this->branchA, $s, $inv, '500');
    $this->today('2027-03-31');
    $this->assertSame([['500.00', '250.00']], $this->shares($this->approve('2027-03'), $p, $inv->id));
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-30');
    $this->assertSame([['1500.00', '750.00']], $this->shares($this->approve('2027-04'), $p, $inv->id));
    PayrollSettings::save($this->company->id, 'collected', ['tuition']);
    $this->today('2027-05-10');
    $this->voidReceipt($first);
    $this->pay($this->branchA, $s, $inv, '700');
    $this->today('2027-05-31');
    $this->assertSame([['-500.00', '-250.00']], $this->shares($this->approve('2027-05'), $p, $inv->id), 'the 700 adds nothing: 1500 were counted already');
    $this->today('2027-06-10');
    if ($last !== null) {
        $this->pay($this->branchA, $s, $inv, $last);
    }
    $this->today('2027-06-30');
    $this->assertSame($june, $this->shares($this->approve('2027-06'), $p, $inv->id));
    $total = DB::table('payroll_share_basis')->where('invoice_id', $inv->id)->where('counted', true)->selectRaw(Sql::text('SUM(fee_amount)').' AS fee, '.Sql::text('SUM(share_amount)').' AS share')->first();
    $this->assertSame([$fee, $share], [$total->fee, $total->share]);
})->with([
    'the rest is paid' => ['1300', [['500.00', '250.00']], '2000.00', '1000.00'],
    'the student stops after the 700' => [null, [], '1500.00', '750.00'],
]);

test('after a change from billed, a cancelled receipt also takes back what later receipts added, for every teacher of the class', function () {
    $this->tuition('2000');
    [$t, $x] = $this->teacherOn('50');
    [$t2, $y] = $this->teacherOn('50');
    [$s, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->coTeacher($item, $t2);
    $first = $this->pay($this->branchA, $s, $inv, '500');
    $this->today('2027-03-31');
    $this->approve('2027-03');
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-30');
    $this->assertSame([['750.00', '375.00']], $this->shares($this->approve('2027-04'), $x, $inv->id));
    PayrollSettings::save($this->company->id, 'collected', ['tuition']);
    $this->today('2027-05-10');
    $this->voidReceipt($first);
    $covered = $this->pay($this->branchA, $s, $inv, '700');
    $this->pay($this->branchA, $s, $inv, '1300');
    $this->today('2027-05-31');
    $may = $this->approve('2027-05');
    foreach ([$x, $y] as $who) {
        $this->assertEqualsCanonicalizing([['-250.00', '-125.00'], ['250.00', '125.00']], $this->shares($may, $who, $inv->id), '2000 received - 1500 billed = 500, half each');
    }

    // the 700 that added nothing is cancelled: 1300 received is less than the 1500 billed, so the 500 goes back
    $this->today('2027-06-10');
    $this->voidReceipt($covered);
    $this->today('2027-06-30');
    $june = $this->approve('2027-06');
    foreach ([$x, $y] as $who) {
        $this->assertSame([['-250.00', '-125.00']], $this->shares($june, $who, $inv->id));
    }

    // a new teacher gets what the next receipt adds, nothing twice
    [$t3, $z] = $this->teacherOn('50');
    $this->today('2027-07-10');
    DB::table('enrollment_item_teachers')->where('enrollment_item_id', $item->id)->delete();
    $this->teach($item, $t3);
    $this->pay($this->branchA, $s, $inv, '700');
    $this->today('2027-07-31');
    $july = $this->approve('2027-07');
    $this->assertSame([['500.00', '250.00']], $this->shares($july, $z, $inv->id));
    $this->assertSame([], $this->shares($july, $x, $inv->id));
});

test('billed: receipts on bills older than the first payroll are picked up, once', function () {
    $this->tuition('3000');
    [$t, $p] = $this->teacherOn('50');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    DB::table('invoices')->where('id', $inv->id)->update(['issue_date' => '2027-02-20']);
    $this->pay($this->branchA, $s, $inv, '1000');
    $this->today('2027-03-31');
    $this->approve('2027-03');
    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-10');
    $this->pay($this->branchA, $s, $inv, '2000');
    $this->today('2027-04-30');
    $this->assertSame([['2000.00', '1000.00']], $this->shares($this->approve('2027-04'), $p, $inv->id));
    PayrollSettings::save($this->company->id, 'collected', ['tuition']);
    $this->today('2027-05-31');
    $this->assertSame([], $this->shares($this->newRun($this->branchA, '2027-05'), $p, $inv->id));
});

test('fees that give nobody a share are named with their amount', function () {
    $this->tuition('2000');
    [$t] = $this->teacherOn('50');
    $unknown = $this->teacher($this->branchA, 'Unknown');
    [$off, $offProfile] = $this->teacherOn('50');
    DB::table('payroll_profiles')->where('id', $offProfile->id)->update(['is_active' => false]);
    $late = $this->teacher($this->branchA, 'Late');
    $this->saveSetup($this->profile($this->branchA, $late), [$this->c('fee_share', ['percent' => '50'])], '2027-03-20');
    $salaried = $this->teacher($this->branchA, 'Salary');
    $this->saveSetup($this->profile($this->branchA, $salaried), [$this->c('base_salary', ['amount' => '1000'])]);
    foreach ([[$t, '100'], [$unknown, '200'], [$off, '300'], [$late, '400'], [$salaried, '500']] as [$who, $fee]) {
        [$s, $inv] = $this->enrolTaught($this->branchA, $who);
        $this->pay($this->branchA, $s, $inv, $fee);
    }
    $run = $this->newRun($this->branchA);
    $this->assertSame([
        ['who' => $late->name, 'why' => 'no_rule', 'fee' => '400.00'], ['who' => $off->name, 'why' => 'no_record', 'fee' => '300.00'], ['who' => $unknown->name, 'why' => 'no_record', 'fee' => '200.00'],
    ], $this->as($this->branchA, fn () => app(PayrollCalculator::class)->unshared($run)));
});

test('the example says that it assumes one teacher', function () {
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $example = fn (array $c) => $this->actingAs($this->owner)->postJson("/payroll/staff/{$p->id}/example", ['effective_from' => '2027-03-01', 'components' => [$c]])->assertOk();
    $example($this->c('fee_share', ['percent' => '40']))->assertJsonPath('alone', true);
    $example($this->c('base_salary', ['amount' => '40']))->assertJsonPath('alone', false);
});

test('a pay setup only takes students and enrolments of a branch the user works in', function () {
    DefaultRoles::sync();
    [$p, $ta, $tb] = [$this->profile($this->branchA, null, '2026-01-01', 'Clerk'), $this->teacher($this->branchA), $this->teacher($this->branchB)];
    [$own, , $item] = $this->enrolTaught($this->branchA, $ta);
    [$foreign] = $this->enrolTaught($this->branchB, $tb);
    [$second] = $this->enrolTaught($this->branchA, $ta);
    $user = $this->staff($this->company, ['branch_manager'], [$this->branchA]);
    $user->givePermissionTo('payroll.rules.manage');
    $save = fn (array $rule, array $more = []) => $this->actingAs($user)->postJson("/payroll/staff/{$p->id}/setup",
        ['effective_from' => '2027-03-01', 'components' => [$this->c('fee_share', ['percent' => '40'] + $rule)]] + $more);
    $save(['student_id' => $foreign->id])->assertJsonValidationErrors('components.0.student_id');
    $save(['student_id' => $second->id, 'enrollment_id' => $item->enrollment_id])->assertJsonValidationErrors('components.0.student_id');       // of another student
    $save([], ['extras' => [['direction' => 'earning', 'label' => 'Bonus', 'amount' => '1', 'month' => '2027-04', 'student_id' => $foreign->id]]])->assertJsonValidationErrors('extras.0.student_id');
    $this->assertSame(0, DB::table('payroll_rules')->where('profile_id', $p->id)->count());
    $save(['student_id' => $own->id, 'enrollment_id' => $item->enrollment_id])->assertRedirect();
    $this->assertSame(1, DB::table('payroll_rules')->where('profile_id', $p->id)->count());
});

test('old receipts typed in before the first payroll never reach a later one', function (string $basis) {
    $this->tuition('2000');
    PayrollSettings::save($this->company->id, $basis, ['tuition']);
    [$t, $p] = $this->teacherOn('50', [$this->c('base_salary', ['amount' => '1000'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    // the institute starts with the software in March: January receipts are typed in, then February is the first payroll
    $this->today('2027-03-05');
    $this->pay($this->branchA, $s, $inv, '1000', '2027-01-15');
    $this->today('2027-03-06');
    $this->approve('2027-02');

    $this->today('2027-03-20');
    $this->pay($this->branchA, $s, $inv, '400');
    $this->today('2027-03-31');
    $this->assertEquals(['base' => '1000.00', 'share' => '200.00'], $this->items($this->newRun($this->branchA), $p));
})->with(['collected']);

test('a teacher with an own percent for a student keeps the share when somebody else has a share of that student too', function () {
    $this->tuition('2000');
    [$t, $p] = $this->teacherOn('50');
    $other = $this->profile($this->branchA, $this->teacher($this->branchA));
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    foreach ([[$p, '70'], [$other, '10']] as [$who, $percent]) {
        $this->rule($who, 'fee_share', ['percent' => $percent, 'student_id' => $s->id]);
    }
    $runs = app(PayrollRunService::class);
    $this->today('2027-03-31');
    $this->pay($this->branchA, $s, $inv, '1000', '2027-03-31');
    $march = $this->newRun($this->branchA);
    $this->assertSame([['share' => '700.00'], ['share' => '100.00']], [$this->items($march, $p), $this->items($march, $other)]);
    $runs->leaveOut($march, $this->line($march, $p), $s->id, 'Fee disputed', $this->owner);
    $runs->post($march, $this->owner);

    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame([['share' => '700.00'], []], [$this->items($april, $p), $this->items($april, $other)], 'offered again to the teacher only');
    $runs->post($april, $this->owner);

    // the receipt is looked at again (touched later): nothing is due, nothing is taken back
    $this->today('2027-05-31');
    DB::table('payment_allocations')->update(['updated_at' => now()]);
    $may = $this->newRun($this->branchA, '2027-05');
    $this->assertSame([[], []], [$this->items($may, $p), $this->items($may, $other)]);
});

test('the share of an advance counted at the old branch goes back there and is paid once at the new branch', function (string $basis) {
    $this->tuition('2000');
    PayrollSettings::save($this->company->id, $basis, ['tuition']);
    $salary = $this->c('base_salary', ['amount' => '9000']);
    [$x, $px] = $this->teacherOn('50', [$salary]);
    $y = $this->teacher($this->branchB);
    $py = $this->profile($this->branchB, $y);
    $this->saveSetup($py, [$this->c('fee_share', ['percent' => '40']), $salary]);
    $this->actingAs($this->owner);
    $s = $this->student($this->branchA);
    $this->as($this->branchA, function () use ($s, $x) {
        app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-22', 'teacher_id' => $x->id, 'room_id' => null, 'slot_id' => null]), $this->owner);
        app(PaymentService::class)->collect($s, ['amount' => '4800', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner);
    });
    $pay = function (string $month) use ($px, $py) {
        return array_map(function (array $of) use ($month) {
            $run = $this->newRun($of[0], $month);
            app(PayrollRunService::class)->post($run, $this->owner, DB::table('payroll_run_lines')->where('run_id', $run->id)->pluck('id')->all());

            return array_diff_key($this->items($run, $of[1]), ['base' => 1]);
        }, [[$this->branchA, $px], [$this->branchB, $py]]);
    };

    $this->today('2027-03-31');
    $this->assertEquals([['share' => '2000.00'], []], $pay('2027-03'), 'two courses of 2000 x 50%');
    $this->today('2027-04-05');
    app(StudentService::class)->transfer($s->refresh(), $this->branchB->id, '2027-04-05', 'Moved house', $this->owner);
    DB::table('enrollment_items')->whereIn('enrollment_id', DB::table('enrollments')->select('id')->where('branch_id', $this->branchB->id))->update(['teacher_id' => $y->id, 'updated_at' => now()]);
    $this->today('2027-04-30');
    $this->assertEquals([['clawback' => '2000.00'], ['share' => '1600.00']], $pay('2027-04'), 'back at the old branch, 4000 x 40% at the new one');
    $this->today('2027-05-31');
    $this->assertEquals([[], []], $pay('2027-05'), 'never twice');
})->with(['collected', 'completed']);
