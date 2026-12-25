<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Services\Payroll\PayrollRunService;
use Illuminate\Support\Facades\DB;

uses(PaySetupTestHelpers::class, PayrollFairnessHelpers::class, PayrollPeriodHelpers::class, PayrollByHandHelpers::class);

/*
 | One payslip made by hand, and one payslip approved before the others. Fees and days are settled once. Amounts worked by hand.
 */

test('a payslip by hand keeps its lines, shows the calculated ones and can go back', function () {
    [, $p, $s, $inv] = $this->handWorld();
    $run = $this->newRun($this->branchA);
    $this->assertSame('31500.00', $this->net($run, $p), '31000 + 50 % of 1000');
    $this->byHand($run, $p, ['share' => '400', 'base' => '16000'], [['kind' => 'bonus', 'name' => 'Eid', 'amount' => '600']]);
    $line = $this->line($run, $p);
    $this->assertSame(['17000.00', '31500.00', '31500.00'], [$line->net, $line->auto_net, $line->hand_auto_net]);
    $this->assertSame('500.00', DB::table('payroll_run_items')->where('line_id', $line->id)->where('kind', 'share')->value('auto_amount'));

    $this->pay($this->branchA, $s, $inv, '1000');
    app(PayrollRunService::class)->recalculate($run);
    $line = $this->line($run, $p);
    $this->assertSame(['17000.00', '32000.00', '31500.00'], [$line->net, $line->auto_net, $line->hand_auto_net], 'kept, and the change of the calculated amount is visible');

    $this->refused('payroll_by_hand', fn () => app(PayrollRunService::class)->addAdjustment($run, $line, 'bonus', '1', 'test', $this->owner));
    app(PayrollRunService::class)->backToAutomatic($run, $line);
    $this->assertEquals(['base' => '31000.00', 'share' => '1000.00'], $this->items($run, $p));
});

test('share by hand, then a late fee, a cancelled receipt and the next month', function (string $share, string $back) {
    [, $p, $s, $inv] = $this->handWorld(false);
    $receipt = $this->pay($this->branchA, $s, $inv, '1000');
    $run = $this->newRun($this->branchA);
    $this->byHand($run, $p, ['share' => $share]);
    $run = app(PayrollRunService::class)->post($run->refresh(), $this->owner);
    $this->assertSame(number_format((float) $share + 31000, 2, '.', ''), $this->net($run, $p));
    $this->assertEqualsWithDelta(0, array_sum(array_map('floatval', $this->entryLines((int) $run->journal_entry_id))), 0.001);

    $this->pay($this->branchA, $s, $inv, '600');        // late: received on the last day, after approval
    $this->today('2027-04-30');
    $april = $this->newRun($this->branchA, '2027-04');
    $this->assertEquals(['base' => '31000.00', 'share' => '300.00'], $this->items($april, $p), 'only the late fee');
    $this->voidReceipt($receipt);
    app(PayrollRunService::class)->recalculate($april);
    $this->assertSame([$back, '300.00'], [$this->items($april, $p)['clawback'] ?? '0.00', $this->items($april, $p)['share']]);
    app(PayrollRunService::class)->post($april->refresh(), $this->owner);
    $this->today('2027-05-31');
    $this->assertSame(['base' => '31000.00'], $this->items($this->newRun($this->branchA, '2027-05'), $p), 'nothing twice');
})->with(['less than calculated' => ['200', '200.00'], 'nothing' => ['0', '0.00'], 'more than calculated' => ['800', '500.00']]);

test('limits of a payslip by hand', function () {
    [, $p] = $this->handWorld();
    $run = $this->newRun($this->branchA);
    foreach (['release' => 'payroll_release', 'advance' => 'payroll_advance', 'clawback' => 'payroll_kind'] as $kind => $reason) {
        $this->refused($reason, fn () => $this->byHand($run, $p, [], [['kind' => $kind, 'amount' => '100']]));
    }
    $this->assertFalse($this->line($run, $p)->by_hand);
});

test('somebody without a payslip gets one by hand', function () {
    $this->handWorld();
    $q = $this->profile($this->branchA);
    $run = $this->newRun($this->branchA);
    $this->assertNull($this->net($run, $q));
    app(PayrollRunService::class)->addByHand($run, $q->id, 'Helped in the office', $this->owner);
    $this->byHand($run, $q, [], [['kind' => 'base', 'amount' => '5000']]);
    app(PayrollRunService::class)->recalculate($run);
    $this->assertSame('5000.00', $this->net($run, $q));
});

test('one payslip approved alone: the branch payroll pays neither its days nor its fees again', function (bool $draftFirst) {
    [, $p, $s, $inv] = $this->handWorld();
    $q = $this->salaried('20000');
    $run = $this->newRun($this->branchA);
    $own = app(PayrollRunService::class)->approveAlone($run, $this->line($run, $p), $this->owner);
    $this->assertSame(['posted', '31500.00', $p->id], [$own->status, $this->net($own, $p), $own->only_profile_id]);
    if (! $draftFirst) {
        // the single payslip is there first, the payroll of the branch is made afterwards
        app(PayrollRunService::class)->delete($run->refresh());
        $run = $this->newRun($this->branchA);
    }
    $this->assertNull($this->net($run, $p));
    $this->assertSame('20000.00', $this->net($run, $q));

    $this->pay($this->branchA, $s, $inv, '1000');
    app(PayrollRunService::class)->recalculate($run);
    $this->assertSame(['share' => '500.00'], $this->items($run, $p), 'only the fee received since');
    $this->refused('payroll_alone_twice', fn () => app(PayrollRunService::class)->approveAlone($run, $this->line($run, $p), $this->owner));
    app(PayrollRunService::class)->post($run->refresh(), $this->owner);
    $this->refused('payroll_not_latest', fn () => app(PayrollRunService::class)->unpost($own->refresh(), 'test', $this->owner));

    $this->today('2027-04-30');
    $this->assertSame(['base' => '31000.00'], $this->items($this->newRun($this->branchA, '2027-04'), $p));
})->with(['branch draft kept' => [true], 'branch payroll made afterwards' => [false]]);

test('undoing a payslip approved alone puts it back into the draft', function () {
    [, $p] = $this->handWorld();
    $this->salaried('20000');
    $run = $this->newRun($this->branchA);
    $own = app(PayrollRunService::class)->approveAlone($run, $this->line($run, $p), $this->owner);
    $draft = app(PayrollRunService::class)->unpost($own, 'wrong amount', $this->owner);
    $this->assertSame($run->id, $draft->id);
    $this->assertEquals(['base' => '31000.00', 'share' => '500.00'], $this->items($run, $p));
    $this->assertSame(1, DB::table('payroll_runs')->where('branch_id', $this->branchA->id)->count());
});

test('payslip by hand, its print and approving it alone work from the screen', function () {
    [, $p] = $this->handWorld();
    $this->salaried('20000');
    $run = $this->newRun($this->branchA);
    $line = $this->line($run, $p);
    $items = DB::table('payroll_run_items')->where('line_id', $line->id)->get()->map(fn ($i) => ['id' => $i->id, 'amount' => $i->kind === 'base' ? '16000' : $i->amount])->all();
    $url = "/payroll/runs/{$run->id}/lines/{$line->id}";
    $this->actingAs($this->owner)->post($url.'/hand', ['reason' => '', 'items' => $items])->assertSessionHasErrors('reason');
    $this->actingAs($this->owner)->post($url.'/hand', ['reason' => 'First 15 days absent', 'items' => $items])->assertSessionHasNoErrors()->assertRedirect();
    $row = collect($this->actingAs($this->owner)->get("/payroll/runs/{$run->id}")->assertOk()->viewData('page')['props']['lines'])->firstWhere('id', $line->id);
    $this->assertSame([true, '16500.00', '31500.00'], [$row['by_hand'], $row['net'], $row['auto_net']]);
    $this->assertSame('Set by hand; calculated Rs 31,000', collect($row['items'])->firstWhere('kind', 'base')['how']);
    foreach (['', '?lang=ur'] as $lang) {
        $this->actingAs($this->owner)->get("/payroll/runs/{$run->id}/payslips.pdf{$lang}")->assertOk();
    }
    $this->actingAs($this->owner)->post($url.'/approve-alone')->assertRedirect();
    $this->assertSame(1, DB::table('payroll_runs')->where('only_profile_id', $p->id)->where('status', 'posted')->count());
});

test('dates on the Urdu payslip are not turned around', function () {
    [, $p] = $this->handWorld();
    $run = $this->newRun($this->branchA);
    app(PayrollRunService::class)->post($run, $this->owner);
    $f = tempnam(sys_get_temp_dir(), 'ps');
    file_put_contents($f, $this->actingAs($this->owner)->get("/payroll/runs/{$run->id}/payslips.pdf?lang=ur&line={$this->line($run, $p)->id}")->assertOk()->getContent());
    $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' -');
    unlink($f);
    $this->assertStringNotContainsString('Mar-2027-', $text, 'turned around: Mar-2027-31');
    $this->assertGreaterThan(1, preg_match_all('/\d{2}-Mar-2027/', $text), 'fee received, not only the printed date');
});

trait PayrollByHandHelpers
{
    /** Salary 31,000 and 50 % of the fees; 1,000 of a 2,000 fee received. @return array{0: mixed, 1: mixed, 2: mixed, 3: mixed} */
    protected function handWorld(bool $paid = true): array
    {
        $this->tuition('2000');
        [$t, $p] = $this->teacherOn('50', [$this->c('base_salary', ['amount' => '31000'])]);
        [$s, $inv] = $this->enrolTaught($this->branchA, $t);
        if ($paid) {
            $this->pay($this->branchA, $s, $inv, '1000');
        }
        $this->today('2027-03-31');

        return [$t, $p, $s, $inv];
    }

    /** @param array<string, string> $change kind => amount @param list<array<string, mixed>> $new */
    protected function byHand(PayrollRun $run, PayrollProfile $p, array $change, array $new = []): void
    {
        $line = $this->line($run, $p);
        $items = $this->as($this->branchA, fn () => PayrollRunItem::query()->where('line_id', $line->id)->get()->map(fn ($i) => ['id' => $i->id, 'amount' => $change[$i->kind] ?? $i->amount])->all());
        app(PayrollRunService::class)->setByHand($run, $line, array_merge($items, $new), 'Agreed with the teacher', $this->owner);
    }
}
