<?php

namespace App\Services\Billing;

use App\Enums\DiscountType;
use App\Enums\FeeKind;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Fee\FeeType;
use App\Models\Fee\LateFeeRule;
use App\Notifications\ImsNotification;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Late fines. For every unsettled ISSUED invoice whose due date + grace days of the rule in force has passed, add ONE fine line
 * (fee type of the rule): percent of the invoice's net fee (fines excluded) or a flat amount, capped by the rule's cap.
 * Idempotent: an invoice that already carries a fine line is skipped, so running the command twice changes nothing.
 * A due date on a closed day counts from the next open day. The rule: branch-specific beats company-wide, effective on the run date.
 */
class LateFeeService
{
    public function __construct(private readonly InvoiceService $invoices, private readonly CurrentTenant $tenant) {}

    /** All companies (daily command). Returns the number of fines added. */
    public function applyAll(string $asOf): int
    {
        $pairs = $this->tenant->withoutTenancy(fn () => DB::table('invoices')->whereIn('status', ['issued', 'partial'])
            ->where('due_date', '<', $asOf)->distinct()->get(['company_id', 'branch_id']));

        $count = 0;
        foreach ($pairs as $p) {
            $added = $this->tenant->runAs($p->company_id, $p->branch_id, fn () => $this->applyForCurrentBranch($asOf));
            $count += $added;
            if ($added > 0) {
                Notifier::safely(fn () => app(Notifier::class)->toPermission('invoices.view', $p->company_id, $p->branch_id, new ImsNotification('warning',
                    ['en' => 'Late fees added', 'ur' => 'لیٹ فیس شامل ہو گئی'],
                    ['en' => "A late fee was added to {$added} overdue invoice(s).", 'ur' => "{$added} واجب الادا انوائس پر لیٹ فیس لگا دی گئی۔"],
                    '/billing/defaulters', 'invoices', $p->company_id, $p->branch_id, "late_fees:{$p->branch_id}:{$asOf}")));
            }
        }

        return $count;
    }

    /** Current tenant company + branch. */
    public function applyForCurrentBranch(string $asOf): int
    {
        $branchId = $this->tenant->branchId();
        $rule = LateFeeRule::query()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where('effective_from', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOf))
            ->orderByRaw('(branch_id IS NOT NULL) DESC')->first();

        if ($rule === null) {
            return 0;
        }

        /** @var FeeType $type */
        $type = FeeType::query()->findOrFail($rule->fee_type_id);
        $fineTypes = FeeType::query()->where('kind', FeeKind::Fine->value)->pluck('id');
        $cutoff = CarbonImmutable::parse($asOf)->subDays($rule->grace_days)->toDateString();

        $ids = Invoice::query()->outstanding()->where('due_date', '<', $cutoff)
            ->whereNotIn('id', InvoiceLine::query()->select('invoice_id')->whereIn('fee_type_id', $fineTypes))
            ->orderBy('due_date')->pluck('id');

        $calendar = WorkingCalendar::current();
        $count = 0;
        foreach ($ids as $id) {
            $invoice = Invoice::query()->find($id);
            if ($calendar->firstWorkingDayFrom($invoice->due_date)->addDays($rule->grace_days)->toDateString() >= $asOf) {
                continue; // due on a closed day: nobody could pay before the next open day
            }
            $base = Money::sub((string) $invoice->subtotal, (string) $invoice->discount_total);
            $fine = $rule->type === DiscountType::Percent
                ? Money::percent($base, (string) $rule->value)
                : Money::add((string) $rule->value, '0');
            if ($rule->cap !== null && Money::cmp($fine, (string) $rule->cap) > 0) {
                $fine = Money::add((string) $rule->cap, '0');
            }
            if (Money::cmp($fine, '0') <= 0) {
                continue;
            }

            $added = DB::transaction(function () use ($invoice, $type, $fine, $fineTypes) {
                // re-check under the invoice lock (two runs at the same time)
                $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();
                if (! in_array($locked?->status?->value, ['issued', 'partial'], true)) {
                    return false;
                }
                if (InvoiceLine::query()->where('invoice_id', $invoice->id)->whereIn('fee_type_id', $fineTypes)->exists()) {
                    return false;
                }
                $this->invoices->addLine($invoice, $type, __('Late payment fine (due :date)', ['date' => $invoice->due_date->format('d-M-Y')]), $fine);

                return true;
            }, 3);
            $count += $added ? 1 : 0;
        }

        return $count;
    }
}
