<?php

namespace App\Enums;

/** Values of programs.course_mode: how a student's courses of one programme run (docs/guides/reports.md). */
enum CourseMode: string
{
    case Sequential = 'sequential';
    case Parallel = 'parallel';

    public function label(): string
    {
        return match ($this) {
            self::Sequential => __('One course at a time (course 1, then course 2 ...)'),
            self::Parallel => __('All courses side by side (daily hours split)'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
