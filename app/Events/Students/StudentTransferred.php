<?php

namespace App\Events\Students;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The student's home branch moved (fired after commit). `branchId` = the new home branch (same as toBranchId).
 * Billing listens (open enrolments / unpaid invoices follow the student or stay, its decision).
 */
final class StudentTransferred implements ShouldDispatchAfterCommit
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
