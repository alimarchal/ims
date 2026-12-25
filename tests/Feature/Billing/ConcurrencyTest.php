<?php

namespace Tests\Feature\Billing;

use App\Exceptions\RuleViolation;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\NumberSequenceService;
use App\Support\Database\Sql;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

uses(ConcurrencyTestHelpers::class);

/**
 * Two real database sessions. The fixtures are COMMITTED here (no wrapping test transaction), so a second connection
 * ("other", with a short lock timeout) can see them and must wait on the row locks the services take. The database is
 * rebuilt by the next test class (migrated flag reset in tearDown).
 */
beforeEach(function () {
    config(['database.connections.other' => config('database.connections.'.config('database.default'))]);
    DB::connection('other')->statement(Sql::pick("SET lock_timeout = '400ms'", 'SET innodb_lock_wait_timeout = 1'));
});

afterEach(function () {
    DB::connection('other')->disconnect();
    RefreshDatabaseState::$migrated = false;
});

test('a booking holds the room until commit and the loser sees a full room', function () {
    $this->as($this->branchA, fn () => $this->room->forceFill(['capacity' => 1])->save());
    $s1 = $this->student(null, 'First');
    $s2 = $this->student(null, 'Second');

    $this->as($this->branchA, function () use ($s1) {
        DB::beginTransaction();
        app(ScheduleGenerator::class)->create($s1, $this->input(), $this->owner);   // locks the room row
        $this->assertBlocked(fn () => DB::connection('other')->select('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$this->room->id]));
        DB::commit();
    });

    // after the first booking committed, the second (serialized on the same lock) gets the full-room answer
    $this->expectException(RuleViolation::class);
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s2, $this->input(), $this->owner));
});

test('receipt numbers are serialized per branch', function () {
    $seq = app(NumberSequenceService::class);
    $zero = $this->as($this->branchA, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchA)));   // the counter row now exists (committed)
    $this->as($this->branchB, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchB)));
    $counter = fn ($branch) => DB::table('number_sequences')->where('branch_id', $branch->id)->where('type', 'receipt')->value('id');
    [$a, $b] = [$counter($this->branchA), $counter($this->branchB)];
    $first = $this->as($this->branchA, fn () => DB::transaction(function () use ($seq, $a, $b) {
        $n = $seq->next('receipt', $this->branchA);
        $this->assertBlocked(fn () => DB::connection('other')->select('SELECT id FROM number_sequences WHERE id = ? FOR UPDATE', [$a]));
        // another branch is not blocked
        DB::connection('other')->select('SELECT id FROM number_sequences WHERE id = ? FOR UPDATE', [$b]);

        return $n;
    }));
    $second = $this->as($this->branchA, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchA)));

    $this->assertStringEndsWith('000001', $zero);
    $this->assertStringEndsWith('000002', $first);
    $this->assertStringEndsWith('000003', $second);
});

trait ConcurrencyTestHelpers
{
    protected function refreshTestDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        }
        RefreshDatabaseState::$migrated = false;   // committed rows below: force a clean rebuild for whoever runs next
    }

    private function assertBlocked(callable $other): void
    {
        try {
            $other();
            $this->fail('the second session should have waited on the lock');
        } catch (QueryException $e) {
            $this->assertSame(Sql::isMySql() ? 1205 : '55P03', Sql::isMySql() ? $e->errorInfo[1] : $e->getCode(), $e->getMessage());   // waited too long for the lock
        }
    }
}
