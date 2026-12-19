<?php

namespace App\Enums;

/** Values of programs.billing_mode: per_course invoices or one single invoice at the start. */
enum BillingMode: string
{
    case PerCourse = 'per_course';
    case Single = 'single';

    public function label(): string
    {
        return match ($this) {
            self::PerCourse => __('One invoice per course'),
            self::Single => __('One invoice at the start'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
