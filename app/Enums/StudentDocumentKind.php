<?php

namespace App\Enums;

/**
 * The document kinds the program itself uses (photo on cards and certificates, CNIC sides in the wizard). They are system rows of the
 * institute's list of document types (lookups type `document_type`); student_documents.kind may hold any code of that list.
 */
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
