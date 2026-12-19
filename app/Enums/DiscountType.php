<?php

namespace App\Enums;

/** Values of discount_schemes.type / enrollment_discounts.type / late_fee_rules.type (database CHECK constraint lists the same values). */
enum DiscountType: string
{
    case Percent = 'percent';
    case Flat = 'flat';

    public function label(): string
    {
        return match ($this) {
            self::Percent => __('Percent'),
            self::Flat => __('Flat'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
