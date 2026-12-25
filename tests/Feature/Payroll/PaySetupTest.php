<?php

namespace Tests\Feature\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollShareHold;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Payroll\PayExplain;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollSettings;
use App\Services\Payroll\SecurityLedger;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

uses(PaySetupTestHelpers::class);

/*
 | The owner's scenarios A-H with hand-worked amounts (docs/guides/payroll.md). World: joining 2027-03-01, course T1 then T2 of four
 | working days each, both finished in March; tuition() sets the fee of BOTH courses.
 */

test('A: every teacher has an own percent of the fee', function () {
    $this->tuition('2000');
    foreach (['50' => '1000.00', '60' => '1200.00', '70' => '1400.00'] as $percent => $share) {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->saveSetup($p, [$this->c('fee_share', ['percent' => (string) $percent])]);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);
        $this->pay($this->branchA, $s, $inv, '2000');
        $expected[$p->id] = $share;
    }
    $run = $this->newRun($this->branchA);
    foreach ($expected as $id => $share) {
        $this->assertSame(['share' => $share], $this->items($run, PayrollProfile::withoutGlobalScopes()->findOrFail($id)));
    }
});

test('B: two fast-track courses in one month, one teacher or two', function () {
    $this->tuition('3000');
    [$one, $two, $three] = [$this->teacher($this->branchA, 'One'), $this->teacher($this->branchA, 'Two'), $this->teacher($this->branchA, 'Three')];
    [$p1, $p2, $p3] = array_map(fn ($t) => $this->profile($this->branchA, $t), [$one, $two, $three]);
    foreach ([$p1, $p2, $p3] as $p) {
        $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50'])]);
    }
    [$s, $word, $excel] = $this->enrolBoth($one);
    $this->pay($this->branchA, $s, $word, '3000');
    $this->pay($this->branchA, $s, $excel, '3000');

    [$s2, $word2, $excel2, , $item2] = $this->enrolBoth($two);
    DB::table('enrollment_items')->where('id', $item2->id)->update(['teacher_id' => $three->id]);
    $this->pay($this->branchA, $s2, $word2, '3000');
    $this->pay($this->branchA, $s2, $excel2, '3000');

    $run = $this->newRun($this->branchA);
    $this->assertSame(['share' => '3000.00'], $this->items($run, $p1), '6000 x 50%');
    $this->assertSame(['share' => '1500.00'], $this->items($run, $p2), 'Word only');
    $this->assertSame(['share' => '1500.00'], $this->items($run, $p3), 'Excel only');
});

test('C: with basis completed the fee waits for the end of the course, without marks, and counts once', function () {
    $this->tuition('3000');
    PayrollSettings::save($this->company->id, 'completed', ['tuition']);
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50'])]);
    [$s, $word, $excel, , $item2] = $this->enrolBoth($t);
    DB::table('enrollment_items')->where('id', $item2->id)->update(['ends_on' => '2027-04-10']);
    $this->pay($this->branchA, $s, $word, '3000');
    $this->pay($this->branchA, $s, $excel, '3000');       // paid in advance

    $march = $this->newRun($this->branchA);
    $this->assertSame('completed', $march->basis);
    $this->assertSame(['share' => '1500.00'], $this->items($march, $p), 'only the course that ended in March');
    app(PayrollRunService::class)->post($march, $this->owner);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame(['share' => '1500.00'], $this->items($april, $p), 'the advance counts when the course ends');
    app(PayrollRunService::class)->post($april, $this->owner);
    $this->today('2027-05-31');
    $this->assertSame([], $this->items($this->newRun($this->branchA, '2027-05'), $p), 'never twice');
});

test('C: changing the basis neither loses nor doubles money', function () {
    $this->tuition('3000');
    PayrollSettings::save($this->company->id, 'completed', ['tuition']);
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50'])]);
    [$s, $word, $excel, , $item2] = $this->enrolBoth($t);
    DB::table('enrollment_items')->where('id', $item2->id)->update(['ends_on' => '2027-05-20']);
    $this->pay($this->branchA, $s, $word, '3000');
    $this->pay($this->branchA, $s, $excel, '3000');
    app(PayrollRunService::class)->post($this->newRun($this->branchA), $this->owner);       // Word 1500, Excel waits

    PayrollSettings::save($this->company->id, 'collected', ['tuition']);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame(['share' => '1500.00'], $this->items($april, $p), 'the waiting Excel fee is not lost');
    app(PayrollRunService::class)->post($april, $this->owner);

    PayrollSettings::save($this->company->id, 'completed', ['tuition']);
    $this->today('2027-05-31');
    $this->assertSame([], $this->items($this->newRun($this->branchA, '2027-05'), $p), 'and not counted again when the course ends');
});

test('C: a part paid line that was counted is only topped up after a change to billed fees', function () {
    $this->tuition('3000');
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '1000');
    $march = $this->newRun($this->branchA);
    $this->assertSame(['share' => '500.00'], $this->items($march, $p));
    app(PayrollRunService::class)->post($march, $this->owner);

    PayrollSettings::save($this->company->id, 'invoiced', ['tuition']);
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $fee = DB::table('payroll_share_basis')->where('run_id', $april->id)->where('invoice_id', $inv->id)->value('fee_amount');
    $this->assertSame('2000.00', $fee, '3000 billed - 1000 counted already');
});

test('D: ten percent of the share is held, shown per person and returned on leaving', function () {
    $this->tuition('6000');
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50']), $this->c('security_retention', ['percent' => '10', 'unit' => 'share'])]);
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '6000');
    $march = $this->newRun($this->branchA);
    $this->assertEquals(['retention' => '300.00', 'share' => '3000.00'], $this->items($march, $p));
    $this->assertSame('2700.00', $this->net($march, $p));
    app(PayrollRunService::class)->post($march, $this->owner);
    $this->assertSame(30000, SecurityLedger::balanceCents($this->company->id, $p->id));
});

test('D: security paid back in a payslip is not held again', function () {
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '10000']), $this->c('security_retention', ['percent' => '10', 'unit' => 'pay'])], '2026-01-01');
    app(PayrollRunService::class)->post($this->newRun($this->branchA, '2027-01'), $this->owner);       // holds 1000
    $feb = $this->newRun($this->branchA, '2027-02');
    app(PayrollRunService::class)->addAdjustment($feb, $this->line($feb, $p), 'release', '1000', 'Leaving', $this->owner);
    $this->assertEquals(['base' => '10000.00', 'release' => '1000.00', 'retention' => '1000.00'], $this->items($feb, $p), '10% of 10000, not of 11000');
});

test('E: fixed salary with agreed hours, pro rata, and together with a share', function () {
    $this->tuition('2000');
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t, '2027-03-16');
    $this->saveSetup($p, [
        $this->c('base_salary', ['amount' => '31000']), $this->c('work_hours', ['amount' => '4', 'time_from' => '09:00', 'time_to' => '13:00']), $this->c('fee_share', ['percent' => '50']),
    ], '2027-01-01');
    [$s, $inv] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '2000');
    $run = $this->newRun($this->branchA);
    $this->assertEquals(['base' => '16000.00', 'share' => '1000.00'], $this->items($run, $p), '31000 x 16 / 31 days; hours are no money');
    $base = $this->as($this->branchA, fn () => $this->line($run, $p)->items()->where('kind', 'base')->firstOrFail());
    $this->assertSame('Rs 31,000 × 16 ÷ 31 days, 4 hours a day (09:00-13:00)', PayExplain::how(['meta' => $base->meta] + $base->getAttributes()));
});

test('F: named monthly items, and one-off items for one month with balanced accounts', function () {
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $s = $this->student($this->branchA, 'Ali');
    $this->saveSetup($p, [
        $this->c('base_salary', ['amount' => '10000']), $this->c('allowance', ['amount' => '2000', 'label' => 'Transport']), $this->c('monthly_fine', ['amount' => '300', 'label' => 'Uniform']),
    ], '2027-01-01', ['extras' => [
        ['direction' => 'earning', 'label' => 'Incentive', 'amount' => '500', 'month' => '2027-02', 'student_id' => $s->id, 'reason' => 'First position'],
        ['direction' => 'deduction', 'label' => 'Late arrival', 'amount' => '200', 'month' => '2027-02'],
    ]]);
    $jan = $this->newRun($this->branchA, '2027-01');
    $this->assertEquals(['allowance' => '2000.00', 'base' => '10000.00', 'fine' => '300.00'], $this->items($jan, $p));
    app(PayrollRunService::class)->post($jan, $this->owner);

    $feb = $this->newRun($this->branchA, '2027-02');
    $items = $this->items($feb, $p);
    ksort($items);
    $this->assertSame(['allowance' => '2000.00', 'base' => '10000.00', 'bonus' => '500.00', 'deduction' => '200.00', 'fine' => '300.00'], $items);
    $this->assertSame('12000.00', $this->net($feb, $p));
    $this->assertStringStartsWith('Incentive: Ali', DB::table('payroll_run_items')->where('line_id', $this->line($feb, $p)->id)->where('kind', 'bonus')->value('label'));
    $feb = app(PayrollRunService::class)->post($feb, $this->owner);
    $entry = $this->entryLines((int) $feb->journal_entry_id);
    ksort($entry);
    $this->assertSame(['2103' => '-12000.00', '4202' => '-500.00', '5101' => '12500.00'], array_combine(array_map(strval(...), array_keys($entry)), $entry));

    // an approved month takes no more one-off items
    $this->expectException(RuleViolation::class);
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '10000'])], '2027-03-01', ['extras' => [['direction' => 'earning', 'label' => 'Bonus', 'amount' => '1', 'month' => '2027-02']]]);
});

test('G: one clock hour in one room is paid once however many students sit in it', function () {
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('per_hour', ['amount' => '500'])]);
    $enrol = fn (string $name) => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student($this->branchA, $name), $this->input(['teacher_id' => $t->id]), $this->owner));
    $enrol('A');
    $run = $this->newRun($this->branchA);
    $one = $this->items($run, $p);
    $hours = DB::table('payroll_run_items')->where('line_id', $this->line($run, $p)->id)->sum('qty');
    $this->assertSame(number_format((float) $hours * 500, 2, '.', ''), $one['per_hour']);
    $enrol('B');
    app(PayrollRunService::class)->recalculate($run);
    $this->assertSame($one, $this->items($run, $p));
});

test('H: one save writes only the differences and keeps the history', function () {
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $this->saveSetup($p, [$this->c('base_salary', ['amount' => '10000']), $this->c('allowance', ['amount' => '500', 'label' => 'Mobile'])], '2026-01-01');
    $changes = $this->saveSetup($p, [$this->c('base_salary', ['amount' => '12000'])], '2027-03-01');
    $this->assertSame(2, $changes, 'a raise and an allowance that stops');
    $this->assertSame(0, $this->saveSetup($p, [$this->c('base_salary', ['amount' => '12000'])], '2027-03-01'), 'nothing changed');

    $rows = DB::table('payroll_rules')->where('profile_id', $p->id)->orderBy('effective_from')->orderBy('kind')->get(['kind', 'amount', 'effective_from', 'effective_to'])->map(fn ($r) => array_values((array) $r))->all();
    $this->assertSame([
        ['allowance', '500.00', '2026-01-01', '2027-02-28'],
        ['base_salary', '10000.00', '2026-01-01', '2027-02-28'],
        ['base_salary', '12000.00', '2027-03-01', null],
    ], $rows);
    $this->assertEquals(['base' => '10000.00', 'allowance' => '500.00'], $this->items($this->newRun($this->branchA, '2027-02'), $p), 'February as it was');

    $this->expectException(RuleViolation::class);
    $this->saveSetup($p, [], '2027-03-01', ['version' => str_repeat('0', 32)]);
});

test('H: the live example is the real calculation, saves nothing and needs the pay permission', function () {
    DefaultRoles::sync();
    $p = $this->profile($this->branchA, null, '2026-01-01', 'Clerk');
    $body = ['effective_from' => '2027-03-01', 'sample' => ['fee' => '6000'], 'components' => [
        $this->c('fee_share', ['percent' => '50']), $this->c('security_retention', ['percent' => '10', 'unit' => 'share']),
    ]];
    $r = $this->actingAs($this->owner)->postJson("/payroll/staff/{$p->id}/example", $body)->assertOk()
        ->assertJsonPath('earnings', '3000.00')->assertJsonPath('cuts', '300.00')->assertJsonPath('net', '2700.00')->assertJsonPath('warnings', []);
    $this->assertSame('1 student, fees Rs 6,000 × 50%', $r->json('items.0.how'));
    $this->assertSame(0, DB::table('payroll_rules')->where('profile_id', $p->id)->count());

    $this->actingAs($this->accountant($this->branchA))->postJson("/payroll/staff/{$p->id}/example", $body)->assertForbidden();
    $this->actingAs($this->accountant($this->branchA))->postJson("/payroll/staff/{$p->id}/setup", $body)->assertForbidden();

    $this->actingAs($this->owner)->post("/payroll/staff/{$p->id}/setup", $body)->assertSessionHas('success');
    $props = $this->actingAs($this->owner)->get("/payroll/staff/{$p->id}")->assertOk()->viewData('page')['props'];
    $this->assertCount(2, $props['setup']['components']);
    $this->assertNotEmpty($props['item_types']);
    $this->actingAs($this->owner)->postJson("/payroll/staff/{$p->id}/setup", ['effective_from' => '2027-03-01', 'components' => [$this->c('base_salary')]])->assertUnprocessable();
});

test('only selected students count, and a student percent beats course and general percents', function () {
    $this->tuition('2000');
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    [$a, $invA, $itemA] = $this->enrolTaught($this->branchA, $t, 'A');
    [$b, $invB] = $this->enrolTaught($this->branchA, $t, 'B');
    $this->pay($this->branchA, $a, $invA, '2000');
    $this->pay($this->branchA, $b, $invB, '2000');

    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50', 'student_id' => $a->id])]);
    $run = $this->newRun($this->branchA);
    $this->assertSame(['share' => '1000.00'], $this->items($run, $p), 'only student A');

    $this->saveSetup($p, [
        $this->c('fee_share', ['percent' => '50']), $this->c('fee_share', ['percent' => '40', 'course_id' => $itemA->course_id]), $this->c('fee_share', ['percent' => '70', 'student_id' => $a->id]),
    ]);
    app(PayrollRunService::class)->recalculate($run);
    $this->assertSame(['share' => '2200.00'], $this->items($run, $p), 'A 2000 x 70% + B 2000 x 40% (course rule)');
});

test('a share of a student somebody else teaches is refused above 100 percent in total', function () {
    $this->tuition('2000');
    $t = $this->teacher($this->branchA, 'Lead');
    [$lead, $other] = [$this->profile($this->branchA, $t), $this->profile($this->branchA, null, '2026-01-01', 'Coordinator')];
    [$s, $inv, $item] = $this->enrolTaught($this->branchA, $t);
    $this->pay($this->branchA, $s, $inv, '2000');
    $this->saveSetup($lead, [$this->c('fee_share', ['percent' => '60'])]);
    $this->saveSetup($other, [$this->c('fee_share', ['percent' => '40', 'student_id' => $s->id, 'enrollment_id' => $item->enrollment_id])]);
    $run = $this->newRun($this->branchA);
    $this->assertSame(['share' => '1200.00'], $this->items($run, $lead));
    $this->assertSame(['share' => '800.00'], $this->items($run, $other), '60% + 40% = the whole fee');

    foreach ([[$other, ['percent' => '41', 'student_id' => $s->id, 'enrollment_id' => $item->enrollment_id]], [$lead, ['percent' => '61']]] as [$who, $rule]) {
        $body = ['effective_from' => '2027-04-01', 'components' => [$this->c('fee_share', $rule)]];
        $this->assertNotEmpty($this->actingAs($this->owner)->postJson("/payroll/staff/{$who->id}/example", $body)->assertOk()->json('warnings'));
        $this->actingAs($this->owner)->postJson("/payroll/staff/{$who->id}/setup", $body)->assertUnprocessable()->assertJsonPath('reason', 'payroll_share_over');
    }
    $this->assertSame(0, DB::table('payroll_rules')->where('effective_from', '2027-04-01')->count(), 'nothing was written');

    // a change that went around the setup is still caught at approval
    DB::table('payroll_rules')->where('profile_id', $lead->id)->update(['percent' => '61']);
    app(PayrollRunService::class)->recalculate($run);
    try {
        app(PayrollRunService::class)->post($run, $this->owner);
        $this->fail('more than 100% was approved');
    } catch (RuleViolation $e) {
        $this->assertSame('payroll_share_over', $e->reason);
    }
});

test('a student left out of a month is paid by a later payroll, once', function () {
    $this->tuition('2000');
    $t = $this->teacher($this->branchA);
    $p = $this->profile($this->branchA, $t);
    $this->saveSetup($p, [$this->c('fee_share', ['percent' => '50'])]);
    [$a, $invA] = $this->enrolTaught($this->branchA, $t, 'A');
    [$b, $invB] = $this->enrolTaught($this->branchA, $t, 'B');
    $this->pay($this->branchA, $a, $invA, '2000');
    $this->pay($this->branchA, $b, $invB, '1000');
    $runs = app(PayrollRunService::class);
    $march = $this->newRun($this->branchA);
    $this->assertSame(['share' => '1500.00'], $this->items($march, $p));

    $url = "/payroll/runs/{$march->id}/lines/{$this->line($march, $p)->id}/leave-out";
    $this->actingAs($this->owner)->postJson($url, ['student_id' => $a->id])->assertUnprocessable();       // a reason is required
    $this->actingAs($this->owner)->post($url, ['student_id' => $a->id, 'reason' => 'Fee disputed'])->assertSessionHas('success');
    $this->assertSame(['share' => '500.00'], $this->items($march, $p));
    $this->actingAs($this->owner)->delete($url.'/'.$a->id)->assertSessionHas('success');
    $this->assertSame(['share' => '1500.00'], $this->items($march, $p), 'put back');

    $runs->leaveOut($march, $this->line($march, $p), $a->id, 'Fee disputed', $this->owner);
    $runs->leaveOut($march, $this->line($march, $p), $b->id, 'Fee disputed', $this->owner);
    $this->assertSame([], $this->items($march, $p));
    $this->assertSame('0.00', $this->net($march, $p), 'the person stays on the sheet, so the students can be put back');
    $runs->putBack($march, $this->line($march, $p), $b->id);
    $this->assertSame(1, $this->as($this->branchA, fn () => PayrollShareHold::query()->count()));
    $runs->post($march, $this->owner);

    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertSame(['share' => '1000.00'], $this->items($april, $p), 'offered again');
    $runs->leaveOut($april, $this->line($april, $p), $a->id, 'Still disputed', $this->owner);
    $runs->post($april, $this->owner);
    $this->today('2027-05-31');
    $may = $this->newRun($this->branchA, '2027-05');
    $this->assertSame(['share' => '1000.00'], $this->items($may, $p), 'and again');
    $runs->post($may, $this->owner);
    $this->today('2027-06-30');
    $this->assertSame([], $this->items($this->newRun($this->branchA, '2027-06'), $p), 'paid once');
    $this->assertSame(4, DB::table('activity_log')->where('event', 'payroll.share_left_out')->count());
});

test('two allowances whose names differ only in capitals are two pay items', function () {
    $p = $this->profile($this->branchA);
    $this->saveSetup($p, [$this->c('allowance', ['amount' => '500', 'label' => 'House']), $this->c('allowance', ['amount' => '300', 'label' => 'HOUSE'])], '2027-01-01');
    $this->assertSame(['800.00'], array_values($this->items($this->newRun($this->branchA, '2027-01'), $p)));
});
