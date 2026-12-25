<?php

namespace App\Listeners\Billing;

use App\Events\Calendar\CalendarChanged;
use App\Services\Enrollment\CalendarReschedule;
use Illuminate\Support\Facades\DB;

/** CalendarChanged (a holiday added / moved / removed, weekly off days changed) -> the open schedules and their unpaid invoices follow. */
class ShiftSchedulesOnCalendarChange
{
    public function __construct(private readonly CalendarReschedule $schedules) {}

    public function handle(CalendarChanged $event): void
    {
        $this->schedules->apply($event->companyId, $event->branchId, $event->fromDate, $event->reason ?? $this->reason($event));
    }

    /** The reason shown on the schedule ("moved due to holiday: Kashmir Day"). */
    private function reason(CalendarChanged $event): string
    {
        $names = DB::table('holidays')->where('company_id', $event->companyId)->where('date', $event->fromDate)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($event->branchId, fn ($w) => $w->orWhere('branch_id', $event->branchId)))->pluck('name')->all();

        return $names !== [] ? 'holiday: '.implode(', ', $names) : 'calendar changed';
    }
}
