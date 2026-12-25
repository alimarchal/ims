<?php

namespace App\Listeners\Accounting;

use App\Events\Billing\CreditApplied;
use App\Events\Billing\CreditMoved;
use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceRepriced;
use App\Events\Billing\InvoiceVoided;
use App\Events\Billing\PaymentPosted;
use App\Events\Billing\PaymentVoided;
use App\Events\Billing\RefundIssued;
use App\Events\Billing\RefundVoided;
use App\Services\Accounting\AccountingBridge;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

/**
 * Billing events -> ledger (auto-discovered listener; queued on the database queue, after the billing transaction commits).
 * Every handler is idempotent: the bridge converges the ledger to the IMS document (acc_postings idempotency keys + per-source
 * advisory lock), so retries, duplicates and out-of-order delivery are harmless. Discounts/concessions travel inside the invoice
 * (credit note to the concession expense account); repricing books only the difference.
 */
class PostBillingToLedger implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(private readonly AccountingBridge $bridge) {}

    public function handleInvoiceIssued(InvoiceIssued $event): void
    {
        $this->sync(fn () => $this->bridge->syncInvoice($event->companyId, $event->invoiceId));
    }

    public function handleInvoiceRepriced(InvoiceRepriced $event): void
    {
        $this->sync(fn () => $this->bridge->syncInvoice($event->companyId, $event->invoiceId));
    }

    public function handleInvoiceVoided(InvoiceVoided $event): void
    {
        $this->sync(fn () => $this->bridge->syncInvoice($event->companyId, $event->invoiceId));
    }

    public function handlePaymentPosted(PaymentPosted $event): void
    {
        $this->sync(fn () => $this->bridge->syncPayment($event->companyId, $event->paymentId));
    }

    public function handlePaymentVoided(PaymentVoided $event): void
    {
        $this->sync(fn () => $this->bridge->syncPayment($event->companyId, $event->paymentId));
    }

    /** An earlier receipt's advance was applied to an invoice: the receipt's allocations are mirrored again. */
    public function handleCreditApplied(CreditApplied $event): void
    {
        $this->sync(fn () => $this->bridge->syncPayment($event->companyId, $event->paymentId));
    }

    public function handleRefundIssued(RefundIssued $event): void
    {
        $this->sync(fn () => $this->bridge->syncRefund($event->companyId, $event->refundId));
    }

    public function handleRefundVoided(RefundVoided $event): void
    {
        $this->sync(fn () => $this->bridge->syncRefund($event->companyId, $event->refundId));
    }

    /** Advance that followed a student to another branch: out of the old branch's books, into the new one's. */
    public function handleCreditMoved(CreditMoved $event): void
    {
        $this->sync(function () use ($event) {
            $this->bridge->syncRefund($event->companyId, $event->refundId);
            $this->bridge->syncPayment($event->companyId, $event->paymentId);
        });
    }

    /** A document that no longer exists (rolled back, unknown id) has nothing to post: skip it instead of retrying forever. */
    private function sync(callable $fn): void
    {
        try {
            $fn();
        } catch (ModelNotFoundException $e) {
            Log::warning('accounting: billing document not found, nothing posted', ['model' => $e->getModel(), 'ids' => $e->getIds()]);
        }
    }
}
