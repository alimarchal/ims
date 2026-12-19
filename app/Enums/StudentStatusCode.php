<?php

namespace App\Enums;

/** Values of student_statuses.code (system rows; companies may add more) (database CHECK constraint lists the same values). */
enum StudentStatusCode: string
{
    case Applicant = 'applicant';
    case Active = 'active';
    case Completed = 'completed';
    case Dropped = 'dropped';
    case Frozen = 'frozen';
    case Transferred = 'transferred';
    case Expelled = 'expelled';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Applicant => __('Applicant'),
            self::Active => __('Active'),
            self::Completed => __('Completed'),
            self::Dropped => __('Dropped'),
            self::Frozen => __('Frozen'),
            self::Transferred => __('Transferred'),
            self::Expelled => __('Expelled'),
            self::Inactive => __('Inactive'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
