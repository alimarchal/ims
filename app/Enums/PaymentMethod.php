<?php

namespace App\Enums;

/** Values of payments.method / refunds.method (database CHECK constraint lists the same values). */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Cheque = 'cheque';
    case Jazzcash = 'jazzcash';
    case Easypaisa = 'easypaisa';
    case Card = 'card';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Cash'),
            self::Bank => __('Bank transfer'),
            self::Cheque => __('Cheque'),
            self::Jazzcash => __('JazzCash'),
            self::Easypaisa => __('Easypaisa'),
            self::Card => __('Card'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
