<?php

namespace Tests\Feature\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Http\Middleware\PreventDuplicateSubmissions;
use App\Models\Academic\Enrollment;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Billing\PaymentService;
use App\Services\Collections\DeskQuery;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(StudentStatusHelpers::class);

/** "Change status" for one or many students (dialog of the students list, profile and enrolments list). */
beforeEach(function () {
    DefaultRoles::sync();
    $this->manager = $this->cashier('branch_manager');
});

test('bulk freeze goes through the enrolments, skips the rest with a reason and is safe to repeat', function () {
    [$ali, $e] = $this->enrolled('Ali');
    [$sara] = $this->enrolled('Sara', 3);
    $plain = $this->student(first: 'Plain');
    [$gone, $g] = $this->enrolled('Gone', 5);
    $this->as($this->branchA, function () use ($g) {
        auth()->setUser($this->owner);
        app(LifecycleService::class)->apply($g, 'drop', ['reason' => 'Left'], $this->owner);
    });
    $ids = [$ali->id, $sara->id, $plain->id, $gone->id];

    $p = $this->preview(['student_ids' => $ids, 'action' => 'freeze'])->assertOk()->json();
    expect($p['total'])->toBe(4)->and($p['student'])->toBeNull()
        ->and($p['result']['ready'])->toBe([$ali->id, $sara->id, $plain->id])
        ->and(array_column($p['result']['skipped'], 'reason'))->toBe(['no_open_enrolment'])
        ->and($p['result']['seats'])->toBe(4)->and($p['result']['held'])->toBeGreaterThan(0);
    expect($this->enrolmentStatus($e))->toBe('active', 'the preview writes nothing');

    $body = ['student_ids' => $ids, 'action' => 'freeze', 'reason' => 'Summer break', 'return_on' => '2027-04-01'];
    $r = $this->change($body)->assertOk()->json();
    expect([$r['done'], $r['skipped'], $r['failed']])->toBe([3, 1, 0]);
    foreach ([$ali, $sara, $plain] as $s) {
        expect($this->statusOf($s))->toBe('frozen');
    }
    expect(DB::table('enrollments')->where('id', $e->id)->value('expected_return_on'))->toStartWith('2027-04-01')
        ->and(DB::table('enrollment_items')->where('enrollment_id', $e->id)->distinct()->pluck('status')->all())->toBe(['paused'])
        ->and(DB::table('activity_log')->where('event', 'students.bulk_status')->count())->toBe(1);

    $r = $this->change($body)->assertOk()->json();
    expect([$r['done'], $r['skipped']])->toBe([0, 4]);
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e->id)->where('event', 'frozen')->count())->toBe(1);
});

test('a student with an open enrolment cannot be archived, after dropping he can', function () {
    [$ali] = $this->enrolled('Ali');
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($ali, ['amount' => '20000', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner));
    $archive = fn () => $this->actingAs($this->manager)->deleteJson("/students/{$ali->id}", ['reason' => 'Left the city']);

    $archive()->assertUnprocessable()->assertJsonPath('reason', 'student_enrolled');
    $this->change(['student_ids' => [$ali->id], 'action' => 'drop', 'reason' => 'Left'])->assertOk();
    $archive()->assertRedirect('/students');
});

test('dropping says how much of the fees paid in advance becomes credit', function () {
    [$ali] = $this->enrolled('Ali');
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($ali, ['amount' => '20000', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner));
    $future = DB::table('invoices')->where('student_id', $ali->id)->where('status', 'scheduled')->sum('paid_amount');

    $r = $this->preview(['student_ids' => [$ali->id], 'action' => 'drop'])->assertOk()->json('result');
    expect((float) $future)->toBeGreaterThan(0)->and((float) $r['credit'])->toBe((float) $future);
});

test('freeze and inactive free every held hour everywhere at once, re-join needs the seat', function (string $action) {
    DB::table('rooms')->where('id', $this->room->id)->update(['capacity' => 1]);
    $hours = ['pace_plan_id' => $this->fast->id, 'slot_id' => $this->slots[0]->id, 'slot_ids' => [$this->slots[0]->id, $this->slots[3]->id]];
    [$ali] = $this->enrolled('Ali', 0, $hours);
    $sara = $this->student(first: 'Sara');
    $book = fn () => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($sara, $this->input($hours), $this->owner));

    expect($book)->toThrow(RuleViolation::class);
    expect($this->free())->toBe([0, 1, 1, 0]);
    expect([$this->matrixUsed(0), $this->matrixUsed(1), $this->matrixUsed(3)])->toBe([1, 0, 1])
        ->and($this->dashboardUsed())->toBe(2)->and($this->deskRows())->toBe(2);

    $this->change(['student_ids' => [$ali->id], 'action' => $action, 'reason' => 'Away'])->assertOk()->assertJson(['done' => 1]);
    expect($this->free())->toBe([1, 1, 1, 1]);
    foreach ([0, 3] as $i) {
        expect($this->matrixUsed($i))->toBe(0);
    }
    expect($this->dashboardUsed())->toBe(0)->and($this->deskRows())->toBe(0);

    $book();
    expect($this->free())->toBe([0, 1, 1, 0]);

    // the seat is taken now: the preview says so and the change is refused, nothing is written
    $p = $this->preview(['student_ids' => [$ali->id], 'action' => 'rejoin'])->assertOk()->json('result');
    expect($p['ready'])->toBe([])->and($p['skipped'][0]['reason'])->toBe('seat_unavailable');
    $r = $this->change(['student_ids' => [$ali->id], 'action' => 'rejoin', 'reason' => 'Back'])->assertOk()->json();
    expect([$r['done'], $r['skipped'], $r['rows'][0]['reason']])->toBe([0, 1, 'seat_unavailable']);
    $id = DB::table('enrollments')->where('student_id', $ali->id)->value('id');
    $full = $this->actingAs($this->manager)->postJson("/lifecycle/enrollments/{$id}/rejoin", ['reason' => 'Back', 'expected_status' => $action === 'freeze' ? 'frozen' : 'inactive'])
        ->assertStatus(422)->assertJsonPath('reason', 'seat_unavailable')->json('context');
    expect($full['suggestion'])->not->toBeNull();
    expect($this->statusOf($ali))->toBe($action === 'freeze' ? 'frozen' : 'inactive');
})->with(['freeze', 'inactive']);

test('bulk drop asks for the count, never cancels issued invoices and never refunds', function () {
    [$a] = $this->enrolled('Ali');
    [$b] = $this->enrolled('Sara', 3);
    $issued = DB::table('invoices')->whereIn('student_id', [$a->id, $b->id])->where('status', 'issued')->pluck('id');
    $body = ['student_ids' => [$a->id, $b->id], 'action' => 'drop', 'reason' => 'Moved away'];

    $this->change($body)->assertStatus(422)->assertJsonPath('reason', 'confirm_count');
    $this->change($body + ['confirm_count' => 1])->assertStatus(422);
    $this->change($body + ['confirm_count' => 2])->assertOk()->assertJson(['done' => 2]);
    expect($issued)->not->toBeEmpty()
        ->and(DB::table('invoices')->whereIn('id', $issued)->distinct()->pluck('status')->all())->toBe(['issued'])
        ->and(DB::table('invoices')->whereIn('student_id', [$a->id, $b->id])->where('status', 'scheduled')->count())->toBe(0)
        ->and(DB::table('refunds')->count())->toBe(0)
        ->and($this->statusOf($a))->toBe('dropped');
});

test('one student: choices fit the status and one of several enrolments can be picked', function () {
    [$ali, $first] = $this->enrolled('Ali');
    $program = DB::table('programs')->where('id', $this->program->id)->first();
    $copy = (string) Str::uuid7();
    DB::table('programs')->insert(['id' => $copy, 'code' => 'TS2', 'name' => 'Second'] + (array) $program);
    foreach (DB::table('program_courses')->where('program_id', $program->id)->get() as $pc) {
        DB::table('program_courses')->insert(['id' => (string) Str::uuid7(), 'program_id' => $copy] + (array) $pc);
    }
    $second = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($ali, $this->input(['program_id' => $copy, 'slot_id' => $this->slots[4]->id]), $this->owner));

    $p = $this->preview(['student_ids' => [$ali->id]])->assertOk()->json();
    expect(array_column($p['choices'], 'action'))->toBe(['freeze', 'inactive', 'drop', 'complete'])
        ->and($p['student']['enrolments'])->toHaveCount(2)
        ->and(array_column($p['student']['others'], 'code'))->toContain('expelled')->not->toContain('frozen');

    $this->change(['student_ids' => [$ali->id], 'action' => 'freeze', 'reason' => 'Exams', 'enrollment_ids' => [$second->id]])->assertOk()->assertJson(['done' => 1]);
    expect(DB::table('enrollments')->where('id', $first->id)->value('status'))->toBe('active')
        ->and(DB::table('enrollments')->where('id', $second->id)->value('status'))->toBe('frozen')
        ->and($this->statusOf($ali))->toBe('active');
    // without a choice: every enrolment that allows it
    $this->change(['student_ids' => [$ali->id], 'action' => 'inactive', 'reason' => 'Gone quiet'])->assertOk();
    expect(DB::table('enrollments')->where('student_id', $ali->id)->distinct()->pluck('status')->all())->toBe(['inactive']);
});

test('the plain status never bypasses an open enrolment, expelling drops it first', function () {
    [$ali, $e] = $this->enrolled('Ali');
    $set = fn (string $code) => $this->actingAs($this->manager)->postJson("/students/{$ali->id}/status", ['status_id' => $this->statusId($code), 'reason' => 'Misconduct']);
    $set('frozen')->assertStatus(422)->assertJsonPath('reason', 'status_follows_enrolment');
    expect($this->enrolmentStatus($e))->toBe('active');

    $set('expelled')->assertRedirect();
    expect($this->statusOf($ali))->toBe('expelled')->and($this->enrolmentStatus($e))->toBe('dropped');
    // a hand-set status is not touched by the shortcut
    $this->preview(['student_ids' => [$ali->id], 'action' => 'rejoin'])->assertOk()->assertJsonPath('result.skipped.0.reason', 'status_by_hand');
});

test('all matching: the server resolves the list filters and refuses more than the limit', function () {
    [$ali] = $this->enrolled('Ali');
    $this->student(first: 'Zubair');
    $p = $this->preview(['all' => true, 'filters' => ['q' => 'Zubair']])->assertOk()->json();
    expect($p['student_ids'])->toHaveCount(1)->not->toContain($ali->id);
    expect($this->preview(['all' => true, 'filters' => []])->assertOk()->json('total'))->toBe(2);
    $this->preview([])->assertStatus(422)->assertJsonValidationErrors('student_ids');
    $this->change(['all' => true, 'action' => 'freeze', 'reason' => 'Break'])->assertStatus(422);
    $many = array_map(fn () => (string) Str::uuid7(), range(1, 201));
    $this->preview(['student_ids' => $many])->assertStatus(422)->assertJsonValidationErrors('student_ids');
});

test('permission, branch and company borders', function () {
    [$ali, $e] = $this->enrolled('Ali');
    $body = ['student_ids' => [$ali->id], 'action' => 'freeze', 'reason' => 'Break'];
    $this->actingAs($this->cashier('accountant'))->postJson('/lifecycle/students/apply', $body)->assertForbidden();
    $this->actingAs($this->cashier('branch_manager', $this->branchB))->postJson('/lifecycle/students/apply', $body)->assertNotFound();
    ['owner' => $foreign] = $this->institute('Other Co');
    $this->actingAs($foreign)->postJson('/lifecycle/students/preview', ['student_ids' => [$ali->id]])->assertNotFound();
    expect($this->enrolmentStatus($e))->toBe('active');
});

test('a bulk answer with failures is not replayed, a complete one is', function () {
    config(['ims.security.duplicate_window' => 15]); // off in phpunit.xml
    $calls = 0;
    $send = function (int $failed) use (&$calls) {
        $request = Request::create('/lifecycle/students/apply', 'POST', ['action' => 'freeze']);
        $request->setUserResolver(fn () => $this->manager);

        return app(PreventDuplicateSubmissions::class)->handle($request, function () use (&$calls, $failed) {
            $calls++;

            return new JsonResponse(['done' => 1, 'failed' => $failed]);
        });
    };
    $send(1);
    expect($send(0)->getData(true)['failed'])->toBe(0)->and($calls)->toBe(2);
    expect($send(0)->headers->get('X-Idempotent-Replay'))->toBe('1')->and($calls)->toBe(2);
});

test('the heat map marks the real hours whatever the sort numbers say', function () {
    DB::table('time_slots')->update(['sort' => 0]);
    $this->enrolled('Ali', 1, ['pace_plan_id' => $this->fast->id]);
    $occ = $this->actingAs($this->owner)->get('/dashboard')->assertOk()->viewData('page')['props']['dashboard']['occupancy'];
    $cells = collect($occ['rooms'])->firstWhere('id', $this->room->id)['cells'];
    expect(array_keys(array_filter($cells)))->toEqualCanonicalizing([$this->slots[1]->label, $this->slots[2]->label])
        ->and($occ['slots'][0]['label'])->toBe($this->slots[0]->label);
});

trait StudentStatusHelpers
{
    private User $manager;

    /** @return array{0: Student, 1: Enrollment} */
    private function enrolled(string $first, int $slot = 0, array $extra = []): array
    {
        $s = $this->student(first: $first);

        return [$s, $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input($extra + ['slot_id' => $this->slots[$slot]->id]), $this->owner))];
    }

    private function preview(array $body)
    {
        return $this->actingAs($this->manager)->postJson('/lifecycle/students/preview', $body);
    }

    /** A new idempotency key each time, so a repeat really reaches the service. */
    private function change(array $body)
    {
        return $this->actingAs($this->manager)->withHeader('X-Idempotency-Key', Str::random(24))->postJson('/lifecycle/students/apply', $body);
    }

    private function statusId(string $code): string
    {
        return DB::table('student_statuses')->where('company_id', $this->company->id)->where('code', $code)->value('id');
    }

    private function statusOf(Student $s): string
    {
        return DB::table('students')->join('student_statuses as st', 'st.id', '=', 'students.status_id')->where('students.id', $s->id)->value('st.code');
    }

    /** @return list<int> free seats of the first four hours of the test room */
    private function free(): array
    {
        $map = $this->as($this->branchA, fn () => app(CapacityService::class)->seatMap($this->branchA->id, '2027-03-01', '2027-03-02', 1));

        return array_slice(array_column(collect($map)->firstWhere('room_id', $this->room->id)['slots'], 'free'), 0, 4);
    }

    private function enrolmentStatus(Enrollment $e): string
    {
        return DB::table('enrollments')->where('id', $e->id)->value('status');
    }

    /** Timetable & capacity matrix: students in the test room at the given hour today. */
    private function matrixUsed(int $slot): int
    {
        $rows = $this->actingAs($this->owner)->get('/reporting/matrix?view=rooms&filter[date]=2027-03-01')->assertOk()->viewData('page')['props']['data']['rows'];
        $key = substr((string) $this->slots[$slot]->starts_at, 0, 5).'-'.substr((string) $this->slots[$slot]->ends_at, 0, 5);

        return collect($rows)->firstWhere('label', 'Lab 1')['cells'][$key]['n'] ?? 0;
    }

    /** Dashboard heat map (through the cache): seats used in the test room, all hours together. */
    private function dashboardUsed(): int
    {
        $rooms = $this->actingAs($this->owner)->get('/dashboard')->assertOk()->viewData('page')['props']['dashboard']['occupancy']['rooms'];

        return array_sum(collect($rooms)->firstWhere('id', $this->room->id)['cells']);
    }

    /** Today's desk: hours of the test room with a class. */
    private function deskRows(): int
    {
        return $this->as($this->branchA, fn () => collect(DeskQuery::make()->classesToday())->where('room_id', $this->room->id)->count());
    }
}
