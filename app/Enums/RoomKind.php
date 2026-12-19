<?php

namespace App\Enums;

/** Values of rooms.kind (database CHECK constraint lists the same values). */
enum RoomKind: string
{
    case Lab = 'lab';
    case Classroom = 'classroom';
    case ComputerLab = 'computer_lab';
    case DesignLab = 'design_lab';
    case EnglishRoom = 'english_room';
    case Workshop = 'workshop';
    case Seminar = 'seminar';

    public function label(): string
    {
        return match ($this) {
            self::Lab => __('Lab'),
            self::Classroom => __('Classroom'),
            self::ComputerLab => __('Computer lab'),
            self::DesignLab => __('Design lab'),
            self::EnglishRoom => __('English classroom'),
            self::Workshop => __('Workshop'),
            self::Seminar => __('Seminar hall'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
