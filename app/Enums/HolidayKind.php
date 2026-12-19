<?php

namespace App\Enums;

/** Values of holidays.kind (database CHECK constraint lists the same values). */
enum HolidayKind: string
{
    case Public = 'public';
    case Religious = 'religious';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Public => __('Public'),
            self::Religious => __('Religious'),
            self::Custom => __('Custom'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
