<?php

namespace App\Services\Billing;

use App\Enums\FeeKind;
use App\Enums\InvoiceStatus;
use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceRepriced;
use App\Events\Billing\InvoiceVoided;
use App\Exceptions\RuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Billing\PaymentAllocation;
use App\Models\Fee\FeeType;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Calendar\WorkingCalendar;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Invoice life cycle: scheduled (no number, editable) -> issued (legal number, gapless per branch+year, InvoiceIssued)
 * -> partial / paid (derived by the database from allocations) | void (with reason, InvoiceVoided when it had been issued).
 * Totals, paid amount, balance and the issued/partial/paid status are maintained by database triggers: never set from PHP.
 */
class InvoiceService
{
    public function __construct(
        private readonly NumberSequenceService $numbers,
        private readonly AuditLogger $audit,
        private readonly CurrentTenant $tenant,
    ) {}

    /** Give a scheduled invoice its number and make it payable now (no-op when already issued). */
    public function issue(Invoice $invoice, ?CarbonImmutable $on = null): Invoice
    {
        return DbRules::guard(fn () => DB::transaction(function () use ($invoice, $on) {
            /** @var Invoice $locked */
            $locked = Invoice::allBranches()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== InvoiceStatus::Scheduled) {
                return $locked;
            }

            // on hold while the enrolment is frozen / inactive (student lifecycle): released on re-join
            if ($locked->getAttribute('held_at') !== null) {
                throw new RuleViolation('invoice_held', __('This invoice is on hold because the enrolment is frozen or inactive. Re-activate the enrolment first.'));
            }

            if ((float) $locked->total <= 0 && ! InvoiceLine::query()->where('invoice_id', $locked->id)->exists()) {
                throw new RuleViolation('invoice_empty', __('An invoice without lines cannot be issued.'));
            }

            $issueDate = $on !== null && $on->lt($locked->issue_date) ? $on : $locked->issue_date;
            $locked->forceFill([
                'number' => $this->numbers->next('invoice', $locked->branch_id, $issueDate, $locked->company_id),
                'status' => InvoiceStatus::Issued->value,
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $locked->due_date->lt($issueDate) ? $issueDate->toDateString() : $locked->due_date->toDateString(),
            ])->save();

            event(new InvoiceIssued($locked->id, $locked->company_id, $locked->branch_id));

            return $locked->refresh();
        }));
    }

    /**
     * Issue every scheduled invoice whose issue date has come (all companies; the daily command). Each invoice is its own
     * transaction, so one bad invoice never blocks the others. Returns the number issued.
     */
    public function issueDue(string $asOf): int
    {
        $count = 0;
        $rows = $this->tenant->withoutTenancy(fn () => DB::table('invoices')
            ->where('status', 'scheduled')->whereNull('held_at')->where('issue_date', '<=', $asOf)
            ->orderBy('company_id')->orderBy('branch_id')->orderBy('issue_date')->orderBy('id')
            ->get(['id', 'company_id', 'branch_id']));

        foreach ($rows as $row) {
            $this->tenant->runAs($row->company_id, $row->branch_id, function () use ($row, &$count) {
                $invoice = Invoice::query()->find($row->id);
                if ($invoice !== null && $invoice->status === InvoiceStatus::Scheduled) {
                    try {
                        $this->issue($invoice);
                        $count++;
                    } catch (RuleViolation) {
                        // empty invoice: left scheduled for a person to fix
                    }
                }
            });
        }

        return $count;
    }

    /**
     * Void with a reason. Money already allocated to the invoice is released back to the student's credit (the receipts stay
     * valid). A paid invoice is voided the same way (its receipts become advance/credit, refundable).
     */
    public function void(Invoice $invoice, string $reason, ?User $actor = null): Invoice
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuleViolation('reason_required', __('A reason is required.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($invoice, $reason, $actor) {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Void) {
                throw new RuleViolation('invoice_void', DbRules::message('invoice_void'));
            }

            $released = PaymentAllocation::query()->where('invoice_id', $locked->id)->sum('amount');
            PaymentAllocation::query()->where('invoice_id', $locked->id)->delete();

            $wasIssued = $locked->number !== null;
            $locked->refresh()->forceFill([
                'status' => InvoiceStatus::Void->value,
                'voided_at' => now(),
                'voided_by' => $actor?->id,
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->log('invoice.voided', $locked, ['number' => $locked->number, 'reason' => $reason, 'released_to_credit' => (string) $released]);

            if ($wasIssued) {
                event(new InvoiceVoided($locked->id, $reason, $locked->company_id, $locked->branch_id));
            }

            return $locked;
        }));
    }

    /**
     * Edit an invoice before it is issued (scheduled only): dates and lines.
     *
     * @param  array{issue_date?: string, due_date?: string, lines?: list<array{id?: ?string, fee_type_id?: string, description: string, qty?: int, unit_amount: string|float, discount_amount?: string|float}>}  $data
     */
    public function updateScheduled(Invoice $invoice, array $data): Invoice
    {
        return DbRules::guard(fn () => DB::transaction(function () use ($invoice, $data) {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== InvoiceStatus::Scheduled) {
                throw new RuleViolation('invoice_issued', __('Only a scheduled invoice (not issued yet) can be edited. Void it and create a new one instead.'));
            }

            $issue = CarbonImmutable::parse($data['issue_date'] ?? $locked->issue_date);
            $due = CarbonImmutable::parse($data['due_date'] ?? $locked->due_date);
            if ($due->lt($issue)) {
                throw new RuleViolation('invoice_dates', __('The due date cannot be before the issue date.'));
            }

            $old = (string) $locked->total;
            if (! $due->isSameDay($locked->due_date)) {   // a due date set by hand is this invoice's own: courses that move do not change it
                $closed = WorkingCalendar::for($locked->company_id, $locked->branch_id)->isHoliday($due);
                $locked->forceFill(['due_anchor' => $due->toDateString(), 'due_offset' => $closed ? null : 0, 'due_late_since' => null]);
            }
            $locked->forceFill(['issue_date' => $issue->toDateString(), 'due_date' => $due->toDateString()])->save();

            if (array_key_exists('lines', $data)) {
                $keep = [];
                foreach (array_values($data['lines']) as $i => $row) {
                    $unit = number_format((float) $row['unit_amount'], 2, '.', '');
                    $disc = number_format((float) ($row['discount_amount'] ?? 0), 2, '.', '');
                    $qty = max(1, (int) ($row['qty'] ?? 1));
                    if (Money::cmp($disc, Money::mul($unit, $qty)) > 0) {
                        throw new RuleViolation('discount_too_high', __('A discount cannot be larger than its line.'));
                    }

                    $line = ! empty($row['id']) ? InvoiceLine::query()->where('invoice_id', $locked->id)->whereKey($row['id'])->first() : null;
                    if ($line === null) {
                        $type = FeeType::query()->findOrFail($row['fee_type_id'] ?? null);
                        $line = new InvoiceLine(['fee_type_id' => $type->id]);
                        $line->invoice_id = $locked->id;
                    }

                    $line->fill(['description' => mb_substr(trim($row['description']), 0, 160), 'qty' => $qty, 'unit_amount' => $unit, 'discount_amount' => $disc, 'sort' => $i + 1]);
                    $line->save();
                    $keep[] = $line->id;
                }

                InvoiceLine::query()->where('invoice_id', $locked->id)->whereNotIn('id', $keep)->delete();
            }

            $locked->refresh();
            if (Money::cmp($old, (string) $locked->total) !== 0) {
                $this->audit->log('invoice.edited', $locked, ['old_total' => $old, 'new_total' => (string) $locked->total]);
            }

            return $locked;
        }));
    }

    /**
     * Add a charge line (fine or extra) to an unpaid invoice; fires InvoiceRepriced when the invoice was already issued.
     */
    public function addLine(Invoice $invoice, FeeType $type, string $description, string $amount, ?string $feeRateId = null): InvoiceLine
    {
        return DbRules::guard(fn () => DB::transaction(function () use ($invoice, $type, $description, $amount, $feeRateId) {
            /** @var Invoice $locked */
            $locked = Invoice::allBranches()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $old = (string) $locked->total;
            $sort = (int) InvoiceLine::query()->where('invoice_id', $locked->id)->max('sort') + 1;

            $line = new InvoiceLine(['fee_type_id' => $type->id, 'description' => mb_substr($description, 0, 160), 'qty' => 1,
                'unit_amount' => $amount, 'discount_amount' => '0.00', 'sort' => $sort, 'fee_rate_id' => $feeRateId]);
            $line->invoice_id = $locked->id;
            $line->save();

            $locked->refresh();
            if ($locked->status !== InvoiceStatus::Scheduled) {
                event(new InvoiceRepriced($locked->id, $old, (string) $locked->total, $locked->company_id, $locked->branch_id));
            }

            return $line;
        }));
    }

    public static function isFine(FeeType $type): bool
    {
        return $type->kind === FeeKind::Fine;
    }
}
