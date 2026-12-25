<?php

namespace Tests\Feature\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Services\Catalog\RoomRules;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;

uses(ChosenHoursTestHelpers::class);

test('hours with a gap are stored, shown and take seats only where they are', function () {
    $items = $this->enrol([0, 3], 'Gap');   // 09:00 and 12:00
    $this->assertSame([$this->slots[0]->id, $this->slots[3]->id], $items[0]->slot_ids);
    $this->assertSame($this->slots[0]->id, $items[0]->slot_id);
    $this->assertSame(2, $items[0]->slot_count);

    $this->as($this->branchA, function () use ($items) {
        $this->assertSame('09:00-10:00, 12:00-13:00', app(ItemSlots::class)->label($this->branchA->id, $items[0]));
        $map = collect(app(CapacityService::class)->seatMap($this->branchA->id, '2027-03-01', '2027-03-02', 2))->firstWhere('room_id', $this->room->id);
        $this->assertSame([1, 2, 2, 1, 2], array_slice(array_column($map['slots'], 'free'), 0, 5), 'each cell is about its own hour');
    });
});

test('consecutive hours are stored as a list too', function () {
    $items = $this->enrol([1, 2], 'Row');
    $this->assertSame([$this->slots[1]->id, $this->slots[2]->id], $items[0]->slot_ids);
    $this->assertSame([$this->slots[1]->id, 2], [$items[0]->slot_id, $items[0]->slot_count]);
});

test('the number of hours must match the pace and belong to the branch', function () {
    $foreign = DB::table('time_slots')->where('branch_id', $this->branchB->id)->value('id');
    foreach ([[[$this->slots[0]->id], 'slot_count_invalid'], [[$this->slots[0]->id, $this->slots[1]->id, $this->slots[2]->id], 'slot_count_invalid'],
        [[$this->slots[0]->id, $foreign], 'slot_invalid'], [[$this->slots[0]->id, $this->slots[0]->id], 'slot_invalid']] as [$ids, $reason]) {
        try {
            $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->input(['pace_plan_id' => $this->fast->id, 'slot_ids' => $ids])));
            $this->fail($reason.' expected');
        } catch (RuleViolation $e) {
            $this->assertSame($reason, $e->reason);
        }
    }
});

test('a full hour in the gap does not block, a full chosen hour does', function () {
    $this->enrol([1, 2], 'A');
    $this->enrol([1, 2], 'B');          // 10:00 and 11:00 are full now (capacity 2)
    $this->enrol([0, 3], 'C');          // around them is fine
    try {
        $this->enrol([0, 2], 'D');
        $this->fail('11:00 is full');
    } catch (RuleViolation $e) {
        $this->assertSame('seat_unavailable', $e->reason);
    }
});

test('a student may use the gap for another programme but not the chosen hours', function () {
    $s = $this->student(null, 'Busy');
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->hours([0, 3]), $this->owner));
    $clash = fn (int $slot) => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)
        ->preview($this->input(['slot_id' => $this->slots[$slot]->id, 'student_id' => $s->id]))->clash);
    $this->assertNull($clash(1));
    $this->assertSame('12:00-13:00', $clash(3)['time']);
});

test('a course with shorter own hours takes the first chosen ones and a longer one goes on after the last', function () {
    DB::table('courses')->where('code', 'T1')->update(['hours_per_day' => 1, 'duration_value' => 3, 'duration_unit' => 'days']);
    DB::table('courses')->where('code', 'T2')->update(['hours_per_day' => 3, 'duration_value' => 3, 'duration_unit' => 'days']);
    $plan = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->hours([0, 3])))->toArray();
    $this->assertSame('09:00-10:00', $plan['items'][0]['time']);
    $this->assertSame('09:00-10:00, 12:00-14:00', $plan['items'][1]['time']);
});

test('parallel courses share the chosen hours in order', function () {
    DB::table('programs')->where('id', $this->program->id)->update(['course_mode' => 'parallel']);
    $plan = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->hours([0, 3])))->toArray();
    $this->assertSame(['09:00-10:00', '12:00-13:00'], array_column($plan['items'], 'time'));
});

test('a course the chosen room does not suit is placed elsewhere at the same hours', function () {
    DB::table('courses')->where('code', 'T2')->update(['room_kind' => 'classroom']);
    $items = $this->enrol([0, 3], 'Mixed');
    $classroom = $this->as($this->branchA, fn () => Room::query()->where('kind', 'classroom')->firstOrFail());
    $this->assertSame([$this->room->id, $classroom->id], $items->pluck('room_id')->all());
    $this->assertSame($items[0]->slot_ids, $items[1]->slot_ids);

    // no such room left: refused with the reason
    DB::table('rooms')->where('id', $classroom->id)->update(['is_active' => false]);
    try {
        $this->enrol([0, 3], 'Nowhere');
        $this->fail('no classroom is left');
    } catch (RuleViolation $e) {
        $this->assertSame('room_kind_mismatch', $e->reason);
    }
});

test('lab and computer lab are the same and design software runs in both', function () {
    DB::table('courses')->where('code', 'T1')->update(['room_kind' => 'computer_lab']);
    DB::table('courses')->where('code', 'T2')->update(['room_kind' => 'design_lab']);
    $this->assertSame([$this->room->id], $this->enrol([0, 1], 'Diploma')->pluck('room_id')->unique()->values()->all());

    $this->as($this->branchA, function () {
        app(RoomRules::class)->replace(['design' => ['computer_lab']]);
        $this->assertTrue(app(RoomRules::class)->allows('design', 'lab'));
        $this->assertFalse(app(RoomRules::class)->allows('design', 'design_lab'));
    });
});

test('the seat map says why a room is unsuitable before anyone taps it', function () {
    DB::table('courses')->whereIn('code', ['T1', 'T2'])->update(['room_kind' => 'computer_lab']);
    $res = $this->actingAs($this->cashier())->getJson('/enrollments/seats?'.http_build_query(['program_id' => $this->program->id,
        'pace_plan_id' => $this->fast->id, 'joining_date' => '2027-03-01']))->assertOk()->assertJsonPath('slot_count', 2);
    $rooms = collect($res->json('rooms'))->keyBy('room');
    $this->assertTrue($rooms['Lab 1']['suitable']);
    $this->assertFalse($rooms['Room 1']['suitable']);
    $this->assertSame(['room_kind_mismatch', ['computer_lab']], [$rooms['Room 1']['reason'], $rooms['Room 1']['needs']]);
});

test('booked hours never move when slots of the branch change', function () {
    $item = $this->enrol([0, 1], 'Fixed')[0];
    $free = fn () => $this->as($this->branchA, fn () => collect(app(CapacityService::class)->seatMap($this->branchA->id, '2027-03-01', '2027-03-02'))
        ->firstWhere('room_id', $this->room->id)['slots']);
    $label = fn () => $this->as($this->branchA, fn () => app(ItemSlots::class)->label($this->branchA->id, $item));

    // behind the guard's back: the first hour is off, the 10:00 seat stays taken
    DB::table('time_slots')->where('id', $this->slots[0]->id)->update(['is_active' => false]);
    $this->assertSame(1, collect($free())->firstWhere('slot_id', $this->slots[1]->id)['free']);
    $this->assertSame('09:00-11:00', $label());
    // the second one off as well: 11:00 is not taken instead
    DB::table('time_slots')->where('id', $this->slots[1]->id)->update(['is_active' => false]);
    $this->assertSame(2, collect($free())->firstWhere('slot_id', $this->slots[2]->id)['free']);
    $this->assertSame('09:00-11:00', $label());
});

test('the migration writes down the hours of older runs', function () {
    if (Sql::isMySql()) {
        $this->markTestSkipped('An old PostgreSQL migration: MySQL databases start with the finished tables.');
    }
    $item = $this->enrol([1, 2], 'Old')[0];
    $late = $this->enrol([3, 4], 'Late')[0];
    $last = end($this->slots);
    DB::table('enrollment_items')->where('id', $item->id)->update(['slot_ids' => null]);
    DB::table('enrollment_items')->where('id', $late->id)->update(['slot_ids' => null, 'slot_id' => $last->id]);   // one hour left in the day
    DB::table('time_slots')->where('id', $this->slots[2]->id)->update(['is_active' => false]);

    (require database_path('migrations/2027_04_05_000001_store_slot_ids_of_every_run.php'))->up();
    $this->assertSame([$this->slots[1]->id, $this->slots[3]->id], $item->fresh()->slot_ids, 'as the program resolved it');
    $this->assertSame([[$last->id], 1], [$late->fresh()->slot_ids, $late->fresh()->slot_count]);
});

test('a slot with planned or running classes cannot be switched off or re-timed', function () {
    $this->enrol([0, 1], 'Busy');     // two course runs
    $admin = $this->cashier('head_office_admin');
    $slot = $this->slots[1];
    $data = ['label' => $slot->label, 'starts_at' => '10:00', 'ends_at' => '11:00'];

    $this->actingAs($admin)->patch("/academics/slots/{$slot->id}/status", ['is_active' => false])
        ->assertSessionHas('rule.reason', 'slot_in_use')->assertSessionHas('rule.message', fn ($m) => str_starts_with($m, '2 planned or running'));
    $this->actingAs($admin)->put("/academics/slots/{$slot->id}", ['ends_at' => '10:45'] + $data)->assertSessionHas('rule.reason', 'slot_in_use');
    $this->actingAs($admin)->put("/academics/slots/{$slot->id}", ['is_active' => false] + $data)->assertSessionHas('rule.reason', 'slot_in_use');
    $this->assertSame(['10:00:00', '11:00:00', true], array_values(TimeSlot::withoutGlobalScopes()->findOrFail($slot->id)->only(['starts_at', 'ends_at', 'is_active'])));

    // another name is fine, and so is a slot nobody uses
    $this->actingAs($admin)->put("/academics/slots/{$slot->id}", ['label' => 'Second hour'] + $data)->assertSessionHas('success');
    $this->actingAs($admin)->patch("/academics/slots/{$this->slots[5]->id}/status", ['is_active' => false])->assertSessionHas('success');
    // finished classes do not hold it
    DB::table('enrollment_items')->update(['status' => 'done']);
    $this->actingAs($admin)->patch("/academics/slots/{$slot->id}/status", ['is_active' => false, 'x' => 1])->assertSessionHas('success');
});

test('consecutive hours follow the clock, not the sort number', function () {
    DB::table('time_slots')->where('branch_id', $this->branchA->id)->update(['sort' => 0]);
    DB::table('time_slots')->where('id', $this->slots[0]->id)->update(['sort' => 90]);
    $this->as($this->branchA, fn () => $this->assertSame([$this->slots[0]->id, $this->slots[1]->id],
        app(CapacityService::class)->coveredSlotIds($this->branchA->id, $this->slots[0]->id, 2)));
});

trait ChosenHoursTestHelpers
{
    /** @param list<int> $index positions of the chosen slots (0 = 09:00) */
    private function hours(array $index): array
    {
        $ids = array_map(fn (int $i) => $this->slots[$i]->id, $index);

        return $this->input(['pace_plan_id' => $this->fast->id, 'slot_id' => $ids[0], 'slot_ids' => $ids]);
    }

    /** @param list<int> $index */
    private function enrol(array $index, string $name)
    {
        return $this->as($this->branchA, function () use ($index, $name) {
            $e = app(ScheduleGenerator::class)->create($this->student(null, $name), $this->hours($index), $this->owner);

            return EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get();
        });
    }
}
