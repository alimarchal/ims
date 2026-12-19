<?php

namespace App\Listeners\Billing;

use App\Events\Students\StudentTransferred;
use App\Services\Enrollment\EnrollmentTransfer;

/**
 * StudentTransferred -> unissued schedule moves to the new branch, issued invoices stay with the issuing branch
 * (see EnrollmentTransfer). Runs after the transfer committed (the event dispatches after commit).
 */
class MoveEnrollmentsOnTransfer
{
    public function __construct(private readonly EnrollmentTransfer $transfer) {}

    public function handle(StudentTransferred $event): void
    {
        $this->transfer->handle($event->companyId, $event->studentId, $event->fromBranchId, $event->toBranchId);
    }
}
