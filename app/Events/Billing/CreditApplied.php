<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Part of an EARLIER receipt's unallocated credit (advance) was applied to an invoice: a new payment_allocations row
 * (or a larger one) for an existing posted payment. Accounting: move `amount` from student advance to the invoice receivable.
 * (Additive to the module contract; see docs/design/requests/billing-to-accounting.md.)
 */
final class CreditApplied implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $paymentId,
        public readonly string $invoiceId,
        public readonly string $amount,
        public readonly string $companyId,
        public readonly ?string $branchId,
    ) {}
}
