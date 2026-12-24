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

    /**
     * May a course that asks for THIS kind run in a room of kind $room? 'lab' (generic) and 'computer_lab' are the same thing, and
     * design software also runs in a computer lab; the design lab itself is only for courses that ask for it.
     */
    public function accepts(?self $room): bool
    {
        return $room !== null && ($room === $this || match ($this) {
            self::Lab, self::ComputerLab, self::DesignLab => in_array($room, [self::Lab, self::ComputerLab], true),
            default => false,
        });
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
