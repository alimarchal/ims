<?php

namespace App\Events\Calendar;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The working calendar changed (holiday added / edited / removed, weekly off days changed) from `fromDate` onwards.
 * Owner: catalog. Listeners (billing: ScheduleRebuilder::shiftFrom) must run inside CurrentTenant::runAs($companyId, $branchId, ...).
 * `branchId` null = the change applies to every branch of the company.
 */
final class CalendarChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $fromDate,
        public readonly string $companyId,
        public readonly ?string $branchId = null,
    ) {}
}
