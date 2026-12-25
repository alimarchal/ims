<?php

namespace Tests\Feature\Payroll;

use App\Models\Academic\Program;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Payroll\PayrollReports;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

uses(PayrollHttpTestHelpers::class);

beforeEach(function () {
    DefaultRoles::sync();
});

test('permission matrix of the default roles', function () {
    [$teacher, , $run, $line] = $this->draft();
    $acct = $this->accountant($this->branchA);
    $mgr = $this->staff($this->company, ['branch_manager'], [$this->branchA]);
    $recept = $this->staff($this->company, ['receptionist'], [$this->branchA]);

    foreach ([$this->owner, $acct, $mgr] as $u) {
        $this->actingAs($u)->get('/payroll')->assertOk();
        $this->actingAs($u)->get('/payroll/runs/'.$run->id)->assertOk();
    }
    $this->actingAs($recept)->get('/payroll')->assertForbidden();
    $this->actingAs($teacher)->get('/payroll')->assertForbidden();
    $this->actingAs($teacher)->get('/payroll/my')->assertOk();

    // accountant: view + pay, cannot approve or change pay rules
    $this->actingAs($acct)->postJson('/payroll/runs/'.$run->id.'/post')->assertForbidden();
    $this->actingAs($acct)->postJson('/payroll/staff', ['name' => 'X', 'joined_on' => '2027-01-01'])->assertForbidden();
    // branch manager approves, cannot pay
    $this->actingAs($mgr)->postJson('/payroll/runs/'.$run->id.'/post')->assertRedirect();
    $this->assertSame('posted', $this->as($this->branchA, fn () => $run->fresh()->status));
    $this->actingAs($mgr)->postJson('/payroll/runs/'.$run->id.'/lines/'.$line->id.'/pay', ['method' => 'cash', 'date' => '2027-03-01'])->assertForbidden();
    $this->actingAs($acct)->postJson('/payroll/runs/'.$run->id.'/lines/'.$line->id.'/pay', ['method' => 'cash', 'date' => '2027-03-01'])->assertRedirect();
    $this->assertNotNull(DB::table('payroll_run_lines')->where('id', $line->id)->value('paid_on'));

    // the teacher sees and prints only their own payslip
    $this->actingAs($teacher)->get('/payroll/my/'.$line->id.'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    foreach (['', '&lang=ur'] as $lang) {
        $this->assertStringContainsString('/MediaBox [0 0 226.77', $this->actingAs($teacher)->get('/payroll/my/'.$line->id.'/pdf?format=80mm'.$lang)->assertOk()->getContent());
    }
    $other = $this->teacher($this->branchA, 'Other');
    $this->actingAs($other)->get('/payroll/my/'.$line->id.'/pdf')->assertNotFound();
    $this->actingAs($teacher)->get('/payroll/runs/'.$run->id.'/payslips.pdf')->assertForbidden();
});

test('payroll lists filter by month, branch, pay type and advances', function () {
    [, $p, $run] = $this->draft();
    $props = fn (string $url) => $this->actingAs($this->owner)->get($url)->assertOk()->viewData('page')['props'];
    $month = substr((string) $run->period, 0, 7);

    expect(array_column($props('/payroll?filter[month]='.$month)['runs']['data'], 'id'))->toContain($run->id)
        ->and($props('/payroll?filter[month]=2020-01')['runs']['data'])->toBe([])
        ->and($props('/payroll?filter[branch]='.$this->branchB->id)['runs']['data'])->toBe([]);

    $kind = DB::table('payroll_rules')->where('profile_id', $p->id)->value('kind');
    expect(array_column($props('/payroll/staff?filter[pay]='.$kind)['staff']['data'], 'id'))->toContain($p->id)
        ->and(array_column($props('/payroll/staff?filter[advance]=yes')['staff']['data'], 'id'))->not->toContain($p->id);

    $this->actingAs($this->owner)->post('/payroll/staff/'.$p->id.'/advances', ['kind' => 'advance', 'amount' => '3000', 'instalment' => '1000', 'given_on' => now()->toDateString(), 'method' => 'cash'])->assertSessionHas('success');
    $rows = $props('/payroll/advances?filter[status]=active')['advances']['data'];
    expect($rows)->toHaveCount(1)->and($rows[0]['outstanding'])->toBe('3000.00');
    expect(array_column($props('/payroll/staff?filter[advance]=yes')['staff']['data'], 'id'))->toContain($p->id);
    $this->actingAs($this->staff($this->company, ['receptionist'], [$this->branchA]))->get('/payroll/advances')->assertForbidden();
});

test('other branch and other company get 404', function () {
    [, $p, $run, $line] = $this->draft();
    $other = $this->as($this->branchB, fn () => $this->newRun($this->branchB, '2027-02'));
    $mgrB = $this->staff($this->company, ['branch_manager'], [$this->branchB]);
    $this->actingAs($mgrB)->get('/payroll/runs/'.$run->id)->assertNotFound();
    $this->actingAs($mgrB)->get('/payroll/staff/'.$p->id)->assertNotFound();
    $this->actingAs($mgrB)->postJson('/payroll/runs/'.$run->id.'/post')->assertNotFound();
    $this->actingAs($mgrB)->get('/payroll/runs/'.$run->id.'/payslips.pdf')->assertNotFound();
    $this->actingAs($mgrB)->get('/payroll/runs/'.$run->id.'/lines/'.$line->id.'/basis')->assertNotFound();

    ['owner' => $stranger] = $this->institute('Other Institute');
    $this->actingAs($stranger)->get('/payroll/runs/'.$run->id)->assertNotFound();
    $this->actingAs($stranger)->get('/payroll/staff/'.$p->id.'/statement.pdf')->assertNotFound();

    // a line of another run cannot be reached through this run
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$other->id.'/lines/'.$line->id.'/adjust', ['kind' => 'bonus', 'amount' => 5, 'reason' => 'test'])->assertNotFound();
});

test('post is idempotent undo works while unpaid and pdfs csv render', function () {
    [, , $run, $line] = $this->draft();
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/lines/'.$line->id.'/adjust', ['kind' => 'bonus', 'amount' => 1000])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/lines/'.$line->id.'/adjust', ['kind' => 'bonus', 'amount' => 1000, 'reason' => 'Eid bonus'])->assertRedirect();
    $this->assertSame('9900.00', DB::table('payroll_run_lines')->where('id', $line->id)->value('net'), '11,000 - 10 % security 1,100');

    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/post')->assertRedirect();
    $entry = $this->as($this->branchA, fn () => $run->fresh()->journal_entry_id);
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/post')->assertStatus(422);
    $this->assertSame(1, DB::table('accounting_journal_entries')->where('id', $entry)->count());
    $this->assertSame(1, DB::table('payroll_security_entries')->where('run_id', $run->id)->count(), 'retention booked once');

    $this->actingAs($this->owner)->get('/payroll/runs/'.$run->id.'/payslips.pdf?lang=ur')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->owner)->get('/payroll/runs/'.$run->id.'/summary.pdf')->assertOk();
    $csv = $this->actingAs($this->owner)->get('/payroll/runs/'.$run->id.'/export.csv')->assertOk()->streamedContent();
    $this->assertStringContainsString('9900.00', $csv);
    foreach (PayrollReports::REPORTS as $report) {
        $rows = $this->actingAs($this->owner)->get("/payroll/reports?report={$report}&from=2027-01&to=2027-03")->assertOk()->viewData('page')['props']['table']['rows'];
        $this->assertCount($report === 'share' ? 0 : 1, $rows, $report);
    }
    $this->actingAs($this->owner)->get('/payroll/reports/export.csv?report=teachers&from=2027-01&to=2027-03')->assertOk();

    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/unpost', ['reason' => 'wrong bonus'])->assertRedirect();
    $this->assertSame('draft', $this->as($this->branchA, fn () => $run->fresh()->status));
    $this->assertSame(0, DB::table('payroll_security_entries')->where('run_id', $run->id)->count());

    // posted again and paid: undo is refused
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/post')->assertRedirect();
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/pay-all', ['method' => 'bank', 'date' => '2027-03-01'])->assertRedirect();
    $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/unpost', ['reason' => 'again'])->assertStatus(422);
});

test('list query counts do not grow with rows', function () {
    $this->draft();
    $count = function (string $url): int {
        $this->actingAs($this->owner)->get($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $runs = $count('/payroll');
    $staff = $count('/payroll/staff');

    $this->as($this->branchB, fn () => $this->newRun($this->branchB, '2027-02'));
    foreach (range(1, 4) as $i) {
        $p = $this->profile($this->branchA, null, '2026-01-01', 'Extra '.$i);
        $this->rule($p, 'base_salary', ['amount' => '5000']);
    }
    $this->assertSame($runs, $count('/payroll'), 'payroll list: same queries for 1 and 2 runs');
    $this->assertSame($staff, $count('/payroll/staff'), 'staff list: same queries for 1 and 5 people');
});

trait PayrollHttpTestHelpers
{
    /** A posted-ready run for branch A: one teacher on base 10,000 with a 10 % security retention. */
    private function draft(): array
    {
        $t = $this->teacher($this->branchA, 'Asma');
        $p = $this->profile($this->branchA, $t);
        $this->rule($p, 'base_salary', ['amount' => '10000']);
        $this->rule($p, 'security_retention', ['percent' => '10', 'unit' => 'pay']);
        $run = $this->as($this->branchA, fn () => $this->newRun($this->branchA, '2027-02'));
        $line = $this->as($this->branchA, fn () => PayrollRunLine::query()->where('run_id', $run->id)->firstOrFail());

        return [$t, $p, $run, $line];
    }
}

test('every search and filter of the payroll and academics lists answers', function (string $url) {
    [, $p] = $this->draft();
    $this->actingAs($this->owner)->get(str_replace('{profile}', $p->id, $url))->assertOk();
})->with([
    '/payroll?filter[q]=PAY&filter[year]=2027&filter[month]=2027-02&sort=number', '/payroll/advances?filter[q]=a&filter[status]=active&sort=amount', '/payroll/absences?filter[q]=a&filter[paid]=yes',
    '/payroll/staff?filter[q]=a&filter[pay]=base_salary&sort=-joined_on', '/payroll/staff/{profile}/students?q=a', '/payroll/staff/{profile}/statement.pdf', '/payroll/my',
    '/academics/courses?filter[q]=a&filter[status]=all', '/academics/programs?filter[q]=a&sort=-duration_months', '/academics/pace-plans?filter[q]=a', '/academics/rooms?filter[q]=a',
    '/academics/rooms?tab=slots&filter[q]=a', '/academics/export', '/calendar', '/fees/types?filter[q]=a', '/fees/discounts?filter[q]=a&filter[coupon]=1', '/fees/revisions?filter[q]=a&sort=title',
    '/fees/rates?filter[q]=a&filter[scheduled]=1&filter[status]=active', '/fees/rates?filter[status]=inactive', '/fees/price-list', '/fees/revisions/students?q=a', '/teaching', '/teaching/permissions',
]);

test('programmes without a length come last going up and first going down', function () {
    foreach (['A1' => 3, 'B1' => null, 'C1' => 6] as $code => $months) {
        $this->as($this->branchA, fn () => Program::query()->create(['code' => $code, 'name' => 'Sorted '.$code, 'kind' => 'certificate', 'duration_months' => $months, 'is_active' => true]));
    }
    $codes = fn (string $sort) => array_column($this->actingAs($this->owner)->get("/academics/programs?filter[q]=Sorted&sort={$sort}")->assertOk()->viewData('page')['props']['programs']['data'], 'code');
    $this->assertSame([['A1', 'C1', 'B1'], ['B1', 'C1', 'A1']], [$codes('duration_months'), $codes('-duration_months')]);
});
