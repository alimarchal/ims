<?php

namespace Tests\Feature\Accounting;

use Alimarchal\LaravelChartOfAccounts\Actions\CloseFiscalYearAction;
use Alimarchal\LaravelChartOfAccounts\Models\AccountingPeriod;
use App\Exceptions\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(ConcurrentPostingTestHelpers::class);

/**
 * Real, separate PostgreSQL sessions (tests/Support/accounting_worker.php). The fixtures are COMMITTED (no wrapping test transaction)
 * so the workers can see them; the next test class rebuilds the database.
 */
beforeEach(function () {
    $this->bridge()->provision($this->company->id);
});

afterEach(function () {
    RefreshDatabaseState::$migrated = false;
});

test('vouchers posted at the same moment are all booked, numbered without gaps and sealed in one chain', function () {
    $start = (string) (microtime(true) + 2.5);
    $workers = [
        $this->worker('post', $start, $this->branchA->id, '12'),
        $this->worker('post', $start, $this->branchA->id, '12'),
        $this->worker('post', $start, $this->branchB->id, '12'),
    ];
    $numbers = array_merge(...array_map(fn ($worker) => $this->finish($worker), $workers));

    $this->assertCount(36, $numbers);
    $this->assertCount(36, array_unique($numbers));
    foreach ([[$this->branchA, 24], [$this->branchB, 12]] as [$branch, $count]) {
        $entries = DB::table('accounting_journal_entries')->where('branch_id', $this->ledgerBranchId($branch))->where('status', 'posted')->pluck('voucher_number');
        $this->assertSame(range(1, $count), $entries->map(fn ($n) => (int) Str::afterLast($n, '-'))->sort()->values()->all());
    }

    $this->assertSame(range(1, 36), DB::table('accounting_journal_entries')->orderBy('chain_seq')->pluck('chain_seq')->map(fn ($n) => (int) $n)->all());
    $check = $this->bridge()->verify($this->company->id);
    $this->assertSame([], $check['problems']);
    $this->assertSame(36, $check['checks']['sealed entries']);
});

test('a year end close waits for a voucher being posted and includes it', function () {
    $this->bridge()->moneyIn($this->branchA, ['category' => 'exam', 'amount' => '1000', 'date' => '2026-06-10', 'method' => 'cash', 'description' => 'June', 'idempotency_key' => (string) Str::uuid()]);
    $june = $this->closeMonthsBefore('2026-06-01');

    $worker = $this->worker('hold', '2026-06-30', $this->branchB->id, '1500');
    $this->assertSame("posted\n", fgets($worker[1][1]));   // booked by the other session, not committed yet
    $this->bridge()->inCompany($this->company->id, fn () => app(CloseFiscalYearAction::class)->execute(AccountingPeriod::query()->findOrFail($june)));
    $this->assertCount(1, $this->finish($worker));

    $period = DB::table('accounting_periods')->find($june);
    $this->assertSame('closed', $period->status);
    $this->assertSame('1100.00', (string) $period->closing_net_income, 'the voucher of the other session is in the closing entry');
    $left = DB::table('accounting_journal_entry_lines as l')->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
        ->join('accounting_chart_of_accounts as a', 'a.id', '=', 'l.chart_of_account_id')->where('a.account_code', '4103')->selectRaw('SUM(l.base_debit) - SUM(l.base_credit) AS net')->value('net');
    $this->assertSame(0.0, (float) $left, 'no income of the closed year is left behind');
    $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);

    // and the closed year takes nothing more
    $this->expectException(RuleViolation::class);
    $this->bridge()->moneyIn($this->branchB, ['category' => 'exam', 'amount' => '5', 'date' => '2026-06-30', 'method' => 'cash', 'description' => 'late', 'idempotency_key' => (string) Str::uuid()]);
});

test('the nightly check reports a posted entry that was changed behind the application', function () {
    $number = $this->moneyIn($this->branchA);
    $this->assertSame([], $this->bridge()->verify($this->company->id)['problems']);

    DB::transaction(function () use ($number) {
        DB::statement('ALTER TABLE accounting_journal_entries DISABLE TRIGGER USER');
        DB::table('accounting_journal_entries')->where('voucher_number', $number)->update(['description' => 'changed by hand']);
        DB::statement('ALTER TABLE accounting_journal_entries ENABLE TRIGGER USER');
    });

    $problems = $this->bridge()->verify($this->company->id)['problems'];
    $this->assertSame(['chain'], array_column($problems, 'check'));
    $this->assertStringContainsString($number, $problems[0]['detail']);
});

trait ConcurrentPostingTestHelpers
{
    protected function refreshTestDatabase()
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        RefreshDatabaseState::$migrated = false;   // committed rows below: force a clean rebuild for whoever runs next
    }

    /** @return array{0: resource, 1: array<int, resource>} */
    private function worker(string ...$arguments): array
    {
        $pipes = [];
        $process = proc_open([PHP_BINARY, base_path('tests/Support/accounting_worker.php'), ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), getenv());

        return [$process, $pipes];
    }

    /**
     * @param  array{0: resource, 1: array<int, resource>}  $worker
     * @return list<string> the voucher numbers it printed
     */
    private function finish(array $worker): array
    {
        $out = stream_get_contents($worker[1][1]);
        $err = stream_get_contents($worker[1][2]);
        $this->assertSame(0, proc_close($worker[0]), 'worker failed: '.$err.$out);

        return array_values(array_filter(explode("\n", $out), fn ($line) => $line !== '' && $line !== 'posted'));
    }

    /** Close every month before $date and return the id of the period that starts on it. */
    private function closeMonthsBefore(string $date): int
    {
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');

        foreach (DB::table('accounting_periods')->where('company_id', $ledger)->where('start_date', '<', $date)->orderBy('start_date')->pluck('start_date') as $start) {
            $this->bridge()->closePeriod($this->company->id, substr((string) $start, 0, 7));
        }

        return (int) DB::table('accounting_periods')->where('company_id', $ledger)->where('start_date', $date)->value('id');
    }
}
