<?php

namespace Tests\Feature\Lifecycle;

use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentMark;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

uses(LifecycleHttpHelpers::class);

/** Lifecycle over HTTP: permissions, branches, teachers (UUID routes), double submit, timeline / marks / dues / PDF, report. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->teacher = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->other = $this->staff($this->company, ['teacher'], [$this->branchA]);
    $this->ali = $this->student(first: 'Ali');
    $this->enr = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->ali, $this->input(['teacher_id' => $this->teacher->id]), $this->owner));
});

test('preview and apply over HTTP, then a double submit is refused as stale', function () {
    $url = "/lifecycle/enrollments/{$this->enr->id}";
    $p = $this->actingAs($this->owner)->postJson("$url/preview", ['action' => 'freeze'])->assertOk()->json();
    expect($p['to'])->toBe('frozen')->and($p['items'])->toHaveCount(2);

    $body = ['effective_on' => '2027-03-01', 'reason' => 'Travel', 'expected_status' => 'active', 'return_on' => '2027-04-05'];
    $this->actingAs($this->owner)->postJson("$url/freeze", $body)->assertOk()->assertJson(['ok' => true, 'status' => 'frozen']);
    // the same click again (new idempotency key, so it reaches the service): refused, nothing written twice
    $this->actingAs($this->owner)->withHeader('X-Idempotency-Key', 'second')->postJson("$url/freeze", $body)->assertStatus(422)->assertJson(['reason' => 'lifecycle_stale']);
    expect(DB::table('lifecycle_events')->where('enrollment_id', $this->enr->id)->where('event', 'frozen')->count())->toBe(1);
});

test('validation: reason and expected status are required, unknown actions do not route', function () {
    $url = "/lifecycle/enrollments/{$this->enr->id}";
    $this->actingAs($this->owner)->postJson("$url/drop", ['expected_status' => 'active'])->assertStatus(422)->assertJsonValidationErrors('reason');
    $this->actingAs($this->owner)->postJson("$url/drop", ['reason' => 'Left'])->assertStatus(422)->assertJsonValidationErrors('expected_status');
    $this->actingAs($this->owner)->postJson("$url/reopen", ['reason' => 'x', 'expected_status' => 'active'])->assertNotFound();
    $this->actingAs($this->owner)->postJson('/lifecycle/enrollments/not-a-uuid/drop', ['reason' => 'x', 'expected_status' => 'active'])->assertNotFound();
});

test('roles: accountant and teacher cannot change status, receptionist and manager can', function () {
    $url = "/lifecycle/enrollments/{$this->enr->id}";
    $body = ['reason' => 'Stopped coming', 'expected_status' => 'active'];
    $this->actingAs($this->cashier('accountant'))->postJson("$url/inactive", $body)->assertForbidden();
    $this->actingAs($this->teacher)->postJson("$url/inactive", $body)->assertForbidden();
    $this->actingAs($this->teacher)->postJson("$url/preview", ['action' => 'inactive'])->assertForbidden();
    $this->actingAs($this->cashier('receptionist'))->postJson("$url/inactive", $body)->assertOk();
    $this->actingAs($this->cashier('branch_manager'))->postJson("$url/rejoin", ['reason' => 'Back', 'expected_status' => 'inactive'])->assertOk();
    $this->actingAs($this->cashier('accountant'))->get('/lifecycle')->assertOk();
    $this->actingAs($this->teacher)->get('/lifecycle')->assertForbidden();
});

test('another branch cannot see or change the enrolment: 404, not 403', function () {
    $mgrB = $this->staff($this->company, ['branch_manager'], [$this->branchB]);
    $url = "/lifecycle/enrollments/{$this->enr->id}";
    $this->actingAs($mgrB)->postJson("$url/preview", ['action' => 'drop'])->assertNotFound();
    $this->actingAs($mgrB)->postJson("$url/drop", ['reason' => 'x x', 'expected_status' => 'active'])->assertNotFound();
    $this->actingAs($mgrB)->getJson("/students/{$this->ali->id}/timeline")->assertNotFound();
    $this->actingAs($mgrB)->get("/students/{$this->ali->id}/history.pdf")->assertNotFound();
    expect(DB::table('enrollments')->where('id', $this->enr->id)->value('status'))->toBe('active');
});

test('another company never sees the student', function () {
    ['owner' => $foreign] = $this->institute('Other Co');
    $this->actingAs($foreign)->getJson("/students/{$this->ali->id}/academics")->assertNotFound();
    $this->actingAs($foreign)->postJson("/lifecycle/enrollments/{$this->enr->id}/preview", ['action' => 'drop'])->assertNotFound();
    $this->actingAs($foreign)->postJson("/lifecycle/enrollments/{$this->enr->id}/drop", ['reason' => 'x x x', 'expected_status' => 'active'])->assertNotFound();
});

test('teacher: own student history only, marks limited to own runs, no fee data unless granted', function () {
    $this->mark($this->owner);
    // own student: timeline + academics, without payments or dues
    $tl = $this->actingAs($this->teacher)->getJson("/students/{$this->ali->id}/timeline")->assertOk()->json('events');
    expect(collect($tl)->pluck('type')->unique()->all())->not->toContain('payment');
    $ac = $this->actingAs($this->teacher)->getJson("/students/{$this->ali->id}/academics")->assertOk()->json();
    expect($ac['dues'])->toBeNull()->and($ac['can']['fees'])->toBeFalse()->and($ac['enrolments'][0]['actions'])->toBe([]);
    expect($ac['courses'][0]['marks'][0]['by'])->toBe($this->owner->name);

    // another teacher's student: 404 everywhere
    $this->actingAs($this->other)->getJson("/students/{$this->ali->id}/timeline")->assertNotFound();
    $this->actingAs($this->other)->getJson("/students/{$this->ali->id}/academics")->assertNotFound();
    $this->actingAs($this->other)->get("/students/{$this->ali->id}")->assertNotFound();

    // fee status granted by the admin switch: dues appear
    $this->actingAs($this->owner)->putJson("/teaching/permissions/{$this->teacher->uuid}", ['values' => ['teaching.fees' => true]])->assertOk();
    $ac = $this->actingAs($this->teacher->fresh())->getJson("/students/{$this->ali->id}/academics")->assertOk()->json();
    expect($ac['dues'])->not->toBeNull()->and($ac['dues']['rows'])->not->toBeEmpty();
});

test('office sees dues, timeline with payments and lifecycle, and filters work', function () {
    $this->actingAs($this->owner)->postJson("/lifecycle/enrollments/{$this->enr->id}/freeze", ['reason' => 'Travel', 'expected_status' => 'active'])->assertOk();
    $ac = $this->actingAs($this->owner)->getJson("/students/{$this->ali->id}/academics")->assertOk()->json();
    expect($ac['dues']['rows'])->toHaveCount(4)
        ->and(collect($ac['dues']['rows'])->where('held', true)->count())->toBe(1)
        ->and($ac['enrolments'][0]['actions'])->toBe(['inactive', 'rejoin', 'drop', 'complete']);

    $all = $this->actingAs($this->owner)->getJson("/students/{$this->ali->id}/timeline")->assertOk()->json('events');
    expect(collect($all)->pluck('type')->unique()->values()->all())->toContain('lifecycle', 'enrolment');
    $only = $this->actingAs($this->owner)->getJson("/students/{$this->ali->id}/timeline?types=lifecycle")->assertOk()->json('events');
    expect(collect($only)->pluck('type')->unique()->all())->toBe(['lifecycle']);
    $this->actingAs($this->owner)->getJson("/students/{$this->ali->id}/timeline?from=bad")->assertStatus(422);
});

test('printable A4 history PDF', function () {
    $this->mark($this->owner);
    $res = $this->actingAs($this->owner)->get("/students/{$this->ali->id}/history.pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr($res->getContent(), 0, 4))->toBe('%PDF');
    $this->actingAs($this->teacher)->get("/students/{$this->ali->id}/history.pdf")->assertOk();
    expect(DB::table('activity_log')->where('event', 'student.history_printed')->count())->toBe(2);
});

test('profile hides contacts and fee totals from a teacher without the switches', function () {
    $this->actingAs($this->owner)->putJson("/teaching/permissions/{$this->teacher->uuid}", ['values' => ['teaching.contacts' => false]])->assertOk();
    $page = $this->actingAs($this->teacher->fresh())->get("/students/{$this->ali->id}")->assertOk()->viewData('page')['props'];
    expect($page['student']['contacts'])->toBe([])
        ->and($page['can']['fees'])->toBeFalse()->and($page['can']['contacts'])->toBeFalse()
        ->and((float) $page['enrolments']['totals']['due'])->toBe(0.0)->and($page['enrolments']['statement_href'])->toBeNull();
    $office = $this->actingAs($this->owner)->get("/students/{$this->ali->id}")->assertOk()->viewData('page')['props'];
    expect($office['can']['fees'])->toBeTrue()->and($office['can']['lifecycle'])->toBeTrue();
});

test('report counts students and enrolments by status and lists who left or came back', function () {
    $this->actingAs($this->owner)->postJson("/lifecycle/enrollments/{$this->enr->id}/inactive", ['reason' => 'Stopped', 'expected_status' => 'active'])->assertOk();
    $p = $this->actingAs($this->owner)->get('/lifecycle?from=2027-03-01&to=2027-03-31')->assertOk()->viewData('page')['props'];
    expect($p['enrolments']['inactive'])->toBe(1)
        ->and($p['moves']['inactive'])->toBeGreaterThanOrEqual(1)
        ->and($p['follow_up'][0]['student'])->toBe('Ali Khan')
        ->and(collect($p['students'])->firstWhere('code', 'inactive')['n'])->toBe(1);
    $this->actingAs($this->owner)->get('/lifecycle?from=2027-03-31&to=2027-03-01')->assertSessionHasErrors('to');
});

test('duplicate check flags a returning student', function () {
    $this->actingAs($this->owner)->postJson("/lifecycle/enrollments/{$this->enr->id}/drop", ['reason' => 'Left the city', 'expected_status' => 'active'])->assertOk();
    DB::table('students')->where('id', $this->ali->id)->update(['cnic' => '3520212345671']);
    $m = $this->actingAs($this->owner)->postJson('/students/check-duplicates', ['cnic' => '35202-1234567-1', 'phones' => []])->assertOk()->json('matches');
    expect($m[0]['returning'])->toBeTrue()->and($m[0]['status'])->toBe('dropped');
});

trait LifecycleHttpHelpers
{
    private User $teacher;

    private User $other;

    private Student $ali;

    private Enrollment $enr;

    private function mark(User $by): void
    {
        $this->as($this->branchA, function () use ($by) {
            $item = DB::table('enrollment_items')->where('enrollment_id', $this->enr->id)->orderBy('sequence')->first();
            $component = DB::table('assessment_components')->where('company_id', $this->company->id)->value('id');
            if ($component === null) {
                return;
            }
            $m = new EnrollmentMark(['enrollment_item_id' => $item->id, 'component_id' => $component, 'obtained' => '40', 'max_marks' => '50']);
            $m->forceFill(['entered_by' => $by->id])->save();
        });
    }
}
