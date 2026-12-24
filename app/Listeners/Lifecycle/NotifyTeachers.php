<?php

namespace App\Listeners\Lifecycle;

use App\Events\Calendar\CalendarChanged;
use App\Events\Lifecycle\EnrollmentLifecycleChanged;
use App\Services\Teaching\TeacherNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Lifecycle and calendar events -> teacher notifications (auto-discovered listener; sent after the commit).
 * TeacherNotifier swallows and reports its own failures, so the business flow is never broken by a notification.
 */
class NotifyTeachers
{
    public function __construct(private readonly TeacherNotifier $teachers) {}

    public function handleEnrollmentLifecycleChanged(EnrollmentLifecycleChanged $e): void
    {
        $this->teachers->lifecycle($e->companyId, $e->branchId, $e->studentId, $e->enrollmentId, $e->action, $e->itemIds, now()->format('YmdHis'));
    }

    public function handleCalendarChanged(CalendarChanged $e): void
    {
        DB::afterCommit(fn () => $this->teachers->calendarChanged($e->companyId, $e->branchId, $e->fromDate));
    }
}
