<?php

namespace App\Listeners\Billing;

use App\Events\Calendar\CalendarChanged;
use App\Models\Academic\Enrollment;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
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

        $this->tenant->runAs($companyId, $branchId, function () use ($from, $branchId) {
            Enrollment::query()->when($branchId === null, fn ($q) => $q->withoutGlobalScope(\App\Models\Scopes\BranchScope::class))
                ->open()
                ->whereIn('id', \App\Models\Academic\EnrollmentItem::query()->select('enrollment_id')
                    ->whereIn('status', ['planned', 'running'])->where('ends_on', '>=', $from->toDateString()))
                ->orderBy('id')
                ->chunkById(200, function ($enrollments) use ($from) {
                    foreach ($enrollments as $e) {
                        try {
                            $this->tenant->runAs($e->company_id, $e->branch_id, fn () => $this->rebuilder->shiftFrom($e, $from, 'calendar changed'));
                        } catch (Throwable $ex) {
                            report($ex);
                        }
                    }
                });
        });
    }
}
