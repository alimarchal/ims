<?php

namespace App\Events\Certificates;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Certificates domain event (owner: certificates). Dispatched after the issuing transaction commits. */
final class CertificateIssued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $issueId,
        public readonly string $companyId,
        public readonly ?string $branchId,
    ) {}
}
