<?php

namespace App\Events\Students;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The student's home branch moved. `branchId` = the new home branch (same as toBranchId).
 * Dispatched INSIDE the transfer transaction: Billing's listener moves the open enrolments in the same transaction, so a
 * failure there rolls the whole transfer back (student, transfer record, enrolments, invoices: all or nothing).
 * Queued listeners must set afterCommit.
 */
final class StudentTransferred
{
    use Dispatchable;

    public function __construct(
        public readonly string $studentId,
        public readonly string $fromBranchId,
        public readonly string $toBranchId,
        public readonly string $companyId,
        public readonly string $branchId,
    ) {}
}
