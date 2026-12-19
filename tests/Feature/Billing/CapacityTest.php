<?php

namespace Tests\Feature\Billing;

use App\Enums\RoomKind;
use App\Exceptions\RuleViolation;
use App\Models\Academic\EnrollmentItem;
use App\Services\Catalog\RoomRules;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;

uses(CapacityTestHelpers::class);

test('a full room and slot is refused with a suggestion', function () {
    $this->enrol([], 'One');
    $this->enrol([], 'Two');   // capacity 2

    $free = $this->as($this->branchA, fn () => app(CapacityService::class)->freeSeats($this->room->id, $this->slots[0]->id, '2027-03-01', '2027-03-09'));
    $this->assertSame(0, $free);

    try {
        $this->enrol([], 'Three');
        $this->fail('the third student must be refused');
    } catch (RuleViolation $e) {
        $this->assertSame('seat_unavailable', $e->reason);
        $this->assertSame('slot', $e->context['suggestion']['kind']);
        $this->assertSame($this->slots[1]->id, $e->context['suggestion']['slot_id'], 'nearest free slot of the same room');
        $this->assertStringContainsString('full', $e->getMessage());
    }
    $this->assertSame(4, $this->as($this->branchA, fn () => EnrollmentItem::query()->count()), 'nothing of the refused enrolment was written');

    // the preview tells the same story without throwing
    $plan = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->input()))->toArray();
    $this->assertTrue($plan['full']);
    $this->assertSame(0, $plan['items'][0]['free_seats']);
});

test('category room rules are enforced when booking', function () {
    $this->as($this->branchA, function () {
        $category = (string) DB::table('courses')->where('code', 'T1')->value('category');
        $other = collect(RoomKind::cases())->map->value->first(fn ($k) => $k !== $this->room->kind->value);
        app(RoomRules::class)->replace([$category => [$other]]);
    });

    try {
        $this->enrol([], 'Ruled');
        $this->fail('a room kind the category does not allow must be refused');
    } catch (RuleViolation $e) {
        $this->assertSame('room_kind_not_allowed', $e->reason);
    }
    $this->assertSame(0, $this->as($this->branchA, fn () => EnrollmentItem::query()->count()));

    // allowing the room's kind (or removing the rule) books normally
    $this->as($this->branchA, fn () => app(RoomRules::class)->replace([]));
    $this->enrol([], 'Free');
    $this->assertSame(2, $this->as($this->branchA, fn () => EnrollmentItem::query()->count()));
});

test('seats free again after the runs end and peaks are counted per day', function () {
    $this->enrol([], 'One');
    $this->enrol([], 'Two');
    // from 10 March both runs are over: the room is free again
    $this->enrol(['joining_date' => '2027-03-10'], 'Three');
    $this->assertSame(1, $this->as($this->branchA, fn () => app(CapacityService::class)->freeSeats($this->room->id, $this->slots[0]->id, '2027-03-10', '2027-03-20')));
});

test('a fast track run occupies its second slot too', function () {
    $this->enrol(['pace_plan_id' => $this->fast->id], 'Fast1');
    $this->enrol(['pace_plan_id' => $this->fast->id], 'Fast2');

    $svc = app(CapacityService::class);
    $this->assertSame(0, $this->as($this->branchA, fn () => $svc->freeSeats($this->room->id, $this->slots[1]->id, '2027-03-01', '2027-03-04')), '10:00 slot is taken by the 2-hour runs');
    $this->assertSame(2, $this->as($this->branchA, fn () => $svc->freeSeats($this->room->id, $this->slots[2]->id, '2027-03-01', '2027-03-04')));

    $map = $this->as($this->branchA, fn () => $svc->seatMap($this->branchA->id, '2027-03-01', '2027-03-04', 2));
    $lab1 = collect($map)->firstWhere('room_id', $this->room->id);
    $this->assertFalse($lab1['slots'][0]['bookable']);
    $this->assertFalse($lab1['slots'][1]['bookable'], 'a 2-slot run from 10:00 would overlap 10:00');
    $this->assertTrue($lab1['slots'][2]['bookable']);
    $this->assertFalse(end($lab1['slots'])['bookable'], 'the last slot of the day cannot host a 2-slot run');
});

trait CapacityTestHelpers
{
    private function enrol(array $extra = [], string $name = 'S'): void
    {
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(null, $name), $this->input($extra), $this->owner));
    }
}
