<?php

namespace App\Services\Billing;

use App\Models\Platform\Setting;

/**
 * Billing knobs (settings table, branch overrides company). Keys:
 *  - billing.invoice_lead_days   (5)  a course's tuition invoice is ISSUED this many days before the course starts (due on the start day)
 *  - billing.opening_due_days    (5)  the admission invoice is due this many days after enrolment
 *  - billing.closing_lead_days   (7)  certificate / diploma charges are issued this many days before the last course ends (due on that day)
 *  - billing.manual_discount_enabled      (true) a discount may be typed at enrolment besides schemes and coupons
 *  - billing.manual_discount_max_percent  (100)  ceiling of that discount, in percent of the fees
 *  - billing.holiday_moves_due   (true) a holiday added later moves the due dates of the courses it moves
 *  - billing.holiday_returns_due (true) removing that holiday brings those due dates back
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

    public function manualDiscountEnabled(): bool
    {
        return $this->on('billing.manual_discount_enabled');
    }

    public function holidayMovesDue(): bool
    {
        return $this->on('billing.holiday_moves_due');
    }

    public function holidayReturnsDue(): bool
    {
        return $this->on('billing.holiday_returns_due');
    }

    /** Percent with 2 decimals, 0.00 to 100.00. */
    public function manualDiscountMaxPercent(): string
    {
        $v = Setting::lookup('billing.manual_discount_max_percent', 100, $this->companyId, $this->branchId);

        return Money::fmt(max(0, min(10000, is_numeric($v) ? Money::cents((string) $v) : 10000)));
    }

    public function reminderTemplate(): string
    {
        return (string) (Setting::lookup('billing.reminder_template', 'fee_overdue', $this->companyId, $this->branchId) ?: 'fee_overdue');
    }

    private function on(string $key): bool
    {
        return filter_var(Setting::lookup($key, true, $this->companyId, $this->branchId) ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    private function int(string $key, int $default): int
    {
        $v = Setting::lookup($key, $default, $this->companyId, $this->branchId);

        return max(0, min(90, is_numeric($v) ? (int) $v : $default));
    }
}
