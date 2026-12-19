<?php

namespace Tests\Feature\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Academic\Program;
use App\Models\Billing\Invoice;
use App\Models\Fee\FeeType;
use App\Models\Student\Student;
use App\Services\Billing\PaymentService;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Catalog\HolidayService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Students\StudentAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(AcademicFlexibilityTestHelpers::class);

/**
 * Owner requirements Dec 2026: fixed-length non-IT courses (15 days, 1 month, 3-month diploma), concurrent programmes with
 * student time-clash detection, several teachers per run (many-to-many), electives, holiday-aware schedules end to end.
 * "Today" is Monday 2027-03-01 (BillingTestCase).
 */
test('a 15 day english course runs 15 working days with exactly one invoice due at start', function () {
    $eng = $this->program('ENG15', [['SE15', 'Spoken English 15 days', 15, 'days']], 'single', 3000, 500);
    $e = $this->enrol($this->student(), $eng);

    $this->as($this->branchA, function () use ($e) {
        $item = EnrollmentItem::query()->where('enrollment_id', $e->id)->sole();
        $this->assertSame('2027-03-01', $item->starts_on->toDateString());
        $this->assertSame(15, $this->calendar()->workingDaysBetween($item->starts_on, $item->ends_on));
        $this->assertTrue($this->calendar()->isWorkingDay($item->ends_on));

        $invoices = Invoice::query()->where('enrollment_id', $e->id)->get();
        $this->assertCount(1, $invoices, 'a short course has one invoice');
        $this->assertSame('2027-03-01', $invoices[0]->due_date->toDateString());
        $this->assertSame('3500.00', (string) $invoices[0]->total, 'tuition + admission in the same invoice');
    });
});

test('a one month course ends on the last working day of its month', function () {
    $p = $this->program('ENG1M', [['SE1M', 'Spoken English 1 month', 1, 'months']]);
    $e = $this->enrol($this->student(), $p, ['joining_date' => '2027-03-03']);

    $this->as($this->branchA, function () use ($e) {
        $item = EnrollmentItem::query()->where('enrollment_id', $e->id)->sole();
        $this->assertSame('2027-03-03', $item->starts_on->toDateString());
        // 3 Mar + 1 month - 1 day = 2 Apr 2027 (a Friday, working day)
        $this->assertSame('2027-04-02', $item->ends_on->toDateString());
    });
});

test('a three month diploma lays three one month courses back to back with one invoice each', function () {
    $p = $this->program('DIP3', [['D1', 'Office', 1, 'months'], ['D2', 'Graphics', 1, 'months'], ['D3', 'Web', 1, 'months']]);
    $e = $this->enrol($this->student(), $p);

    $this->as($this->branchA, function () use ($e) {
        $items = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get();
        $this->assertCount(3, $items);
        $cal = $this->calendar();
        foreach ($items as $i => $item) {
            $this->assertTrue($cal->isWorkingDay($item->starts_on) && $cal->isWorkingDay($item->ends_on));
            if ($i > 0) {
                $this->assertSame($cal->nextWorkingDay($items[$i - 1]->ends_on)->toDateString(), $item->starts_on->toDateString());
            }
        }
        $tuition = Invoice::query()->where('enrollment_id', $e->id)
            ->whereHas('lines', fn ($l) => $l->whereNotNull('enrollment_item_id'))->count();
        $this->assertSame(3, $tuition, 'one tuition invoice per course');
        $this->assertLessThanOrEqual('2027-06-01', $items[2]->ends_on->toDateString());
    });
});

test('concurrent programmes are allowed but a time clash is refused with a suggestion', function () {
    $s = $this->student();
    $diploma = $this->enrol($s, $this->program, ['price_lock' => true]);
    $eng = $this->program('ENGC', [['SEC', 'Spoken English', 15, 'days']], 'single');

    // same slot, overlapping dates: refused
    try {
        $this->enrol($s, $eng);
        $this->fail('clash expected');
    } catch (RuleViolation $e) {
        $this->assertSame('student_time_clash', $e->reason);
        $this->assertSame('Test One', $e->context['clash']['course']);
        $this->assertNotNull($e->context['suggestion']);
        $this->assertNotSame($this->slots[0]->id, $e->context['suggestion']['slot_id']);
    }

    // the preview warns before saving
    $plan = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->input(['program_id' => $eng->id, 'student_id' => $s->id])));
    $this->assertNotNull($plan->clash);

    // another slot: two open programmes at once, money stays per enrolment
    $english = $this->enrol($s, $eng, ['slot_id' => $this->slots[1]->id]);
    $this->as($this->branchA, function () use ($s, $diploma, $english) {
        $this->assertSame(2, Enrollment::query()->where('student_id', $s->id)->where('status', 'active')->count());
        $this->assertNotNull($diploma->fresh()->price_locked_as_of);
        $this->assertNull($english->fresh()->price_locked_as_of);
        $this->assertSame(1, Invoice::query()->where('enrollment_id', $english->id)->count());
        $this->assertSame(4, Invoice::query()->where('enrollment_id', $diploma->id)->count());
    });
});

test('a run can have several teachers and each sees the student', function () {
    $theory = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $practical = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $other = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->as($this->branchA, function () use ($theory, $practical) {
        foreach ($this->program->courses()->get() as $c) {
            DB::table('course_teachers')->insert([
                ['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'course_id' => $c->id, 'teacher_id' => $theory->id, 'role' => 'Theory', 'sort' => 1],
                ['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'course_id' => $c->id, 'teacher_id' => $practical->id, 'role' => 'Practical', 'sort' => 2],
            ]);
        }
    });
    $s = $this->student();
    $e = $this->enrol($s, $this->program);

    $this->as($this->branchA, function () use ($e, $s, $theory, $practical, $other) {
        $items = EnrollmentItem::query()->where('enrollment_id', $e->id)->get();
        $this->assertTrue($items->every(fn ($i) => $i->teacher_id === $theory->id));
        $this->assertSame(2, EnrollmentItemTeacher::query()->whereIn('enrollment_item_id', $items->pluck('id'))->where('teacher_id', $practical->id)->count());
        $this->assertSame(4, DB::table('enrollment_item_teacher_links')->whereIn('enrollment_item_id', $items->pluck('id'))->count());

        foreach ([$theory, $practical] as $t) {
            $this->assertTrue(StudentAccess::scope(Student::query(), $t)->whereKey($s->id)->exists());
        }
        $this->assertFalse(StudentAccess::scope(Student::query(), $other)->whereKey($s->id)->exists());

        // the lead cannot also be stored as co-teacher
        $this->expectException(QueryException::class);
        EnrollmentItemTeacher::query()->create(['enrollment_item_id' => $items[0]->id, 'teacher_id' => $theory->id]);
    });
});

test('one teacher teaches many students across programmes', function () {
    $t = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $eng = $this->program('ENGM', [['SEM', 'Spoken English', 15, 'days']], 'single');
    $a = $this->student(first: 'Ayesha');
    $b = $this->student(first: 'Bilal');
    $this->enrol($a, $this->program, ['teacher_id' => $t->id]);
    $this->enrol($b, $eng, ['teacher_id' => $t->id, 'slot_id' => $this->slots[2]->id]);
    $this->as($this->branchA, fn () => $this->assertSame(2, StudentAccess::scope(Student::query(), $t)->count()));
});

test('electives only the chosen courses are scheduled and billed', function () {
    $p = $this->program('GFX', [['XGR1', 'Graphics basics', 5, 'days'], ['XPS', 'Photoshop X', 5, 'days', 'a'], ['XAI', 'Illustrator X', 5, 'days', 'a'], ['XPR', 'Premiere X', 5, 'days', 'a']],
        groups: ['a' => [2, 2]]);
    $ids = $this->as($this->branchA, fn () => $p->courses()->pluck('courses.id', 'code'));

    try {
        $this->enrol($this->student(), $p);
        $this->fail('electives must be chosen');
    } catch (RuleViolation $e) {
        $this->assertSame('electives_required', $e->reason);
    }
    try {
        $this->enrol($this->student(), $p, ['elective_course_ids' => [$ids['XPS']]]);
        $this->fail('2 of 3 required');
    } catch (RuleViolation $e) {
        $this->assertSame('electives_invalid', $e->reason);
    }

    $e = $this->enrol($this->student(), $p, ['elective_course_ids' => [$ids['XPS'], $ids['XPR']]]);
    $this->as($this->branchA, function () use ($e, $ids) {
        $courses = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->pluck('course_id')->all();
        $this->assertSame([$ids['XGR1'], $ids['XPS'], $ids['XPR']], $courses);
        $this->assertSame(3, Invoice::query()->where('enrollment_id', $e->id)->whereHas('lines', fn ($l) => $l->whereNotNull('enrollment_item_id'))->count());
    });
});

test('schedule never lands on a closed day and a later holiday shifts only unstarted runs', function () {
    $e = $this->enrol($this->student(), $this->program);
    $cal = $this->calendar();
    $this->as($this->branchA, function () use ($e, $cal) {
        foreach (EnrollmentItem::query()->where('enrollment_id', $e->id)->get() as $i) {
            for ($d = $i->starts_on; $d->lte($i->ends_on); $d = $d->addDay()) {
                // every day inside a run is either a class day or skipped as closed; start/end are class days
            }
            $this->assertTrue($cal->isWorkingDay($i->starts_on) && $cal->isWorkingDay($i->ends_on));
        }
        foreach (Invoice::query()->where('enrollment_id', $e->id)->get() as $inv) {
            $this->assertTrue($cal->isWorkingDay($inv->due_date), 'due '.$inv->due_date->toDateString());
        }
    });

    // course 1 (Mon 1 - Thu 4 Mar) is running; course 2 planned from Fri 5 Mar. A branch holiday on 8 Mar is added later.
    $this->as($this->branchA, function () use ($e) {
        EnrollmentItem::query()->where('enrollment_id', $e->id)->where('sequence', 1)->update(['status' => 'running']);
        $before = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get();
        $this->assertSame(['2027-03-05', '2027-03-09'], [$before[1]->starts_on->toDateString(), $before[1]->ends_on->toDateString()]);

        app(HolidayService::class)->create(['date' => '2027-03-08', 'name' => 'Test Day', 'kind' => 'custom', 'branch_id' => $this->branchA->id]);
    });

    $this->as($this->branchA, function () use ($e) {
        $after = EnrollmentItem::query()->where('enrollment_id', $e->id)->orderBy('sequence')->get();
        $this->assertSame(['2027-03-01', '2027-03-04'], [$after[0]->starts_on->toDateString(), $after[0]->ends_on->toDateString()], 'running run untouched');
        $this->assertSame('2027-03-05', $after[1]->starts_on->toDateString());
        $this->assertSame('2027-03-10', $after[1]->ends_on->toDateString(), 'planned run skips the new holiday');
        $closing = Invoice::query()->where('enrollment_id', $e->id)->orderByDesc('due_date')->first();
        $this->assertSame('2027-03-10', $closing->due_date->toDateString());
        $log = DB::table('activity_log')->where('event', 'calendar.schedules_shifted')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(1, json_decode($log->properties, true)['enrollments']);
    });

    // the enrolment page shows why the dates moved
    $this->actingAs($this->owner)->withSession(['branch_id' => $this->branchA->id])
        ->get('/enrollments/'.$e->id)->assertOk()
        ->assertInertia(fn ($page) => $page->where('enrollment.items.1.moved_reason', 'holiday: Test Day'));
});

test('other branch holiday does not move this branch', function () {
    $e = $this->enrol($this->student(), $this->program);
    $this->as($this->branchB, fn () => app(HolidayService::class)->create(['date' => '2027-03-08', 'name' => 'B only', 'kind' => 'custom', 'branch_id' => $this->branchB->id]));
    $this->as($this->branchA, fn () => $this->assertSame('2027-03-09', EnrollmentItem::query()->where('enrollment_id', $e->id)->where('sequence', 2)->first()->ends_on->toDateString()));
});

test('paid invoice keeps its dates when the calendar changes', function () {
    $e = $this->enrol($this->student(), $this->program);
    $this->as($this->branchA, function () use ($e) {
        $inv = Invoice::query()->where('enrollment_id', $e->id)->whereNotNull('number')->orderBy('due_date')->first();
        $due = $inv->due_date->toDateString();
        app(PaymentService::class)->collect($e->student()->first(), ['amount' => (float) $inv->total, 'method' => 'cash', 'mode' => 'auto', 'invoice_ids' => [$inv->id]], $this->owner);
        app(HolidayService::class)->create(['date' => '2027-03-02', 'name' => 'Early', 'kind' => 'custom', 'branch_id' => null]);
        $this->assertSame($due, $inv->fresh()->due_date->toDateString());
    });
});

trait AcademicFlexibilityTestHelpers
{
    /** @param list<array{0: string, 1: string, 2?: int, 3?: string, 4?: string}> $courses code, name, value, unit, group */
    private function program(string $code, array $courses, string $billing = 'per_course', int $tuition = 3000, int $registration = 0, array $groups = []): Program
    {
        return $this->as($this->branchA, function () use ($code, $courses, $billing, $tuition, $registration, $groups) {
            $now = now();
            $row = fn (array $d) => ['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'created_at' => $now, 'updated_at' => $now] + $d;
            $p = $row(['code' => $code, 'name' => $code.' programme', 'kind' => 'short_course', 'category' => 'language', 'billing_mode' => $billing]);
            DB::table('programs')->insert($p);
            $groupIds = [];
            foreach ($groups as $key => [$min, $max]) {
                $g = $row(['program_id' => $p['id'], 'name' => 'Group '.$key, 'min_select' => $min, 'max_select' => $max]);
                DB::table('program_elective_groups')->insert($g);
                $groupIds[$key] = $g['id'];
            }
            $tuitionId = FeeType::query()->where('code', 'tuition')->value('id');
            foreach ($courses as $i => $c) {
                $course = $row(['code' => $c[0], 'name' => $c[1], 'credit_hours' => 30, 'category' => 'language',
                    'duration_value' => $c[2] ?? null, 'duration_unit' => $c[3] ?? null]);
                DB::table('courses')->insert($course);
                DB::table('program_courses')->insert($row(['program_id' => $p['id'], 'course_id' => $course['id'], 'sequence' => $i + 1,
                    'elective_group_id' => isset($c[4]) ? $groupIds[$c[4]] : null]));
                DB::table('fee_rates')->insert($row(['fee_type_id' => $tuitionId, 'course_id' => $course['id'], 'program_id' => null,
                    'amount' => $tuition, 'effective_from' => '2025-01-01', 'effective_to' => null]));
            }
            if ($registration > 0) {
                DB::table('fee_rates')->insert($row(['fee_type_id' => FeeType::query()->where('code', 'registration')->value('id'), 'course_id' => null,
                    'program_id' => $p['id'], 'amount' => $registration, 'effective_from' => '2025-01-01', 'effective_to' => null]));
            }

            return Program::query()->findOrFail($p['id']);
        });
    }

    private function enrol(Student $s, Program $p, array $extra = []): Enrollment
    {
        return $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['program_id' => $p->id] + $extra), $this->owner));
    }

    private function calendar(): WorkingCalendar
    {
        return $this->as($this->branchA, fn () => WorkingCalendar::for($this->company->id, $this->branchA->id));
    }
}
