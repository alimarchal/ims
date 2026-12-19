<?php

namespace App\Events\Lifecycle;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An enrolment was frozen, marked inactive, re-joined, dropped or completed by a person (LifecycleService).
 * Fired after commit. Listeners: teacher notifications (student left / returned).
 */
final class EnrollmentLifecycleChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $itemIds course runs whose status changed */
    public function __construct(
        public readonly string $enrollmentId,
        public readonly string $studentId,
        public readonly string $action,
        public readonly string $fromStatus,
        public readonly string $toStatus,
        public readonly array $itemIds,
        public readonly string $companyId,
        public readonly string $branchId,
    ) {}
}
