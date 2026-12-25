<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A student's advance moved to another branch: $refundId at the old one, $paymentId at the new one. Not a PaymentPosted: nobody paid
 * anything, so no receipt message and no "payment received" notification. Dispatched after the surrounding DB transaction commits.
 */
final class CreditMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $refundId,
        public readonly string $paymentId,
        public readonly string $companyId,
        public readonly ?string $branchId,
    ) {}
}
