<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Billing domain event (owner: billing). Dispatched after the surrounding DB transaction commits. */
final class InvoiceRepriced implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $invoiceId,
        public readonly string $oldTotal,
        public readonly string $newTotal,
        public readonly string $companyId,
        public readonly ?string $branchId,
    ) {}
}
