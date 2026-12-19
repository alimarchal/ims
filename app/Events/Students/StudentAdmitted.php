<?php

namespace App\Events\Students;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A student was admitted (fired after the admission transaction commits). Listeners: billing, messaging, dashboard. */
final class StudentAdmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $studentId,
        public readonly string $companyId,
        public readonly string $branchId,
    ) {}
}
