<?php

namespace App\Enums;

/** Values of certificate_templates.orientation (database CHECK constraint lists the same values). */
enum CertificateOrientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';

    public function label(): string
    {
        return match ($this) {
            self::Portrait => __('Portrait'),
            self::Landscape => __('Landscape'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
