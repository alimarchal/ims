<?php

namespace App\Enums;

/** Values of reminder_rules.event (database CHECK constraint lists the same values). */
enum ReminderEvent: string
{
    case FeeDue = 'fee_due';
    case FeeOverdue = 'fee_overdue';
    case PaymentReceived = 'payment_received';
    case ClassStart = 'class_start';
    case Birthday = 'birthday';

    public function label(): string
    {
        return match ($this) {
            self::FeeDue => __('Fee due'),
            self::FeeOverdue => __('Fee overdue'),
            self::PaymentReceived => __('Payment received'),
            self::ClassStart => __('Class start'),
            self::Birthday => __('Birthday'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
