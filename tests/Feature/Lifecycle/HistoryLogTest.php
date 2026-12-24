<?php

namespace Tests\Feature\Lifecycle;

use App\Services\Students\StudentService;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The lifecycle log: manual status changes are mirrored with from/to/who/branch; rows can never be edited or deleted. */
beforeEach(function () {
    DefaultRoles::sync();
});

test('a manual student status change is mirrored into the lifecycle log with from, to, who and branch', function () {
    $s = $this->student();
    $expelled = DB::table('student_statuses')->where('company_id', $this->company->id)->where('code', 'expelled')->value('id');
    $this->as($this->branchA, fn () => app(StudentService::class)->changeStatus($s, $expelled, 'Misconduct', $this->owner));

    $row = DB::table('lifecycle_events')->where('student_id', $s->id)->where('to_status', 'expelled')->first();
    expect($row->event)->toBe('status_changed')
        ->and($row->from_status)->toBe('active')->and($row->to_status)->toBe('expelled')
        ->and($row->reason)->toBe('Misconduct')
        ->and($row->branch_id)->toBe($this->branchA->id)
        ->and((int) $row->created_by)->toBe($this->owner->id);
});

test('the lifecycle log is append-only', function () {
    $s = $this->student();
    $active = DB::table('student_statuses')->where('company_id', $this->company->id)->where('code', 'frozen')->value('id');
    $this->as($this->branchA, fn () => app(StudentService::class)->changeStatus($s, $active, 'Break', $this->owner));
    $id = DB::table('lifecycle_events')->where('student_id', $s->id)->value('id');

    foreach ([fn () => DB::table('lifecycle_events')->where('id', $id)->update(['reason' => 'edited']), fn () => DB::table('lifecycle_events')->where('id', $id)->delete()] as $try) {
        try {
            DB::transaction($try);
            $this->fail('lifecycle event changed');
        } catch (QueryException) {
            // refused by the append-only trigger; the savepoint keeps the test transaction usable
        }
    }
    expect(DB::table('lifecycle_events')->where('id', $id)->value('reason'))->toBe('Break');
});

test('event names and statuses are checked by the database', function () {
    $s = $this->student();
    expect(fn () => DB::table('lifecycle_events')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'branch_id' => $this->branchA->id,
        'student_id' => $s->id, 'event' => 'teleported', 'effective_on' => '2027-03-01', 'created_at' => now()]))->toThrow(QueryException::class);
});
