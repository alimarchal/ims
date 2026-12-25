<?php

namespace Tests\Feature\Payroll;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(PayrollOverlapHelpers::class);

/*
 | The last guard is the database itself: exclusion constraints on PostgreSQL, triggers on MariaDB/MySQL. Written straight to the tables,
 | past the checks of the services.
 */

test('the database refuses overlapping days', function (string $table, string $constraint, array $cols, callable $row) {
    $p = $this->profile($this->branchA);
    $other = $this->profile($this->branchA);
    [$from, $to] = $cols;
    $add = function (string $a, ?string $b, array $extra = []) use ($table, $row, $p, $from, $to): string {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(array_merge(['id' => $id, 'company_id' => $this->company->id, $from => $a, $to => $b, 'created_at' => now(), 'updated_at' => now()], $row($this, $p), $extra));

        return $id;
    };
    $set = fn (string $id, array $values) => DB::table($table)->where('id', $id)->update($values);

    $add('2027-01-01', '2027-01-31');
    $feb = $add('2027-02-01', '2027-02-28');                       // the next day is not an overlap
    foreach ([['2027-02-28', '2027-03-31'], ['2027-01-10', '2027-01-20'], ['2026-12-01', '2027-12-31']] as [$a, $b]) {
        $this->refused($constraint, fn () => $add($a, $b));
    }
    $this->refused($constraint, fn () => $set($feb, [$from => '2027-01-31']));
    $this->assertSame(1, $set($feb, [$from => '2027-02-02', $to => '2027-03-05']));     // a row never clashes with itself

    if ($constraint === 'payroll_rules_no_overlap') {
        $this->refused($constraint, fn () => $add('2027-03-05', null));                 // open end
        $add('2027-03-06', null);
        $this->refused($constraint, fn () => $add('2030-01-01', null));
        $add('2027-01-01', null, ['label' => 'Fuel']);                                  // another name is another rule
    }
    if ($constraint !== 'payroll_runs_no_overlap') {
        $add('2027-01-01', '2027-01-31', [isset($row($this, $p)['only_profile_id']) ? 'only_profile_id' : 'profile_id' => $other->id]);
    }
})->with([
    'branch payrolls' => ['payroll_runs', 'payroll_runs_no_overlap', ['starts_on', 'ends_on'], fn ($t, $p) => $t->runRow()],
    'payslips approved alone' => ['payroll_runs', 'payroll_runs_only_no_overlap', ['starts_on', 'ends_on'], fn ($t, $p) => $t->runRow() + ['only_profile_id' => $p->id]],
    'pay rules' => ['payroll_rules', 'payroll_rules_no_overlap', ['effective_from', 'effective_to'], fn ($t, $p) => ['profile_id' => $p->id, 'kind' => 'allowance', 'amount' => 500, 'label' => 'House']],
    'absences' => ['payroll_leaves', 'payroll_leaves_no_overlap', ['starts_on', 'ends_on'], fn ($t, $p) => ['profile_id' => $p->id, 'pay' => 'unpaid'] + $t->branchRow()],
]);

test('a payroll of the branch and a payslip approved alone may have the same days', function () {
    $p = $this->profile($this->branchA);
    foreach ([null, $p->id] as $only) {
        DB::table('payroll_runs')->insert($this->runRow() + ['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'only_profile_id' => $only,
            'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31', 'created_at' => now(), 'updated_at' => now()]);
    }
    // the payslip turned into a payroll of the branch clashes with the one that is there
    $this->refused('payroll_runs_no_overlap', fn () => DB::table('payroll_runs')->where('only_profile_id', $p->id)->update(['only_profile_id' => null]));
});

trait PayrollOverlapHelpers
{
    /** @return array<string, string> */
    public function branchRow(): array
    {
        return ['branch_id' => $this->branchA->id];
    }

    /** @return array<string, mixed> */
    public function runRow(): array
    {
        return $this->branchRow() + ['number' => Str::random(12), 'period' => '2027-01-01', 'status' => 'draft', 'basis' => 'collected', 'share_from' => '2020-01-01'];
    }

    private function refused(string $constraint, callable $write): void
    {
        try {
            DB::transaction($write);
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
            $this->assertStringContainsString("\"{$constraint}\"", $e->getMessage());

            return;
        }
        $this->fail("{$constraint} let overlapping days through");
    }
}
