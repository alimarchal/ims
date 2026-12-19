<?php

namespace App\Enums;

/** Values of enrollments.status (database CHECK constraint lists the same values). */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Dropped = 'dropped';
    case Frozen = 'frozen';
    case Transferred = 'transferred';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Completed => __('Completed'),
            self::Dropped => __('Dropped'),
            self::Frozen => __('Frozen'),
            self::Transferred => __('Transferred'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
