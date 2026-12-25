<?php

namespace Tests\Feature\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Payroll\PayrollRunService;
use App\Support\Database\Sql;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

uses(PayrollConcurrencyHelpers::class);

/*
 | Two processes do the same thing at the same moment (double click, two users). The fixtures are COMMITTED so that the processes see
 | them; the database is rebuilt for the next test.
 */

test('a payroll approved twice at once is booked once', function () {
    [$run, $line] = $this->committedDraft();
    $before = DB::table('accounting_journal_entries')->count();

    $this->assertSame(['ok', 'payroll_not_draft'], $this->atOnce('post', $run, $line));

    $this->assertSame($before + 1, DB::table('accounting_journal_entries')->count());
    $this->assertSame(1, DB::table('payroll_security_entries')->where('run_id', $run->id)->count());
    $this->assertEquals(['posted', 1], array_values((array) DB::table('payroll_runs')->where('id', $run->id)->first(['status', 'post_count'])));
});

test('a salary paid twice at once is paid once', function () {
    [$run, $line] = $this->committedDraft();
    app(PayrollRunService::class)->post($run, $this->owner);
    $before = DB::table('accounting_journal_entries')->count();

    $this->assertSame(['ok', 'payroll_line_paid'], $this->atOnce('pay', $run, $line));

    $this->assertSame($before + 1, DB::table('accounting_journal_entries')->count());
    $this->assertSame('paid', DB::table('payroll_runs')->where('id', $run->id)->value('status'));
});

trait PayrollConcurrencyHelpers
{
    protected function refreshTestDatabase()
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        RefreshDatabaseState::$migrated = false;
    }

    /** One teacher on base 10,000 with a 10 % security retention. @return array{PayrollRun, PayrollRunLine} */
    private function committedDraft(): array
    {
        $p = $this->profile($this->branchA, $this->teacher($this->branchA));
        $this->rule($p, 'base_salary', ['amount' => '10000']);
        $this->rule($p, 'security_retention', ['percent' => '10', 'unit' => 'pay']);
        $run = $this->newRun($this->branchA, '2027-02');

        return [$run, $this->as($this->branchA, fn () => PayrollRunLine::query()->where('run_id', $run->id)->firstOrFail())];
    }

    /** Two processes wait for the payroll lock of the branch and are let go together. @return list<string> their answers, sorted */
    private function atOnce(string $action, PayrollRun $run, PayrollRunLine $line): array
    {
        $workers = $pipes = [];
        DB::transaction(function () use ($action, $run, $line, &$workers, &$pipes) {
            Sql::lock('payroll:'.$run->branch_id);
            foreach ([0, 1] as $i) {
                $workers[$i] = proc_open([PHP_BINARY, base_path('tests/Support/payroll_worker.php'), $action, $run->id, $line->id, (string) $this->owner->id, now()->toDateTimeString()],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path());
            }
            foreach ([0, 1] as $i) {
                $this->assertSame("ready\n", fgets($pipes[$i][1]));
            }
            usleep(500_000);
            foreach ($workers as $i => $worker) {
                if (! proc_get_status($worker)['running']) {
                    $this->fail('did not wait for the lock: '.stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]));
                }
            }
        });
        $answers = [];
        foreach ($workers as $i => $worker) {
            $answers[] = trim((string) stream_get_contents($pipes[$i][1]));
            $errors = stream_get_contents($pipes[$i][2]);
            $this->assertSame(0, proc_close($worker), $errors);
        }
        sort($answers);

        return $answers;
    }
}
