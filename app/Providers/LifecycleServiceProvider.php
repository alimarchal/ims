<?php

namespace App\Providers;

use App\Events\Lifecycle\EnrollmentLifecycleChanged;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Student\Student;
use App\Models\Student\StudentStatusHistory;
use App\Services\Lifecycle\LifecycleRecorder;
use App\Services\Teaching\TeacherNotifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Student lifecycle hooks on models owned by other modules (no change to their code paths):
 *  - every student_status_history row is mirrored into lifecycle_events (from/to, branch, reason, who);
 *  - a new enrolment writes its "enrolled" history row and re-derives the student status (a returning student becomes
 *    active again: "readmitted", the same student record is reused);
 *  - an enrolment status changed outside LifecycleService (branch transfer, nightly completion) is logged as well;
 *  - a teacher attached to a course run is notified after commit.
 * All writes run inside the caller's transaction, so they commit or roll back with it.
 */
class LifecycleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        StudentStatusHistory::created(fn (StudentStatusHistory $h) => app(LifecycleRecorder::class)->mirror($h));
        // remember the status a student had before a manual change, so the mirrored history row knows "from"
        Student::updated(function (Student $s) {
            if ($s->wasChanged('status_id')) {
                $old = $s->getOriginal('status_id');
                LifecycleRecorder::$previous[$s->id] = $old ? DB::table('student_statuses')->where('id', $old)->value('code') : null;
            }
        });

        Enrollment::created(function (Enrollment $e): void {
            $r = app(LifecycleRecorder::class);
            // status may be left to the column default on insert
            $status = $e->status?->value ?? (string) DB::table('enrollments')->where('id', $e->id)->value('status');
            $r->enrollmentEvent($e, 'enrolled', null, $status, $e->enrolled_on->toDateString(), null,
                ['program_id' => $e->program_id]);
            $r->syncStudent($e->student_id, __('New enrolment'));
        });

        Enrollment::updated(function (Enrollment $e): void {
            if (LifecycleRecorder::$quiet || ! $e->wasChanged('status')) {
                return;
            }
            $from = $e->getOriginal('status');
            $from = $from instanceof \BackedEnum ? $from->value : (string) $from;
            $to = $e->status->value;
            $event = in_array($to, ['frozen', 'inactive', 'completed', 'dropped', 'transferred'], true) ? $to : ($to === 'active' ? 'rejoined' : 'status_changed');
            $r = app(LifecycleRecorder::class);
            $r->enrollmentEvent($e, $event, $from, $to, now()->toDateString(), null, ['source' => 'system']);
            if ($to !== 'transferred') { // a branch transfer creates the new enrolment right after: that one re-derives the status
                $r->syncStudent($e->student_id, null);
            }
        });

        // freed or re-booked seats show on the cached dashboards at once
        Event::listen(EnrollmentLifecycleChanged::class, fn (EnrollmentLifecycleChanged $e) => Cache::put('dash:seats:'.$e->companyId, Str::random(8), 3600));

        $notify = function (string $companyId, string $itemId, ?int $teacherId): void {
            if ($teacherId === null) {
                return;
            }
            DB::afterCommit(fn () => app(TeacherNotifier::class)->assigned($companyId, $itemId, $teacherId));
        };
        EnrollmentItem::created(fn (EnrollmentItem $i) => $notify($i->company_id, $i->id, $i->teacher_id ?? DB::table('enrollments')->where('id', $i->enrollment_id)->value('teacher_id')));
        EnrollmentItem::updated(fn (EnrollmentItem $i) => $i->wasChanged('teacher_id') ? $notify($i->company_id, $i->id, $i->teacher_id) : null);
        EnrollmentItemTeacher::created(fn (EnrollmentItemTeacher $t) => $notify($t->company_id, $t->enrollment_item_id, $t->teacher_id));
    }
}
