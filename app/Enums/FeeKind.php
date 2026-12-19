<?php

namespace App\Enums;

/** Values of fee_types.kind / discount_scheme_fee_kinds.fee_kind (database CHECK constraint lists the same values). */
enum FeeKind: string
{
    case Registration = 'registration';
    case Tuition = 'tuition';
    case Diploma = 'diploma';
    case Exam = 'exam';
    case Material = 'material';
    case Fine = 'fine';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Registration => __('Registration'),
            self::Tuition => __('Tuition'),
            self::Diploma => __('Diploma'),
            self::Exam => __('Exam'),
            self::Material => __('Material'),
            self::Fine => __('Fine'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
