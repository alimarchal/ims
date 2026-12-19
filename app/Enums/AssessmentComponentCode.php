<?php

namespace App\Enums;

/** Values of assessment_components.code (database CHECK constraint lists the same values). */
enum AssessmentComponentCode: string
{
    case Theory = 'theory';
    case Practical = 'practical';
    case Viva = 'viva';
    case Assignment = 'assignment';
    case Attendance = 'attendance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Theory => __('Theory'),
            self::Practical => __('Practical'),
            self::Viva => __('Viva'),
            self::Assignment => __('Assignment'),
            self::Attendance => __('Attendance'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
