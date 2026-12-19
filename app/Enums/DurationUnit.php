<?php

namespace App\Enums;

/** Unit of courses.duration_value: days = working days, weeks/months = calendar span from the first class. */
enum DurationUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';

    public function label(): string
    {
        return match ($this) {
            self::Days => __('Working days'),
            self::Weeks => __('Weeks'),
            self::Months => __('Months'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
