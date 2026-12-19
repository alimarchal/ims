<?php

namespace App\Enums;

/** Values of districts.region (database CHECK constraint lists the same values). */
enum DistrictRegion: string
{
    case Ajk = 'ajk';
    case Gb = 'gb';
    case Ict = 'ict';
    case Punjab = 'punjab';
    case Kp = 'kp';
    case Sindh = 'sindh';
    case Balochistan = 'balochistan';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Ajk => __('Azad Jammu & Kashmir'),
            self::Gb => __('Gilgit-Baltistan'),
            self::Ict => __('Islamabad'),
            self::Punjab => __('Punjab'),
            self::Kp => __('Khyber Pakhtunkhwa'),
            self::Sindh => __('Sindh'),
            self::Balochistan => __('Balochistan'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
