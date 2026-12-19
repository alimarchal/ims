<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunLine;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

class PayrollHttpTest extends PayrollTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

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

    public function test_permission_matrix_of_the_default_roles(): void
    {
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
        $other = $this->teacher($this->branchA, 'Other');
        $this->actingAs($other)->get('/payroll/my/'.$line->id.'/pdf')->assertNotFound();
        $this->actingAs($teacher)->get('/payroll/runs/'.$run->id.'/payslips.pdf')->assertForbidden();
    }

    public function test_other_branch_and_other_company_get_404(): void
    {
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
    }

    public function test_post_is_idempotent_undo_works_while_unpaid_and_pdfs_csv_render(): void
    {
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
        $this->actingAs($this->owner)->get('/payroll/reports?report=deductions&from=2027-01&to=2027-03')->assertOk();
        $this->actingAs($this->owner)->get('/payroll/reports/export.csv?report=teachers&from=2027-01&to=2027-03')->assertOk();

        $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/unpost', ['reason' => 'wrong bonus'])->assertRedirect();
        $this->assertSame('draft', $this->as($this->branchA, fn () => $run->fresh()->status));
        $this->assertSame(0, DB::table('payroll_security_entries')->where('run_id', $run->id)->count());

        // posted again and paid: undo is refused
        $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/post')->assertRedirect();
        $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/pay-all', ['method' => 'bank', 'date' => '2027-03-01'])->assertRedirect();
        $this->actingAs($this->owner)->postJson('/payroll/runs/'.$run->id.'/unpost', ['reason' => 'again'])->assertStatus(422);
    }

    public function test_list_query_counts_do_not_grow_with_rows(): void
    {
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
    }
}
