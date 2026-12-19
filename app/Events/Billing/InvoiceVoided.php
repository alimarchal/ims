<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Billing domain event (owner: billing). Dispatched after the surrounding DB transaction commits. */
final class InvoiceVoided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $invoiceId,
        public readonly string $reason,
        public readonly string $companyId,
        public readonly ?string $branchId,
    ) {}
}
