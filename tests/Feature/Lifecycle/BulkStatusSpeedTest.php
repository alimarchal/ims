<?php

namespace Tests\Feature\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Student\Student;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(BulkStatusSpeedHelpers::class);

/** "Change status" for a full selection: the preview asks the database a fixed number of questions and says the same as the single one. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->manager = $this->cashier('branch_manager');
});

test('the number of queries does not grow with the number of students', function () {
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 500]);
    $few = $this->many(3);
    $all = [...$few, ...$this->many(27)];

    foreach (['freeze', 'inactive', 'drop', 'complete', 'rejoin'] as $action) {
        if ($action === 'rejoin') {
            $this->actingAs($this->manager)->postJson('/lifecycle/students/apply', ['student_ids' => $all, 'action' => 'freeze', 'reason' => 'Break'])->assertOk()->assertJson(['done' => 30]);
        }
        $this->queries($few, $action);   // permissions and settings are cached from here on
        $small = $this->queries($few, $action);
        $large = $this->queries($all, $action);
        expect($large)->toBeLessThanOrEqual($small + 2, "{$action}: {$small} queries for 3 students, {$large} for 30")->toBeLessThan(60);
    }
});

test('many at once gives exactly the amounts and refusals of the single preview', function () {
    $book = fn (string $name, array $extra = []) => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(first: $name), $this->input($extra), $this->owner));
    $slot = fn (int $i) => ['slot_id' => $this->slots[$i]->id];
    $list = ['fits' => $book('Fits', $slot(2)), 'full' => $book('Full'), 'clash' => $book('Clash', $slot(4)), 'half' => $book('Half', $slot(5)),
        'gap' => $book('Gap', ['pace_plan_id' => $this->fast->id, 'slot_ids' => [$this->slots[6]->id, $this->slots[8]->id]] + $slot(6)), 'noseat' => $book('NoSeat', ['room_id' => null, 'slot_id' => null])];
    // a fee paid in part, then the first course done
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect(Student::query()->findOrFail($list['half']->student_id), ['amount' => '700', 'method' => 'cash'], $this->owner));
    DB::table('enrollment_items')->where('enrollment_id', $list['half']->id)->where('sequence', 1)->update(['status' => 'done']);

    $this->same($list, ['freeze', 'inactive', 'drop', 'complete']);

    foreach ($list as $e) {
        $this->as($this->branchA, function () use ($e) {
            auth()->setUser($this->owner);
            app(LifecycleService::class)->apply($e, 'freeze', ['reason' => 'Break'], $this->owner);
        });
    }
    $book('Bilal');
    $book('Chand');
    $student = $list['clash']->student_id;
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create(Student::query()->findOrFail($student),
        $this->input($slot(4) + ['program_id' => $this->second(), 'room_id' => DB::table('rooms')->where('name', 'Lab 2')->where('branch_id', $this->branchA->id)->value('id')]), $this->owner));
    CarbonImmutable::setTestNow('2027-03-03 10:00:00');
    Carbon::setTestNow('2027-03-03 10:00:00');

    $blocked = $this->same($list, ['rejoin', 'drop'], '2027-03-03');
    expect($blocked)->toBe(['fits' => null, 'full' => 'seat_unavailable', 'clash' => 'student_time_clash', 'half' => 'shift_overlaps', 'gap' => null, 'noseat' => null]);
    $this->same($list, ['rejoin'], '2027-04-20');
    $this->same($list, ['rejoin'], '2026-01-01');   // a refused date
});

trait BulkStatusSpeedHelpers
{
    private $manager;

    /** A second programme with the same courses and fees: one student may attend both. */
    private function second(): string
    {
        $id = (string) Str::uuid7();
        DB::table('programs')->insert(['id' => $id, 'code' => 'TS2', 'name' => 'Second Program'] + (array) DB::table('programs')->where('id', $this->program->id)->first());
        foreach (['program_courses', 'fee_rates'] as $table) {
            foreach (DB::table($table)->where('program_id', $this->program->id)->get() as $row) {
                DB::table($table)->insert(['id' => (string) Str::uuid7(), 'program_id' => $id] + (array) $row);
            }
        }

        return $id;
    }

    /** @return list<string> */
    private function many(int $n): array
    {
        return $this->as($this->branchA, fn () => array_map(function (int $i) {
            $s = $this->student(first: 'S'.$i);
            app(ScheduleGenerator::class)->create($s, $this->input(['slot_id' => $this->slots[$i % 8]->id]), $this->owner);

            return $s->id;
        }, range(1, $n)));
    }

    private function queries(array $ids, string $action): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->manager)->postJson('/lifecycle/students/preview', ['student_ids' => $ids, 'action' => $action])->assertOk()
            ->assertJsonCount(count($ids), 'result.ready');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** @param array<string, Enrollment> $list @param list<string> $actions @return array<string, ?string> refusals of a re-join */
    private function same(array $list, array $actions, ?string $date = null): array
    {
        $reasons = [];
        $this->as($this->branchA, function () use ($list, $actions, $date, &$reasons) {
            $svc = app(LifecycleService::class);
            $fresh = collect($list)->map(fn ($e) => Enrollment::query()->findOrFail($e->id));
            foreach ($actions as $action) {
                $in = ['effective_on' => $action === 'rejoin' ? $date : null];
                foreach ([$this->owner, $this->manager, $this->cashier()] as $user) {
                    $many = $svc->previewMany($fresh->values(), $action, $in, $user);
                    foreach ($fresh as $name => $e) {
                        try {
                            $one = $svc->preview($e, $action, $in, $user);
                        } catch (RuleViolation $v) {
                            $one = ['invoices' => [], 'seats_released' => 0, 'blocked' => ['reason' => $v->reason, 'message' => $v->getMessage()]];
                        }
                        $got = $many[$e->id];
                        expect($got['invoices'])->toBe($one['invoices'], "{$name} {$action}")
                            ->and($got['seats_released'])->toBe($one['seats_released'])
                            ->and($got['blocked']['reason'] ?? null)->toBe($one['blocked']['reason'] ?? null, "{$name} {$action}");
                        if ($got['blocked'] !== null) {
                            expect($one['blocked']['message'])->toStartWith($got['blocked']['message']);
                        }
                        if ($action === 'rejoin') {
                            $reasons[$name] = $got['blocked']['reason'] ?? null;
                        }
                    }
                }
            }
        });

        return $reasons;
    }
}
