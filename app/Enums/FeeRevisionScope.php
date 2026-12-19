<?php

namespace App\Enums;

/** Values of fee_revisions.apply_to (database CHECK constraint lists the same values). */
enum FeeRevisionScope: string
{
    case NewAdmissions = 'new_admissions';
    case Unissued = 'unissued';
    case IssuedUnpaid = 'issued_unpaid';
    case SelectedStudents = 'selected_students';

    public function label(): string
    {
        return match ($this) {
            self::NewAdmissions => __('New admissions'),
            self::Unissued => __('Unissued'),
            self::IssuedUnpaid => __('Issued unpaid'),
            self::SelectedStudents => __('Selected students'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
