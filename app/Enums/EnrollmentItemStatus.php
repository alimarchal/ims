<?php

namespace App\Enums;

/** Values of enrollment_items.status (database CHECK constraint lists the same values). */
enum EnrollmentItemStatus: string
{
    case Planned = 'planned';
    case Running = 'running';
    case Done = 'done';
    case Skipped = 'skipped';
    /** Run of a frozen / inactive enrolment: holds no seat, re-laid from the return date on re-join. */
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('Planned'),
            self::Running => __('Running'),
            self::Done => __('Done'),
            self::Skipped => __('Skipped'),
            self::Paused => __('Paused'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
