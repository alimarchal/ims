<?php

namespace App\Enums;

/** Values of contact_points.kind (database CHECK constraint lists the same values). */
enum ContactKind: string
{
    case Mobile = 'mobile';
    case Landline = 'landline';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => __('Mobile'),
            self::Landline => __('Landline'),
            self::Email => __('Email'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
