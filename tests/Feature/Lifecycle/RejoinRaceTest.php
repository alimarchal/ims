<?php

namespace Tests\Feature\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Database\Sql;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

uses(RejoinRaceHelpers::class);

/** Two real database sessions (committed fixtures, see Billing/ConcurrencyTest): two people give the last seat to two students at once. */
beforeEach(function () {
    $this->first = DB::getDefaultConnection();
    config(['database.connections.second' => config("database.connections.{$this->first}")]);
    DB::connection('second')->statement(Sql::pick("SET lock_timeout = '400ms'", 'SET innodb_lock_wait_timeout = 1'));
});

afterEach(function () {
    DB::setDefaultConnection($this->first);
    DB::connection('second')->disconnect();
    RefreshDatabaseState::$migrated = false;
});

test('the second person waits for the first and then finds the seat taken', function () {
    DefaultRoles::sync();
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 1]);
    [$ali, $sara] = $this->as($this->branchA, function () {
        auth()->setUser($this->owner);

        return array_map(function (int $slot) {
            $e = app(ScheduleGenerator::class)->create($this->student(first: 'S'.$slot), $this->input(['slot_id' => $this->slots[$slot]->id]), $this->owner);
            app(LifecycleService::class)->apply($e, 'freeze', ['reason' => 'Travel'], $this->owner);

            return Enrollment::query()->findOrFail($e->id);
        }, [0, 1]);
    });
    $rejoin = fn (Enrollment $e) => app(LifecycleService::class)->apply($e, 'rejoin',
        ['reason' => 'Back', 'expected_status' => 'frozen', 'room_id' => $this->room->id, 'slot_ids' => [$this->slots[3]->id]], $this->owner);

    $this->as($this->branchA, function () use ($ali, $sara, $rejoin) {
        DB::beginTransaction();
        $rejoin($ali);                                  // first person: done, not yet committed

        DB::setDefaultConnection('second');            // second person, in another session
        try {
            $rejoin($sara);
            $this->fail('the second session should have waited on the room lock');
        } catch (QueryException $e) {
            // lock wait timeout
            expect((string) $e->errorInfo[Sql::isMySql() ? 1 : 0])->toBe(Sql::pick('55P03', '1205'))->and($e->getSql())->toContain(Sql::pick('"rooms"', '`rooms`'));
        } finally {
            DB::setDefaultConnection($this->first);
        }
        DB::commit();

        DB::setDefaultConnection('second');
        try {
            $rejoin($sara);
            $this->fail('the seat is taken');
        } catch (RuleViolation $v) {
            expect($v->reason)->toBe('seat_unavailable');
        } finally {
            DB::setDefaultConnection($this->first);
        }
    });
    expect(DB::table('enrollments')->whereIn('id', [$ali->id, $sara->id])->pluck('status', 'id')->all())->toEqual([$ali->id => 'active', $sara->id => 'frozen'])
        ->and(DB::table('enrollment_items')->where('enrollment_id', $sara->id)->distinct()->pluck('status')->all())->toBe(['paused']);
});

trait RejoinRaceHelpers
{
    private string $first;

    protected function refreshTestDatabase()
    {
        if (DB::getDatabaseName() === 'ims') {
            $this->markTestSkipped('Needs a test database: the fixtures are committed.');
        }
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        }
        RefreshDatabaseState::$migrated = false;   // committed rows below: force a clean rebuild for whoever runs next
    }
}
