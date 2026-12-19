<?php

namespace App\Enums;

/** Values of invoices.status (database CHECK constraint lists the same values). */
enum InvoiceStatus: string
{
    case Scheduled = 'scheduled';
    case Issued = 'issued';
    case Partial = 'partial';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Scheduled'),
            self::Issued => __('Issued'),
            self::Partial => __('Partial'),
            self::Paid => __('Paid'),
            self::Void => __('Void'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
