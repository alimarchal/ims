<?php

namespace Tests\Feature\Lifecycle;

use App\Models\Academic\Enrollment;
use App\Models\Academic\Room;
use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Database\Sql;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RejoinSeatHelpers::class);

/** Re-join when the old seat is gone: another hour or room, with the rules of an enrolment and the old fees. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->manager = $this->cashier('branch_manager');
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 1]);
});

test('the preview offers seats, a chosen hour gives new dates and the fees stay', function () {
    [$ali, $e] = $this->away('Ali');
    $this->book('Bilal');
    $fees = fn () => DB::table('invoices')->where('enrollment_id', $e->id)->orderBy('id')->pluck('total', 'id')->all();
    $before = $fees();

    $r = $this->preview($ali)->json('result');
    expect($r['ready'])->toBe([])->and($r['rejoin']['blocked']['reason'])->toBe('seat_unavailable')
        ->and($r['rejoin']['seats']['slot_count'])->toBe(1)
        ->and($r['rejoin']['seats']['current'])->toBe(['room_id' => $this->room->id, 'slot_ids' => [$this->slots[0]->id]]);
    $room = collect($r['rejoin']['seats']['rooms'])->firstWhere('room_id', $this->room->id);
    expect(array_column(array_slice($room['slots'], 0, 2), 'free'))->toBe([0, 1])->and($room['suitable'])->toBeTrue();

    $seat = ['room_id' => $this->room->id, 'slot_ids' => [$this->slots[3]->id]];
    $r = $this->preview($ali, $seat)->json('result');
    expect($r['ready'])->toBe([$ali->id])->and($r['rejoin']['blocked'])->toBeNull()->and($r['rejoin']['rebooked'])->toHaveCount(2)
        ->and($r['rejoin']['rebooked'][0]['time'])->toStartWith(substr((string) $this->slots[3]->starts_at, 0, 5));
    expect($this->items($e)->pluck('slot_id')->unique()->all())->toBe([$this->slots[0]->id], 'a preview writes nothing');

    $this->change($ali, $seat)->assertOk()->assertJson(['done' => 1]);
    $items = $this->items($e);
    expect($items->pluck('slot_id')->unique()->all())->toBe([$this->slots[3]->id])
        ->and($items->map(fn ($i) => json_decode($i->slot_ids, true))->unique()->values()->all())->toBe([[$this->slots[3]->id]])
        ->and($items->pluck('starts_on')->all())->toBe(array_column($r['rejoin']['rebooked'], 'starts_on'))
        ->and($fees())->toBe($before);
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e->id)->where('event', 'rejoined')->value('meta'))->toContain('new_seat');
});

test('the pace decides the number of hours, with a gap if need be, and another room may be chosen', function () {
    [$ali, $e] = $this->away('Ali', ['pace_plan_id' => $this->fast->id]);
    $lab2 = Room::allBranches()->where('branch_id', $this->branchA->id)->where('name', 'Lab 2')->firstOrFail();
    $one = ['room_id' => $lab2->id, 'slot_ids' => [$this->slots[1]->id]];
    expect($this->preview($ali, $one)->json('result.rejoin.blocked.reason'))->toBe('slot_count_invalid');

    $two = ['room_id' => $lab2->id, 'slot_ids' => [$this->slots[4]->id, $this->slots[1]->id]];
    $this->actingAs($this->manager)->postJson("/lifecycle/enrollments/{$e->id}/rejoin", $two + ['reason' => 'Back', 'expected_status' => 'frozen'])->assertOk();
    foreach ($this->items($e) as $i) {
        expect([$i->room_id, $i->slot_count, json_decode($i->slot_ids, true)])->toBe([$lab2->id, 2, [$this->slots[1]->id, $this->slots[4]->id]]);
    }
});

test('the server refuses a wrong room, hour, clash or a busy teacher and changes nothing', function () {
    [$ali, $e] = $this->away('Ali');
    $lab2 = DB::table('rooms')->where('branch_id', $this->branchA->id)->where('name', 'Lab 2')->value('id');
    $elsewhere = (string) Str::uuid7();
    DB::table('rooms')->insert(['id' => $elsewhere, 'branch_id' => $this->branchB->id, 'name' => 'Other branch'] + (array) DB::table('rooms')->where('id', $lab2)->first());
    $reason = fn (array $seat) => $this->preview($ali, $seat)->json('result.rejoin.blocked.reason');
    $at = fn (string $room, int $slot) => ['room_id' => $room, 'slot_ids' => [$this->slots[$slot]->id]];

    expect($reason($at($elsewhere, 1)))->toBe('room_invalid');
    DB::table('rooms')->where('id', $lab2)->update(['is_active' => false]);
    expect($reason($at($lab2, 1)))->toBe('room_invalid');
    DB::table('rooms')->where('id', $lab2)->update(['is_active' => true]);
    expect($reason(['room_id' => $this->room->id, 'slot_ids' => [(string) Str::uuid7()]]))->toBe('slot_invalid');

    // room rule: both courses need a computer lab
    $class = DB::table('rooms')->where('branch_id', $this->branchA->id)->where('kind', 'classroom')->value('id');
    DB::table('courses')->whereIn('code', ['T1', 'T2'])->update(['room_kind' => 'computer_lab']);
    expect($reason($at($class, 1)))->toBe('room_kind_mismatch');
    DB::table('courses')->whereIn('code', ['T1', 'T2'])->update(['room_kind' => null]);

    // someone sits there
    $this->book('Bilal', ['slot_id' => $this->slots[2]->id]);
    expect($reason($at($this->room->id, 2)))->toBe('seat_unavailable');

    // the student's own other class
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($ali, $this->input(['program_id' => $this->second(), 'room_id' => $lab2, 'slot_id' => $this->slots[5]->id]), $this->owner));
    expect($reason($at($this->room->id, 5)))->toBe('student_time_clash');

    // the teacher teaches in another room at that hour; the same class or another hour is fine
    $teacher = $this->cashier('teacher');
    DB::table('enrollment_items')->where('enrollment_id', $e->id)->update(['teacher_id' => $teacher->id]);
    $other = $this->book('Chand', ['room_id' => $lab2, 'slot_id' => $this->slots[6]->id]);
    DB::table('enrollment_items')->where('enrollment_id', $other->id)->update(['teacher_id' => $teacher->id]);
    expect($reason($at($this->room->id, 6)))->toBe('teacher_time_clash')
        ->and($reason($at($lab2, 6)))->toBeNull()->and($reason($at($this->room->id, 7)))->toBeNull();

    $this->actingAs($this->manager)->postJson("/lifecycle/enrollments/{$e->id}/rejoin", $at($this->room->id, 6) + ['reason' => 'Back', 'expected_status' => 'frozen'])
        ->assertStatus(422)->assertJsonPath('reason', 'teacher_time_clash');
    expect($this->items($e)->pluck('status')->unique()->all())->toBe(['paused'])->and($this->items($e)->pluck('slot_id')->unique()->all())->toBe([$this->slots[0]->id]);
});

test('a seat belongs to one re-join: refused for other actions and for many, where full rooms are skipped with the reason', function () {
    [$ali, $e] = $this->away('Ali');
    [$sara] = $this->away('Sara', ['slot_id' => $this->slots[1]->id]);
    $this->book('Bilal');
    $seat = ['room_id' => $this->room->id, 'slot_ids' => [$this->slots[3]->id]];
    $this->change($ali, $seat + ['action' => 'drop'])->assertStatus(422)->assertJsonValidationErrors('room_id');
    $this->change($ali, $seat + ['student_ids' => [$ali->id, $sara->id]])->assertStatus(422)->assertJsonValidationErrors('room_id');
    $this->actingAs($this->manager)->postJson("/lifecycle/enrollments/{$e->id}/drop", $seat + ['reason' => 'Left', 'expected_status' => 'frozen'])->assertStatus(422)->assertJsonValidationErrors('room_id');

    $r = $this->preview($ali, ['student_ids' => [$ali->id, $sara->id]])->json('result');
    expect($r['ready'])->toBe([$sara->id])->and($r['skipped'][0]['id'])->toBe($ali->id)->and($r['skipped'][0]['reason'])->toBe('seat_unavailable');
});

test('the last seat goes to the first of two, and rooms are locked before seats are counted', function () {
    [$ali, $a] = $this->away('Ali');
    [$sara, $s] = $this->away('Sara', ['slot_id' => $this->slots[1]->id]);
    $seat = ['room_id' => $this->room->id, 'slot_ids' => [$this->slots[3]->id]];
    expect($this->preview($ali, $seat)->json('result.ready'))->toBe([$ali->id])->and($this->preview($sara, $seat)->json('result.ready'))->toBe([$sara->id]);

    $sql = [];
    DB::listen(function ($q) use (&$sql) {
        $sql[] = $q->sql;
    });
    $this->change($ali, $seat)->assertOk()->assertJson(['done' => 1]);
    $lock = array_key_first(array_filter($sql, fn ($q) => str_contains($q, Sql::pick('from "rooms"', 'from `rooms`')) && str_contains($q, 'for update')));
    $count = array_key_first(array_filter($sql, fn ($q) => str_contains($q, Sql::pick('daterange', 'ends_on >= ? AND starts_on <= ?'))));
    expect($lock)->not->toBeNull()->and($lock)->toBeLessThan($count);

    $this->change($sara, $seat)->assertOk()->assertJson(['done' => 0, 'skipped' => 1])->assertJsonPath('rows.0.reason', 'seat_unavailable');
    expect($this->items($s)->pluck('status')->unique()->all())->toBe(['paused'])->and($this->items($a)->pluck('status')->all())->toContain('running');
});

trait RejoinSeatHelpers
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

    private function book(string $first, array $extra = []): Enrollment
    {
        return $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(first: $first), $this->input($extra), $this->owner));
    }

    /** A frozen student. @return array{0: Student, 1: Enrollment} */
    private function away(string $first, array $extra = []): array
    {
        $e = $this->book($first, $extra);
        $this->as($this->branchA, function () use ($e) {
            auth()->setUser($this->owner);
            app(LifecycleService::class)->apply($e, 'freeze', ['reason' => 'Travel'], $this->owner);
        });

        return [$this->as($this->branchA, fn () => Student::query()->findOrFail($e->student_id)), $e];
    }

    private function preview(Student $s, array $in = [])
    {
        return $this->actingAs($this->manager)->postJson('/lifecycle/students/preview', $in + ['student_ids' => [$s->id], 'action' => 'rejoin'])->assertOk();
    }

    private function change(Student $s, array $in = [])
    {
        return $this->actingAs($this->manager)->withHeader('X-Idempotency-Key', Str::random(24))
            ->postJson('/lifecycle/students/apply', $in + ['student_ids' => [$s->id], 'action' => 'rejoin', 'reason' => 'Back again']);
    }

    private function items(Enrollment $e)
    {
        return DB::table('enrollment_items')->where('enrollment_id', $e->id)->orderBy('sequence')->get();
    }
}
