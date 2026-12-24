<?php

namespace Tests\Feature\Certificates;

use App\Models\Academic\Attendance;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Platform\Setting;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(MarksAttendanceTestHelpers::class);

test('grade bands and pass mark come from settings', function () {
    $this->asTenant(function () {
        $c = new ResultCalculator(new CertificateSettings);
        $this->assertSame('A+', $c->grade(95));
        $this->assertSame('B', $c->grade(72));
        $this->assertSame('E', $c->grade(40));
        $this->assertSame('F', $c->grade(39.99));

        Setting::put('assessment.pass_percent', 50);
        Setting::put('assessment.grade_bands', [['min' => 85, 'grade' => 'Merit'], ['min' => 50, 'grade' => 'Pass']]);
        $c = new ResultCalculator(new CertificateSettings);
        $this->assertSame('Merit', $c->grade(90));
        $this->assertSame('Pass', $c->grade(55));
        $this->assertSame('F', $c->grade(45));
    });
});

test('enter marks computes course result', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => null, 'item_status' => 'running', 'courses' => 1]);
    $item = $fx['items'][0];
    $sheet = $this->sheet($item);
    $this->assertNull($sheet['result']);
    $this->assertCount(5, $sheet['components']);

    $rows = collect($sheet['components'])->map(fn ($c) => ['component_id' => $c['id'], 'obtained' => $c['default_max'] * 0.9, 'remarks' => $c['code'] === 'viva' ? 'Confident' : null])->all();
    $teacher = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $res = $this->actingAs($teacher)->putJson("/marks/items/{$item}", ['marks' => $rows])->assertOk();

    $res->assertJsonPath('saved', 5)->assertJsonPath('sheet.result.percent', 90)->assertJsonPath('sheet.result.grade', 'A+')->assertJsonPath('sheet.result.passed', true);
    $this->assertSame('Confident', DB::table('enrollment_marks')->where('enrollment_item_id', $item)->where('remarks', 'Confident')->value('remarks'));
    $this->assertSame($teacher->id, (int) DB::table('enrollment_marks')->where('enrollment_item_id', $item)->value('entered_by'));
});

test('marks out of range are refused with a reason', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => null, 'courses' => 1]);
    $sheet = $this->sheet($fx['items'][0]);
    $c = $sheet['components'][0];
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);

    $this->actingAs($user)->putJson('/marks/items/'.$fx['items'][0], ['marks' => [['component_id' => $c['id'], 'obtained' => $c['default_max'] + 1]]])
        ->assertStatus(422)->assertJsonPath('reason', 'marks_out_of_range');
    $this->actingAs($user)->putJson('/marks/items/'.$fx['items'][0], ['marks' => [['component_id' => $c['id'], 'obtained' => -2]]])->assertStatus(422);
    $this->assertSame(0, DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->count());
});

test('clearing a value removes the mark and marks freeze after issue', function () {
    $fx = $this->finishedEnrollment(opts: ['courses' => 1]);
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $sheet = $this->sheet($fx['items'][0]);
    $first = $sheet['components'][0];

    $this->actingAs($user)->putJson('/marks/items/'.$fx['items'][0], ['marks' => [['component_id' => $first['id'], 'obtained' => null]]])->assertOk()->assertJsonPath('removed', 1);
    $this->assertSame(4, DB::table('enrollment_marks')->where('enrollment_item_id', $fx['items'][0])->count());

    $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), 'royal_blue', 'en', false, $this->owner));
    $this->actingAs($user)->putJson('/marks/items/'.$fx['items'][0], ['marks' => [['component_id' => $first['id'], 'obtained' => 1]]])->assertStatus(422)->assertJsonPath('reason', 'marks_locked');
});

test('teacher only reaches own course runs', function () {
    $mine = $this->teacher();
    $other = $this->teacher();
    $a = $this->finishedEnrollment(opts: ['teacher_id' => $mine->id, 'courses' => 1]);
    $b = $this->finishedEnrollment(opts: ['teacher_id' => $other->id, 'courses' => 1, 'name' => ['Other', 'Pupil']]);

    $this->actingAs($mine)->getJson('/marks/items/'.$a['items'][0])->assertOk();
    $this->actingAs($mine)->getJson('/marks/items/'.$b['items'][0])->assertNotFound();
    // the link in "My classes" opens the marks page with the sheet, not raw JSON
    $this->actingAs($mine)->get('/marks/items/'.$a['items'][0])->assertRedirect('/marks?item='.$a['items'][0]);
    $this->actingAs($mine)->get('/marks/items/'.$b['items'][0])->assertNotFound();
    $this->actingAs($mine)->putJson('/marks/items/'.$b['items'][0], ['marks' => [['component_id' => (string) Str::uuid(), 'obtained' => 1]]])->assertNotFound();
    $this->actingAs($mine)->get('/marks')->assertInertia(fn ($p) => $p->has('items.data', 1)->where('items.data.0.id', $a['items'][0]));
});

test('marks other branch and company are 404', function () {
    $b2 = $this->branch($this->company, 'B2');
    $far = $this->finishedEnrollment(branch: $b2, opts: ['courses' => 1]);
    $manager = $this->staff($this->company, ['branch_manager'], [$this->branch]);
    $this->actingAs($manager)->getJson('/marks/items/'.$far['items'][0])->assertNotFound();

    $other = $this->institute('Other Institute', 'OTH');
    $this->actingAs($other['owner'])->getJson('/marks/items/'.$far['items'][0])->assertNotFound();
});

test('attendance one tap mark future refused and outside run refused', function () {
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $fx = $this->finishedEnrollment(opts: ['courses' => 1, 'item_status' => 'running']);
    $item = EnrollmentItem::withoutGlobalScopes()->find($fx['items'][0]);
    $day = WorkingCalendar::for($this->company->id, $this->branch->id)->nextWorkingDay($item->starts_on)->toDateString();

    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $day, 'status' => 'present'])->assertOk()->assertJsonPath('status', 'present');
    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $day, 'status' => 'leave'])->assertOk()->assertJsonPath('status', 'leave');
    $this->assertSame(1, DB::table('attendance')->where('enrollment_item_id', $item->id)->count(), 'one row per run and day');

    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => now()->addDays(3)->toDateString(), 'status' => 'present'])->assertStatus(422)->assertJsonPath('reason', 'attendance_future');
    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $item->starts_on->subDays(5)->toDateString(), 'status' => 'present'])->assertStatus(422)->assertJsonPath('reason', 'attendance_outside_run');
    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $day, 'status' => 'dancing'])->assertStatus(422);
});

test('attendance page lists students of room and slot and mark all keeps existing', function () {
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $a = $this->finishedEnrollment(opts: ['courses' => 1, 'item_status' => 'running', 'name' => ['Ayesha', 'Noor']]);
    $b = $this->finishedEnrollment(opts: ['courses' => 1, 'item_status' => 'running', 'name' => ['Bilal', 'Shah']]);
    $item = EnrollmentItem::withoutGlobalScopes()->find($a['items'][0]);
    $day = WorkingCalendar::for($this->company->id, $this->branch->id)->nextWorkingDay($item->starts_on->addDay())->toDateString();
    $room = $item->room_id;
    $slot = $item->slot_id;

    $page = $this->actingAs($user)->get("/attendance?date={$day}&room={$room}&slot={$slot}");
    $page->assertInertia(fn ($p) => $p->component('Certificates/Attendance/Index')->has('runs', 2)->where('runs.0.student', 'Ayesha Noor'));

    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $a['items'][0], 'date' => $day, 'status' => 'absent'])->assertOk();
    $res = $this->actingAs($user)->postJson('/attendance/mark-all', ['room' => $room, 'slot' => $slot, 'date' => $day, 'status' => 'present'])->assertOk();
    $res->assertJsonPath('marked', 1)->assertJsonPath('skipped', 1);
    $this->assertSame('absent', DB::table('attendance')->where('enrollment_item_id', $a['items'][0])->value('status'));
    $this->assertSame('present', DB::table('attendance')->where('enrollment_item_id', $b['items'][0])->value('status'));
    $this->assertSame(2, Attendance::withoutGlobalScopes()->whereDate('date', $day)->count());
});

test('no attendance on a closed day', function () {
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $item = EnrollmentItem::withoutGlobalScopes()->find($this->finishedEnrollment(opts: ['courses' => 1, 'item_status' => 'running'])['items'][0]);
    $sunday = $item->starts_on->addDay()->next('Sunday')->toDateString();

    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $sunday, 'status' => 'present'])->assertStatus(422)->assertJsonPath('reason', 'attendance_closed');
    $this->actingAs($user)->get("/attendance?date={$sunday}&room={$item->room_id}&slot={$item->slot_id}")
        ->assertInertia(fn ($p) => $p->where('closed', true)->has('runs', 0));
});

test('attendance is branch scoped', function () {
    $b2 = $this->branch($this->company, 'B2');
    $far = $this->finishedEnrollment(branch: $b2, opts: ['courses' => 1, 'item_status' => 'running']);
    $item = EnrollmentItem::withoutGlobalScopes()->find($far['items'][0]);
    $user = $this->staff($this->company, ['receptionist'], [$this->branch]);
    $this->actingAs($user)->postJson('/attendance/mark', ['item' => $item->id, 'date' => $item->starts_on->addDay()->toDateString(), 'status' => 'present'])->assertNotFound();
});

trait MarksAttendanceTestHelpers
{
    private function sheet(string $item): array
    {
        $user = $this->staff($this->company, ['receptionist'], [$this->branch]);

        return $this->actingAs($user)->getJson("/marks/items/{$item}")->assertOk()->json();
    }
}
