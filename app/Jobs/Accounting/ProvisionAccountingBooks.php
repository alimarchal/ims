<?php

namespace App\Jobs\Accounting;

use App\Services\Accounting\AccountingBridge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Gives a new institute / branch its accounting books (company, branches, chart, periods, voucher series) right after the
 * company or branch row is committed. Never blocks onboarding: a failure is reported and the scheduled
 * `ims:accounting:provision --only-missing` (every 10 minutes) heals it. Idempotent (the bridge row-locks and skips what exists).
 */
class ProvisionAccountingBooks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly string $companyId)
    {
        $this->afterCommit();
    }

    /** Called from the Company / Branch `created` hooks. */
    public static function forCompany(string $companyId): void
    {
        if (! config('ims.accounting.auto_provision', true)) {
            return;
        }

        try {
            static::dispatch($companyId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function handle(AccountingBridge $bridge): void
    {
        try {
            $bridge->provision($this->companyId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
