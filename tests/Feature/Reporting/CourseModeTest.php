<?php

use App\Exceptions\RuleViolation;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\PacePlan;
use App\Models\Billing\Invoice;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 | Programme course mode. Default SEQUENTIAL: one course at a time in the student's slot, the next course the working day after;
 | the pace only changes how long each course takes (Regular 1 h, Fast track 2 h = half the days, Crash 4 h = a quarter).
 | PARALLEL (programme setting): every course from the joining day, the pace's daily slots split between them.
 | TST: two courses of 4 contact hours; "today" Monday 2027-03-01; Sunday is the weekly off day.
 */

uses(CourseModeHelpers::class);

test('default is sequential: one course after the other in the same slot, for every pace', function () {
    expect($this->program->fresh()->courseMode())->toBe('sequential');

    $regular = $this->plan();
    expect([$regular[0]['starts_on'], $regular[0]['ends_on']])->toBe(['2027-03-01', '2027-03-04'])
        ->and([$regular[1]['starts_on'], $regular[1]['ends_on']])->toBe(['2027-03-05', '2027-03-09']) // skips Sunday 7 March
        ->and($regular[1]['slot_id'])->toBe($regular[0]['slot_id'])
        ->and($regular[0]['slot_count'])->toBe(1);

    // Fast track: 2 hours a day in two consecutive slots, each course in half the days, still one after the other
    $fast = $this->plan(['pace_plan_id' => $this->fast->id]);
    expect([$fast[0]['starts_on'], $fast[0]['ends_on']])->toBe(['2027-03-01', '2027-03-02'])
        ->and([$fast[1]['starts_on'], $fast[1]['ends_on']])->toBe(['2027-03-03', '2027-03-04'])
        ->and($fast[0]['slot_count'])->toBe(2)->and($fast[1]['slot_count'])->toBe(2)
        ->and($fast[1]['slot_id'])->toBe($fast[0]['slot_id']);

    // Crash: 4 hours a day, each 4-hour course takes one day
    $crash = $this->as($this->branchA, fn () => PacePlan::query()->where('code', 'crash')->firstOrFail());
    $c = $this->plan(['pace_plan_id' => $crash->id]);
    expect([$c[0]['starts_on'], $c[0]['ends_on'], $c[1]['starts_on'], $c[1]['ends_on']])->toBe(['2027-03-01', '2027-03-01', '2027-03-02', '2027-03-02'])
        ->and($c[0]['slot_count'])->toBe(4);
});

test('sequential plan skips holidays and bills each course on the day it starts', function () {
    $this->as($this->branchA, fn () => DB::table('holidays')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'date' => '2027-03-02', 'name' => 'Test holiday', 'kind' => 'custom', 'is_closed' => true]));
    $student = $this->student();
    $e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($student, $this->input(), $this->owner));

    $items = $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get());
    expect($items[0]->ends_on->toDateString())->toBe('2027-03-05') // 1, 3, 4, 5 March
        ->and($items[1]->starts_on->toDateString())->toBe('2027-03-06');

    $tuition = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $e->id)
        ->whereHas('lines', fn ($q) => $q->whereNotNull('enrollment_item_id'))->orderBy('due_date')->pluck('due_date')->map->toDateString()->all());
    expect($tuition)->toBe(['2027-03-01', '2027-03-06']);
});

test('parallel programmes split the daily slots and start every course on the joining day', function () {
    $this->parallel();
    $items = $this->plan(['pace_plan_id' => $this->fast->id]);

    expect($items[0]['starts_on'])->toBe('2027-03-01')->and($items[1]['starts_on'])->toBe('2027-03-01')
        ->and($items[0]['slot_id'])->toBe($this->slots[0]->id)->and($items[1]['slot_id'])->toBe($this->slots[1]->id)
        ->and($items[0]['slot_count'])->toBe(1)->and($items[0]['ends_on'])->toBe('2027-03-04');

    // the student does not clash with themself: hour 1 course A, hour 2 course B
    $e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(), $this->input(['pace_plan_id' => $this->fast->id]), $this->owner));
    expect($this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $e->id)->distinct()->count('slot_id')))->toBe(2);
});

test('parallel needs at least one hour per course', function () {
    $this->parallel();

    expect(fn () => $this->plan())->toThrow(RuleViolation::class);
});

test('the programme form saves the course mode', function () {
    $form = ['code' => 'TST', 'name' => 'Test Program', 'kind' => 'certificate'];
    $this->actingAs($this->owner)->put("/academics/programs/{$this->program->id}", $form + ['course_mode' => 'parallel'])->assertSessionHasNoErrors();
    expect($this->program->fresh()->courseMode())->toBe('parallel');

    $this->actingAs($this->owner)->put("/academics/programs/{$this->program->id}", $form + ['course_mode' => 'bogus'])->assertSessionHasErrors('course_mode');
    expect($this->program->fresh()->courseMode())->toBe('parallel');
});

trait CourseModeHelpers
{
    private function plan(array $extra = []): array
    {
        return $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->input($extra)))->items;
    }

    private function parallel(): void
    {
        $this->as($this->branchA, fn () => $this->program->forceFill(['course_mode' => 'parallel'])->save());
    }
}
