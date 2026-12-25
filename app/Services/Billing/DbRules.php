<?php

namespace App\Services\Billing;

use App\Exceptions\RuleViolation;
use Closure;
use Illuminate\Database\QueryException;

/**
 * Maps the stable reason prefixes raised by the billing/enrolment database triggers and constraints ("invoice_locked: ...",
 * "payment_overallocated: ...", unique/check names) to RuleViolation with a human message. Anything else is re-thrown.
 *
 *     DbRules::guard(fn () => $payment->save());
 */
final class DbRules
{
    /** @return array<string, string> reason => message */
    public static function messages(): array
    {
        return [
            'invoice_locked' => __('This invoice is paid or void, so its lines can no longer change.'),
            'invoice_void' => __('This invoice is void and cannot change.'),
            'invoice_immutable' => __('Student, branch and number of an issued invoice cannot change.'),
            'invoice_delete_forbidden' => __('An issued invoice is never deleted: void it instead.'),
            'invoice_overpaid' => __('The amount is more than the balance of the invoice. Someone may have just collected it: reload and try again.'),
            'invoice_void_paid' => __('An invoice with payments cannot be voided until the payments are released.'),
            'payment_overallocated' => __('The receipt does not have that much unallocated money left.'),
            'payment_immutable' => __('A receipt cannot be edited: void it and enter a new one.'),
            'payment_void' => __('This receipt is already void.'),
            'payment_has_refunds' => __('Void the refunds of this receipt first.'),
            'allocation_invalid' => __('The receipt and the invoice must belong to the same student, and the invoice must not be void.'),
            'refund_invalid' => __('Only a posted receipt can be refunded.'),
            'refund_void' => __('This refund is already void.'),
            'delete_forbidden' => __('Financial records are voided, never deleted.'),
            'refund_immutable' => __('A refund cannot be edited: cancel it and enter a new one.'),
            'day_closed' => __('This day is already closed for the branch.'),
            'enrollment_exists' => __('The student already has an open enrolment in this program.'),
            'seat_unavailable' => __('No free seat is left in that room and time slot.'),
            'number_taken' => __('That document number is already used. Please try again.'),
        ];
    }

    public static function message(string $reason): string
    {
        return self::messages()[$reason] ?? __('The change was refused by a business rule (:reason).', ['reason' => $reason]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function guard(Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (QueryException $e) {
            throw self::translate($e) ?? $e;
        }
    }

    public static function translate(QueryException $e): ?RuleViolation
    {
        $msg = $e->getMessage();

        if (preg_match('/(?:ERROR:\s+|\]: <<[^>]*>>: \d+ )([a-z_]+):/', $msg, $m) && isset(self::messages()[$m[1]])) {
            return new RuleViolation($m[1], self::message($m[1]));
        }

        $map = [
            'invoices_overpaid_chk' => 'invoice_overpaid',
            'invoices_void_unpaid_chk' => 'invoice_void_paid',
            'enrollments_one_open_uq' => 'enrollment_exists',
            'payments_number_uq' => 'number_taken',
            'invoices_number_uq' => 'number_taken',
            'cash_closings_day_uq' => 'day_closed',
        ];

        foreach ($map as $constraint => $reason) {
            if (str_contains($msg, $constraint)) {
                return new RuleViolation($reason, self::message($reason));
            }
        }

        return null;
    }
}
