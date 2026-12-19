<?php

namespace App\Enums;

/** Values of student_guardians.relationship (database CHECK constraint lists the same values). */
enum GuardianRelationship: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Husband = 'husband';
    case Wife = 'wife';
    case Brother = 'brother';
    case Sister = 'sister';
    case Uncle = 'uncle';
    case Guardian = 'guardian';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Father => __('Father'),
            self::Mother => __('Mother'),
            self::Husband => __('Husband'),
            self::Wife => __('Wife'),
            self::Brother => __('Brother'),
            self::Sister => __('Sister'),
            self::Uncle => __('Uncle'),
            self::Guardian => __('Guardian'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
