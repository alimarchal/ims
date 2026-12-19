<?php

namespace Tests\Feature\Billing;

use App\Exceptions\RuleViolation;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\NumberSequenceService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Two real PostgreSQL sessions. The fixtures are COMMITTED here (no wrapping test transaction), so a second connection
 * ("pgsql_b", with a short lock_timeout) can see them and must wait on the row locks the services take. The database is
 * rebuilt by the next test class (migrated flag reset in tearDown).
 */
class ConcurrencyTest extends BillingTestCase
{
    protected function refreshTestDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        }
        RefreshDatabaseState::$migrated = false;   // committed rows below: force a clean rebuild for whoever runs next
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.pgsql_b' => config('database.connections.pgsql')]);
        DB::connection('pgsql_b')->statement("SET lock_timeout = '400ms'");
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_b')->disconnect();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function assertBlocked(callable $other): void
    {
        try {
            $other();
            $this->fail('the second session should have waited on the lock');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), $e->getMessage());   // lock_not_available
        }
    }

    public function test_a_booking_holds_the_room_until_commit_and_the_loser_sees_a_full_room(): void
    {
        $this->as($this->branchA, fn () => $this->room->forceFill(['capacity' => 1])->save());
        $s1 = $this->student(null, 'First');
        $s2 = $this->student(null, 'Second');

        $this->as($this->branchA, function () use ($s1) {
            DB::beginTransaction();
            app(ScheduleGenerator::class)->create($s1, $this->input(), $this->owner);   // locks the room row
            $this->assertBlocked(fn () => DB::connection('pgsql_b')->select('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$this->room->id]));
            DB::commit();
        });

        // after the first booking committed, the second (serialized on the same lock) gets the full-room answer
        $this->expectException(RuleViolation::class);
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s2, $this->input(), $this->owner));
    }

    public function test_receipt_numbers_are_serialized_per_branch(): void
    {
        $seq = app(NumberSequenceService::class);
        $zero = $this->as($this->branchA, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchA)));   // the counter row now exists (committed)
        $this->as($this->branchB, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchB)));
        $first = $this->as($this->branchA, fn () => DB::transaction(function () use ($seq) {
            $n = $seq->next('receipt', $this->branchA);
            $this->assertBlocked(fn () => DB::connection('pgsql_b')->select(
                "SELECT id FROM number_sequences WHERE branch_id = ? AND type = 'receipt' FOR UPDATE", [$this->branchA->id]));
            // another branch is not blocked
            DB::connection('pgsql_b')->select("SELECT id FROM number_sequences WHERE branch_id = ? AND type = 'receipt' FOR UPDATE", [$this->branchB->id]);

            return $n;
        }));
        $second = $this->as($this->branchA, fn () => DB::transaction(fn () => $seq->next('receipt', $this->branchA)));

        $this->assertStringEndsWith('000001', $zero);
        $this->assertStringEndsWith('000002', $first);
        $this->assertStringEndsWith('000003', $second);
    }
}
