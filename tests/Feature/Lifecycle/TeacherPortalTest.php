<?php

namespace Tests\Feature\Lifecycle;

use App\Events\Calendar\CalendarChanged;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\User;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Access\NavBuilder;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(TeacherPortalHelpers::class);

/** Teacher portal: own classes only, pending work, permission switches, notifications (assigned, left/returned, reminders). */
beforeEach(function () {
    DefaultRoles::sync();
    $this->t1 = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->t2 = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->ali = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(first: 'Ali'), $this->input(['teacher_id' => $this->t1->id]), $this->owner));
    $this->bilal = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->student(first: 'Bilal'), $this->input(['teacher_id' => $this->t2->id, 'slot_id' => $this->slots[1]->id]), $this->owner));
    DB::table('enrollment_items')->where('sequence', 1)->update(['status' => 'running']);
});

test('a teacher lands on My classes and sees only own classes and students', function () {
    expect(NavBuilder::landing($this->t1))->toBe('/teaching');
    $p = $this->actingAs($this->t1)->get('/teaching')->assertOk()->viewData('page')['props'];
    expect($p['classes'])->toHaveCount(2) // course 1 running + course 2 planned, same room and slot
        ->and(collect($p['classes'])->pluck('course')->all())->toContain('Test One')
        ->and($p['can']['marks'])->toBeTrue()->and($p['can']['fees'])->toBeFalse();
    // attendance for today's running class is pending
    expect($p['pending']['counts']['attendance'])->toBe(1)->and($p['pending']['attendance'][0]['student'])->toBe('Ali Khan');

    $c = collect($p['classes'])->firstWhere('course', 'Test One');
    $q = http_build_query(['room' => $c['room_id'], 'slot' => $c['slot_id']]);
    $roster = $this->actingAs($this->t1)->get("/teaching/classes/{$c['course_id']}?$q")->assertOk()->viewData('page')['props']['students'];
    expect(array_column($roster, 'student'))->toBe(['Ali Khan'])
        ->and($roster[0]['fees'])->toBeNull();

    // late counts as attended: one late day, one absent day = 50 %
    foreach (['late', 'absent'] as $n => $status) {
        DB::table('attendance')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'enrollment_item_id' => $roster[0]['item_id'],
            'date' => now()->subDays($n)->toDateString(), 'status' => $status, 'marked_by' => $this->t1->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $roster = $this->actingAs($this->t1)->get("/teaching/classes/{$c['course_id']}?$q")->viewData('page')['props']['students'];
    expect($roster[0]['attendance_percent'])->toBe(50);

    // t2 teaches the same course in another slot: Ali's class is a 404 for t2, Bilal never shows for t1
    $this->actingAs($this->t2)->get("/teaching/classes/{$c['course_id']}?$q")->assertNotFound();
    $p2 = $this->actingAs($this->t2)->get('/teaching')->assertOk()->viewData('page')['props'];
    expect(collect($p2['pending']['attendance'])->pluck('student')->all())->toBe(['Bilal Khan']);
    $this->actingAs($this->t1)->get('/teaching/classes/not-a-uuid')->assertNotFound();
});

test('there are no classes today on a holiday', function () {
    $today = fn () => array_sum(array_column($this->actingAs($this->t1)->get('/teaching')->assertOk()->viewData('page')['props']['classes'], 'today'));
    expect($today())->toBe(1);

    DB::table('holidays')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'date' => now()->toDateString(), 'name' => 'Closed', 'kind' => 'custom',
        'is_closed' => true, 'created_at' => now(), 'updated_at' => now()]);
    expect($today())->toBe(0)
        ->and($this->actingAs($this->t1)->get('/dashboard')->assertOk()->viewData('page')['props']['dashboard']['kpis']['classes_today'])->toBe(0);
});

test('office roles without the portal permission cannot open it, admins manage the switches', function () {
    $this->actingAs($this->cashier('accountant'))->get('/teaching')->assertForbidden();
    $this->actingAs($this->t1)->get('/teaching/permissions')->assertForbidden();
    $this->actingAs($this->t1)->putJson("/teaching/permissions/{$this->t2->uuid}", ['values' => ['marks.enter' => true]])->assertForbidden();

    $p = $this->actingAs($this->owner)->get('/teaching/permissions')->assertOk()->viewData('page')['props'];
    expect(collect($p['teachers'])->pluck('uuid')->all())->toContain($this->t1->uuid, $this->t2->uuid);

    // switch marks off and fees on for t1 only
    $this->actingAs($this->owner)->putJson("/teaching/permissions/{$this->t1->uuid}", ['values' => ['marks.enter' => false, 'teaching.fees' => true]])
        ->assertOk()->assertJson(['values' => ['marks.enter' => false, 'teaching.fees' => true]]);
    $t1 = User::query()->find($this->t1->id);
    expect($t1->can('marks.enter'))->toBeFalse()->and($this->t2->fresh()->can('marks.enter'))->toBeTrue();
    $can = $this->actingAs($t1)->get('/teaching')->assertOk()->viewData('page')['props']['can'];
    expect($can['marks'])->toBeFalse()->and($can['fees'])->toBeTrue();

    // back to the role default removes the override row
    $this->actingAs($this->owner)->putJson("/teaching/permissions/{$this->t1->uuid}", ['values' => ['marks.enter' => true, 'teaching.fees' => false]])->assertOk();
    expect(DB::table('user_permission_overrides')->where('user_id', $this->t1->id)->count())->toBe(0);

    // a non-teacher user or another branch's manager cannot be targeted
    $acc = $this->cashier('accountant');
    $this->actingAs($this->owner)->putJson("/teaching/permissions/{$acc->uuid}", ['values' => ['marks.enter' => true]])->assertNotFound();
    $mgrB = $this->staff($this->company, ['branch_manager'], [$this->branchB]);
    $this->actingAs($mgrB)->putJson("/teaching/permissions/{$this->t1->uuid}", ['values' => ['marks.enter' => false]])->assertNotFound();
});

test('teachers are notified when a student is assigned, leaves and returns', function () {
    // assignment at enrolment
    expect($this->notes($this->t1, 'assigned:'))->toBeGreaterThanOrEqual(1);
    // a co-teacher added later is notified too, once per run
    $item = $this->as($this->branchA, fn () => EnrollmentItem::query()->where('enrollment_id', $this->ali->id)->where('sequence', 1)->firstOrFail());
    $this->as($this->branchA, fn () => EnrollmentItemTeacher::query()->create(['enrollment_item_id' => $item->id, 'teacher_id' => $this->t2->id, 'role' => 'Lab']));
    expect($this->notes($this->t2, "assigned:{$item->id}:"))->toBe(1);

    $this->actingAs($this->owner)->postJson("/lifecycle/enrollments/{$this->ali->id}/inactive", ['reason' => 'Not coming', 'expected_status' => 'active'])->assertOk();
    expect($this->notes($this->t1, 'lifecycle:'))->toBe(1)->and($this->notes($this->t2, 'lifecycle:'))->toBe(1);
    $this->actingAs($this->owner)->postJson("/lifecycle/enrollments/{$this->ali->id}/rejoin", ['reason' => 'Back again', 'expected_status' => 'inactive'])->assertOk();
    expect($this->notes($this->t1, 'lifecycle:'))->toBe(2);
    // t2 co-teaches Ali's first run, so hears both; t1 never hears about Bilal (t2's student)
    expect($this->notes($this->t2, 'lifecycle:'))->toBe(2)
        ->and(DB::table('notifications')->where('notifiable_id', (string) $this->t1->id)->where('data', 'like', '%Bilal%')->count())->toBe(0);
});

test('daily pending reminder and class-starting-soon are sent once', function () {
    Artisan::call('ims:teachers:remind', ['--date' => '2027-03-01']);
    Artisan::call('ims:teachers:remind', ['--date' => '2027-03-01']);
    expect($this->notes($this->t1, 'pending:'))->toBe(1)->and($this->notes($this->t2, 'pending:'))->toBe(1);

    $start = substr((string) $this->slots[0]->starts_at, 0, 5);
    $at = CarbonImmutable::parse("2027-03-01 $start")->subMinutes(10)->format('Y-m-d H:i');
    Artisan::call('ims:teachers:class-soon', ['--at' => $at]);
    Artisan::call('ims:teachers:class-soon', ['--at' => $at]);
    expect($this->notes($this->t1, 'soon:'))->toBe(1)->and($this->notes($this->t2, 'soon:'))->toBe(0);

    // on a holiday nothing is sent
    $sunday = '2027-03-07 '.$start;
    Artisan::call('ims:teachers:class-soon', ['--at' => CarbonImmutable::parse($sunday)->subMinutes(10)->format('Y-m-d H:i')]);
    expect($this->notes($this->t1, 'soon:'))->toBe(1);
});

test('a holiday change from a date warns the teachers with classes after it', function () {
    event(new CalendarChanged('2027-03-03', $this->company->id, $this->branchA->id));
    expect($this->notes($this->t1, 'calendar:'))->toBe(1)->and($this->notes($this->t2, 'calendar:'))->toBe(1);
    // nothing for a date after every run
    event(new CalendarChanged('2027-06-01', $this->company->id, $this->branchA->id));
    expect($this->notes($this->t1, 'calendar:2027-06-01'))->toBe(0);
});

trait TeacherPortalHelpers
{
    private User $t1;

    private User $t2;

    private Enrollment $ali;

    private Enrollment $bilal;

    private function notes(User $u, string $prefix): int
    {
        return DB::table('notifications')->where('notifiable_id', (string) $u->id)->where('dedupe_key', 'like', $prefix.'%')->count();
    }
}
