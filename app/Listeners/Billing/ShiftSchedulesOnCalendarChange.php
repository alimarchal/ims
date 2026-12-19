<?php

namespace App\Listeners\Billing;

use App\Events\Calendar\CalendarChanged;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Scopes\BranchScope;
use App\Services\Audit\AuditLogger;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * CalendarChanged (a holiday added / moved / removed, weekly off days changed) -> re-lay the not-started course runs of every
 * open enrolment touching the change (only that branch when the change is branch-specific) on working days; unpaid invoices follow.
 */
class ShiftSchedulesOnCalendarChange
{
    public function __construct(private readonly ScheduleRebuilder $rebuilder, private readonly CurrentTenant $tenant) {}

    public function handle(CalendarChanged $event): void
    {
        $from = CarbonImmutable::parse($event->fromDate);
        $companyId = $event->companyId;
        $branchId = property_exists($event, 'branchId') ? $event->branchId : null;

        // the reason shown on the schedule ("moved due to holiday: Kashmir Day")
        $names = DB::table('holidays')->where('company_id', $companyId)->where('date', $from->toDateString())
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($w) => $w->orWhere('branch_id', $branchId)))->pluck('name')->all();
        $reason = $names !== [] ? 'holiday: '.implode(', ', $names) : 'calendar changed';
        $shifted = 0;
        $runs = 0;

        $this->tenant->runAs($companyId, $branchId, function () use ($from, $branchId, $reason, &$shifted, &$runs) {
            Enrollment::query()->when($branchId === null, fn ($q) => $q->withoutGlobalScope(BranchScope::class))
                ->open()
                ->whereIn('id', EnrollmentItem::query()->select('enrollment_id')
                    ->whereIn('status', ['planned', 'running'])->where('ends_on', '>=', $from->toDateString()))
                ->orderBy('id')
                ->chunkById(200, function ($enrollments) use ($from, $reason, &$shifted, &$runs) {
                    foreach ($enrollments as $e) {
                        try {
                            $moved = $this->tenant->runAs($e->company_id, $e->branch_id, fn () => $this->rebuilder->shiftFrom($e, $from, $reason));
                            $shifted += $moved > 0 ? 1 : 0;
                            $runs += $moved;
                        } catch (Throwable $ex) {
                            report($ex);
                        }
                    }
                });

            // one log line for the office: how many enrolments moved
            app(AuditLogger::class)->log('calendar.schedules_shifted', null, [
                'from' => $from->toDateString(), 'branch_id' => $branchId, 'reason' => $reason, 'enrollments' => $shifted, 'runs' => $runs,
            ]);
        });
    }
}
