<?php

namespace App\Services\Billing;

use App\Models\Platform\Setting;

/**
 * Billing knobs (settings table, branch overrides company). Keys:
 *  - billing.invoice_lead_days   (5)  a course's tuition invoice is ISSUED this many days before the course starts (due on the start day)
 *  - billing.opening_due_days    (5)  the admission invoice is due this many days after enrolment
 *  - billing.closing_lead_days   (7)  certificate / diploma charges are issued this many days before the last course ends (due on that day)
 *  - billing.reminder_template   ('fee_overdue') message template key used by "send reminder"
 */
final class BillingSettings
{
    public function __construct(private readonly ?string $companyId = null, private readonly ?string $branchId = null) {}

    public static function for(?string $companyId, ?string $branchId): self
    {
        return new self($companyId, $branchId);
    }

    public function invoiceLeadDays(): int
    {
        return $this->int('billing.invoice_lead_days', 5);
    }

    public function openingDueDays(): int
    {
        return $this->int('billing.opening_due_days', 5);
    }

    public function closingLeadDays(): int
    {
        return $this->int('billing.closing_lead_days', 7);
    }

    public function reminderTemplate(): string
    {
        return (string) (Setting::lookup('billing.reminder_template', 'fee_overdue', $this->companyId, $this->branchId) ?: 'fee_overdue');
    }

    private function int(string $key, int $default): int
    {
        $v = Setting::lookup($key, $default, $this->companyId, $this->branchId);

        return max(0, min(90, is_numeric($v) ? (int) $v : $default));
    }
}
