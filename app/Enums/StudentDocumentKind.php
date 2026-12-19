<?php

namespace App\Enums;

/** Values of student_documents.kind (database CHECK constraint lists the same values). */
enum StudentDocumentKind: string
{
    case Photo = 'photo';
    case CnicFront = 'cnic_front';
    case CnicBack = 'cnic_back';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Photo => __('Photo'),
            self::CnicFront => __('Cnic front'),
            self::CnicBack => __('Cnic back'),
            self::Other => __('Other'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
