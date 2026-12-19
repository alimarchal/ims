<?php

namespace App\Enums;

/** Values of programs.kind (database CHECK constraint lists the same values). */
enum ProgramKind: string
{
    case Diploma = 'diploma';
    case ShortCourse = 'short_course';
    case Special = 'special';
    case Certificate = 'certificate';

    public function label(): string
    {
        return match ($this) {
            self::Diploma => __('Diploma'),
            self::ShortCourse => __('Short course'),
            self::Special => __('Special'),
            self::Certificate => __('Certificate'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
