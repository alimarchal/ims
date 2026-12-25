<?php

namespace Tests\Feature\Lifecycle;

use App\Models\Student\Student;
use App\Models\User;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Notifications\NotificationDigest;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;

uses(StatusNotificationsHelpers::class);

/** Staff hear about enrolments and status changes; a bulk change is one line for everybody else and none for the person who did it. */
beforeEach(function () {
    DefaultRoles::sync();
    $this->manager = $this->cashier('branch_manager');
    $this->reception = $this->cashier('receptionist');
});

test('bulk status change gives one summary and a single change names the student', function () {
    $students = collect(['Ali', 'Sara', 'Omar'])->map(fn ($name) => $this->student(first: $name));
    app(NotificationDigest::class)->flush();
    DB::table('notifications')->delete();

    $this->actingAs($this->manager)->postJson('/lifecycle/students/apply', ['student_ids' => $students->pluck('id')->all(), 'action' => 'freeze', 'reason' => 'Summer break'])
        ->assertOk()->assertJson(['done' => 3]);
    expect($this->bodies($this->reception, 'status:'))->toBe(['3 students are now frozen.'])
        ->and($this->bodies($this->manager, 'status:'))->toBe([]);

    $this->actingAs($this->manager)->postJson('/lifecycle/students/apply', ['student_ids' => [$students[0]->id], 'action' => 'rejoin', 'reason' => 'Back'])
        ->assertOk()->assertJson(['done' => 1]);
    $bodies = $this->bodies($this->reception, 'status:');
    // the test clock stands still, so the order of the two is not defined
    $new = array_values(array_diff($bodies, ['3 students are now frozen.']));
    expect($bodies)->toHaveCount(2)->and($new)->toHaveCount(1)->and($new[0])->toContain('Ali')->toContain('active again');
});

test('a new enrolment is announced', function () {
    /** @var Student $s */
    $s = $this->student(first: 'Hina');
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));
    app(NotificationDigest::class)->flush();

    $bodies = $this->bodies($this->manager, 'enrolled:');
    expect($bodies)->toHaveCount(1)->and($bodies[0])->toContain('Hina');
});

trait StatusNotificationsHelpers
{
    private User $manager;

    private User $reception;

    /** @return list<string> */
    private function bodies(User $u, string $prefix): array
    {
        return DB::table('notifications')->where('notifiable_id', (string) $u->id)->where('dedupe_key', 'like', $prefix.'%')->orderBy('created_at')->pluck('data')
            ->map(fn ($d) => json_decode((string) $d, true)['body']['en'])->all();
    }
}
