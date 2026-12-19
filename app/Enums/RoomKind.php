<?php

namespace App\Enums;

/** Values of rooms.kind (database CHECK constraint lists the same values). */
enum RoomKind: string
{
    case Lab = 'lab';
    case Classroom = 'classroom';

    public function label(): string
    {
        return match ($this) {
            self::Lab => __('Lab'),
            self::Classroom => __('Classroom'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
