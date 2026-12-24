<?php

namespace App\Events\Calendar;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The working calendar changed (holiday added / edited / removed, weekly off days changed) from `fromDate` onwards.
 * Fired INSIDE the transaction that stores the change: the day and the dates it moves are saved together or not at all. Messages wait
 * for the commit (NotifyTeachers).
 * Owner: catalog. Listeners (billing: CalendarReschedule::apply) must run inside CurrentTenant::runAs($companyId, $branchId, ...).
 * `branchId` null = the change applies to every branch of the company. `reason` is shown on the schedules that move.
 */
final class CalendarChanged
{
    use Dispatchable;

    public function __construct(
        public readonly string $fromDate,
        public readonly string $companyId,
        public readonly ?string $branchId = null,
        public readonly ?string $reason = null,
    ) {}
}
