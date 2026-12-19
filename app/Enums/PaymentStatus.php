<?php

namespace App\Enums;

/** Values of payments.status / refunds.status (database CHECK constraint lists the same values). */
enum PaymentStatus: string
{
    case Posted = 'posted';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Posted => __('Posted'),
            self::Void => __('Void'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
